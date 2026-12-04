{{--
    Audit pages of the print (new and old form): who made, checked and approved the request, every referral and
    comment, every core banking call and the full timeline. Self-contained styles, so both print layouts can use it.
--}}
@php
    $audit = $request->loadMissing([
        'submitter:id,name', 'verifier:id,name', 'approver:id,name', 'rejecter:id,name', 'lastPrinter:id,name',
        'histories.user:id,name', 'cbsTransmissions.user:id,name',
        'referrals.fromUser:id,name', 'referrals.toUser:id,name', 'referrals.fromDivision:id,name', 'referrals.toDivision:id,name', 'referrals.responder:id,name',
        'comments' => fn ($q) => $q->where('status', '!=', 'draft'), 'comments.user:id,name', 'comments.resolver:id,name',
    ]);
    $maker = $audit->histories->firstWhere('event', 'created')?->user;
    $at = fn ($value) => $value ? $value->format('d.m.Y H:i') : '—';
    $labels = ['created' => 'Started', 'step_saved' => 'Saved', 'submitted' => 'Submitted', 'under_review' => 'Checker opened', 'verified' => 'Verified by checker', 'regional_review' => 'Region opened', 'approved' => 'Approved', 'rejected' => 'Returned to maker', 'unlocked' => 'Unlocked', 'printed' => 'Printed', 'cbs_sent' => 'Sent to core banking', 'cbs_failed' => 'Core banking hand-off failed', 'cbs_acknowledged' => 'Core banking acknowledged', 'referred' => 'Referred for comments', 'referral_forwarded' => 'Referral forwarded', 'referral_returned' => 'Referral returned', 'referral_recalled' => 'Referral recalled', 'comments_submitted' => 'Comments submitted', 'comment_resolved' => 'Comment resolved'];
    $system = app(\App\Services\CoreBanking\CoreBankingSettings::class);
@endphp

