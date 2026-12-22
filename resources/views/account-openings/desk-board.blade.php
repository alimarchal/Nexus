{{--
    Operations Manager board: open account opening cases per region and stage, each desk member's workload, reassignment of
    desk cases (with a reason), and the cases waiting for core banking.
--}}
@php
    $canPush = auth()->user()->can('push account openings to core banking');
    $deskStages = $stages->whereIn('key', ['desk_review', 'compliance_review']);
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('workspace.index') }}">Workspace</a><span aria-hidden="true">›</span>
                    <a href="{{ route('account-openings.index') }}">Account opening</a><span aria-hidden="true">›</span><span>Desk board</span>
                </nav>
                <h1 class="ak-title">Desk board</h1>
                <p class="ak-sub">Open cases in every region and stage, who holds what, and the core banking hand-off.</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button topic="board" />
                <a href="{{ route('account-openings.desk.members') }}" class="ak-btn ak-btn-outline">Desk members</a>
                <a href="{{ route('account-openings.inbox') }}" class="ak-btn ak-btn-outline">My work</a>
                @can('manage account opening core banking settings')
                    <a href="{{ route('settings.core-banking.show') }}" class="ak-btn ak-btn-outline">Core banking settings</a>
                @endcan
            </div>
        </div>
    </x-slot>

    <x-help.window guide="account-opening-workflow" topic="board" />

    @include('settings.partials.ui-style')

    <div class="ak-page space-y-4">
        <x-status-message />
        @if ($errors->any())
            <div class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        @if (! empty($unstaffedDesks))
            <div class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert" data-unstaffed-desks>
                <p class="font-semibold">Nobody works these desks, so their open cases cannot be picked:</p>
                <ul class="mt-1 list-disc ps-5">
                    @foreach ($unstaffedDesks as $desk)
                        <li data-unstaffed-desk>{{ $desk['desk'] }}: {{ $desk['open'] }} open {{ \Illuminate\Support\Str::plural('case', $desk['open']) }}</li>
                    @endforeach
                </ul>
                <p class="mt-1">Reassign the cases below, or add an officer under <a class="underline font-semibold" href="{{ route('account-openings.desk.members') }}">Desk members</a>.</p>
            </div>
        @endif

        {{-- Region × stage --}}
        <section class="ak-card overflow-x-auto" aria-labelledby="board-matrix">
            <h2 id="board-matrix" class="px-4 pt-4 text-base font-bold">Open cases by region and stage</h2>
            <table class="mt-2 min-w-full text-sm" data-board-matrix>
                <thead><tr class="text-left text-xs font-semibold text-gray-600 border-b bg-gray-50">
                    <th class="py-2 px-3">Region</th>
                    @foreach ($stages as $stage)<th class="py-2 px-3 text-center">{{ $stage->name }}</th>@endforeach
                    <th class="py-2 px-3 text-center">Total</th>
                </tr></thead>
                <tbody>
                    @foreach ($regions as $region)
                        <tr class="border-b border-gray-100">
                            <th scope="row" class="py-2 px-3 text-left font-semibold">{{ $region->name }}</th>
                            @foreach ($stages as $stage)
                                @php($count = $counts[$region->id.':'.$stage->key] ?? 0)
                                <td class="py-2 px-3 text-center">
                                    @if ($count && in_array($stage->key, ['desk_review', 'compliance_review'], true))
                                        <a class="inline-block min-w-[2rem] rounded-full bg-blue-100 px-2 py-0.5 font-bold text-blue-900 hover:bg-blue-200" href="{{ route('account-openings.desk.board', ['region_id' => $region->id, 'stage' => $stage->key]) }}#desk-cases" title="Show these cases below" data-board-cell="{{ $region->id }}:{{ $stage->key }}">{{ $count }}</a>
                                    @else
                                        <span class="{{ $count ? 'font-bold text-gray-900' : 'text-gray-300' }}" data-board-cell="{{ $region->id }}:{{ $stage->key }}">{{ $count ?: '·' }}</span>
                                    @endif
                                </td>
                            @endforeach
                            @php($regionTotal = $stages->sum(fn ($stage) => $counts[$region->id.':'.$stage->key] ?? 0))
                            <td class="py-2 px-3 text-center {{ $regionTotal ? 'font-bold' : 'text-gray-400' }}">{{ $regionTotal }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        {{-- Workload --}}
        <section class="ak-card overflow-x-auto" aria-labelledby="board-workload">
            <h2 id="board-workload" class="px-4 pt-4 text-base font-bold">Workload per desk member</h2>
            <table class="mt-2 min-w-full text-sm">
                <thead><tr class="text-left text-xs font-semibold text-gray-600 border-b bg-gray-50"><th class="py-2 px-3">Member</th><th class="py-2 px-3">Desks</th><th class="py-2 px-3 text-center">Holding</th><th class="py-2 px-3">Oldest held since</th></tr></thead>
                <tbody>
                    @forelse ($workload as $row)
                        <tr class="border-b border-gray-100" data-workload="{{ $row['user']->id }}">
                            <td class="py-2 px-3 font-semibold">{{ $row['user']->name }}</td>
                            <td class="py-2 px-3">{{ implode(', ', $row['queues']) }}</td>
                            <td class="py-2 px-3 text-center font-bold">{{ $row['held'] }}</td>
                            <td class="py-2 px-3">{{ $row['oldest'] ? \Illuminate\Support\Carbon::parse($row['oldest'])->bank()->format('d-m-Y H:i') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 px-3 text-center text-gray-500">No desk members yet. Add them under Desk members.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{-- Desk cases: reassign --}}
        <section id="desk-cases" class="ak-card p-4" aria-labelledby="board-desk" x-data="{ picked: [], reason: '' }">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h2 id="board-desk" class="text-base font-bold">Cases at the desks</h2>
                <form method="GET" action="{{ route('account-openings.desk.board') }}#desk-cases" class="flex flex-wrap items-end gap-2">
                    <label class="text-sm"><span class="block font-semibold mb-1">Region</span>
                        <select name="region_id" class="rounded-md border-gray-300 text-sm"><option value="">All</option>@foreach ($regions as $region)<option value="{{ $region->id }}" @selected(($filters['region_id'] ?? '') == $region->id)>{{ $region->name }}</option>@endforeach</select></label>
                    <label class="text-sm"><span class="block font-semibold mb-1">Stage</span>
                        <select name="stage" class="rounded-md border-gray-300 text-sm"><option value="">Both desks</option>@foreach ($deskStages as $stage)<option value="{{ $stage->key }}" @selected(($filters['stage'] ?? '') === $stage->key)>{{ $stage->name }}</option>@endforeach</select></label>
                    <button class="ak-btn ak-btn-outline" type="submit">Show</button>
                </form>
            </div>

            <form method="POST" action="{{ route('account-openings.desk.reassign') }}" class="mt-3" data-reassign-many>
                @csrf
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead><tr class="text-left text-xs font-semibold text-gray-600 border-b bg-gray-50">
                            <th class="py-2 px-3"><span class="sr-only">Select</span></th><th class="py-2 px-3">Request</th><th class="py-2 px-3">Branch</th><th class="py-2 px-3">Stage</th><th class="py-2 px-3">Held by</th><th class="py-2 px-3">Risk</th><th class="py-2 px-3">Last moved</th>
                        </tr></thead>
                        <tbody>
                            @forelse ($deskCases as $row)
                                @php($case = $row->workflowInstance)
                                <tr class="border-b border-gray-100 align-top">
                                    <td class="py-2 px-3"><input type="checkbox" name="ids[]" value="{{ $row->id }}" x-model="picked" aria-label="Select {{ $row->request_number }}"></td>
                                    <td class="py-2 px-3 whitespace-nowrap"><a class="ak-primary-link font-semibold" href="{{ route('account-openings.show', $row) }}">{{ $row->request_number }}</a><div class="text-xs text-gray-500">{{ $row->account?->title_of_account ?? $row->paperForm?->display_name }}</div></td>
                                    <td class="py-2 px-3">{{ $row->branch?->code }} {{ $row->branch?->name }}<div class="text-xs text-gray-500">{{ $row->branch?->region?->name }}</div></td>
                                    <td class="py-2 px-3">{{ $case?->stage?->name }}<x-aof-resubmitted-tag :request="$row" /><x-aof-tat-badge :request="$row" />@if ($hold = $row->referrals->first())<div class="mt-1"><span class="ak-status ak-status-amber" data-on-hold>On hold: with {{ $hold->recipientName() }}</span></div>@endif</td>
                                    <td class="py-2 px-3">{{ $case?->assignee?->name ?? 'Open queue' }}</td>
                                    <td class="py-2 px-3">{{ $row->riskCategory?->name ?? '—' }}</td>
                                    <td class="py-2 px-3 whitespace-nowrap">{{ $case?->updated_at?->bank()->format('d-m-Y H:i') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="py-6 px-3 text-center text-gray-500">No case is waiting at a desk.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($deskCases->isNotEmpty())
                    <div class="mt-3 grid gap-2 sm:grid-cols-[minmax(0,14rem)_minmax(0,1fr)_auto] items-end rounded-md border border-indigo-200 bg-indigo-50/50 p-3">
                        <label class="text-sm"><span class="block font-semibold mb-1">Reassign the ticked cases to</span>
                            <select name="user_id" class="w-full rounded-md border-gray-300 text-sm"><option value="">Back to the open queue</option>@foreach ($deskMembers as $member)<option value="{{ $member->id }}">{{ $member->name }}</option>@endforeach</select></label>
                        <label class="text-sm"><span class="block font-semibold mb-1">Reason <span class="text-red-600">*</span></span>
                            <input type="text" name="reason" maxlength="2000" required x-model="reason" class="w-full rounded-md border-gray-300 text-sm" placeholder="e.g. Officer on leave"></label>
                        <button type="submit" class="ak-btn ak-btn-primary" :disabled="! picked.length || ! reason.trim()" :title="! picked.length ? 'Tick the cases to reassign first' : (! reason.trim() ? 'Give a reason first' : '')" x-text="'Reassign (' + picked.length + ')'" data-reassign-button>Reassign</button>
                    </div>
                    <p class="mt-1 text-xs text-gray-500">A member who may not work a case's region or desk is refused; the case stays where it is.</p>
                @endif
            </form>
        </section>

        {{-- Core banking --}}
        <section class="ak-card p-4" aria-labelledby="board-cbs" x-data="{ picked: [], busy: false }">
            <h2 id="board-cbs" class="text-base font-bold">Waiting for core banking</h2>
            @if (collect($systems)->contains(fn ($system) => $system['ready'] && $system['sandbox']))
                <p class="mt-1 text-xs text-amber-800" data-sandbox-note>Test mode: the hand-off is simulated and no real account is opened in core banking. An administrator turns this off under Core banking settings.</p>
            @endif
            <div class="grid gap-3 sm:grid-cols-2 mt-3" data-desk-systems>
                @foreach ($systems as $edition => $system)
                    <div class="rounded-md border px-4 py-3 flex items-center justify-between gap-3">
                        <div><div class="text-xs text-gray-500">{{ ucfirst($edition) }} form →</div><div class="font-bold">{{ $system['label'] }}</div></div>
                        @if (! $system['ready'])<span class="ak-status ak-status-red">Not set up</span>@elseif ($system['sandbox'])<span class="ak-status ak-status-amber" title="Test mode: core banking is simulated, no real account is opened" data-sandbox>Test mode</span>@else<span class="ak-status ak-status-green">Live</span>@endif
                    </div>
                @endforeach
            </div>
            <form method="POST" action="{{ route('account-openings.desk.push') }}" class="mt-3" @submit="if (! picked.length || ! confirm('Send ' + picked.length + ' case(s) to core banking?')) { $event.preventDefault(); return; } busy = true">
                @csrf
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm" data-desk-table>
                        <thead><tr class="text-left text-xs font-semibold text-gray-600 border-b bg-gray-50">
                            @if ($canPush)<th class="py-2 px-3"><span class="sr-only">Select</span></th>@endif
                            <th class="py-2 px-3">Request</th><th class="py-2 px-3">Branch</th><th class="py-2 px-3">System</th><th class="py-2 px-3">Locked</th><th class="py-2 px-3">Core banking</th>
                        </tr></thead>
                        <tbody>
                            @forelse ($coreBanking as $row)
                                <tr class="border-b border-gray-100 align-top">
                                    @if ($canPush)<td class="py-2 px-3"><input type="checkbox" name="ids[]" value="{{ $row->id }}" x-model="picked" data-desk-pick aria-label="Select {{ $row->request_number }}"></td>@endif
                                    <td class="py-2 px-3 whitespace-nowrap"><a class="ak-primary-link font-semibold" href="{{ route('account-openings.show', $row) }}">{{ $row->request_number }}</a><div class="text-xs text-gray-500">{{ $row->account?->title_of_account ?? $row->paperForm?->display_name }}</div></td>
                                    <td class="py-2 px-3">{{ $row->branch?->code }} {{ $row->branch?->name }}<div class="text-xs text-gray-500">{{ $row->branch?->region?->name }}</div></td>
                                    <td class="py-2 px-3 whitespace-nowrap">{{ $systems[$row->isOldEdition() ? 'old' : 'new']['label'] }}</td>
                                    <td class="py-2 px-3 whitespace-nowrap">{{ $row->locked_at?->bank()->format('d-m-Y H:i') }}</td>
                                    <td class="py-2 px-3">
                                        <span class="ak-status {{ ['failed' => 'ak-status-red', 'sent' => 'ak-status-blue'][$row->cbs_status] ?? 'ak-status-slate' }}">{{ ['failed' => 'Failed', 'sent' => 'Awaiting confirmation'][$row->cbs_status] ?? 'Not sent' }}</span>
                                        @if ($row->cbs_status === 'failed' && $row->cbs_last_error)<div class="text-xs text-red-700 mt-1">{{ \Illuminate\Support\Str::limit($row->cbs_last_error, 90) }}</div>@endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="py-6 px-3 text-center text-gray-500">Nothing is waiting for core banking.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($canPush && $coreBanking->isNotEmpty())
                    <button type="submit" class="ak-btn ak-btn-primary mt-3" :disabled="! picked.length || busy" data-desk-push x-text="busy ? 'Sending…' : 'Send selected to core banking (' + picked.length + ')'">Send selected to core banking</button>
                @endif
            </form>
        </section>
    </div>
</x-app-layout>
