{{-- The top of both print copies: the bank's logo and the form's title, then the request at a glance. Needs $request. --}}
@php
    $headerIsEntity = $request->aof_form_type === \App\Models\AccountOpeningRequest::FORM_ENTITY;
@endphp
<header class="form-head">
    <img src="{{ asset('icons-images/BAJK logo.png') }}" alt="The Bank of Azad Jammu &amp; Kashmir">
    <div class="titles">
        <div class="bank">The Bank of Azad Jammu &amp; Kashmir</div>
        <div class="doc">Account Opening Form</div>
        <div class="variant">
            {{ $headerIsEntity
                ? 'Government, Partnership, Public/Private Limited Companies, NGOs/NPOs/Charities, Clubs, Societies and Associations'
                : 'Individual / Joint & Sole Proprietor Account' }}
            &nbsp;&middot;&nbsp; @if ($request->isOldEdition()) {{ $request->editionLabel() }} form @else {{ $request->aof_version }} &middot; {{ $request->editionLabel() }} form @endif
        </div>
    </div>
</header>

<table class="meta">
    <tr>
        <td><span>Request No.</span><b>{{ $request->request_number }}</b></td>
        <td><span>Branch</span><b>{{ $request->branch?->code }} &mdash; {{ $request->branch?->name }}</b></td>
        <td><span>Request Date</span><b>{{ $request->request_date?->format('d-m-Y') ?? '—' }}</b></td>
        <td><span>Status</span><b>{{ \App\Services\AccountOpeningWorkflow::statusLabel($request->status) }}</b></td>
    </tr>
</table>
