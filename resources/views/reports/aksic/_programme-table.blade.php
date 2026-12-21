@php
    /** @var array<int, array<string, mixed>> $rows */
    $sum = fn (string $f) => array_sum(array_column($rows, $f));
    $money = fn ($v) => number_format((float) $v, 0);
    $pct = fn ($part, $whole) => $whole > 0 ? round($part / $whole * 100, 1) : 0;
    $tone = fn ($p) => $p >= 90 ? 'pk-good' : ($p >= 60 ? 'pk-mid' : 'pk-low');
    $totalPct = $pct($sum('disbursed'), $sum('cases'));
@endphp
<div class="pk-table-wrap">
    <table class="pk-table" @isset($tableId) id="{{ $tableId }}" @endisset>
        <thead>
            <tr>
                <th>#</th>
                <th class="l">{{ $label }}</th>
                @if ($showRegion ?? false)<th class="l">Region</th>@endif
                <th>Total cases</th>
                <th>Disbursed</th>
                <th>Not disbursed</th>
                <th>Disbursed (Rs)</th>
                <th>% disbursed</th>
                <th>Not disbursed (Rs)</th>
                <th>Total sanctioned (Rs)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $i => $r)
                @php $p = $pct($r['disbursed'], $r['cases']); @endphp
                <tr data-search="{{ strtolower($r['name'].' '.($r['region'] ?? '').' '.($r['code'] ?? '')) }}">
                    <td>{{ $i + 1 }}</td>
                    <td class="l"><b>{{ $r['name'] }}</b>@if (! empty($r['code']))<span class="muted"> &middot; {{ $r['code'] }}</span>@endif</td>
                    @if ($showRegion ?? false)<td class="l">{{ $r['region'] ?: '—' }}</td>@endif
                    <td>{{ $r['cases'] ?: '—' }}</td>
                    <td>{{ $r['disbursed'] ?: '—' }}</td>
                    <td>{{ $r['pending'] ?: '—' }}</td>
                    <td>{{ $r['disbursed_amount'] ? $money($r['disbursed_amount']) : '—' }}</td>
                    <td>
                        @if ($r['cases'])
                            <span class="pk-pct {{ $tone($p) }}"><span class="pk-meter"><span style="width: {{ min(100, $p) }}%"></span></span><b>{{ $p }}%</b></span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>{{ $r['pending_amount'] ? $money($r['pending_amount']) : '—' }}</td>
                    <td>{{ $r['amount'] ? $money($r['amount']) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ ($showRegion ?? false) ? 10 : 9 }}" class="l muted" style="padding:18px">No cases in your scope yet.</td></tr>
            @endforelse
        </tbody>
        @if (count($rows) > 0)
            <tfoot>
                <tr>
                    <td></td>
                    <td class="l">TOTAL</td>
                    @if ($showRegion ?? false)<td></td>@endif
                    <td>{{ number_format($sum('cases')) }}</td>
                    <td>{{ number_format($sum('disbursed')) }}</td>
                    <td>{{ number_format($sum('pending')) }}</td>
                    <td>{{ $money($sum('disbursed_amount')) }}</td>
                    <td><span class="pk-pct {{ $tone($totalPct) }}"><b>{{ $totalPct }}%</b></span></td>
                    <td>{{ $money($sum('pending_amount')) }}</td>
                    <td>{{ $money($sum('amount')) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
</div>
