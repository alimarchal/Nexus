<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningComment;
use App\Models\AccountOpeningReferral;
use App\Models\AccountOpeningRequest;
use App\Models\Division;
use App\Models\User;
use App\Services\Workflow\ActorResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Review referrals and field-level comments on account opening requests.
 *
 *   refer     A user with "forward account openings" sends a submitted (or approved, not yet in core banking) request
 *             to a division or a named person, with a purpose. The request goes on hold.
 *   comment   Only the open referral's recipient, with "comment account openings", writes observations / objections on
 *             fields. Each one is saved as a draft at once (only the author sees drafts).
 *   submit    The recipient publishes all their drafts together (one timeline entry).
 *   return    The recipient sends it back: to the sender, or, for a forwarded referral, to the one who forwarded it.
 *   forward   The recipient passes it on to another division / person (needs "forward account openings").
 *   recall    The sender takes it back before an answer.
 *   resolve   The sender, maker or checker closes a submitted comment with a note.
 *
 * Reviewers never edit the request: they only comment. Every step is written to the request's timeline.
 */
final class AccountOpeningReview
{
    /** Stages from which a case may be referred to another division. @var array<int, string> */
    public const REFERRAL_STAGES = ['desk_review', 'compliance_review', 'manager_confirm'];

    public function __construct(private readonly AccountOpeningWorkflow $workflow) {}

    /** Whether this user may send the request for review now. */
    public function canRefer(AccountOpeningRequest $request, User $user): bool
    {
        if (! $user->can('forward account openings') || $request->hasOpenReferral()) {
            return false;
        }

        // Referral to another division is a desk tool: only while the case is with the Regional Officer, Compliance or the Operations Manager,
        // by whoever holds the case there, or by the Operations Manager.
        $instance = $this->workflow->instance($request);
        $stage = $instance?->stage;

        if ($stage === null || ! in_array($stage->key, self::REFERRAL_STAGES, true) || ! $instance->isActive()) {
            return false;
        }

        if ($user->can('manage account opening desk')) {
            return true;
        }

        return app(ActorResolver::class)->canActInStage($instance, $user, $stage)
            && (! $stage->needsPick() || (int) $instance->assigned_user_id === (int) $user->id);
    }

    /** Whether this user is the reviewer the request is waiting on. */
    public function isReviewer(AccountOpeningRequest $request, User $user): bool
    {
        return (bool) $request->openReferral()?->isRecipient($user);
    }

    public function canComment(AccountOpeningRequest $request, User $user): bool
    {
        return $user->can('comment account openings') && $this->isReviewer($request, $user);
    }

    /**
     * @param  array{to_user_id?: int|null, to_division_id?: int|null, purpose: string, priority?: string|null, due_at?: string|null}  $data
     */
    public function refer(AccountOpeningRequest $request, User $user, array $data): AccountOpeningReferral
    {
        if (! $user->can('forward account openings')) {
            throw new AccountOpeningWorkflowException('You do not have permission to send account openings for review.');
        }
        if (in_array($request->status, ['draft', 'rejected'], true)) {
            throw new AccountOpeningWorkflowException('Only a submitted request can be sent for review.');
        }
        if ($request->cbs_status === 'acknowledged') {
            throw new AccountOpeningWorkflowException('Core banking has already opened this account; it can no longer be sent for review.');
        }
        if (! $request->hasOpenReferral() && ! $this->canRefer($request, $user)) {
            throw new AccountOpeningWorkflowException('A request can be sent for review only while the case is with the Regional Officer, Compliance or the Operations Manager, by the person working on it.');
        }

        return DB::transaction(function () use ($request, $user, $data): AccountOpeningReferral {
            /** @var AccountOpeningRequest $locked */
            $locked = AccountOpeningRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->workflow->assertNotOnHold($locked);

            $referral = $this->createReferral($locked, $user, $data, null);
            $this->workflow->record($locked, 'referred', $user,
                note: 'Sent to '.$referral->recipientName().' for review: '.$referral->purpose, stage: $referral->stage);

            return $referral;
        });
    }

