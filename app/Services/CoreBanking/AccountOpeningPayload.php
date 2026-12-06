<?php

namespace App\Services\CoreBanking;

use App\Models\AccountOpeningRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * The document handed to the core banking system for one account opening request.
 *
 * Nothing is listed by hand: the builder starts from the request, its account and its customers and follows every
 * foreign key that points at them (and at the rows found, level by level), so each sub-table (holders, signatures,
 * identifications, addresses, contacts, nationalities, next of kin, FATCA / CRS, due diligence, controlling persons,
 * beneficial owners, cheque books, debit cards, documents, the printed old form, the timeline ...) is included,
 * including tables added later. Customers that the rows point to (joint holders, guardians, controlling persons)
 * are followed the same way. Rows of the customers' other accounts or requests are left out.
 *
 * Shape (schema "nexus.account-opening.v1"):
 *   schema, generated_at, idempotency_key, checksum (sha256 of the document without it)
 *   request       headline fields of the request, branch and region, the workflow people and times
 *   roots         request_id, account_id, customer_ids (primary customer first)
 *   records       table => list of rows (every column, casts applied, secrets left out)
 *   references    table => id => {code, name, ...} for the lookup rows the records point to
 *   attachments   list of {id, table, row_id, field, file_name, mime_type, size, sha256, content_base64 | url}
 */
class AccountOpeningPayload
{
    public const SCHEMA = 'nexus.account-opening.v1';

    /** Tables a request owns: a row that points at another row of these belongs to someone else's request. */
    private const OWNER_TABLES = ['account_opening_requests', 'accounts'];

    /** Lookup columns copied into references, when the table has them. */
    private const REFERENCE_COLUMNS = ['code', 'name', 'title', 'short_name', 'iso_code', 'iso2', 'iso3', 'description', 'label'];

    /** @var array<string, array<int, array{column: string, foreign_table: string, foreign_column: string}>>|null */
    private ?array $foreignKeys = null;

    /** @var array<string, array<int, string>> */
    private array $columns = [];

    /** @var array<string, class-string<Model>>|null */
    private ?array $models = null;

    /**
     * @return array<string, mixed>
     */
    public function build(AccountOpeningRequest $request, bool $inlineAttachments = true): array
    {
        $request->loadMissing(['branch.region', 'creator', 'submitter', 'verifier', 'approver', 'customer', 'account', 'riskCategory']);
        [$records, $customerIds] = $this->collect($request);

        $document = [
            'schema' => self::SCHEMA,
            'request' => $this->headline($request),
            'roots' => [
                'request_id' => $request->id,
                'account_id' => $request->account_id,
                'customer_ids' => $customerIds,
            ],
            'records' => $records,
            'references' => $this->references($records),
            'attachments' => $this->attachments($request, $records, $inlineAttachments),
        ];

        $contentHash = hash('sha256', $this->encode([$this->stableRecords($records), array_map(fn ($a) => $a['sha256'] ?? null, $document['attachments'])]));
        $document = ['schema' => self::SCHEMA, 'generated_at' => now()->toIso8601String(), 'idempotency_key' => 'aof-'.$request->id.'-'.substr($contentHash, 0, 16)] + $document;
        $document['checksum'] = hash('sha256', $this->encode($document));

        return $document;
    }

