{{--
    Workflow inbox: account opening cases by what this user has to do with them. Queue = waiting for me (or for my desk
    queue, to pick), Mine = I hold it, Observations = open observations I raised or must answer, Participated = every
    case I took part in (read-only, with its full history).
--}}
@php
    $tabTone = ['queue' => 'ak-tone-navy', 'mine' => 'ak-tone-green', 'observations' => 'ak-tone-amber', 'participated' => 'ak-tone-slate'];
    $tabHint = ['queue' => 'Waiting for you or your desk', 'mine' => 'Cases you hold', 'observations' => 'Open observations', 'participated' => 'Cases you took part in'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('product.index') }}">Product</a><span aria-hidden="true">›</span>
                    <a href="{{ route('account-openings.index') }}">Account opening</a><span aria-hidden="true">›</span><span>My work</span>
                </nav>
                <h1 class="ak-title">My work</h1>
                <p class="ak-sub">Account opening cases waiting for you, the ones you hold, and every case you took part in.</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button topic="inbox" />
                @can('manage account opening desk')
                    <a href="{{ route('account-openings.desk.board') }}" class="ak-btn ak-btn-outline">Desk board</a>
                @endcan
                <a href="{{ route('account-openings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> All requests</a>
            </div>
        </div>
    </x-slot>

    <x-help.window guide="account-opening-workflow" topic="inbox" />

    @include('settings.partials.ui-style')

    <div class="ak-page">
        <x-status-message />

        <section class="ak-kpis" aria-label="Inbox tabs">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('account-openings.inbox', array_merge(request()->except('page'), ['tab' => $key])) }}" class="ak-kpi ak-kpi-action {{ $tab === $key ? 'ring-2 ring-blue-800' : '' }}" data-inbox-tab="{{ $key }}" @if ($tab === $key) aria-current="page" @endif>
                    <span class="ak-kpi-icon {{ $tabTone[$key] }}" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859M2.25 13.5V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.5M2.25 13.5l2.394-7.183A2.25 2.25 0 0 1 6.78 4.5h10.44a2.25 2.25 0 0 1 2.136 1.817L21.75 13.5" /></svg></span>
                    <span class="ak-kpi-body"><span class="ak-kpi-label">{{ $label }}</span><span class="ak-kpi-value" data-inbox-count="{{ $key }}">{{ $counts[$key] }}</span><span class="text-xs text-gray-500">{{ $tabHint[$key] }}</span></span>
                </a>
            @endforeach
        </section>

        <form method="GET" action="{{ route('account-openings.inbox') }}" class="ak-card p-4 mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-8 items-end" data-inbox-filters>
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="text-sm sm:col-span-2"><span class="block font-semibold mb-1">Search</span>
                <input type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}" placeholder="Request no., account no., title, CIF" class="w-full rounded-md border-gray-300 text-sm"></label>
            <label class="text-sm"><span class="block font-semibold mb-1">Form</span>
                <select name="edition" class="w-full rounded-md border-gray-300 text-sm"><option value="">Both</option><option value="new" @selected(($filters['edition'] ?? '') === 'new')>New form</option><option value="old" @selected(($filters['edition'] ?? '') === 'old')>Old form</option></select></label>
            <label class="text-sm"><span class="block font-semibold mb-1">Region</span>
                <select name="region_id" class="w-full rounded-md border-gray-300 text-sm"><option value="">All</option>@foreach ($regions as $region)<option value="{{ $region->id }}" @selected(($filters['region_id'] ?? '') == $region->id)>{{ $region->name }}</option>@endforeach</select></label>
            <label class="text-sm"><span class="block font-semibold mb-1">Branch</span>
                <select name="branch_id" class="w-full rounded-md border-gray-300 text-sm"><option value="">All</option>@foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? '') == $branch->id)>{{ $branch->code }} {{ $branch->name }}</option>@endforeach</select></label>
            <label class="text-sm"><span class="block font-semibold mb-1">Stage</span>
                <select name="stage" class="w-full rounded-md border-gray-300 text-sm"><option value="">All</option>@foreach ($stages as $stage)<option value="{{ $stage->key }}" @selected(($filters['stage'] ?? '') === $stage->key)>{{ $stage->name }}</option>@endforeach</select></label>
            <label class="text-sm"><span class="block font-semibold mb-1">Risk</span>
                <select name="risk_category_id" class="w-full rounded-md border-gray-300 text-sm"><option value="">All</option>@foreach ($riskCategories as $category)<option value="{{ $category->id }}" @selected(($filters['risk_category_id'] ?? '') == $category->id)>{{ $category->name }}</option>@endforeach</select></label>
            <label class="text-sm"><span class="block font-semibold mb-1">Started from</span><input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="w-full rounded-md border-gray-300 text-sm"></label>
            <label class="text-sm"><span class="block font-semibold mb-1">Started to</span><input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="w-full rounded-md border-gray-300 text-sm"></label>
            <div class="flex gap-2"><button class="ak-btn ak-btn-primary" type="submit">Filter</button><a class="ak-btn ak-btn-outline" href="{{ route('account-openings.inbox', ['tab' => $tab]) }}">Clear</a></div>
        </form>

        <div class="ak-card overflow-x-auto mt-4">
            <table class="min-w-full text-sm" data-inbox-table>
                <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b bg-gray-50">
                    <th class="py-2 px-3">Request</th><th class="py-2 px-3">Title / account</th><th class="py-2 px-3">Branch</th><th class="py-2 px-3">Stage</th>
                    <th class="py-2 px-3">Held by</th><th class="py-2 px-3">Risk</th><th class="py-2 px-3">Last moved</th><th class="py-2 px-3"></th>
                </tr></thead>
                <tbody>
                    @forelse ($requests as $row)
                        @php($case = $row->workflowInstance)
                        <tr class="border-b border-gray-100 align-top" data-inbox-row="{{ $row->id }}">
                            <td class="py-2 px-3 whitespace-nowrap"><a class="ak-primary-link font-semibold" href="{{ route('account-openings.show', $row) }}">{{ $row->request_number }}</a><div class="text-xs text-gray-500">{{ $row->isOldEdition() ? 'Old form' : 'New form' }}</div></td>
                            <td class="py-2 px-3">{{ $row->account?->title_of_account ?? $row->paperForm?->display_name ?? '–' }}<div class="text-xs text-gray-500">{{ $row->account?->account_number ?? '' }} {{ $row->customer?->cif_number ? 'CIF '.$row->customer->cif_number : '' }}</div></td>
                            <td class="py-2 px-3">{{ $row->branch?->code }} {{ $row->branch?->name }}<div class="text-xs text-gray-500">{{ $row->branch?->region?->name }}</div></td>
                            <td class="py-2 px-3">
                                @if ($case?->isActive())
                                    <span class="ak-status ak-status-blue">{{ $case->stage?->name }}</span>
                                    @if ($hold = $row->referrals->first())<div class="mt-1"><span class="ak-status ak-status-amber" data-on-hold>On hold: with {{ $hold->recipientName() }}</span></div>@endif
                                @else
                                    <span class="ak-status {{ $case?->status === 'declined' ? 'ak-status-red' : 'ak-status-green' }}">{{ ucfirst((string) ($case?->status ?? $row->status)) }}</span>
                                @endif
                            </td>
                            <td class="py-2 px-3">{{ $case?->assignee?->name ?? ($case?->stage?->needsPick() && $case->isActive() ? 'Open queue' : '—') }}</td>
                            <td class="py-2 px-3">{{ $row->riskCategory?->name ?? '—' }}</td>
                            <td class="py-2 px-3 whitespace-nowrap">{{ $case?->updated_at?->format('d.m.Y H:i') }}</td>
                            <td class="py-2 px-3 text-right"><a class="ak-btn ak-btn-sm ak-btn-outline" href="{{ route('account-openings.show', $row) }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-6 px-3 text-center text-gray-500">Nothing here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $requests->links() }}</div>
    </div>
</x-app-layout>
