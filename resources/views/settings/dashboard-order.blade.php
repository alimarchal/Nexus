{{-- Settings > Dashboard order: the order of the dashboard tabs. --}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span><span>Dashboard order</span>
                </nav>
                <h1 class="ak-title">Dashboard order</h1>
                <p class="ak-sub">The first dashboard a user opens, then the next tabs. A user sees only the dashboards they have access to.</p>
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

        <form method="POST" action="{{ route('settings.dashboard-order.update') }}" class="ak-card space-y-4 p-5">
            @csrf
            @method('PUT')

            @foreach ($order as $position => $current)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-4 last:border-0 last:pb-0">
                    <label for="order-{{ $position }}" class="text-base font-semibold text-gray-900">
                        {{ ['First', 'Second', 'Third'][$position] ?? ($position + 1).'th' }} tab
                    </label>
                    <select id="order-{{ $position }}" name="order[]" class="rounded-md border-gray-300 text-sm">
                        @foreach ($labels as $key => $label)
                            <option value="{{ $key }}" @selected(old('order.'.$position, $current) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach

            <div class="flex justify-end">
                <button type="submit" class="ak-btn ak-btn-primary">Save</button>
            </div>
        </form>
    </div>
</x-app-layout>
