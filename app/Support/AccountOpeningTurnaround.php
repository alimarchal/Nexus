<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AccountOpeningRequest;
use App\Models\WorkflowEvent;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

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
        return $this->workingDays->add(BankTime::date($submittedAt), self::limitFor($formType));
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
            $decided = BankTime::date($decidedAt);

            return $decided->lte($due)
                ? ['state' => 'within', 'days' => 0, 'due_on' => $due]
                : ['state' => 'late', 'days' => $this->workingDays->between($due, $decided), 'due_on' => $due];
        }

        if (! self::isRunning($request)) {
            return null;
        }

        $today = BankTime::date($today ?? now());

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

    /**
     * Where the current turnaround went, stage by stage: from the branch's latest submission until the decision (or now
     * while it runs), counting time on working days only. Stages are in the order the request first reached them; a stage
     * visited twice (sent back to the checker by the desk, say) is one row with its visits added up. The allowance is the
     * working time from the submission to the end of the due date. Null when the request has no running or decided
     * turnaround, or no workflow history to read.
     *
     * @return array{stages: list<array{key: string, name: string, visits: int, seconds: int}>, used: int, allowance: int, started_at: Carbon, ended_at: Carbon, running: bool}|null
     */
    public function stageBreakdown(AccountOpeningRequest $request, ?CarbonInterface $now = null): ?array
    {
        $instance = $request->workflowInstance;
        $decidedAt = self::decidedAt($request);
        $running = self::isRunning($request);

        if ($instance === null || $request->due_on === null || $request->submitted_at === null || (! $running && $decidedAt === null)) {
            return null;
        }

        $entries = WorkflowEvent::query()->where('instance_id', $instance->id)
            ->whereIn('event', ['started', 'transition', 'version_moved'])->whereNotNull('to_stage_key')
            ->orderBy('id')->get(['id', 'event', 'from_stage_key', 'to_stage_key', 'created_at']);

        // The clock (re)starts on the latest submission: the last move from the inputter to the branch checker.
        $submission = $entries->last(fn (WorkflowEvent $entry): bool => $entry->to_stage_key === 'branch_check'
            && ($entry->from_stage_key === null || in_array($entry->from_stage_key, AccountOpeningRequest::INPUTTER_STAGES, true)));

        if ($submission === null) {
            return null;
        }

        $startedAt = BankTime::local($submission->created_at);
        $endedAt = BankTime::local($decidedAt ?? $now ?? now());
        $cycle = $entries->filter(fn (WorkflowEvent $entry): bool => $entry->id >= $submission->id)->values();

        $stages = [];
        foreach ($cycle as $index => $entry) {
            $from = BankTime::local($entry->created_at);
            $next = $cycle->get($index + 1);
            $to = $next !== null ? BankTime::local($next->created_at)->min($endedAt) : $endedAt;

            // The stage the decision moves it into (core banking, declined) starts as the clock stops: not part of it.
            if ($index > 0 && $from->gte($decidedAt !== null ? $endedAt->copy()->subSeconds(5) : $endedAt)) {
                break;
            }

            $key = (string) $entry->to_stage_key;
            $stages[$key] ??= ['key' => $key, 'name' => $instance->version?->stage($key)?->name ?? Str::headline($key), 'visits' => 0, 'seconds' => 0];
            $stages[$key]['visits']++;
            $stages[$key]['seconds'] += $this->workingDays->secondsBetween($from, $to);
        }

        $stages = array_values($stages);

        return [
            'stages' => $stages,
            'used' => array_sum(array_column($stages, 'seconds')),
            'allowance' => $this->workingDays->secondsBetween($startedAt, BankTime::startOfDay($request->due_on->toDateString())->addDay()),
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'running' => $running,
        ];
    }

    /** "45 min", "5 h 20 min", "1 day 3 h": a length of working time, with a day as 24 hours of a working day. */
    public static function duration(int $seconds): string
    {
        $minutes = intdiv(max(0, $seconds), 60);
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $minutes %= 60;

        return match (true) {
            $days > 0 => $days.' '.Str::plural('day', $days).($hours > 0 ? ' '.$hours.' h' : ''),
            $hours > 0 => $hours.' h'.($minutes > 0 ? ' '.$minutes.' min' : ''),
            default => max(1, $minutes).' min',
        };
    }

    /** One instance per page or run, so the holiday list is read once however many badges are drawn. */
    public static function shared(): self
    {
        return once(fn (): self => new self);
    }
}