    /**
     * The reviewer passes the request on. Their referral closes as "forwarded"; the new one answers back to them.
     *
     * @param  array{to_user_id?: int|null, to_division_id?: int|null, purpose: string, priority?: string|null, due_at?: string|null}  $data
     */
    public function forward(AccountOpeningReferral $referral, User $user, array $data): AccountOpeningReferral
    {
        return DB::transaction(function () use ($referral, $user, $data): AccountOpeningReferral {
            $current = $this->lockOpen($referral);
            if (! $current->isRecipient($user)) {
                throw new AccountOpeningWorkflowException('Only the reviewer it was sent to can forward it.');
            }
            if (! $user->can('forward account openings')) {
                throw new AccountOpeningWorkflowException('You do not have permission to forward account openings.');
            }

            $request = $current->accountOpeningRequest;
            $this->submitDrafts($request, $user, $current, silent: true);
            $current->update(['status' => AccountOpeningReferral::STATUS_FORWARDED, 'responded_by' => $user->id, 'responded_at' => now(),
                'response' => trim((string) ($data['note'] ?? '')) ?: null]);

            $child = $this->createReferral($request, $user, $data, $current);
            $this->workflow->record($request, 'referral_forwarded', $user,
                note: 'Forwarded from '.$current->recipientName().' to '.$child->recipientName().': '.$child->purpose, stage: $child->stage);

            return $child;
        });
    }

    /**
     * The reviewer is done. A forwarded referral goes back to the reviewer who forwarded it (their referral opens
     * again); the first one goes back to the sender and the hold ends.
     */
    public function returnBack(AccountOpeningReferral $referral, User $user, ?string $response): AccountOpeningReferral
    {
        return DB::transaction(function () use ($referral, $user, $response): AccountOpeningReferral {
            $current = $this->lockOpen($referral);
            if (! $current->isRecipient($user)) {
                throw new AccountOpeningWorkflowException('Only the reviewer it was sent to can return it.');
            }

            $request = $current->accountOpeningRequest;
            $published = $this->submitDrafts($request, $user, $current, silent: true);
            $current->update(['status' => AccountOpeningReferral::STATUS_RETURNED, 'response' => trim((string) $response) ?: null,
                'responded_by' => $user->id, 'responded_at' => now()]);

            $parent = $current->parent;
            if ($parent !== null && $parent->status === AccountOpeningReferral::STATUS_FORWARDED) {
                $parent->update(['status' => AccountOpeningReferral::STATUS_OPEN, 'responded_by' => null, 'responded_at' => null]);
            }

            $to = $parent !== null ? $parent->recipientName() : $current->senderName();
            $this->workflow->record($request, 'referral_returned', $user,
                note: trim('Returned by '.$current->recipientName()." to {$to}".($published ? " with {$published} comment(s)." : '.').' '.($current->response ?? '')),
                stage: $current->stage);

            return $current->refresh();
        });
    }

    /** The sender takes the request back before the reviewer answers. */
    public function recall(AccountOpeningReferral $referral, User $user, ?string $reason): AccountOpeningReferral
    {
        return DB::transaction(function () use ($referral, $user, $reason): AccountOpeningReferral {
            $current = $this->lockOpen($referral);
            if (! $current->isSender($user) && ! $this->workflow->isSuperAdmin($user)) {
                throw new AccountOpeningWorkflowException('Only the person who sent it can recall it.');
            }

            $current->update(['status' => AccountOpeningReferral::STATUS_RECALLED, 'response' => trim((string) $reason) ?: null,
                'responded_by' => $user->id, 'responded_at' => now()]);

            $parent = $current->parent;
            if ($parent !== null && $parent->status === AccountOpeningReferral::STATUS_FORWARDED) {
                $parent->update(['status' => AccountOpeningReferral::STATUS_OPEN, 'responded_by' => null, 'responded_at' => null]);
            }

            $this->workflow->record($current->accountOpeningRequest, 'referral_recalled', $user,
                note: 'Recalled from '.$current->recipientName().($current->response ? ': '.$current->response : '.'), stage: $current->stage);

            return $current->refresh();
        });
    }

