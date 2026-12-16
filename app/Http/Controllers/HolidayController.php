<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Holiday;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Settings > Holidays: the bank holidays (federal and AJK) the account opening turnaround skips (#325). Saturday and
 * Sunday are never working days, so only weekday holidays need entering.
 */
class HolidayController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:manage holidays')];
    }

    public function index(Request $request): View
    {
        $year = (int) $request->integer('year', (int) now()->year);

        return view('settings.holidays.index', [
            'year' => $year,
            'holidays' => Holiday::query()->whereYear('date', $year)->orderBy('date')->get(),
            'nextHoliday' => Holiday::query()->whereDate('date', '>=', today())->orderBy('date')->first(),
            'years' => Holiday::query()->pluck('date')->map(fn ($date): int => (int) $date->year)
                ->push((int) now()->year, (int) now()->year + 1)->unique()->sort()->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $holiday = Holiday::query()->create($this->data($request));

        return redirect()->route('settings.holidays.index', ['year' => $holiday->date->year])
            ->with('success', "{$holiday->name} on {$holiday->date->format('d M Y')} added.");
    }

    public function update(Request $request, Holiday $holiday): RedirectResponse
    {
        $holiday->update($this->data($request, $holiday));

        return redirect()->route('settings.holidays.index', ['year' => $holiday->date->year])
            ->with('success', "{$holiday->name} saved.");
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return redirect()->route('settings.holidays.index', ['year' => $holiday->date->year])
            ->with('success', "{$holiday->name} on {$holiday->date->format('d M Y')} removed.");
    }

    /**
     * @return array{date: string, name: string}
     */
    private function data(Request $request, ?Holiday $holiday = null): array
    {
        // Compared by calendar date, since some databases keep a time part on the stored date.
        $taken = function (string $attribute, mixed $value, \Closure $fail) use ($holiday): void {
            if (Holiday::query()->whereDate('date', (string) $value)->when($holiday, fn ($query) => $query->whereKeyNot($holiday->id))->exists()) {
                $fail('A holiday is already entered on this date.');
            }
        };

        return $request->validate([
            'date' => ['required', 'date', $taken],
            'name' => ['required', 'string', 'max:150'],
        ]);
    }
}
