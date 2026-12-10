@php
    $request = $accountOpeningRequest;
    $isEntity = $request->aof_form_type === \App\Models\AccountOpeningRequest::FORM_ENTITY;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $request->request_number }} - Old Account Opening Form</title>
    @include('account-openings.partials.print-frame')
    @include('account-openings.partials.print-styles', ['request' => $request])
</head>
<body data-print-copy>
<div class="toolbar no-print">
    <a class="btn secondary" href="{{ route('account-openings.show', $request) }}">&larr; Back</a>
    <button type="button" class="btn" onclick="aofPrintCopy()">Print</button>
</div>

<div class="sheet aof-sheet">
    @include('account-openings.partials.print-header', ['request' => $request])

    @include('account-openings.paper._values-table', ['printing' => true])
    @include('account-openings.paper._uploads', ['printing' => true])

    <div class="sig-row">
        <div class="sig-box"><div class="cap">Applicant's Signature / Thumb Impression</div></div>
        <div class="sig-box"><div class="cap">Authorized by (Signature &amp; Stamp)</div></div>
        <div class="sig-box"><div class="cap">{{ $isEntity ? 'Branch Manager' : 'Branch Supervisor' }} / Data Entry Checker</div></div>
    </div>

    <footer class="meta">
        <span>{{ $request->request_number }} &middot; {{ $request->branch?->code }} {{ $request->branch?->name }}</span>
        <span>Printed {{ now()->format('d-m-Y H:i') }} by {{ auth()->user()?->name }}</span>
    </footer>

    @include('account-openings.partials.print-audit', ['request' => $request])
</div>
</body>
</html>