    /**
     * Save (create or update) one draft comment of the reviewer.
     *
     * @param  array{id?: int|null, field_key: string, field_label?: string|null, section?: string|null, kind: string, body: string}  $data
     */
    public function saveComment(AccountOpeningRequest $request, User $user, array $data): AccountOpeningComment
    {
        if (! $this->canComment($request, $user)) {
            throw new AccountOpeningWorkflowException('Only the reviewer the request was sent to can comment on it, while it is with them.');
        }

        $attributes = [
            'field_key' => Str::limit($data['field_key'], 150, ''),
            'field_label' => isset($data['field_label']) ? Str::limit(trim($data['field_label']), 190, '') : null,
            'section' => isset($data['section']) ? Str::limit(trim($data['section']), 150, '') : null,
            'kind' => in_array($data['kind'], AccountOpeningComment::KINDS, true) ? $data['kind'] : 'observation',
            'body' => trim($data['body']),
        ];

        if (! empty($data['id'])) {
            $comment = $request->comments()->whereKey($data['id'])->where('user_id', $user->id)->where('status', 'draft')->firstOrFail();
            $comment->update($attributes);

            return $comment;
        }

        return $request->comments()->create($attributes + [
            'referral_id' => $request->openReferral()?->id,
            'user_id' => $user->id,
            'status' => 'draft',
        ]);
    }

    public function deleteComment(AccountOpeningComment $comment, User $user): void
    {
        if (! $comment->isDraft() || (int) $comment->user_id !== (int) $user->id) {
            throw new AccountOpeningWorkflowException('Only your own unsent comments can be deleted.');
        }

        $comment->delete();
    }

    /** Publish the reviewer's drafts. Returns how many were published. */
    public function submitComments(AccountOpeningRequest $request, User $user): int
    {
        if (! $this->canComment($request, $user)) {
            throw new AccountOpeningWorkflowException('Only the reviewer the request was sent to can submit comments.');
        }

        return DB::transaction(fn (): int => $this->submitDrafts($request, $user, $request->openReferral(), silent: false));
    }

    /** The sender, maker, checker or region closes a submitted comment with a note. */
    public function resolveComment(AccountOpeningComment $comment, User $user, string $resolution): AccountOpeningComment
    {
        if ($comment->status !== 'submitted') {
            throw new AccountOpeningWorkflowException('Only a submitted, open comment can be resolved.');
        }
        if (trim($resolution) === '') {
            throw new AccountOpeningWorkflowException('Please say how the comment was dealt with.');
        }
        $request = $comment->accountOpeningRequest;
        if ($this->isReviewer($request, $user)) {
            throw new AccountOpeningWorkflowException('A reviewer cannot resolve comments; the sender, maker or checker does.');
        }

        $comment->update(['status' => 'resolved', 'resolved_by' => $user->id, 'resolved_at' => now(), 'resolution' => trim($resolution)]);
        $this->workflow->record($request, 'comment_resolved', $user,
            note: 'Resolved '.$comment->kind.' on "'.($comment->field_label ?: $comment->field_key).'": '.$comment->resolution, stage: $this->workflow->reviewStage($request));

        return $comment;
    }

