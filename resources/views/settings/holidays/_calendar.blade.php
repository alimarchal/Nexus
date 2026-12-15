{{--
    Settings > Holidays: the year at a glance, twelve months with Monday first. Weekends are shaded (never working
    days), holidays highlighted and named under their month, today outlined. A working day links to "Add a holiday"
    with its date filled in; the day picked that way stays marked.
--}}
@php
    $holidayOn = $holidays->keyBy(fn ($holiday) => $holiday->date->toDateString());
    $today = now()->toDateString();
    $pickedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) request('date')) ? request('date') : null;
@endphp

<style>
    .hol-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 16px; margin-bottom: 14px; }
    .hol-years { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
    .hol-arrow { display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; border: 1px solid #d1d5db; border-radius: 999px; color: #374151; text-decoration: none; background: #fff; }
    .hol-arrow:hover { background: #eff6ff; border-color: #93c5fd; color: #1d4ed8; }
    .hol-legend { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px; font-size: 12px; color: #4b5563; }
    .hol-legend i { display: inline-block; width: 12px; height: 12px; border-radius: 3px; vertical-align: -2px; margin-right: 4px; }
    .hol-cal { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); }
    .hol-month { border: 1px solid #e5e7eb; border-radius: 10px; padding: 10px; background: #fff; display: flex; flex-direction: column; }
    .hol-month h3 { font-size: 13px; font-weight: 700; margin: 0 0 6px; display: flex; justify-content: space-between; align-items: baseline; }
    .hol-month h3 span { font-weight: 600; color: #b91c1c; font-size: 11px; }
    .hol-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 2px; text-align: center; font-size: 12px; }
    .hol-grid .hol-wd { font-size: 10px; font-weight: 700; color: #6b7280; padding: 2px 0; }
    .hol-grid .hol-day { display: block; padding: 4px 0; border-radius: 6px; color: #111827; text-decoration: none; line-height: 1.2; }
    .hol-grid a.hol-day:hover { background: #eff6ff; color: #1d4ed8; }
    .hol-grid .hol-weekend { background: #f3f4f6; color: #9ca3af; }
    .hol-grid .hol-holiday { background: #fee2e2; color: #991b1b; font-weight: 700; cursor: help; }
    .hol-grid .hol-today { outline: 2px solid #2563eb; outline-offset: -2px; }
    .hol-grid .hol-picked { background: #2563eb; color: #fff; font-weight: 700; }
    .hol-names { list-style: none; margin: 8px 0 0; padding: 8px 0 0; border-top: 1px dashed #e5e7eb; font-size: 11.5px; line-height: 1.35; color: #374151; display: grid; gap: 3px; }
    .hol-names b { display: inline-block; min-width: 22px; color: #991b1b; }
    .hol-names .hol-off { color: #9ca3af; }
</style>

<section class="ak-card p-4" aria-label="Holidays calendar {{ $year }}" data-holiday-calendar>
    <div class="hol-top">
        <nav class="hol-years" aria-label="Year">
            <a class="hol-arrow" href="{{ route('settings.holidays.index', ['year' => $year - 1]) }}" title="{{ $year - 1 }}" aria-label="Previous year">‹</a>
            @foreach ($years as $option)
                <a href="{{ route('settings.holidays.index', ['year' => $option]) }}"
                    class="ak-btn ak-btn-sm {{ $option === $year ? 'ak-btn-primary' : 'ak-btn-outline' }}" @if ($option === $year) aria-current="page" @endif>{{ $option }}</a>
            @endforeach
            <a class="hol-arrow" href="{{ route('settings.holidays.index', ['year' => $year + 1]) }}" title="{{ $year + 1 }}" aria-label="Next year">›</a>
        </nav>
        <div class="hol-legend">
            <span><i style="background:#fee2e2"></i>Holiday</span>
            <span><i style="background:#f3f4f6"></i>Weekend</span>
            <span><i style="outline:2px solid #2563eb; outline-offset:-2px"></i>Today</span>
            <span class="text-gray-500">Click a working day to add a holiday on it.</span>
        </div>
    </div>

    <div class="hol-cal">
        @foreach (range(1, 12) as $monthNumber)
            @php
                $month = \Illuminate\Support\Carbon::create($year, $monthNumber, 1);
                $leadingBlanks = $month->dayOfWeekIso - 1;
                $monthHolidays = $holidayOn->filter(fn ($holiday, $date) => str_starts_with($date, $month->format('Y-m')));
            @endphp
            <div class="hol-month">
                <h3>{{ $month->format('F') }}
                    @if ($monthHolidays->isNotEmpty())
                        <span>{{ $monthHolidays->count() }} {{ \Illuminate\Support\Str::plural('holiday', $monthHolidays->count()) }}</span>
                    @endif
                </h3>
                <div class="hol-grid">
                    @foreach (['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $weekday)
                        <span class="hol-wd" aria-hidden="true">{{ $weekday }}</span>
                    @endforeach
                    @for ($blank = 0; $blank < $leadingBlanks; $blank++)
                        <span aria-hidden="true"></span>
                    @endfor
                    @for ($day = $month->copy(); $day->month === $monthNumber; $day->addDay())
                        @php
                            $date = $day->toDateString();
                            $holiday = $holidayOn->get($date);
                            $classes = trim('hol-day '.($holiday ? 'hol-holiday ' : ($date === $pickedDate ? 'hol-picked ' : ($day->isWeekend() ? 'hol-weekend ' : ''))).($date === $today ? 'hol-today' : ''));
                        @endphp
                        @if ($holiday)
                            <span class="{{ $classes }}" title="{{ $holiday->name }}" data-holiday-day="{{ $date }}">{{ $day->day }}<span class="sr-only"> {{ $holiday->name }}</span></span>
                        @elseif ($day->isWeekend())
                            <span class="{{ $classes }}" title="Weekend">{{ $day->day }}</span>
                        @else
                            <a class="{{ $classes }}" href="{{ route('settings.holidays.index', ['year' => $year, 'date' => $date]) }}#add-holiday"
                                title="Add a holiday on {{ $day->format('D d M Y') }}">{{ $day->day }}</a>
                        @endif
                    @endfor
                </div>
                @if ($monthHolidays->isNotEmpty())
                    <ul class="hol-names" aria-hidden="true">
                        @foreach ($monthHolidays as $holiday)
                            <li @class(['hol-off' => $holiday->date->isWeekend()]) @if ($holiday->date->isWeekend()) title="Falls on a weekend, so it does not change the turnaround" @endif>
                                <b>{{ $holiday->date->day }}</b>{{ $holiday->name }}
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    </div>
</section>
