<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Holiday;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Working-day arithmetic for the account opening turnaround (#325): Monday to Friday, less the holidays kept in
 * Settings > Holidays. The holiday list is read once per instance, so build one per page or command run.
 */
final class WorkingDays
{
    /** @var array<string, true>|null */
    private ?array $holidays = null;

    public function isWorkingDay(CarbonInterface $day): bool
    {
        return ! $day->isWeekend() && ! isset($this->holidays()[$day->toDateString()]);
    }

    /**
     * The date that is the given number of working days after the given day (the day itself is not counted).
     */
    public function add(CarbonInterface $from, int $workingDays): Carbon
    {
        $day = Carbon::parse($from)->startOfDay();

        while ($workingDays > 0) {
            $day->addDay();

            if ($this->isWorkingDay($day)) {
                $workingDays--;
            }
        }

        return $day;
    }

    /**
     * How many working days fall after the first date, up to and including the second: 0 when the second is not later.
     */
    public function between(CarbonInterface $from, CarbonInterface $to): int
    {
        $day = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();
        $count = 0;

        while ($day->lt($end)) {
            $day->addDay();

            if ($this->isWorkingDay($day)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return array<string, true>
     */
    private function holidays(): array
    {
        return $this->holidays ??= Holiday::query()->pluck('date')
            ->mapWithKeys(fn (CarbonInterface $date): array => [$date->toDateString() => true])
            ->all();
    }
}
