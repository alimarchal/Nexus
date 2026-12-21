<div class="pk-card">
    <div class="db-card-head">
        <div><h3>Yet to be disbursed</h3><p class="pk-sub">Newest pending cases</p></div>
        @if ($aksic['totals']['pending'])<a href="{{ route('aksic.index', ['filter' => ['schedule' => 'pending']]) }}">All {{ number_format($aksic['totals']['pending']) }} →</a>@endif
    </div>
    @if (empty($aksic['recent_pending']))
        <div class="db-empty" style="min-height:120px"><span>No pending cases.</span></div>
    @else
        <ul class="db-list">
            @foreach ($aksic['recent_pending'] as $case)
                <li>
                    <a href="{{ $case['url'] }}">
                        <span style="min-width:0">
                            <span class="db-l1" style="display:block">{{ $case['name'] }}</span>
                            <span class="db-l2" style="display:block">{{ $case['application_no'] }} &middot; {{ $case['branch'] }} &middot; {{ $case['quota'] }}</span>
                        </span>
                        <span class="db-r"><b>{{ number_format($case['amount']) }}</b>{{ $case['date'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
