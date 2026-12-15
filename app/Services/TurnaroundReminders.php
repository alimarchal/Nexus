<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AccountOpeningRequest;
use App\Models\User;
use App\Notifications\TurnaroundDue;
use App\Services\Workflow\ActorResolver;
use App\Support\AccountOpeningTurnaround;
use Carbon\CarbonInterface;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * On the day an account opening request falls due under the SBP turnaround (#325), tells whoever must act on it now
 * (the holder, or everyone who may work its stage) and the desk managers. Never an inactive user or someone who cannot
 * open the form, and never twice for the same request and due date.
 */
final class TurnaroundReminders
{
    public function __construct(private readonly ActorResolver $actors) {}

    /**
     * Sends today's reminders and returns how many notifications went out.
     */
    public function sendDueToday(?CarbonInterface $today = null): int
    {
        $today = Carbon::parse($today ?? now())->startOfDay();

        if (! AccountOpeningTurnaround::shared()->workingDays()->isWorkingDay($today)) {
            return 0;
        }

        $sent = 0;

        AccountOpeningRequest::query()
            ->dueToday($today)
            ->with(['workflowInstance.stage', 'customer.individual', 'customer.organization', 'paperForm'])
            ->each(function (AccountOpeningRequest $request) use (&$sent): void {
                $recipients = $this->recipients($request);

                if ($recipients->isNotEmpty()) {
                    Notification::send($recipients, new TurnaroundDue($this->payload($request)));
                    $sent += $recipients->count();
                }
            });

        return $sent;
    }

    /** @return Collection<int, User> */
    private function recipients(AccountOpeningRequest $request): Collection
    {
        $instance = $request->workflowInstance;
        $stage = $instance?->stage;

        if ($instance === null || $stage === null || ! $instance->isActive()) {
            return collect();
        }

        $actors = $instance->assigned_user_id !== null
            ? User::query()->whereKey($instance->assigned_user_id)->get()
            : $this->actors->eligibleUsers($stage, $this->actors->branchIdOf($instance))->get();

        $alreadyTold = DatabaseNotification::query()
            ->where('type', TurnaroundDue::class)
            ->where('data', 'like', '%'.$request->id.'%')
            ->get()
            ->filter(fn (DatabaseNotification $notification) => ($notification->data['request_id'] ?? null) === (string) $request->id
                && ($notification->data['due_on'] ?? null) === $request->due_on?->toDateString())
            ->pluck('notifiable_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return $actors->merge($this->actors->managers($instance)->get())
            ->unique('id')
            ->reject(fn (User $user) => $user->is_active === 'No' || in_array((int) $user->id, $alreadyTold, true))
            ->filter(fn (User $user) => AccountOpeningRequest::visibleTo($user)->whereKey($request->id)->exists())
            ->values();
    }

    /** @return array{event: string, title: string, message: string, request_id: string, request_number: string|null, customer_name: string|null, due_on: string, stage_name: string|null, url: string} */
    private function payload(AccountOpeningRequest $request): array
    {
        $stageName = $request->workflowInstance?->stage?->name;

        return [
            'event' => 'turnaround_due',
            'title' => 'Due today (SBP turnaround)',
            'message' => 'Due today under the SBP turnaround: decide it today.'.($stageName ? ' Now with: '.$stageName.'.' : ''),
            'request_id' => (string) $request->id,
            'request_number' => $request->request_number,
            'customer_name' => $request->customer?->displayName() ?: $request->paperForm?->display_name,
            'due_on' => (string) $request->due_on?->toDateString(),
            'stage_name' => $stageName,
            'url' => route('account-openings.show', $request),
        ];
    }
}
