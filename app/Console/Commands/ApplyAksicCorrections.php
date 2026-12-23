<?php

namespace App\Console\Commands;

use App\Models\Aksic;
use App\Models\AksicClaimItem;
use App\Models\Branch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Applies case corrections from an Excel file, so that borrowers' personal data never has to be written in a migration
 * (the repository is not a private place). First row = the headings in COLUMNS, in any order; an empty cell changes nothing.
 *
 * Each row must match a case by application number and CNIC. The file is checked completely first: one wrong row and
 * nothing is saved. A mobile or account number is only filled in where the case has none. Running it again is harmless.
 */
class ApplyAksicCorrections extends Command
{
    private const COLUMNS = ['Application No', 'CNIC', 'New CNIC', 'Branch Code', 'Quota', 'Mobile No', 'Account No', 'Approved as Fresh'];

    protected $signature = 'aksic:apply-corrections {file : Path of the Excel file} {--dry-run : Show the changes without saving}';

    protected $description = 'Apply AKSIC case corrections (CNIC, branch, quota, mobile, account, approved as Fresh) from an Excel file';

    public function handle(): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false);
        $headings = array_map(fn ($heading): string => trim((string) $heading), array_shift($rows) ?? []);
        $unknown = array_diff(array_filter($headings), self::COLUMNS);

        if ($unknown || array_diff(['Application No', 'CNIC'], $headings)) {
            $this->error('The headings must be from: '.implode(', ', self::COLUMNS).'. Application No and CNIC are required.');

            return self::FAILURE;
        }

        $changes = [];
        $errors = [];

        foreach ($rows as $index => $values) {
            $row = array_combine($headings, array_map(fn ($value): string => trim((string) $value), $values));

            if (implode('', $row) === '') {
                continue;
            }

            [$aksic, $update, $error] = $this->check($row);

            if ($error) {
                $errors[] = 'Row '.($index + 2)." (application {$row['Application No']}): {$error}";
            } elseif ($update) {
                $changes[] = [$aksic, $update];
            }
        }

        if ($errors) {
            array_map($this->error(...), $errors);
            $this->error('Nothing was saved.');

            return self::FAILURE;
        }

        if (! $this->option('dry-run')) {
            DB::transaction(fn () => array_map(fn (array $change) => $this->apply(...$change), $changes));
        }

        $fields = collect($changes)->flatMap(fn (array $change): array => array_keys($change[1]))->countBy();
        $this->table(['Field', 'Cases'], $fields->map(fn (int $count, string $field): array => [$field, $count])->values()->all());
        $this->info(count($changes).' case(s) '.($this->option('dry-run') ? 'would be changed (dry run, nothing saved).' : 'changed.'));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $row
     * @return array{0: ?Aksic, 1: array<string, mixed>, 2: ?string} the case, the fields that change, and what is wrong
     */
    private function check(array $row): array
    {
        $aksic = Aksic::query()->where('application_no', $row['Application No'])->first();
        $newCnic = $row['New CNIC'] ?? '';

        if (! $aksic || ! in_array($aksic->cnic, array_filter([$row['CNIC'], $newCnic]), true)) {
            return [null, [], 'no case with this application number and CNIC'];
        }

        $update = [];

        if ($newCnic !== '') {
            if (! preg_match('/^\d{5}-\d{7}-\d$/', $newCnic) || Aksic::withTrashed()->where('cnic', $newCnic)->whereKeyNot($aksic->getKey())->exists()) {
                return [$aksic, [], 'the new CNIC is not valid or belongs to another case'];
            }
            $update['cnic'] = $newCnic;
        }

        if (($row['Branch Code'] ?? '') !== '') {
            $branchId = Branch::query()->where('code', str_pad($row['Branch Code'], 4, '0', STR_PAD_LEFT))->value('id');
            if (! $branchId) {
                return [$aksic, [], 'unknown branch code'];
            }
            $update['branch_id'] = $branchId;
        }

        if (($row['Quota'] ?? '') !== '') {
            if (! in_array($row['Quota'], ['Male', 'Female', 'Disabled', 'Transgender'], true)) {
                return [$aksic, [], 'unknown quota'];
            }
            $update['quota'] = $row['Quota'];
        }

        if (($row['Mobile No'] ?? '') !== '') {
            $phone = preg_replace('/\D/', '', $row['Mobile No']);
            $phone = strlen($phone) === 10 ? '0'.$phone : $phone;
            if (! preg_match('/^03\d{9}$/', $phone)) {
                return [$aksic, [], 'the mobile number is not valid'];
            }
            if (filled($aksic->phone) && $aksic->phone !== $phone) {
                return [$aksic, [], 'the case already has another mobile number'];
            }
            $update['phone'] = $phone;
        }

        if (($row['Account No'] ?? '') !== '') {
            if (filled($aksic->account_no) && $aksic->account_no !== $row['Account No']) {
                return [$aksic, [], 'the case already has another account number'];
            }
            $update['account_no'] = $row['Account No'];
        }

        if (($row['Approved as Fresh'] ?? '') !== '') {
            if (! in_array($row['Approved as Fresh'], ['Yes', 'No'], true) || ($row['Approved as Fresh'] === 'Yes' && $aksic->business_type !== 'Existing')) {
                return [$aksic, [], 'Approved as Fresh must be Yes or No, and Yes only for an Existing business'];
            }
            $update['approved_as_fresh'] = $row['Approved as Fresh'] === 'Yes';
        }

        return [$aksic, array_filter($update, fn ($value, string $field): bool => $aksic->{$field} !== $value, ARRAY_FILTER_USE_BOTH), null];
    }

    /**
     * @param  array<string, mixed>  $update
     */
    private function apply(Aksic $aksic, array $update): void
    {
        $aksic->update($update);

        if (isset($update['branch_id'])) {
            AksicClaimItem::query()->where('aksic_id', $aksic->getKey())->update([
                'branch_id' => $update['branch_id'],
                'region_id' => $aksic->fresh()->countedRegionId(),
            ]);
        }
    }
}