    /**
     * Divisions and people the request may be sent to: anyone (but the sender) who holds "comment account openings".
     *
     * @return array{divisions: Collection<int, Division>, users: Collection<int, User>}
     */
    public function recipients(User $sender): array
    {
        $users = User::permission('comment account openings')
            ->whereKeyNot($sender->id)
            ->with('division:id,name,short_name')
            ->orderBy('name')
            ->get(['id', 'name', 'division_id']);

        $divisions = Division::query()->orderBy('name')->get(['id', 'name', 'short_name']);

        return ['divisions' => $divisions, 'users' => $users];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createReferral(AccountOpeningRequest $request, User $user, array $data, ?AccountOpeningReferral $parent): AccountOpeningReferral
    {
        $toUserId = isset($data['to_user_id']) && $data['to_user_id'] !== '' ? (int) $data['to_user_id'] : null;
        $toDivisionId = isset($data['to_division_id']) && $data['to_division_id'] !== '' ? (int) $data['to_division_id'] : null;
        $purpose = trim((string) ($data['purpose'] ?? ''));

        if ($toUserId === null && $toDivisionId === null) {
            throw new AccountOpeningWorkflowException('Choose the division or the person to send it to.');
        }
        if ($purpose === '') {
            throw new AccountOpeningWorkflowException('Say what the reviewer should look at.');
        }
        if ($toUserId === $user->id) {
            throw new AccountOpeningWorkflowException('You cannot send it to yourself.');
        }

        if ($toUserId !== null) {
            $recipient = User::query()->find($toUserId);
            if ($recipient === null || ! $recipient->can('comment account openings')) {
                throw new AccountOpeningWorkflowException('That person cannot review account openings (permission "comment account openings").');
            }
            $toDivisionId ??= $recipient->division_id ? (int) $recipient->division_id : null;
        } elseif (! User::permission('comment account openings')->where('division_id', $toDivisionId)->exists()) {
            throw new AccountOpeningWorkflowException('Nobody in that division can review account openings yet (permission "comment account openings").');
        }

        $referral = $request->referrals()->create([
            'parent_id' => $parent?->id,
            'from_user_id' => $user->id,
            'from_division_id' => $user->division_id,
            'to_user_id' => $toUserId,
            'to_division_id' => $toDivisionId,
            'stage' => $this->workflow->reviewStage($request),
            'request_status' => $request->status,
            'priority' => in_array($data['priority'] ?? null, AccountOpeningReferral::PRIORITIES, true) ? $data['priority'] : 'normal',
            'purpose' => $purpose,
            'status' => AccountOpeningReferral::STATUS_OPEN,
            'due_at' => $data['due_at'] ?? null,
        ]);

        $request->unsetRelation('referrals');

        return $referral->load(['toUser', 'toDivision', 'fromUser', 'fromDivision']);
    }

    private function lockOpen(AccountOpeningReferral $referral): AccountOpeningReferral
    {
        /** @var AccountOpeningReferral $current */
        $current = AccountOpeningReferral::query()->whereKey($referral->id)->lockForUpdate()->firstOrFail();
        if (! $current->isOpen()) {
            throw new AccountOpeningWorkflowException('This review is already closed ('.strtolower($current->statusLabel()).').');
        }

        return $current->load(['accountOpeningRequest', 'parent', 'toUser', 'toDivision', 'fromUser', 'fromDivision']);
    }

    private function submitDrafts(AccountOpeningRequest $request, User $user, ?AccountOpeningReferral $referral, bool $silent): int
    {
        $drafts = $request->comments()->where('user_id', $user->id)->where('status', 'draft')->get();
        if ($drafts->isEmpty()) {
            if (! $silent) {
                throw new AccountOpeningWorkflowException('There are no unsent comments.');
            }

            return 0;
        }

        $request->comments()->whereIn('id', $drafts->modelKeys())->update(['status' => 'submitted', 'submitted_at' => now(), 'referral_id' => $referral?->id]);

        $objections = $drafts->where('kind', 'objection')->count();
        $this->workflow->record($request, 'comments_submitted', $user,
            changes: $drafts->mapWithKeys(fn (AccountOpeningComment $c) => [($c->field_label ?: $c->field_key).' #'.$c->id => ['old' => $c->kind, 'new' => Str::limit($c->body, 250)]])->all(),
            note: $drafts->count().' comment(s) submitted'.($objections ? ", {$objections} objection(s)" : '').' by '.($referral?->recipientName() ?? $user->name).'.',
            stage: $referral?->stage ?? $this->workflow->reviewStage($request));

        return $drafts->count();
    }
}
