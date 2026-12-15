{{-- Settings > Holidays: the bank holidays the account opening turnaround skips (#325). --}}
@php
    $weekdayHolidays = $holidays->reject(fn ($holiday) => $holiday->date->isWeekend());
    $pickedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) request('date')) ? request('date') : null;
    $today = today();
@endphp
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span><span>Holidays</span>
                </nav>
                <h1 class="ak-title">Holidays</h1>
                <p class="ak-sub">Bank holidays (federal and AJK) that the account opening turnaround skips. Saturday and Sunday never count.</p>
            </div>
            <div class="ak-head-actions">
                <a href="#add-holiday" class="ak-btn ak-btn-primary"><span aria-hidden="true">+</span> Add holiday</a>
                <a href="{{ route('settings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Settings</a>
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')

    <style>
        .hol-stats { display: grid; gap: 12px; grid-template-columns: repeat(1, minmax(0, 1fr)); }
        @media (min-width: 640px) { .hol-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .hol-stat { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px 16px; }
        .hol-stat dt { font-size: 12px; font-weight: 600; color: #6b7280; }
        .hol-stat dd { margin: 2px 0 0; font-size: 22px; font-weight: 700; color: #111827; line-height: 1.25; }
        .hol-stat dd small { display: block; font-size: 12px; font-weight: 500; color: #6b7280; }
        .hol-stat dd.hol-stat-text { font-size: 15px; }
        .hol-past td { color: #9ca3af; }
        .hol-past td .hol-name { color: #6b7280; font-weight: 600; }
        .hol-tag { display: inline-block; margin-left: 6px; padding: 1px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; vertical-align: 1px; }
        .hol-tag-next { background: #dbeafe; color: #1e40af; }
        .hol-tag-weekend { background: #f3f4f6; color: #6b7280; }
        .hol-edit-form { display: grid; gap: 8px; }
        @media (min-width: 640px) { .hol-edit-form { grid-template-columns: 1fr 2fr auto; align-items: end; } }
        #add-holiday { scroll-margin-top: 170px; }
        @media (min-width: 1024px) { #add-holiday { position: sticky; top: 170px; } }
        #add-holiday.hol-add-picked { border-color: #2563eb; box-shadow: 0 0 0 3px #bfdbfe; }
    </style>

    <div class="ak-page space-y-4">
        <x-status-message />
        @if ($errors->any())
            <div class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        <dl class="hol-stats">
            <div class="hol-stat">
                <dt>Holidays in {{ $year }}</dt>
                <dd>{{ $holidays->count() }}</dd>
            </div>
            <div class="hol-stat">
                <dt>On working days</dt>
                <dd>{{ $weekdayHolidays->count() }}<small>skipped by the turnaround; the rest fall on a weekend</small></dd>
            </div>
            <div class="hol-stat">
                <dt>Next holiday</dt>
                @if ($nextHoliday)
                    @php $daysAway = (int) $today->diffInDays($nextHoliday->date); @endphp
                    <dd class="hol-stat-text">{{ $nextHoliday->name }}
                        <small>{{ $nextHoliday->date->format('D d M Y') }} · {{ $daysAway === 0 ? 'today' : ($daysAway === 1 ? 'tomorrow' : "in {$daysAway} days") }}</small></dd>
                @else
                    <dd class="hol-stat-text">None entered<small>add the coming year's holidays below</small></dd>
                @endif
            </div>
        </dl>

        @include('settings.holidays._calendar')

        <div class="grid gap-4 lg:grid-cols-3 items-start">
            <section class="ak-card overflow-x-auto lg:col-span-2" aria-label="Holidays in {{ $year }}">
                <table class="min-w-full text-sm">
                    <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b bg-gray-50">
                        <th class="py-2 px-3">Date</th><th class="py-2 px-3">Holiday</th><th class="py-2 px-3 text-right"><span class="sr-only">Actions</span></th>
                    </tr></thead>
                    @forelse ($holidays as $holiday)
                        <tbody x-data="{ editing: false }" class="border-b border-gray-100">
                            <tr data-holiday="{{ $holiday->date->toDateString() }}" @class(['hol-past' => $holiday->date->lt($today)])>
                                <td class="py-2 px-3 whitespace-nowrap">
                                    <span class="font-semibold">{{ $holiday->date->format('d M') }}</span>
                                    <span class="block text-xs text-gray-500">{{ $holiday->date->format('l') }}</span>
                                </td>
                                <td class="py-2 px-3">
                                    <span class="hol-name font-semibold">{{ $holiday->name }}</span>
                                    @if ($nextHoliday?->is($holiday))
                                        <span class="hol-tag hol-tag-next">Next</span>
                                    @endif
                                    @if ($holiday->date->isWeekend())
                                        <span class="hol-tag hol-tag-weekend" title="Saturday and Sunday are never working days, so this one does not change the turnaround">Weekend · no effect</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-right whitespace-nowrap">
                                    <button type="button" class="ak-btn ak-btn-sm ak-btn-outline" @click="editing = ! editing" :aria-expanded="editing.toString()"
                                        x-text="editing ? 'Close' : 'Edit'">Edit</button>
                                    <form method="POST" action="{{ route('settings.holidays.destroy', $holiday) }}" class="inline" x-data
                                        @submit="if (! confirm('Remove {{ addslashes($holiday->name) }} on {{ $holiday->date->format('d M Y') }}?')) $event.preventDefault()">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="ak-btn ak-btn-sm ak-btn-danger-outline">Remove</button>
                                    </form>
                                </td>
                            </tr>
                            <tr x-show="editing" x-cloak>
                                <td colspan="3" class="px-3 pb-3">
                                    <form method="POST" action="{{ route('settings.holidays.update', $holiday) }}" class="hol-edit-form rounded-md border bg-gray-50 p-3">
                                        @csrf @method('PUT')
                                        @include('settings.holidays._fields', ['holiday' => $holiday])
                                        <button type="submit" class="ak-btn ak-btn-sm ak-btn-primary">Save</button>
                                    </form>
                                </td>
                            </tr>
                        </tbody>
                    @empty
                        <tbody><tr><td colspan="3" class="py-8 px-3 text-center text-gray-500">No holidays entered for {{ $year }}. Add one on the right, or click a day in the calendar.</td></tr></tbody>
                    @endforelse
                </table>
            </section>

            <section id="add-holiday" @class(['ak-card p-4', 'hol-add-picked' => $pickedDate !== null])>
                <h2 class="text-base font-bold">Add a holiday</h2>
                <p class="mt-1 text-xs text-gray-500">
                    @if ($pickedDate)
                        Date picked from the calendar: <b>{{ \Illuminate\Support\Carbon::parse($pickedDate)->format('D d M Y') }}</b>. Enter its name.
                    @else
                        Or click a working day in the calendar to fill in the date.
                    @endif
                </p>
                <form method="POST" action="{{ route('settings.holidays.store') }}" class="mt-3 grid gap-3">
                    @csrf
                    @include('settings.holidays._fields', ['holiday' => null, 'focusName' => $pickedDate !== null])
                    <button type="submit" class="ak-btn ak-btn-primary w-full justify-center">Add holiday</button>
                </form>
            </section>
        </div>
    </div>
</x-app-layout>