    /**
     * The records without what changes when the request is only sent, printed or reviewed (the timeline, comments,
     * referrals, the core banking and print columns, updated_at), so the idempotency key stays the same across
     * retries and pull / push of the same approved data: the receiver can drop a repeat even when the first answer
     * was lost.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $records
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function stableRecords(array $records): array
    {
        unset($records['account_opening_histories'], $records['workflow_events'], $records['account_opening_comments'], $records['account_opening_referrals'], $records['account_opening_cbs_transmissions']);
        $volatile = array_flip(['updated_at', 'cbs_status', 'cbs_reference', 'cbs_pushed_at', 'cbs_attempts', 'cbs_last_error', 'print_count', 'last_printed_at', 'last_printed_by']);
        foreach ($records['account_opening_requests'] ?? [] as $i => $row) {
            $records['account_opening_requests'][$i] = array_diff_key($row, $volatile);
        }

        return $records;
    }

    /** JSON encoding used for the checksum and the HTTP body, so both agree byte for byte. */
    public function encode(array $document): string
    {
        return json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    /** Whether a received document still matches its checksum. */
    public function verifyChecksum(array $document): bool
    {
        $checksum = $document['checksum'] ?? null;
        unset($document['checksum']);

        return is_string($checksum) && hash_equals(hash('sha256', $this->encode($document)), $checksum);
    }

    /**
     * Every row that belongs to the request, table by table.
     *
     * @return array{0: array<string, array<int, array<string, mixed>>>, 1: array<int, string>}
     */
    private function collect(AccountOpeningRequest $request): array
    {
        /** @var array<string, array<string, array<string, mixed>>> $rows table => id => row */
        $rows = [];
        $owners = [
            'account_opening_requests' => [(string) $request->id],
            'accounts' => array_filter([(string) $request->account_id]),
        ];
        $queue = [];
        $add = function (string $table, array $found) use (&$rows, &$queue): void {
            $new = [];
            foreach ($found as $row) {
                // Pivot rows (e.g. cdd_income_source) have no id: they are kept, keyed by their content, but have no
                // children to follow.
                $hasId = isset($row['id']) && (string) $row['id'] !== '';
                $id = $hasId ? (string) $row['id'] : 'row:'.sha1($this->encode($row));
                if (isset($rows[$table][$id])) {
                    continue;
                }
                $rows[$table][$id] = $row;
                if ($hasId) {
                    $new[] = $id;
                }
            }
            if ($new) {
                $queue[] = [$table, $new];
            }
        };

        $add('account_opening_requests', $this->fetch('account_opening_requests', 'id', [$request->id]));
        if ($request->account_id) {
            $add('accounts', $this->fetch('accounts', 'id', [$request->account_id]));
        }
        if ($request->customer_id) {
            $add('customers', $this->fetch('customers', 'id', [$request->customer_id]));
        }
        // The audit trail of the workflow case: the case points at the request by morph, not by a foreign key.
        if ($request->workflow_instance_id) {
            $add('workflow_events', $this->fetch('workflow_events', 'instance_id', [$request->workflow_instance_id]));
        }

        while ($queue) {
            [$table, $ids] = array_shift($queue);

            foreach ($this->children($table) as [$child, $column]) {
                // From a customer only its own rows are followed (customer_id). Other links to a customer (someone
                // else's guardian, controlling person or introducer) belong to that other customer's file.
                if ($table === 'customers' && $column !== 'customer_id') {
                    continue;
                }
                $found = array_filter($this->fetch($child, $column, $ids), function (array $row) use ($child, $owners): bool {
                    foreach ($this->foreignKeysOf($child) as $fk) {
                        $value = $row[$fk['column']] ?? null;
                        if ($value !== null && isset($owners[$fk['foreign_table']]) && ! in_array((string) $value, $owners[$fk['foreign_table']], true)) {
                            return false;
                        }
                    }

                    return true;
                });
                $add($child, $found);
            }

            // Customers the rows point to (joint holders, guardians, controlling persons ...) are followed too.
            foreach ($ids as $id) {
                foreach ($this->foreignKeysOf($table) as $fk) {
                    $value = $rows[$table][$id][$fk['column']] ?? null;
                    if ($fk['foreign_table'] === 'customers' && $value !== null && ! isset($rows['customers'][(string) $value])) {
                        $add('customers', $this->fetch('customers', 'id', [$value]));
                    }
                }
            }
        }

        $customerIds = array_keys($rows['customers'] ?? []);
        usort($customerIds, fn ($a, $b) => ($b === (string) $request->customer_id) <=> ($a === (string) $request->customer_id));

        ksort($rows);
        $records = [];
        foreach ($rows as $table => $tableRows) {
            $records[$table] = array_values($tableRows);
        }

        return [$records, array_values($customerIds)];
    }

    /**
     * Rows of a table where $column is one of $values, as arrays with the model's casts applied.
     *
     * @param  array<int, mixed>  $values
     * @return array<int, array<string, mixed>>
     */
    private function fetch(string $table, string $column, array $values): array
    {
        if (! in_array($column, $this->columnsOf($table), true)) {
            return [];
        }

        $query = DB::table($table)->whereIn($column, array_values(array_unique(array_map('strval', $values))));
        if (in_array('deleted_at', $this->columnsOf($table), true)) {
            $query->whereNull('deleted_at');
        }
        if (in_array('id', $this->columnsOf($table), true)) {
            $query->orderBy('id');
        }

        $class = $this->modelFor($table);
        $excluded = array_flip(config('core_banking.exclude_columns', []));

        return $query->get()->map(function ($row) use ($class, $excluded): array {
            $attributes = (array) $row;
            if ($class) {
                $attributes = rescue(function () use ($class, $attributes): array {
                    /** @var Model $model */
                    $model = (new $class)->newFromBuilder($attributes);

                    return $model->setHidden([])->setAppends([])->attributesToArray();
                }, $attributes, false);
            }

            return array_diff_key($attributes, $excluded);
        })->all();
    }

    /**
     * Tables (and their column) that point at $table.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function children(string $table): array
    {
        $excluded = config('core_banking.exclude_tables', []);
        $children = [];
        foreach ($this->foreignKeyMap() as $child => $keys) {
            if (in_array($child, $excluded, true) || in_array($child, [...self::OWNER_TABLES, 'customers'], true)) {
                continue;
            }
            foreach ($keys as $fk) {
                if ($fk['foreign_table'] === $table && $fk['foreign_column'] === 'id') {
                    $children[] = [$child, $fk['column']];
                }
            }
        }

        return $children;
    }

    /**
     * Lookup rows the records point to but do not include (genders, countries, products, branches, users ...).
     *
     * @param  array<string, array<int, array<string, mixed>>>  $records
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function references(array $records): array
    {
        $wanted = [];
        foreach ($records as $table => $rows) {
            foreach ($this->foreignKeysOf($table) as $fk) {
                $have = array_flip(array_map('strval', array_column($records[$fk['foreign_table']] ?? [], 'id')));
                foreach ($rows as $row) {
                    $value = $row[$fk['column']] ?? null;
                    if ($value !== null && ! isset($have[(string) $value])) {
                        $wanted[$fk['foreign_table']][(string) $value] = true;
                    }
                }
            }
        }

        $references = [];
        ksort($wanted);
        foreach ($wanted as $table => $ids) {
            $columns = array_values(array_intersect(self::REFERENCE_COLUMNS, $this->columnsOf($table)));
            if ($table === 'users') {
                $columns = array_values(array_intersect(['name', 'designation', 'employee_no'], $this->columnsOf($table)));
            }
            $references[$table] = DB::table($table)->whereIn('id', array_keys($ids))->orderBy('id')->get(['id', ...$columns])
                ->mapWithKeys(fn ($row) => [(string) $row->id => (array) $row])->all();
        }

        return $references;
    }

    /**
     * Every file of the request: each "*_path" column of the records and the files uploaded to the request itself.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $records
     * @return array<int, array<string, mixed>>
     */
    private function attachments(AccountOpeningRequest $request, array $records, bool $inline): array
    {
        $disk = Storage::disk(config('core_banking.disk', 'public'));
        $settings = app(CoreBankingSettings::class);
        $inline = $inline && $settings->attachments(CoreBankingClient::editionOf($request)) === 'inline';
        $maxBytes = $settings->attachmentMaxKb() * 1024;
        $attachments = [];

        foreach ($records as $table => $rows) {
            foreach ($rows as $row) {
                foreach ($row as $field => $path) {
                    if (! str_ends_with($field, '_path') || ! is_string($path) || $path === '') {
                        continue;
                    }
                    $exists = rescue(fn () => $disk->exists($path), false, false);
                    $attachments[] = $this->attachment(
                        id: substr(sha1($table.':'.$row['id'].':'.$field), 0, 20),
                        source: ['table' => $table, 'row_id' => (string) $row['id'], 'field' => $field],
                        fileName: basename($path),
                        contents: $exists ? fn () => $disk->get($path) : null,
                        size: $exists ? (int) $disk->size($path) : null,
                        mime: $exists ? ($disk->mimeType($path) ?: null) : null,
                        request: $request, inline: $inline, maxBytes: $maxBytes,
                    );
                }
            }
        }

        foreach (Media::query()->where('model_type', $request->getMorphClass())->where('model_id', $request->id)->orderBy('order_column')->orderBy('id')->get() as $media) {
            $path = $media->getPath();
            $exists = File::exists($path) || rescue(fn () => Storage::disk($media->disk)->exists($media->getPathRelativeToRoot()), false, false);
            $attachments[] = $this->attachment(
                id: 'media-'.$media->id,
                source: ['table' => 'media', 'row_id' => (string) $media->id, 'field' => $media->collection_name],
                fileName: $media->file_name,
                contents: $exists ? fn () => rescue(fn () => Storage::disk($media->disk)->get($media->getPathRelativeToRoot()), fn () => File::get($path), false) : null,
                size: (int) $media->size,
                mime: $media->mime_type,
                request: $request, inline: $inline, maxBytes: $maxBytes,
            );
        }

        return $attachments;
    }

    /**
     * @param  array{table: string, row_id: string, field: string}  $source
     * @return array<string, mixed>
     */
    private function attachment(string $id, array $source, string $fileName, ?callable $contents, ?int $size, ?string $mime, AccountOpeningRequest $request, bool $inline, int $maxBytes): array
    {
        $entry = ['id' => $id, ...$source, 'file_name' => $fileName, 'mime_type' => $mime, 'size' => $size, 'missing' => $contents === null];

        if ($contents === null) {
            return $entry + ['sha256' => null];
        }

        $body = (string) $contents();
        $entry['sha256'] = hash('sha256', $body);
        $entry['url'] = route('api.core-banking.account-openings.attachments.show', [$request, $id]);

        if ($inline && strlen($body) <= $maxBytes) {
            $entry['content_base64'] = base64_encode($body);
        }

        return $entry;
    }

    /**
     * Find one attachment of the request by its id, with its file contents.
     *
     * @return array{file_name: string, mime_type: string|null, contents: string}|null
     */
    public function attachmentFile(AccountOpeningRequest $request, string $attachmentId): ?array
    {
        $document = $this->build($request, inlineAttachments: false);
        $attachment = collect($document['attachments'])->firstWhere('id', $attachmentId);

        if (! $attachment || $attachment['missing']) {
            return null;
        }

        if ($attachment['table'] === 'media') {
            $media = Media::query()->where('model_type', $request->getMorphClass())->where('model_id', $request->id)->find($attachment['row_id']);
            $contents = $media ? Storage::disk($media->disk)->get($media->getPathRelativeToRoot()) : null;
        } else {
            $row = collect($document['records'][$attachment['table']] ?? [])->firstWhere('id', $attachment['row_id']);
            $contents = $row ? Storage::disk(config('core_banking.disk', 'public'))->get($row[$attachment['field']]) : null;
        }

        return $contents === null ? null : ['file_name' => $attachment['file_name'], 'mime_type' => $attachment['mime_type'], 'contents' => $contents];
    }

    /**
     * @return array<string, mixed>
     */
    private function headline(AccountOpeningRequest $request): array
    {
        $person = fn ($user, $at) => $user ? ['id' => $user->id, 'name' => $user->name, 'at' => $at?->toIso8601String()] : null;

        return [
            'id' => $request->id,
            'request_number' => $request->request_number,
            'form_edition' => $request->form_edition,
            'form_type' => $request->aof_form_type,
            'status' => $request->status,
            'request_date' => $request->request_date?->toDateString(),
            'branch' => $request->branch ? ['id' => $request->branch->id, 'code' => $request->branch->code, 'name' => $request->branch->name,
                'region' => $request->branch->region?->name] : null,
            'customer_cif' => $request->customer?->cif_number,
            'account_number' => $request->account?->account_number,
            'title_of_account' => $request->account?->title_of_account,
            'workflow' => [
                'maker' => $person($request->creator, $request->created_at),
                'submitted_by' => $person($request->submitter, $request->submitted_at),
                'verified_by' => $person($request->verifier, $request->verified_at),
                'approved_by' => $person($request->approver, $request->approved_at),
                'locked_at' => $request->locked_at?->toIso8601String(),
                'return_count' => (int) $request->return_count,
                'risk_category' => $request->riskCategory?->code,
            ],
        ];
    }

    /**
     * @return array<string, array<int, array{column: string, foreign_table: string, foreign_column: string}>>
     */
    private function foreignKeyMap(): array
    {
        if ($this->foreignKeys !== null) {
            return $this->foreignKeys;
        }

        $this->foreignKeys = [];
        foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $fk) {
                if (count($fk['columns']) === 1) {
                    $this->foreignKeys[$table['name']][] = ['column' => $fk['columns'][0], 'foreign_table' => $fk['foreign_table'], 'foreign_column' => $fk['foreign_columns'][0] ?? 'id'];
                }
            }
        }

        return $this->foreignKeys;
    }

    /**
     * @return array<int, array{column: string, foreign_table: string, foreign_column: string}>
     */
    private function foreignKeysOf(string $table): array
    {
        return $this->foreignKeyMap()[$table] ?? [];
    }

    /**
     * @return array<int, string>
     */
    private function columnsOf(string $table): array
    {
        return $this->columns[$table] ??= Schema::getColumnListing($table);
    }

    /**
     * The Eloquent model of a table (for its casts: dates, JSON, encrypted fields), if there is one.
     *
     * @return class-string<Model>|null
     */
    private function modelFor(string $table): ?string
    {
        if ($this->models === null) {
            $this->models = [];
            foreach (File::files(app_path('Models')) as $file) {
                $class = 'App\\Models\\'.Str::beforeLast($file->getFilename(), '.php');
                try {
                    if (class_exists($class) && is_subclass_of($class, Model::class) && ! (new \ReflectionClass($class))->isAbstract()) {
                        $this->models[(new $class)->getTable()] ??= $class;
                    }
                } catch (Throwable) {
                    continue;
                }
            }
        }

        return $this->models[$table] ?? null;
    }
}
