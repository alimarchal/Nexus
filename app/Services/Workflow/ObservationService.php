<?php

declare(strict_types=1);

namespace App\Services\Workflow;

use App\Exceptions\WorkflowException;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowObservation;
use App\Models\WorkflowObservationReply;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Field observations on a case. The desk, Compliance or the Operations Manager raise them (as private drafts until they act);
 * they travel down to the branch with the "observe" action; the branch answers each (text and files); the desk closes
 * them, or reopens one that is not good enough. Every step is written to the case's audit trail.
 */
final class ObservationService
{
    /** Stages whose holder may raise observations. */
    public const RAISE_STAGES = ['desk_review', 'compliance_review', 'manager_confirm'];

    /** Branch stages that answer observations. */
    public const REPLY_STAGES = ['branch_observation', 'maker_correction'];

    public const FILE_TYPES = ['pdf', 'jpg', 'jpeg', 'png'];

    public const MAX_FILE_KB = 5120;

    public const MAX_FILES = 5;

    public function __construct(private readonly ActorResolver $actors, private readonly WorkflowEngine $engine) {}

    /**
     * Sent observations of the case, and this user's own drafts.
     *
     * @return Collection<int, WorkflowObservation>
     */
    public function visibleTo(WorkflowInstance $instance, User $user): Collection
    {
        return WorkflowObservation::query()
            ->where('instance_id', $instance->id)
            ->where(fn ($visible) => $visible->where('status', '!=', 'draft')->orWhere('raised_by', $user->id))
            ->with('replies')
            ->orderBy('id')
            ->get();
    }

    /** Whether this user, working on the case now, may raise observations on it. */
    public function canRaise(?WorkflowInstance $instance, User $user): bool
    {
        return $this->allowed(fn () => $this->assertWorking($instance, $user, self::RAISE_STAGES, ''));
    }

    /** Whether this user may answer the observations sent to the branch. */
    public function canReply(?WorkflowInstance $instance, User $user): bool
    {
        return $this->allowed(fn () => $this->assertWorking($instance, $user, self::REPLY_STAGES, ''));
    }

    /** Whether this user may close or reopen this observation. */
    public function canClose(WorkflowObservation $observation, User $user): bool
    {
        return $this->allowed(fn () => $this->assertCloser($observation, $user));
    }

    /**
     * @param  array{field_key?: string|null, field_label?: string|null, section?: string|null, body: string}  $data
     */
    public function raise(WorkflowInstance $instance, User $user, array $data): WorkflowObservation
    {
        $this->assertWorking($instance, $user, self::RAISE_STAGES, 'Observations are raised by the Regional Officer, Compliance or the Operations Manager working on the case.');
        $body = $this->text($data['body'] ?? '', 'Write the observation.');

        return DB::transaction(function () use ($instance, $user, $data, $body): WorkflowObservation {
            $observation = WorkflowObservation::query()->create([
                'instance_id' => $instance->id,
                'field_key' => $data['field_key'] ?? null,
                'field_label' => $data['field_label'] ?? null,
                'section' => $data['section'] ?? null,
                'body' => $body,
                'status' => 'draft',
                'raised_stage_key' => (string) $instance->stageKey(),
                'raised_by' => $user->id,
                ...$this->person($user, 'raised_by'),
            ]);
            $this->engine->involve($instance, $user, 'observed');
            $this->log($instance, 'observation_raised', $user, $observation);

            return $observation;
        });
    }

    /**
     * @param  array{field_key?: string|null, field_label?: string|null, section?: string|null, body?: string}  $data
     */
    public function updateDraft(WorkflowObservation $observation, User $user, array $data): WorkflowObservation
    {
        $this->assertOwnDraft($observation, $user);

        $observation->update(array_filter([
            'field_key' => $data['field_key'] ?? null,
            'field_label' => $data['field_label'] ?? null,
            'section' => $data['section'] ?? null,
            'body' => array_key_exists('body', $data) ? $this->text($data['body'], 'Write the observation.') : null,
        ], fn ($value) => $value !== null));

        return $observation;
    }

    public function deleteDraft(WorkflowObservation $observation, User $user): void
    {
        $this->assertOwnDraft($observation, $user);

        $observation->delete();
    }

