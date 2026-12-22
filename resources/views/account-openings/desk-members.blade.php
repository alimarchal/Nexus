{{--
    Desk members: who works each Regional Officer desk queue and who sits on the Compliance desk. Taking a member
    off a desk (leave) keeps the cases they hold with them until the Operations Manager reassigns them from the board.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('workspace.index') }}">Workspace</a><span aria-hidden="true">›</span>
                    <a href="{{ route('account-openings.index') }}">Account opening</a><span aria-hidden="true">›</span>
                    <a href="{{ route('account-openings.desk.board') }}">Desk board</a><span aria-hidden="true">›</span><span>Desk members</span>
                </nav>
                <h1 class="ak-title">Desk members</h1>
                <p class="ak-sub">Who works each Regional Officer desk, and who sits on the Compliance desk.</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button topic="board" />
                <a href="{{ route('account-openings.desk.board') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Desk board</a>
            </div>
        </div>
    </x-slot>

    <x-help.window guide="account-opening-workflow" topic="board" />

    @include('settings.partials.ui-style')

    <div class="ak-page">
        <x-status-message />
        @if ($errors->any())
            <div class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ($queues as $queueKey => $label)
                @php
                    $rows = ($members[$queueKey] ?? collect())->sortBy(fn ($m) => [! $m->is_active, $m->user?->name]);
                    $pool = $queueKey === \App\Support\Workflow\AofStandardRoute::COMPLIANCE_QUEUE ? $candidates['compliance'] : $candidates['desk'];
                    $pool = $pool->reject(fn ($user) => $rows->where('is_active', true)->contains('user_id', $user->id));
                @endphp
                <section class="ak-card p-4" data-queue="{{ $queueKey }}">
                    <h2 class="text-base font-bold">{{ $label }}</h2>
                    @if (! ($staffed[$queueKey] ?? false))
                        <p class="mt-2 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800" data-unstaffed>Nobody works this desk: its cases wait until someone is added.@if ($rows->where('is_active', true)->isNotEmpty()) Its members' accounts are suspended or no longer hold the desk permission.@endif</p>
                    @endif
                    <ul class="mt-3 divide-y divide-gray-100">
                        @foreach ($rows as $member)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-member="{{ $member->id }}">
                                <div class="min-w-0">
                                    <p class="font-semibold {{ $member->is_active ? '' : 'text-gray-400 line-through' }}">{{ $member->user?->name }}</p>
                                    <p class="text-xs text-gray-500 break-all">{{ $member->user?->designation?->name ? $member->user->designation->name.' · ' : '' }}{{ $member->user?->email }} · holds {{ (int) ($held[$member->user_id] ?? 0) }}@if ($member->user?->is_active === 'No') · <span class="font-semibold text-red-700" data-suspended>account suspended</span>@endif</p>
                                </div>
                                <form method="POST" action="{{ route('account-openings.desk.members.toggle', $member) }}">
                                    @csrf
                                    <button type="submit" class="ak-btn ak-btn-sm {{ $member->is_active ? 'ak-btn-outline' : 'ak-btn-primary' }}">{{ $member->is_active ? 'Take off desk' : 'Put back' }}</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                    <form method="POST" action="{{ route('account-openings.desk.members.store') }}" class="mt-3 flex flex-wrap items-end gap-2">
                        @csrf
                        <input type="hidden" name="queue_key" value="{{ $queueKey }}">
                        <label class="min-w-0 flex-1 text-sm"><span class="block font-semibold mb-1">Add a member</span>
                            <select name="user_id" required class="w-full rounded-md border-gray-300 text-sm">
                                <option value="">Choose…</option>
                                @foreach ($pool as $user)<option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</option>@endforeach
                            </select></label>
                        <button type="submit" class="ak-btn ak-btn-primary">Add</button>
                    </form>
                    @if ($pool->isEmpty())
                        <p class="mt-1 text-xs text-gray-500">Nobody else holds the permission for this desk. Give a user the {{ $queueKey === \App\Support\Workflow\AofStandardRoute::COMPLIANCE_QUEUE ? 'aof-compliance' : 'aof-desk-officer' }} role first.</p>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</x-app-layout>
