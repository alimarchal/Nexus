<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The bank's clock (issue #341). Times are stored in UTC and stay so; what staff read, and which day something falls on
 * (today, due dates, working days), follow Pakistan time. Records made before this need no change.
 *
 * In a view: $model->created_at?->bank()->format('d-m-Y H:i') (a Carbon macro, see AppServiceProvider).
 */
final class BankTime
{
    public static function timezone(): string
    {
        return (string) config('account_opening.timezone', 'Asia/Karachi');
    }

    /** The current moment on the bank's clock. */
    public static function now(): Carbon
    {
        return self::local(now());
    }

    /** The same moment on the bank's clock. */
    public static function local(CarbonInterface $moment): Carbon
    {
        return Carbon::instance($moment)->setTimezone(self::timezone());
    }

    /** Today's date at the bank, as Y-m-d: for date boxes and "not in the future" rules. */
    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /**
     * The calendar day a moment falls on at the bank, as a plain date like the date columns (request_date, due_on), so
     * the two can be compared. A plain date stays the same day.
     */
    public static function date(CarbonInterface $moment): Carbon
    {
        return Carbon::parse(self::local($moment)->toDateString());
    }

    /** The moment a day (Y-m-d) starts at the bank, in the time zone times are stored in: for filters on stored times. */
    public static function startOfDay(string $date): Carbon
    {
        return Carbon::parse($date, self::timezone())->startOfDay()->setTimezone((string) config('app.timezone'));
    }
}
