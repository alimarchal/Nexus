{{--
    Operations desk (Divisional Head Operations): approved account openings waiting for the core banking hand-off.
    New-form requests go to the new core banking system, old-form requests to the old one.
--}}
@php
    $canPush = auth()->user()->can('push account openings to core banking');
    $tabTone = ['ready' => 'ak-tone-navy', 'hold' => 'ak-tone-amber', 'failed' => 'ak-tone-amber', 'sent' => 'ak-tone-slate', 'accepted' => 'ak-tone-green'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('product.index') }}">Product</a><span aria-hidden="true">›</span>
                    <a href="{{ route('account-openings.index') }}">Account opening</a><span aria-hidden="true">›</span><span>Operations desk</span>
                </nav>
                <h1 class="ak-title">Operations desk</h1>
                <p class="ak-sub">Approved requests waiting to be opened in core banking. Send them, or refer one to another division first.</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button topic="desk" />
                @can('manage account opening core banking settings')
                    <a href="{{ route('settings.core-banking.show') }}" class="ak-btn ak-btn-outline">Core banking settings</a>
                @endcan
                <a href="{{ route('account-openings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Requests</a>
            </div>
        </div>
    </x-slot>

    <x-help.window guide="core-banking" topic="desk" />
    @include('settings.partials.ui-style')

    <div class="ak-page" x-data="{ picked: [], all(on) { this.picked = on ? [...document.querySelectorAll('[data-desk-pick]')].map(el => el.value) : []; } }">
        <x-status-message />

        {{-- The two systems --}}
        <div class="grid gap-3 sm:grid-cols-2 mb-4" data-desk-systems>
            @foreach ($systems as $edition => $system)
                <div class="ak-card px-4 py-3 flex items-center justify-between gap-3">
                    <div>
                        <div class="text-xs uppercase tracking-wide text-gray-500">{{ ucfirst($edition) }} form →</div>
                        <div class="font-bold">{{ $system['label'] }}</div>
                    </div>
                    @if (! $system['ready'])
                        <span class="ak-status ak-status-red">Not set up</span>
                    @elseif ($system['sandbox'])
                        <span class="ak-status ak-status-amber">Sandbox</span>
                    @else
                        <span class="ak-status ak-status-green">Live</span>
                    @endif
                </div>
            @endforeach
        </div>

        {{-- Tabs as KPI cards --}}
        <section class="ak-kpis" aria-label="Desk queues">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('account-openings.desk', array_merge(request()->except('page'), ['tab' => $key])) }}" class="ak-kpi ak-kpi-action {{ $tab === $key ? 'ring-2 ring-blue-800' : '' }}" data-desk-tab="{{ $key }}" @if ($tab === $key) aria-current="page" @endif>
                    <span class="ak-kpi-icon {{ $tabTone[$key] }}" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 0 1 0 3.75H5.625a1.875 1.875 0 0 1 0-3.75Z" /></svg></span>
                    <span class="ak-kpi-body"><span class="ak-kpi-label">{{ $label }}</span><span class="ak-kpi-value">{{ $counts[$key] }}</span></span>
                </a>
            @endforeach
        </section>

        {{-- Filters --}}
        <form method="GET" action="{{ route('account-openings.desk') }}" class="ak-card p-4 mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6 items-end" data-desk-filters>
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="lg:col-span-2 text-sm"><span class="block font-semibold mb-1">Search</span>
                <input type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}" placeholder="Request no., account no., title, CIF" class="w-full rounded-md border-gray-300 text-sm"></label>
            <label class="text-sm"><span class="block font-semibold mb-1">Form</span>
                <select name="edition" class="w-full rounded-md border-gray-300 text-sm"><option value="">Both</option><option value="new" @selected(($filters['edition'] ?? '') === 'new')>New form</option><option value="old" @selected(($filters['edition'] ?? '') === 'old')>Old form</option></select></label>
            <label class="text-sm"><span class="block font-semibold mb-1">Region</span>
                <select name="region_id" class="w-full rounded-md border-gray-300 text-sm"><option value="">All</option>@foreach ($regions as $region)<option value="{{ $region->id }}" @selected(($filters['region_id'] ?? '') == $region->id)>{{ $region->name }}</option>@endforeach</select></label>
            <label class="text-sm"><span class="block font-semibold mb-1">Branch</span>
                <select name="branch_id" class="w-full rounded-md border-gray-300 text-sm"><option value="">All</option>@foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? '') == $branch->id)>{{ $branch->code }} {{ $branch->name }}</option>@endforeach</select></label>
            <div class="flex gap-2"><button class="ak-btn ak-btn-primary" type="submit">Filter</button><a class="ak-btn ak-btn-outline" href="{{ route('account-openings.desk', ['tab' => $tab]) }}">Clear</a></div>
            <label class="text-sm"><span class="block font-semibold mb-1">Approved from</span><input type="date" name="approved_from" value="{{ $filters['approved_from'] ?? '' }}" class="w-full rounded-md border-gray-300 text-sm"></label>
            <label class="text-sm"><span class="block font-semibold mb-1">Approved to</span><input type="date" name="approved_to" value="{{ $filters['approved_to'] ?? '' }}" class="w-full rounded-md border-gray-300 text-sm"></label>
        </form>

        <form method="POST" action="{{ route('account-openings.desk.push') }}" class="mt-4" x-data="{ busy: false }" @submit="if (! picked.length || ! confirm('Send ' + picked.length + ' request(s) to core banking?')) { $event.preventDefault(); return; } busy = true">
            @csrf
            @if ($canPush && in_array($tab, ['ready', 'failed'], true))
                <div class="flex flex-wrap items-center gap-3 mb-3">
                    <button type="submit" class="ak-btn ak-btn-primary" :disabled="! picked.length || busy" data-desk-push>
                        <span x-show="! busy" x-text="'Send selected to core banking (' + picked.length + ')'">Send selected to core banking</span><span x-show="busy" x-cloak>Sending…</span>
                    </button>
                    <span class="text-sm text-gray-500">Each request goes to its own system and is logged on its timeline. At most 50 at a time.</span>
                </div>
            @endif

            <div class="ak-card overflow-x-auto">
                <table class="min-w-full text-sm" data-desk-table>
                    <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b bg-gray-50">
                        @if ($canPush && in_array($tab, ['ready', 'failed'], true))<th class="py-2 px-3"><input type="checkbox" aria-label="Select all" @change="all($event.target.checked)"></th>@endif
                        <th class="py-2 px-3">Request</th><th class="py-2 px-3">Title / account</th><th class="py-2 px-3">Branch</th><th class="py-2 px-3">System</th>
                        <th class="py-2 px-3">Approved</th><th class="py-2 px-3">Core banking</th><th class="py-2 px-3"></th>
                    </tr></thead>
                    <tbody>
                        @forelse ($requests as $row)
                            @php($hold = $row->referrals->first())
                            <tr class="border-b border-gray-100 align-top">
                                @if ($canPush && in_array($tab, ['ready', 'failed'], true))<td class="py-2 px-3"><input type="checkbox" name="ids[]" value="{{ $row->id }}" x-model="picked" data-desk-pick aria-label="Select {{ $row->request_number }}"></td>@endif
                                <td class="py-2 px-3 whitespace-nowrap"><a class="ak-primary-link font-semibold" href="{{ route('account-openings.show', $row) }}">{{ $row->request_number }}</a><div class="text-xs text-gray-500">{{ $row->aof_form_type }}</div></td>
                                <td class="py-2 px-3">{{ $row->account?->title_of_account ?? $row->paperForm?->display_name ?? '–' }}<div class="text-xs text-gray-500">{{ $row->account?->account_number ?? '' }} {{ $row->customer?->cif_number ? 'CIF '.$row->customer->cif_number : '' }}</div></td>
                                <td class="py-2 px-3">{{ $row->branch?->code }} {{ $row->branch?->name }}<div class="text-xs text-gray-500">{{ $row->branch?->region?->name }}</div></td>
                                <td class="py-2 px-3 whitespace-nowrap">{{ $systems[$row->isOldEdition() ? 'old' : 'new']['label'] }}</td>
                                <td class="py-2 px-3 whitespace-nowrap">{{ $row->approved_at?->format('d.m.Y H:i') }}<div class="text-xs text-gray-500">{{ $row->approver?->name }}</div></td>
                                <td class="py-2 px-3">
                                    @if ($hold)
                                        <span class="ak-status ak-status-amber">With {{ $hold->recipientName() }}</span>
                                    @else
                                        <span class="ak-status {{ ['acknowledged' => 'ak-status-green', 'failed' => 'ak-status-red', 'sent' => 'ak-status-blue'][$row->cbs_status] ?? 'ak-status-slate' }}">{{ ['acknowledged' => 'Accepted', 'failed' => 'Failed', 'sent' => 'Awaiting confirmation'][$row->cbs_status] ?? 'Not sent' }}</span>
                                    @endif
                                    @if ($row->cbs_reference)<div class="text-xs mt-1">Ref {{ $row->cbs_reference }}</div>@endif
                                    @if ($row->cbs_status === 'failed' && $row->cbs_last_error)<div class="text-xs text-red-700 mt-1">{{ \Illuminate\Support\Str::limit($row->cbs_last_error, 90) }}</div>@endif
                                </td>
                                <td class="py-2 px-3 text-right"><a class="ak-btn ak-btn-sm ak-btn-outline" href="{{ route('account-openings.show', $row) }}">Open</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-6 px-3 text-center text-gray-500">Nothing here.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </form>
        <div class="mt-3">{{ $requests->links() }}</div>
    </div>
</x-app-layout>
