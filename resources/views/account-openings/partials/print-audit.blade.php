{{--
    Audit pages of the print (new and old form): who made, checked and approved the request, every referral and
    comment, every core banking call and the full timeline. Self-contained styles, so both print layouts can use it.
--}}
@php
    $audit = $request->loadMissing([
        'lastPrinter:id,name', 'riskCategory', 'histories.user:id,name', 'cbsTransmissions.user:id,name',
        'referrals.fromUser:id,name', 'referrals.toUser:id,name', 'referrals.fromDivision:id,name', 'referrals.toDivision:id,name', 'referrals.responder:id,name',
        'comments' => fn ($q) => $q->where('status', '!=', 'draft'), 'comments.user:id,name', 'comments.resolver:id,name',
    ]);
    $auditInstance = $audit->workflow_instance_id ? \App\Models\WorkflowInstance::query()->with(['stage', 'version'])->find($audit->workflow_instance_id) : null;
    $auditEvents = $auditInstance ? \App\Models\WorkflowEvent::query()->where('instance_id', $auditInstance->id)->orderBy('id')->get() : collect();
    $auditStages = $auditInstance
        ? \App\Models\WorkflowStage::query()->whereIn('version_id', \App\Models\WorkflowVersion::query()->where('definition_id', $auditInstance->version?->definition_id)->select('id'))->orderBy('version_id')->pluck('name', 'key')
        : collect();
    $auditObservations = $auditInstance ? \App\Models\WorkflowObservation::query()->where('instance_id', $auditInstance->id)->where('status', '!=', 'draft')->with('replies.media')->orderBy('id')->get() : collect();
    $at = fn ($value) => $value ? $value->format('d-m-Y H:i') : '—';
    $labels = ['created' => 'Started', 'step_saved' => 'Saved', 'submitted' => 'Submitted', 'under_review' => 'Checker opened', 'verified' => 'Verified by checker', 'regional_review' => 'Region opened', 'approved' => 'Approved', 'rejected' => 'Returned to inputter', 'unlocked' => 'Unlocked', 'printed' => 'Printed', 'cbs_sent' => 'Sent to core banking', 'cbs_failed' => 'Core banking hand-off failed', 'cbs_acknowledged' => 'Core banking acknowledged', 'referred' => 'Referred for comments', 'referral_forwarded' => 'Referral forwarded', 'referral_returned' => 'Referral returned', 'referral_recalled' => 'Referral recalled', 'comments_submitted' => 'Comments submitted', 'comment_resolved' => 'Comment resolved'];
    $system = app(\App\Services\CoreBanking\CoreBankingSettings::class);
@endphp