<style>
    .pa { page-break-before: always; font-family: Arial, Helvetica, sans-serif; font-size: 10.5px; color: #000; }
    .pa h2 { font-size: 13px; margin: 14px 0 6px; padding-bottom: 3px; border-bottom: 1.5px solid #000; text-transform: uppercase; }
    .pa table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    .pa th, .pa td { border: 1px solid #555; padding: 3px 5px; text-align: left; vertical-align: top; }
    .pa th { background: #f2f2f2; }
    .pa tr { page-break-inside: avoid; }
    .pa .muted { color: #555; }
    .pa .wrap { word-break: break-all; }
</style>

<div class="pa" data-print-audit>
    <h2>Workflow &amp; approvals</h2>
    <table data-print-workflow>
        <tr><th>Stage</th><th>By</th><th>When</th><th>Note</th></tr>
        <tr><td>Maker (started)</td><td>{{ $maker?->name ?? '—' }}</td><td>{{ $at($audit->created_at) }}</td><td></td></tr>
        <tr><td>Submitted</td><td>{{ $audit->submitter?->name ?? '—' }}</td><td>{{ $at($audit->submitted_at) }}</td><td></td></tr>
        <tr><td>Verified (branch checker)</td><td>{{ $audit->verifier?->name ?? '—' }}</td><td>{{ $at($audit->verified_at) }}</td><td>{{ $audit->verification_note }}</td></tr>
        <tr><td>Approved &amp; locked</td><td>{{ $audit->approver?->name ?? '—' }}</td><td>{{ $at($audit->approved_at) }}</td><td></td></tr>
        @if ($audit->return_count)
            <tr><td>Returned to maker ({{ $audit->return_count }}×, last by {{ $audit->returned_stage ?? '—' }})</td><td>{{ $audit->rejecter?->name ?? '—' }}</td><td>{{ $at($audit->rejected_at) }}</td><td>{{ $audit->histories->where('event', 'rejected')->last()?->note }}</td></tr>
        @endif
        <tr><td>Status</td><td colspan="3">{{ ucfirst(str_replace('_', ' ', $audit->status)) }} @if ($audit->locked_at)· locked {{ $at($audit->locked_at) }}@endif · printed {{ (int) $audit->print_count }}× @if ($audit->lastPrinter)(last by {{ $audit->lastPrinter->name }})@endif</td></tr>
    </table>

    <h2>Core banking hand-off</h2>
    <table data-print-cbs>
        <tr><th>System</th><td>{{ $system->label(\App\Services\CoreBanking\CoreBankingClient::editionOf($audit)) }}</td><th>Status</th><td>{{ $audit->cbs_status ? ucfirst($audit->cbs_status) : 'Not sent' }}</td></tr>
        <tr><th>Reference</th><td>{{ $audit->cbs_reference ?? '—' }}</td><th>Attempts</th><td>{{ (int) $audit->cbs_attempts }} @if ($audit->cbs_pushed_at)· last {{ $at($audit->cbs_pushed_at) }}@endif</td></tr>
    </table>
    @if ($audit->cbsTransmissions->isNotEmpty())
        <table>
            <tr><th>When</th><th>By</th><th>System</th><th>Endpoint</th><th>Result</th><th>HTTP</th><th>Reference / error</th><th>Payload</th></tr>
            @foreach ($audit->cbsTransmissions->sortBy('created_at') as $tx)
                <tr>
                    <td>{{ $at($tx->created_at) }}</td>
                    <td>{{ $tx->user?->name ?? 'System' }}</td>
                    <td>{{ $tx->edition ? $system->label($tx->edition) : '—' }}</td>
                    <td class="wrap">{{ $tx->endpoint ?? '—' }}</td>
                    <td>{{ ucfirst($tx->status) }}</td>
                    <td>{{ $tx->http_status ?? '—' }}@if ($tx->duration_ms) <span class="muted">({{ $tx->duration_ms }} ms)</span>@endif</td>
                    <td class="wrap">{{ $tx->cbs_reference ?? \Illuminate\Support\Str::limit((string) $tx->error, 160) }}</td>
                    <td class="wrap muted">{{ number_format($tx->payload_bytes) }} B, {{ $tx->attachments }} file(s)<br>sha256 {{ \Illuminate\Support\Str::limit((string) $tx->payload_hash, 16, '…') }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($audit->referrals->isNotEmpty())
        <h2>Referrals for comments</h2>
        <table data-print-referrals>
            <tr><th>Sent</th><th>From</th><th>To</th><th>Stage</th><th>Purpose</th><th>Status</th><th>Response</th></tr>
            @foreach ($audit->referrals as $referral)
                <tr>
                    <td>{{ $at($referral->created_at) }}@if ($referral->due_at)<br><span class="muted">due {{ $referral->due_at->format('d.m.Y') }}</span>@endif</td>
                    <td>{{ $referral->senderName() }}</td>
                    <td>{{ $referral->recipientName() }}</td>
                    <td>{{ ucfirst((string) $referral->stage) }}</td>
                    <td>{{ $referral->purpose }} @if ($referral->priority !== 'normal')<b>({{ ucfirst($referral->priority) }})</b>@endif</td>
                    <td>{{ $referral->statusLabel() }}</td>
                    <td>{{ $referral->response }}@if ($referral->responded_at)<br><span class="muted">{{ $referral->responder?->name }}, {{ $at($referral->responded_at) }}</span>@endif</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($audit->comments->isNotEmpty())
        <h2>Observations &amp; objections</h2>
        <table data-print-comments>
            <tr><th>Field</th><th>Type</th><th>Comment</th><th>By</th><th>Resolution</th></tr>
            @foreach ($audit->comments as $comment)
                <tr>
                    <td>{{ $comment->field_label ?? $comment->field_key }}@if ($comment->section)<br><span class="muted">{{ $comment->section }}</span>@endif</td>
                    <td>{{ ucfirst($comment->kind) }}</td>
                    <td>{{ $comment->body }}</td>
                    <td>{{ $comment->user?->name }}<br><span class="muted">{{ $at($comment->submitted_at) }}</span></td>
                    <td>@if ($comment->resolved_at){{ $comment->resolution }}<br><span class="muted">{{ $comment->resolver?->name }}, {{ $at($comment->resolved_at) }}</span>@else <b>Open</b>@endif</td>
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Timeline</h2>
    <table data-print-timeline>
        <tr><th>When</th><th>Who</th><th>Action</th><th>Details</th></tr>
        @foreach ($audit->histories as $entry)
            <tr>
                <td>{{ $entry->created_at?->format('d.m.Y H:i:s') }}</td>
                <td>{{ $entry->user?->name ?? 'System' }}@if ($entry->ip_address)<br><span class="muted">{{ $entry->ip_address }}</span>@endif</td>
                <td>{{ $labels[$entry->event] ?? \Illuminate\Support\Str::headline($entry->event) }}@if ($entry->step) · {{ \Illuminate\Support\Str::headline($entry->step) }}@endif</td>
                <td>{{ $entry->note }}@if ($entry->changes)<br><span class="muted">{{ collect($entry->changes)->keys()->take(12)->implode(', ') }}{{ count($entry->changes) > 12 ? ' …' : '' }}</span>@endif</td>
            </tr>
        @endforeach
    </table>
</div>