    /**
     * The branch answers an observation. Files: PDF, JPG or PNG, at most 5 MB each and 5 in all.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function reply(WorkflowObservation $observation, User $user, string $body, array $files): WorkflowObservationReply
    {
        $instance = $observation->instance;
        $this->assertWorking($instance, $user, self::REPLY_STAGES, 'Observations are answered by the branch, when the case is with it.');
        if (! in_array($observation->status, ['open', 'answered'], true)) {
            throw new WorkflowException('Only an observation that has been sent to the branch can be answered.');
        }
        $body = $this->text($body, 'Write the answer.');
        $this->checkFiles($files);

        return DB::transaction(function () use ($observation, $instance, $user, $body, $files): WorkflowObservationReply {
            $reply = $observation->replies()->create(['user_id' => $user->id, 'body' => $body, ...$this->person($user, 'user')]);
            foreach ($files as $file) {
                $reply->addMedia($file)
                    ->withCustomProperties(['original_filename' => $file->getClientOriginalName(), 'uploaded_by' => $user->id])
                    ->toMediaCollection(WorkflowObservationReply::COLLECTION);
            }
            $observation->update(['status' => 'answered']);
            $this->log($instance, 'observation_answered', $user, $observation, ['files' => count($files)]);

            return $reply;
        });
    }

    /**
     * The Regional Officer holding the case closes an observation; the Operations Manager closes their own.
     */
    public function close(WorkflowObservation $observation, User $user, ?string $note): void
    {
        $this->assertCloser($observation, $user);
        if (! in_array($observation->status, ['open', 'answered'], true)) {
            throw new WorkflowException('Only an open or answered observation can be closed.');
        }

        DB::transaction(function () use ($observation, $user, $note): void {
            $observation->update([
                'status' => 'closed', 'closed_by' => $user->id, 'closed_by_name' => $user->name, 'closed_at' => now(),
                'close_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ]);
            $this->log($observation->instance, 'observation_closed', $user, $observation, note: $observation->close_note);
        });
    }

    /**
     * An answered or closed observation that is not good enough goes back to open, with a note.
     */
    public function reopen(WorkflowObservation $observation, User $user, string $note): void
    {
        $this->assertCloser($observation, $user);
        if (! in_array($observation->status, ['answered', 'closed'], true)) {
            throw new WorkflowException('Only an answered or closed observation can be reopened.');
        }
        $note = $this->text($note, 'Say why the observation is reopened.');

        DB::transaction(function () use ($observation, $user, $note): void {
            $observation->update(['status' => 'open', 'closed_by' => null, 'closed_by_name' => null, 'closed_at' => null, 'close_note' => null]);
            $this->log($observation->instance, 'observation_reopened', $user, $observation, note: $note);
        });
    }

    /**
     * @param  array<int, string>  $stages
     */
    private function assertWorking(?WorkflowInstance $instance, User $user, array $stages, string $message): void
    {
        $stage = $instance?->stage;
        if ($instance === null || ! $instance->isActive() || $stage === null || ! in_array($stage->key, $stages, true)) {
            throw new WorkflowException($message);
        }
        if (! $this->actors->canActInStage($instance, $user, $stage) || ($stage->needsPick() && (int) $instance->assigned_user_id !== (int) $user->id)) {
            throw new WorkflowException($message);
        }
    }

    private function assertCloser(WorkflowObservation $observation, User $user): void
    {
        $instance = $observation->instance;
        $stage = $instance?->stage?->key;
        $message = 'Observations are closed or reopened by the Regional Officer holding the case, or by the Operations Manager for their own.';

        if ($stage === 'desk_review') {
            $this->assertWorking($instance, $user, ['desk_review'], $message);

            return;
        }

        if ($stage === 'manager_confirm' && (int) $observation->raised_by === (int) $user->id) {
            $this->assertWorking($instance, $user, ['manager_confirm'], $message);

            return;
        }

        throw new WorkflowException($message);
    }

    private function allowed(Closure $check): bool
    {
        try {
            $check();
        } catch (WorkflowException) {
            return false;
        }

        return true;
    }

    private function assertOwnDraft(WorkflowObservation $observation, User $user): void
    {
        if (! $observation->isDraft() || (int) $observation->raised_by !== (int) $user->id) {
            throw new WorkflowException('Only your own observation, before it is sent, can be changed or deleted.');
        }
    }

    /**
     * @param  array<int, mixed>  $files
     */
    private function checkFiles(array $files): void
    {
        if (count($files) > self::MAX_FILES) {
            throw new WorkflowException('Attach at most '.self::MAX_FILES.' files.');
        }

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                throw new WorkflowException('A file did not upload. Try again.');
            }
            if (! in_array(strtolower($file->getClientOriginalExtension()), self::FILE_TYPES, true) || ! in_array(strtolower((string) $file->guessExtension()), self::FILE_TYPES, true)) {
                throw new WorkflowException("{$file->getClientOriginalName()}: attach a PDF, JPG or PNG file.");
            }
            if ($file->getSize() > self::MAX_FILE_KB * 1024) {
                throw new WorkflowException("{$file->getClientOriginalName()} is larger than 5 MB.");
            }
        }
    }

    private function text(mixed $value, string $message): string
    {
        $text = trim((string) $value);
        if ($text === '') {
            throw new WorkflowException($message);
        }

        return $text;
    }

    /**
     * The name, designation and office of a person at the time, under the given column prefix.
     *
     * @return array<string, string|null>
     */
    private function person(User $user, string $prefix): array
    {
        $snapshot = ActorSnapshot::of($user);

        return [
            "{$prefix}_name" => $user->name,
            "{$prefix}_designation" => $snapshot['actor_designation'] ?? null,
            "{$prefix}_office" => $snapshot['actor_branch_name'] ?? $snapshot['actor_division_name'] ?? $snapshot['actor_region_name'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function log(WorkflowInstance $instance, string $event, User $user, WorkflowObservation $observation, array $extra = [], ?string $note = null): void
    {
        $stage = $instance->stageKey();

        $this->engine->record($instance, $event, $user, [
            'from_stage_key' => $stage,
            'to_stage_key' => $stage,
            'note' => $note,
            'payload' => ['observation_id' => $observation->id, 'field_label' => $observation->field_label, ...$extra],
        ]);
    }
}
