{{--
    SBP turnaround by stage (#325): where the current turnaround went, from the branch's latest submission until the
    decision (or now). Only time on working days counts, so a weekend never lands on a stage. Each stage's share is of
    the allowance: the working time from the submission to the end of the due date.
--}}
@php
    $breakdown = \App\Support\AccountOpeningTurnaround::shared()->stageBreakdown($accountOpeningRequest);
@endphp
@if ($breakdown && $breakdown['stages'] !== [])
    @php
        $colours = ['#1e3a8a', '#0f766e', '#7c3aed', '#b45309', '#be185d', '#0369a1', '#4d7c0f'];
        $allowance = max(1, $breakdown['allowance']);
        $scale = max($allowance, $breakdown['used']);
        $over = $breakdown['used'] > $allowance;
        $currentKey = $breakdown['running'] ? $accountOpeningRequest->workflowInstance?->stage?->key : null;
        $share = fn (int $seconds): int => (int) round($seconds / $allowance * 100);
        $limit = \App\Support\AccountOpeningTurnaround::limitFor($accountOpeningRequest->aof_form_type);
    @endphp
    <style>
        .tat-bar { position: relative; display: flex; height: 12px; overflow: hidden; border-radius: 999px; background: #e5e7eb; }
        .tat-bar span { display: block; height: 100%; }
        .tat-bar .tat-limit { position: absolute; top: -2px; bottom: -2px; width: 2px; background: #b91c1c; }
        .tat-table { width: 100%; border-collapse: collapse; font-size: 13px; margin-top: 12px; }
        .tat-table th { text-align: left; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; padding: 6px 8px; border-bottom: 1px solid #e5e7eb; }
        .tat-table td { padding: 7px 8px; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
        .tat-table .tat-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .tat-table tfoot td { font-weight: 700; border-bottom: 0; }
        .tat-dot { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 8px; vertical-align: -1px; }
        .tat-now { margin-left: 6px; padding: 1px 7px; border-radius: 999px; background: #dcfce7; color: #166534; font-size: 11px; font-weight: 600; }
        .tat-over { color: #b91c1c; }
        .tat-note { margin-top: 10px; font-size: 12px; color: #6b7280; }
    </style>

    <details class="uf-card" id="tat-stages" data-tat-stages data-no-comment open>
        <summary class="uf-card-head cursor-pointer">
            <h2 class="uf-card-title">SBP turnaround by stage</h2>
            <span class="ak-sub @if ($over) tat-over @endif" style="margin:0" data-tat-used>
                {{ \App\Support\AccountOpeningTurnaround::duration($breakdown['used']) }} of {{ \App\Support\AccountOpeningTurnaround::duration($breakdown['allowance']) }} working time used ({{ $share($breakdown['used']) }}%)
            </span>
        </summary>
        <div style="padding: 14px 20px 16px">
            <div class="tat-bar" role="img" aria-label="Share of the turnaround used by each stage">
                @foreach ($breakdown['stages'] as $stageRow)
                    <span style="width: {{ $stageRow['seconds'] / $scale * 100 }}%; background: {{ $colours[$loop->index % count($colours)] }}" title="{{ $stageRow['name'] }}: {{ \App\Support\AccountOpeningTurnaround::duration($stageRow['seconds']) }}"></span>
                @endforeach
                @if ($over)
                    <i class="tat-limit" style="left: calc({{ $allowance / $scale * 100 }}% - 1px)" title="Allowance ends here"></i>
                @endif
            </div>

            <table class="tat-table">
                <thead>
                    <tr><th>Stage</th><th class="tat-num">Visits</th><th class="tat-num">Working time</th><th class="tat-num">Share of TAT</th></tr>
                </thead>
                <tbody>
                    @foreach ($breakdown['stages'] as $stageRow)
                        <tr data-tat-stage="{{ $stageRow['key'] }}">
                            <td>
                                <span class="tat-dot" style="background: {{ $colours[$loop->index % count($colours)] }}" aria-hidden="true"></span>{{ $stageRow['name'] }}
                                @if ($stageRow['key'] === $currentKey)
                                    <span class="tat-now">Now</span>
                                @endif
                            </td>
                            <td class="tat-num">{{ $stageRow['visits'] }}</td>
                            <td class="tat-num">{{ \App\Support\AccountOpeningTurnaround::duration($stageRow['seconds']) }}</td>
                            <td class="tat-num">{{ $share($stageRow['seconds']) }}%</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td>{{ $breakdown['running'] ? 'So far' : 'Total' }}</td>
                        <td></td>
                        <td class="tat-num">{{ \App\Support\AccountOpeningTurnaround::duration($breakdown['used']) }}</td>
                        <td class="tat-num @if ($over) tat-over @endif">{{ $share($breakdown['used']) }}%</td>
                    </tr>
                </tfoot>
            </table>

            <p class="tat-note">
                Clock started {{ $breakdown['started_at']->bank()->format('d-m-Y H:i') }} when the branch submitted it, and
                {{ $breakdown['running'] ? 'is still running' : 'stopped '.$breakdown['ended_at']->bank()->format('d-m-Y H:i').' at the decision' }}.
                Allowance: {{ $limit }} working {{ \Illuminate\Support\Str::plural('day', $limit) }}, to the end of {{ $accountOpeningRequest->due_on->format('d-m-Y') }}.
                Only time on working days counts (Monday to Friday, less Settings &rsaquo; Holidays).
            </p>
        </div>
    </details>
@endif
