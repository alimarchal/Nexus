<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AccountOpeningRequest;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The SBP turnaround of an account opening request (#325). The clock starts when the branch submits the request
 * (due_on is set then, and set again on every resubmission) and stops when it is approved or declined. While it runs
 * the request is "due in N", "due today" or "overdue"; once decided it was "within TAT" or "late by N".
 *
 * SBP limits: 2 working days for the general public (BPRD Circular No. 01 of 2025), 5 for entities (bank SOP).
 */
final class AccountOpeningTurnaround
{
    /** @var array<string, int> */
    public const SBP_LIMITS = [
        AccountOpeningRequest::FORM_INDIVIDUAL => 2,
        AccountOpeningRequest::FORM_ENTITY => 5,
    ];

    /** Statuses in which the clock runs: with the branch checker or under review. @var array<int, string> */
    public const RUNNING_STATUSES = ['submitted', 'under_review'];

    public function __construct(private readonly WorkingDays $workingDays = new WorkingDays) {}

    /**
     * The working days allowed for a form: the configured value, never above the SBP limit and never below one day.
     */
    public static function limitFor(?string $formType): int
    {
        $formType = $formType === AccountOpeningRequest::FORM_ENTITY ? AccountOpeningRequest::FORM_ENTITY : AccountOpeningRequest::FORM_INDIVIDUAL;
        $configured = (int) config("account_opening.turnaround_working_days.{$formType}", self::SBP_LIMITS[$formType]);

        return max(1, min($configured, self::SBP_LIMITS[$formType]));
    }

    public function workingDays(): WorkingDays
    {
        return $this->workingDays;
    }

    public function dueOn(?string $formType, CarbonInterface $submittedAt): Carbon
    {
        return $this->workingDays->add($submittedAt, self::limitFor($formType));
    }

    public static function isRunning(AccountOpeningRequest $request): bool
    {
        return $request->due_on !== null && in_array($request->status, self::RUNNING_STATUSES, true);
    }

    /** When the request was decided: approved, or declined. Null while it is not decided. */
    public static function decidedAt(AccountOpeningRequest $request): ?CarbonInterface
    {
        return match ($request->status) {
            'approved' => $request->approved_at,
            'declined' => $request->rejected_at,
            default => null,
        };
    }

    /**
     * Where the request stands against its due date, or null when the clock does not apply (never submitted, or with
     * the inputter after a return).
     *
     *   due       days = working days left        due_today  days = 0         overdue  days = working days late
     *   within    decided on or before the due date                          late     days = working days late
     *
     * @return array{state: 'due'|'due_today'|'overdue'|'within'|'late', days: int, due_on: Carbon}|null
     */
    public function state(AccountOpeningRequest $request, ?CarbonInterface $today = null): ?array
    {
        if ($request->due_on === null) {
            return null;
        }

        $due = Carbon::parse($request->due_on)->startOfDay();
        $decidedAt = self::decidedAt($request);

        if ($decidedAt !== null) {
            $decided = Carbon::parse($decidedAt)->startOfDay();

            return $decided->lte($due)
                ? ['state' => 'within', 'days' => 0, 'due_on' => $due]
                : ['state' => 'late', 'days' => $this->workingDays->between($due, $decided), 'due_on' => $due];
        }

        if (! self::isRunning($request)) {
            return null;
        }

        $today = Carbon::parse($today ?? now())->startOfDay();

        return match (true) {
            $today->lt($due) => ['state' => 'due', 'days' => $this->workingDays->between($today, $due), 'due_on' => $due],
            $today->eq($due) => ['state' => 'due_today', 'days' => 0, 'due_on' => $due],
            default => ['state' => 'overdue', 'days' => $this->workingDays->between($due, $today), 'due_on' => $due],
        };
    }

    /**
     * The badge text for a state: "Due in 2 working days", "Due today", "Overdue by 1 working day", "Within TAT" ...
     *
     * @param  array{state: string, days: int, due_on: Carbon}  $state
     */
    public static function label(array $state): string
    {
        $days = fn (int $n): string => $n.' working '.($n === 1 ? 'day' : 'days');

        return match ($state['state']) {
            'due' => 'Due in '.$days($state['days']),
            'due_today' => 'Due today',
            'overdue' => $state['days'] > 0 ? 'Overdue by '.$days($state['days']) : 'Overdue',
            'within' => 'Within TAT',
            'late' => $state['days'] > 0 ? 'Late by '.$days($state['days']) : 'Late',
            default => '',
        };
    }

    /** Colour classes of the badge: red when late, amber on the due day, green within TAT, grey while there is time. */
    public static function tone(string $state): string
    {
        return match ($state) {
            'overdue', 'late' => 'border-red-300 bg-red-100 text-red-800',
            'due_today' => 'border-amber-400 bg-amber-100 text-amber-900',
            'within' => 'border-green-300 bg-green-100 text-green-800',
            default => 'border-gray-300 bg-gray-100 text-gray-700',
        };
    }

    /** One instance per page or run, so the holiday list is read once however many badges are drawn. */
    public static function shared(): self
    {
        return once(fn (): self => new self);
    }
}
