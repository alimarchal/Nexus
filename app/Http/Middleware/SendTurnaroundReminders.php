<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\TurnaroundReminders;
use App\Support\BankTime;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Sends the SBP turnaround "due today" reminders (#325) without a scheduler: the first signed-in page visit of the day
 * sends them, after its response has gone to the browser, so nobody waits for it. A cache lock keeps it to once a day
 * however many visits there are; the reminders are only seen in the app, so a day without visits loses nothing.
 */
class SendTurnaroundReminders
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($request->user() === null) {
            return;
        }

        $today = BankTime::today();

        if (! Cache::add('aof:turnaround-reminders:'.$today, true, BankTime::now()->endOfDay())) {
            return;
        }

        try {
            app(TurnaroundReminders::class)->sendDueToday();
        } catch (Throwable $exception) {
            // A failed run must never break a page; it is reported, and tomorrow's first visit tries again.
            report($exception);
        }
    }
}
