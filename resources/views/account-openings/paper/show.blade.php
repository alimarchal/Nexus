@php
    $steps = ['paper' => 'Old paper form'];
    $allComplete = $missing === [];
    $submitBlocked = $allComplete ? null : [
        'text' => 'Fill '.count($missing).' more mandatory '.\Illuminate\Support\Str::plural('field', count($missing)).' to submit',
        'url' => route('account-openings.paper.edit', $accountOpeningRequest),
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('workspace.index') }}">Workspace</a><span aria-hidden="true">›</span>
                    <a href="{{ route('account-openings.index') }}">Account opening</a><span aria-hidden="true">›</span>
                    <span>{{ $accountOpeningRequest->request_number }}</span>
                </nav>
                <h1 class="ak-title">{{ $accountOpeningRequest->paperForm?->display_name ?: 'Old account opening form' }} <span class="ak-muted" style="font-size:16px; font-weight:600">{{ $accountOpeningRequest->request_number }}</span></h1>
                <p class="ak-sub">
                    {{ $accountOpeningRequest->aof_version }} &middot; <strong data-form-edition>{{ $accountOpeningRequest->editionLabel() }} form</strong> &middot; {{ $accountOpeningRequest->branch?->code }} {{ $accountOpeningRequest->branch?->name }}
                </p>
            </div>
            <div class="ak-head-actions">
                <x-help.button :topic="match($accountOpeningRequest->status) { 'draft' => 'fill', 'submitted', 'under_review' => 'verify', 'rejected' => 'returned', default => 'records' }" />
                <a href="{{ route('account-openings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Back to list</a>
                <x-aof-print-button :request="$accountOpeningRequest" />
                {{-- A returned form is edited from the "Edit form" button next to the reason (issue #298): one way only. --}}
                @if (($canEdit ?? false) && ! ($accountOpeningRequest->rejection_reason || collect($observations ?? [])->whereIn('status', ['open', 'answered'])->isNotEmpty()))
                        <a href="{{ route('account-openings.paper.edit', $accountOpeningRequest) }}" class="ak-btn ak-btn-primary">{{ $allComplete ? 'Review the form' : 'Continue filling the form' }}</a>
                @endif
            </div>
        </div>
    </x-slot>

    <x-help.window :guide="'account-opening-old'" :topic="match($accountOpeningRequest->status) { 'draft' => 'fill', 'submitted', 'under_review' => 'verify', 'rejected' => 'returned', default => 'records' }" />

    @include('settings.partials.ui-style')

    <div class="ak-page">
        <x-status-message />

        <div class="space-y-4">
            @include('account-openings.partials.workflow')
            @include('account-openings.partials.observations')
            @include('account-openings.partials.correction-changes')
            @include('account-openings.partials.core-banking')
            @include('account-openings.partials.review')

            @if (! $allComplete)
                <div class="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" data-missing>
                    <b>Mandatory fields still empty:</b> {{ implode(', ', $missing) }}
                </div>
            @endif

            @if ($accountOpeningRequest->customer || $accountOpeningRequest->account)
                <div class="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900" data-registered>
                    <b>Created from this form:</b>
                    @foreach ($accountOpeningRequest->account?->holders ?? [] as $holder)
                        <span>&nbsp;Applicant {{ $holder->applicant_number }}: {{ $holder->customer?->displayName() }} (CIF {{ $holder->customer?->cif_number }})</span>@if (! $loop->last) &middot; @endif
                    @endforeach
                    @if ($accountOpeningRequest->account)
                        <span>&nbsp;&middot; Account {{ $accountOpeningRequest->account->account_number }} &middot; IBAN {{ $accountOpeningRequest->account->iban }}</span>
                    @endif
                </div>
            @endif

            @include('account-openings.partials.sheet-styles')
            <div class="aof-sheet on-screen overflow-hidden bg-white p-6 shadow-xl sm:rounded-lg">
                @include('account-openings.paper._values-table')
                @include('account-openings.paper._uploads')
            </div>

            @include('account-openings.partials.history')
        </div>
    </div>
</x-app-layout>
