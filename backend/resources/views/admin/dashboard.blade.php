@extends('admin.layout', ['title' => 'Overview'])
@section('content')
<div class="page-head"><div><div class="eyebrow">Good day, {{ explode(' ', $admin->name)[0] }}</div><h1>Platform overview</h1><p>Live operational signals from the Phase 01 database.</p></div><div class="subtle">Updated {{ now('UTC')->format('M j, Y · H:i') }} UTC</div></div>
<section class="stat-grid" aria-label="Platform statistics">
    @foreach([['Total users',$stats['users'],'all registered accounts','total-users','#7558e7'],['Active accounts',$stats['active_users'],'accounts in good standing','active-accounts','#20a78e'],['New today',$stats['new_users'],'registrations since midnight','new-today','#e58b36'],['Live rooms',$stats['live_rooms'],'currently broadcasting','radio','#e5579a'],['Gifts sent',$stats['gift_transactions'],'all completed gift transfers','gift','#bf8b28'],['Pending withdrawals',$stats['pending_withdrawals'],'awaiting finance review','withdrawals','#db5368'],['Host applications',$stats['host_applications'],'awaiting a decision','host-applications','#6278da'],['Active hosts',$stats['active_hosts'],'approved host profiles','active-hosts','#7459d9'],['Active agencies',$stats['agencies'],'approved agencies','agencies','#26a59b']] as [$label,$value,$note,$icon,$accent])
        <article class="stat-card" style="--accent:{{ $accent }}">@include('admin.partials.icon', ['name' => $icon, 'class' => 'stat-icon'])<div class="stat-label">{{ $label }}</div><div class="stat-value">{{ number_format($value) }}</div><div class="stat-note">{{ $note }}</div></article>
    @endforeach
</section>
<section class="grid-two">
    <article class="panel"><div class="panel-head"><div><h2>Recharge revenue</h2><p>Captured recharge orders grouped by currency; currencies are kept separate.</p></div><a class="btn btn-soft btn-xs" href="{{ route('admin.finance.index') }}">Finance ledger ↗</a></div>
        @forelse($rechargeRevenue as $total)<div class="detail"><span>{{ $total->currency_code }} · {{ number_format($total->payment_count) }} captured orders</span><strong>{{ number_format((float) $total->total_amount, 2) }}</strong></div>@empty<div class="empty">No captured recharge revenue is recorded.</div>@endforelse
        <div class="subtle" style="margin-top:12px">Gift transfers today: {{ number_format($stats['gift_transactions_today']) }}</div>
    </article>
    <article class="panel"><div class="panel-head"><div><h2>Captured payments</h2><p>Verified gateway captures, grouped by currency · last 7 days</p></div><a class="btn btn-soft btn-xs" href="{{ route('admin.finance.index') }}">Finance ledger ↗</a></div>
        @php($maxRevenue = max(1, (float) $revenue->max('total')))
        <div class="chart" aria-label="Captured payments chart">
            @foreach($revenue->groupBy('day') as $day => $currencies)
                <div class="bar-group" title="{{ $day }} · {{ $currencies->map(fn($item) => $item->currency_code.' '.number_format((float)$item->total, 2))->join(', ') }}">
                    @foreach($currencies as $index => $item)<div class="bar {{ $index ? 'secondary' : '' }}" style="height:{{ max(4, round(((float) $item->total / $maxRevenue) * 100)) }}%"></div>@endforeach
                    <span class="bar-label">{{ \Illuminate\Support\Carbon::parse($day)->format('D') }}</span>
                </div>
            @endforeach
            @if($revenue->isEmpty())<div class="empty" style="width:100%;align-self:center">No captured payment records in this period.</div>@endif
        </div>
    </article>
    <article class="panel"><div class="panel-head"><div><h2>Recent admin activity</h2><p>Audited changes recorded by operators</p></div><span class="badge active">Audit trail</span></div>
        <div class="activity-list">
            @forelse($recentActivity as $activity)<div class="activity-item"><span class="activity-dot"></span><div><strong>{{ str_replace(['.','_'], ' ', $activity->action) }}</strong><span>{{ $activity->admin_name ?? 'System' }} · {{ $activity->subject_type ?? 'platform' }} {{ $activity->subject_id ?? '' }} · {{ \Illuminate\Support\Carbon::parse($activity->created_at)->diffForHumans() }}</span></div></div>
            @empty<div class="empty">No audited admin activity yet.</div>@endforelse
        </div>
    </article>
</section>
<section class="panel"><div class="panel-head"><div><h2>Operations queue</h2><p>Items that may need attention today</p></div></div><div class="detail-grid">
    <a class="detail" href="{{ route('admin.reports.index') }}"><span>Open reports</span><strong>{{ number_format($stats['open_reports']) }} to review →</strong></a>
    <a class="detail" href="{{ route('admin.withdrawals.index') }}"><span>Withdrawal review</span><strong>{{ number_format($stats['pending_withdrawals']) }} waiting →</strong></a>
    <a class="detail" href="{{ route('admin.hosts.index') }}"><span>Host onboarding</span><strong>{{ number_format($stats['host_applications']) }} applications →</strong></a>
</div></section>
@endsection
