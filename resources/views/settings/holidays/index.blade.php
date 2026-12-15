{{-- Settings > Holidays: the bank holidays the account opening turnaround skips (#325). --}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span><span>Holidays</span>
                </nav>
                <h1 class="ak-title">Holidays</h1>
                <p class="ak-sub">Bank holidays (federal and AJK). The account opening turnaround counts working days, Monday to Friday, and skips the dates listed here. Saturday and Sunday never count, so enter weekday holidays only.</p>
            </div>
            <div class="ak-head-actions">
                <a href="{{ route('settings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Settings</a>
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')

    <div class="ak-page space-y-4">
        <x-status-message />
        @if ($errors->any())
            <div class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        <nav class="flex flex-wrap gap-2" aria-label="Year">
            @foreach ($years as $option)
                <a href="{{ route('settings.holidays.index', ['year' => $option]) }}"
                    class="ak-btn ak-btn-sm {{ $option === $year ? 'ak-btn-primary' : 'ak-btn-outline' }}" @if ($option === $year) aria-current="page" @endif>{{ $option }}</a>
            @endforeach
        </nav>

        @include('settings.holidays._calendar')

        <section class="ak-card overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b bg-gray-50">
                    <th class="py-2 px-3">Date</th><th class="py-2 px-3">Day</th><th class="py-2 px-3">Holiday</th><th class="py-2 px-3"></th>
                </tr></thead>
                <tbody>
                    @forelse ($holidays as $holiday)
                        <tr class="border-b border-gray-100 align-top" data-holiday="{{ $holiday->date->toDateString() }}">
                            <td class="py-2 px-3 whitespace-nowrap">{{ $holiday->date->format('d M Y') }}</td>
                            <td class="py-2 px-3">
                                {{ $holiday->date->format('l') }}
                                @if ($holiday->date->isWeekend())
                                    <span class="ml-1 text-xs text-gray-500">(already not a working day)</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 font-semibold">{{ $holiday->name }}</td>
                            <td class="py-2 px-3 text-right">
                                <details class="inline-block text-left">
                                    <summary class="cursor-pointer text-xs font-semibold text-blue-800">Edit</summary>
                                    <form method="POST" action="{{ route('settings.holidays.update', $holiday) }}" class="mt-2 grid w-[min(85vw,24rem)] gap-2 rounded-md border bg-gray-50 p-3">
                                        @csrf @method('PUT')
                                        @include('settings.holidays._fields', ['holiday' => $holiday])
                                        <button type="submit" class="ak-btn ak-btn-sm ak-btn-primary w-fit">Save</button>
                                    </form>
                                    <form method="POST" action="{{ route('settings.holidays.destroy', $holiday) }}" class="mt-1" x-data @submit="if (! confirm('Remove {{ addslashes($holiday->name) }}?')) $event.preventDefault()">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="text-xs font-semibold text-red-700">Remove</button>
                                    </form>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 px-3 text-center text-gray-500">No holidays entered for {{ $year }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="ak-card p-4" id="add-holiday">
            <h2 class="text-base font-bold">Add a holiday</h2>
            <form method="POST" action="{{ route('settings.holidays.store') }}" class="mt-2 grid gap-2 sm:grid-cols-3">
                @csrf
                @include('settings.holidays._fields', ['holiday' => null])
                <button type="submit" class="ak-btn ak-btn-primary w-fit self-end">Add</button>
            </form>
        </section>
    </div>
</x-app-layout>
