@extends('admin.layout', ['title' => 'Agency detail'])

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Partner operations</div>
            <h1>{{ $agency->name }}</h1>
            <p>Agency #{{ $agency->id }} · {{ $agency->code }} · Owner &#64;{{ $agency->owner_username }}</p>
        </div>
        <a class="btn btn-soft" href="{{ route('admin.agencies.index') }}">Back to agencies</a>
    </div>

    <section class="panel">
        <div class="stats-grid">
            <div class="stat-card"><span>Status</span><strong>{{ $agency->status }}</strong></div>
            <div class="stat-card"><span>Available / held</span><strong>{{ number_format($wallet->available_balance ?? 0) }} / {{ number_format($wallet->held_balance ?? 0) }} COIN</strong></div>
            <div class="stat-card"><span>Lifetime commissions</span><strong>{{ number_format($totals->lifetime_commissions ?? 0) }} COIN</strong></div>
            <div class="stat-card"><span>Commission records</span><strong>{{ number_format($totals->commission_count ?? 0) }}</strong></div>
        </div>
        <div class="table-wrap"><table><tbody>
            <tr><th>Country</th><td>{{ $agency->country_code ?: '—' }}</td><th>Contact</th><td>{{ $agency->contact_email ?: '—' }}</td></tr>
            <tr><th>Created</th><td>{{ $agency->created_at }}</td><th>Wallet</th><td>{{ $wallet ? '#'.$wallet->id.' · '.$wallet->status : 'Not provisioned' }}</td></tr>
        </tbody></table></div>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Agency members</h2><p class="subtle">Membership and host status are read from the agency and host records.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Member</th><th>Role</th><th>Membership</th><th>Host</th><th>Joined</th><th>Left</th></tr></thead><tbody>
            @forelse($members as $member)
                <tr><td>@if($member->host_status)<a href="{{ route('admin.hosts.show', $member->user_id) }}">&#64;{{ $member->username }} · #{{ $member->user_id }}</a>@else&#64;{{ $member->username }} · #{{ $member->user_id }}@endif</td><td>{{ $member->member_role }}</td><td><span class="badge {{ $member->status }}">{{ $member->status }}</span></td><td>{{ $member->host_status ?: '—' }}</td><td>{{ $member->joined_at ?: '—' }}</td><td>{{ $member->left_at ?: '—' }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">No agency members are recorded.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="table-footer"><span>{{ $members->total() }} members</span>{{ $members->links('admin.partials.pagination') }}</div>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Commission history</h2><p class="subtle">Commission amounts and basis points are immutable snapshots from the Phase 01 ledger design.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Recorded</th><th>Host</th><th>Source</th><th>Commission rate</th><th>Amount</th><th>Transaction</th></tr></thead><tbody>
            @forelse($earnings as $earning)
                <tr><td>{{ $earning->created_at }}</td><td><a href="{{ route('admin.hosts.show', $earning->host_user_id) }}">&#64;{{ $earning->host_username }}</a></td><td>{{ $earning->source_type }} #{{ $earning->source_id }}</td><td>{{ number_format($earning->commission_bps / 100, 2) }}%</td><td>{{ number_format($earning->amount_coins) }} COIN</td><td>#{{ $earning->host_earning_id }} · {{ $earning->transaction_status }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">No commissions are recorded.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="table-footer"><span>{{ $earnings->total() }} commissions</span>{{ $earnings->links('admin.partials.pagination') }}</div>
    </section>
@endsection