<style>
    .pa { page-break-before: always; break-before: page; font-family: "Helvetica Neue", Arial, Helvetica, sans-serif; font-size: 10px; color: #111; }
    .pa .pa-banner { display: flex; justify-content: space-between; align-items: baseline; background: #14532d; color: #fff; padding: 6px 10px; margin-bottom: 4px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .pa .pa-banner b { font-size: 11px; letter-spacing: .08em; text-transform: uppercase; }
    .pa .pa-banner span { font-size: 9px; opacity: .85; }
    .pa h2 { font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: #14532d; border-bottom: 2px solid #14532d; padding: 0 0 3px; margin: 16px 0 0; break-after: avoid; page-break-after: avoid; }
    .pa table { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    .pa th, .pa td { border: 1px solid #c4c4c4; padding: 4px 6px; text-align: left; vertical-align: top; overflow-wrap: anywhere; }
    .pa th { background: #f4f7f5; font-weight: 400; font-size: 9.5px; color: #555; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .pa tr { page-break-inside: avoid; break-inside: avoid; }
    .pa .muted { color: #777; }
    .pa .wrap { word-break: break-all; }
    .pa .when { white-space: nowrap; width: 1%; }
</style>

<div class="pa" data-print-audit>
    <div class="pa-banner"><b>For Bank Use Only &mdash; Audit Trail</b><span>{{ $audit->request_number }} &middot; not part of the customer's copy</span></div>

    <h2>Workflow &amp; approvals</h2>
    <table data-print-workflow>
        <tr><th>Stage</th><th>Action</th><th>By</th><th>When</th><th>Reason / note</th></tr>
        @forelse ($auditEvents->whereIn('event', ['started', 'transition', 'picked', 'reassigned', 'category_set']) as $event)
            <tr>
                <td>{{ $event->from_stage_key ? ($auditStages[$event->from_stage_key] ?? $event->from_stage_key) : '—' }}@if ($event->event === 'transition' && $event->to_stage_key && $event->to_stage_key !== $event->from_stage_key)<br><span class="muted">&rarr; {{ $auditStages[$event->to_stage_key] ?? $event->to_stage_key }}</span>@endif</td>
                <td>{{ $event->label() }}@if ($event->detail())<br><span class="muted">{{ $event->detail() }}</span>@endif</td>
                <td>{{ $event->actorLine() }}</td>
                <td>{{ $event->created_at?->format('d-m-Y H:i:s') }}</td>
                <td>{{ $event->reason }}@if ($event->reason && $event->note)<br>@endif{{ $event->note }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">Not in the workflow yet.</td></tr>
        @endforelse
        <tr><td>Status</td><td colspan="4">{{ \App\Services\AccountOpeningWorkflow::statusLabel($audit->status) }}@if ($auditInstance?->stage && $auditInstance->isActive()) · at {{ $auditInstance->stage->name }}@endif @if ($audit->riskCategory)· risk {{ $audit->riskCategory->name }}@endif @if ($audit->locked_at)· locked {{ $at($audit->locked_at) }}@endif · printed {{ (int) $audit->print_count }}× @if ($audit->lastPrinter)(last by {{ $audit->lastPrinter->name }})@endif</td></tr>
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

    @if ($auditObservations->isNotEmpty())
        <h2>Observations (Regional Officer, Compliance, Operations Manager)</h2>
        <table data-print-observations>
            <tr><th>Field</th><th>Observation</th><th>Raised by</th><th>Answers</th><th>Status</th></tr>
            @foreach ($auditObservations as $observation)
                <tr>
                    <td>{{ $observation->field_label ?: 'Whole form' }}@if ($observation->section)<br><span class="muted">{{ $observation->section }}</span>@endif</td>
                    <td>{{ $observation->body }}</td>
                    <td>{{ $observation->raised_by_name }}@if ($observation->raised_by_designation), {{ $observation->raised_by_designation }}@endif<br><span class="muted">{{ $at($observation->created_at) }}</span></td>
                    <td>
                        @foreach ($observation->replies as $reply)
                            {{ $reply->body }} <span class="muted">({{ $reply->user_name }}, {{ $at($reply->created_at) }}@if ($reply->media->isNotEmpty()), {{ $reply->media->count() }} file(s)@endif)</span>@if (! $loop->last)<br>@endif
                        @endforeach
                    </td>
                    <td>{{ ucfirst($observation->status) }}@if ($observation->closed_at)<br><span class="muted">{{ $observation->closed_by_name }}, {{ $at($observation->closed_at) }}</span>@endif</td>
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
                    <td>{{ $at($referral->created_at) }}@if ($referral->due_at)<br><span class="muted">due {{ $referral->due_at->format('d-m-Y') }}</span>@endif</td>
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
        @foreach ($auditEvents as $entry)
            <tr>
                <td>{{ $entry->created_at?->format('d-m-Y H:i:s') }}</td>
                <td>{{ $entry->actorLine() }}@if ($entry->ip_address)<br><span class="muted">{{ $entry->ip_address }}</span>@endif</td>
                <td>{{ $entry->label() }}@if ($entry->step) · {{ \Illuminate\Support\Str::headline($entry->step) }}@endif</td>
                <td>{{ $entry->detail() }}@if ($entry->detail() && ($entry->reason || $entry->note))<br>@endif{{ $entry->reason }}@if ($entry->reason && $entry->note)<br>@endif{{ $entry->note }}@if ($entry->changes)<br><span class="muted">{{ collect($entry->changes)->keys()->take(12)->implode(', ') }}{{ count($entry->changes) > 12 ? ' …' : '' }}</span>@endif</td>
            </tr>
        @endforeach
    </table>

    @if ($audit->histories->isNotEmpty())
        <h2>Earlier history</h2>
        <table data-print-earlier-history>
            <tr><th>When</th><th>Who</th><th>Action</th><th>Details</th></tr>
            @foreach ($audit->histories as $entry)
                <tr>
                    <td>{{ $entry->created_at?->format('d-m-Y H:i:s') }}</td>
                    <td>{{ $entry->user?->name ?? 'System' }}</td>
                    <td>{{ $labels[$entry->event] ?? \Illuminate\Support\Str::headline($entry->event) }}@if ($entry->step) · {{ \Illuminate\Support\Str::headline($entry->step) }}@endif</td>
                    <td>{{ $entry->note }}</td>
                </tr>
            @endforeach
        </table>
    @endif
</div>
