{{-- Review inbox: account openings referred to me or my division, the ones I sent, and closed reviews. --}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('workspace.index') }}">Workspace</a><span aria-hidden="true">›</span>
                    <a href="{{ route('account-openings.index') }}">Account opening</a><span aria-hidden="true">›</span><span>Reviews</span>
                </nav>
                <h1 class="ak-title">Reviews</h1>
                <p class="ak-sub">Account openings sent to you or your division for comments, and the ones you sent.</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button topic="inbox" />
                <a href="{{ route('account-openings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Requests</a>
            </div>
        </div>
    </x-slot>

    <x-help.window guide="account-opening-review" topic="inbox" />
    @include('settings.partials.ui-style')

    <div class="ak-page">
        <x-status-message />

        <nav class="ak-tabs" aria-label="Review tabs">
            @foreach (['waiting' => 'Waiting for me', 'sent' => 'Sent by me', 'done' => 'Closed'] as $key => $label)
                <a href="{{ route('account-openings.reviews.inbox', ['tab' => $key]) }}" class="ak-tab" @if ($tab === $key) aria-current="page" @endif data-review-tab="{{ $key }}">{{ $label }} <span class="ak-count {{ $tab === $key ? 'ak-count-dark' : '' }}">{{ $counts[$key] }}</span></a>
            @endforeach
        </nav>

        <div class="ak-card overflow-x-auto mt-4">
            <table class="min-w-full text-sm" data-review-table>
                <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b bg-gray-50">
                    <th class="py-2 px-3">Request</th><th class="py-2 px-3">From</th><th class="py-2 px-3">To</th><th class="py-2 px-3">Purpose</th>
                    <th class="py-2 px-3">Stage</th><th class="py-2 px-3">Status</th><th class="py-2 px-3">Comments</th><th class="py-2 px-3"></th>
                </tr></thead>
                <tbody>
                    @forelse ($referrals as $referral)
                        @php($aof = $referral->accountOpeningRequest)
                        <tr class="border-b border-gray-100 align-top">
                            <td class="py-2 px-3 whitespace-nowrap">@if ($aof)<a class="ak-primary-link font-semibold" href="{{ route('account-openings.show', $aof) }}">{{ $aof->request_number }}</a><div class="text-xs text-gray-500">{{ $aof->account?->title_of_account }} · {{ $aof->branch?->code }}</div>@endif</td>
                            <td class="py-2 px-3">{{ $referral->senderName() }}<div class="text-xs text-gray-500">{{ $referral->created_at?->bank()->format('d-m-Y H:i') }}</div></td>
                            <td class="py-2 px-3">{{ $referral->recipientName() }}</td>
                            <td class="py-2 px-3 max-w-xs">{{ \Illuminate\Support\Str::limit($referral->purpose, 140) }}
                                @if ($referral->priority !== 'normal')<span class="ak-status {{ $referral->priority === 'urgent' ? 'ak-status-red' : 'ak-status-amber' }} ms-1">{{ ucfirst($referral->priority) }}</span>@endif
                                @if ($referral->due_at)<div class="text-xs {{ $referral->isOpen() && $referral->due_at->isPast() ? 'text-red-700 font-semibold' : 'text-gray-500' }}">Due {{ $referral->due_at->bank()->format('d-m-Y') }}</div>@endif</td>
                            <td class="py-2 px-3">{{ ucfirst((string) $referral->stage) }}</td>
                            <td class="py-2 px-3"><span class="ak-status {{ $referral->isOpen() ? 'ak-status-amber' : 'ak-status-slate' }}">{{ $referral->statusLabel() }}</span>
                                @if ($referral->response)<div class="text-xs text-gray-600 mt-1">{{ \Illuminate\Support\Str::limit($referral->response, 100) }}</div>@endif</td>
                            <td class="py-2 px-3 ak-num">{{ $referral->comments_count }}</td>
                            <td class="py-2 px-3 text-right">@if ($aof)<a class="ak-btn ak-btn-sm {{ $tab === 'waiting' ? 'ak-btn-primary' : 'ak-btn-outline' }}" href="{{ route('account-openings.show', $aof) }}#review">{{ $tab === 'waiting' ? 'Review' : 'Open' }}</a>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-6 px-3 text-center text-gray-500">Nothing here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $referrals->links() }}</div>
    </div>
</x-app-layout>
