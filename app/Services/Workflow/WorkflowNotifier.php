<?php

declare(strict_types=1);

namespace App\Services\Workflow;

use App\Models\AccountOpeningRequest;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStage;
use App\Models\WorkflowTransition;
use App\Notifications\WorkflowActivity;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Decides who hears about a workflow event (issue #287) and sends them an in-app notification:
 *
 *   a case moves to a stage          -> whoever must act there now: the holder it went back to, the inputter for a
 *                                       stage where the form is edited, otherwise everyone who may work the stage
 *   a case leaves Compliance          -> also the Regional Officer who handled it
 *   completed or declined             -> the inputter and the branch people who acted on it, with the reason
 *   reassigned                        -> the new holder and the previous one
 *   core banking refused the hand-off -> the Operations Managers
 *   a case reaches a desk nobody works -> also the Operations Managers
 *   picked from a shared queue        -> nobody; the others' notifications for it are marked read
 *
 * Never the person who acted, never an inactive user, never someone who cannot open the form.
 */
final class WorkflowNotifier
{
    public function __construct(private readonly ActorResolver $actors) {}

    public function handle(WorkflowEvent $event): void
    {
        $instance = WorkflowInstance::query()->with(['stage', 'version'])->find($event->instance_id);
        $request = $instance?->subject;
        if (! $request instanceof AccountOpeningRequest) {
            return;
        }

        if ($event->event === 'picked') {
            $this->clearQueueNotifications($instance, $event);

            return;
        }

        $recipients = match ($event->event) {
            'transition' => $this->forTransition($instance, $event),
            'reassigned' => $this->users([$event->payload['to_user_id'] ?? null, $event->payload['from_user_id'] ?? null]),
            'cbs_failed' => $this->managers($instance),
            default => collect(),
        };

        // Nobody can pick the case where it went: the Operations Managers hear about it the same day (#353).
        $unstaffed = $event->event === 'transition' && $instance->stage?->key === $event->to_stage_key && $this->actors->waitsAtUnstaffedDesk($instance);
        if ($unstaffed) {
            $recipients = $recipients->merge($this->managers($instance));
        }

        $recipients = $recipients
            ->unique('id')
            ->reject(fn (User $user) => (int) $user->id === (int) $event->actor_user_id || $user->is_active === 'No')
            ->filter(fn (User $user) => AccountOpeningRequest::visibleTo($user)->whereKey($request->id)->exists())
            ->values();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new WorkflowActivity($this->payload($event, $instance, $request, $unstaffed)));
        }
    }

    /** @return Collection<int, User> */
    private function forTransition(WorkflowInstance $instance, WorkflowEvent $event): Collection
    {
        $to = $instance->version?->stage((string) $event->to_stage_key);
        if ($to === null) {
            return collect();
        }

        if ($to->isTerminal()) {
            return $this->branchPeople($instance);
        }

        $people = $this->nextActors($instance, $to);

        // When a case leaves Compliance, the Regional Officer who handled it hears about it too.
        $from = $instance->version?->stage((string) $event->from_stage_key);
        if ($from !== null && $from->namedQueue() !== null) {
            $people = $people->merge($this->users([$this->lastActorAt($instance, 'region_desk')]));
        }

        return $people;
    }

    /** @return Collection<int, User> */
    private function nextActors(WorkflowInstance $instance, WorkflowStage $stage): Collection
    {
        if ($stage->isSystem() || $stage->isTerminal()) {
            return collect();
        }

        if ($instance->assigned_user_id !== null && (int) $instance->current_stage_id === (int) $stage->id) {
            return $this->users([$instance->assigned_user_id]);
        }

        $eligible = $this->actors->eligibleUsers($stage, $this->actors->branchIdOf($instance))->get();
        $creator = $eligible->firstWhere('id', (int) $instance->flag('creator_id'));

        return ($stage->queue_mode === 'creator' || $stage->form_editable) && $creator !== null ? collect([$creator]) : $eligible;
    }

    /**
     * The inputter and every branch person who acted on the case (the branch checker): told when it is completed or
     * declined.
     *
     * @return Collection<int, User>
     */
    private function branchPeople(WorkflowInstance $instance): Collection
    {
        $branchStages = $instance->version?->stages()->where('scope', 'own_branch')->pluck('key') ?? collect();
        $actorIds = WorkflowEvent::query()->where('instance_id', $instance->id)->where('event', 'transition')
            ->whereIn('from_stage_key', $branchStages)->whereNotNull('actor_user_id')->pluck('actor_user_id');

        return $this->users([$instance->flag('creator_id'), ...$actorIds->all()]);
    }

    /** @return Collection<int, User> */
    private function managers(WorkflowInstance $instance): Collection
    {
        return $this->actors->managers($instance)->get();
    }

    private function lastActorAt(WorkflowInstance $instance, string $scope): ?int
    {
        $stageKeys = $instance->version?->stages()->where('scope', $scope)->pluck('key') ?? collect();

        $id = WorkflowEvent::query()->where('instance_id', $instance->id)->whereIn('from_stage_key', $stageKeys)
            ->whereIn('event', ['transition', 'picked'])->whereNotNull('actor_user_id')->latest('id')->value('actor_user_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * When one officer picks a case from a shared queue, the others no longer need to act: their notifications that
     * the case was waiting there are marked read.
     */
    private function clearQueueNotifications(WorkflowInstance $instance, WorkflowEvent $event): void
    {
        DatabaseNotification::query()
            ->where('type', WorkflowActivity::class)
            ->whereNull('read_at')
            ->where('data', 'like', '%"instance_id":'.(int) $instance->id.'%')
            ->get()
            ->filter(fn (DatabaseNotification $notification) => (int) ($notification->data['instance_id'] ?? 0) === (int) $instance->id
                && ($notification->data['stage_key'] ?? null) === $event->to_stage_key)
            ->each(fn (DatabaseNotification $notification) => $notification->markAsRead());
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return Collection<int, User>
     */
    private function users(array $ids): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($id) => $id === null ? null : (int) $id, $ids))));

        return $ids === [] ? collect() : User::query()->whereKey($ids)->get();
    }

    /** @return array<string, mixed> */
    private function payload(WorkflowEvent $event, WorkflowInstance $instance, AccountOpeningRequest $request, bool $unstaffed = false): array
    {
        $request->loadMissing(['customer.individual', 'customer.organization', 'paperForm']);
        $stage = $instance->version?->stage((string) $event->to_stage_key);
        $label = $event->transition_id ? WorkflowTransition::query()->whereKey($event->transition_id)->value('label') : null;

        $title = match ($event->event) {
            'transition' => match (true) {
                $stage?->terminal_outcome === 'completed' => 'Account opened in core banking',
                $stage?->terminal_outcome === 'declined' => 'Declined',
                default => (string) ($label ?? str((string) $event->action)->replace('_', ' ')->ucfirst()),
            },
            'reassigned' => 'Reassigned to '.($event->payload['to'] ?? 'the open queue'),
            'cbs_failed' => 'Core banking did not accept the account',
            default => str($event->event)->replace('_', ' ')->ucfirst()->toString(),
        };

        $waiting = $stage !== null && ! $stage->isTerminal() && ! $stage->isSystem() ? ' Now with: '.$stage->name.'.' : '';
        if ($unstaffed) {
            $waiting .= ' Nobody works this desk, so nobody can pick it up: reassign it from the desk board.';
        }

        return [
            'event' => $event->event,
            'action' => $event->action,
            'title' => $title,
            'message' => trim(($event->actor_name ? $event->actor_name.': ' : '').$title.'.'.$waiting),
            'request_id' => (string) $request->id,
            'request_number' => $request->request_number,
            'customer_name' => $request->customer?->displayName() ?: $request->paperForm?->display_name,
            'actor_name' => $event->actor_name,
            'stage_key' => $event->to_stage_key,
            'stage_name' => $stage?->name,
            'instance_id' => (int) $instance->id,
            'reason' => $event->reason,
            'url' => route('account-openings.show', $request),
        ];
    }
}
