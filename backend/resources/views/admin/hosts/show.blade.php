@extends('admin.layout', ['title' => 'Host detail'])

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Creator operations</div>
            <h1>{{ $host->display_name ?: '@'.$host->username }}</h1>
            <p>Host #{{ $host->user_id }} · Account {{ $host->account_status }}</p>
        </div>
        <a class="btn btn-soft" href="{{ route('admin.hosts.index') }}">Back to hosts</a>
    </div>

    <section class="panel">
        <div class="stats-grid">
            <div class="stat-card"><span>Host status</span><strong>{{ $host->host_status }}</strong></div>
            <div class="stat-card"><span>Revenue share</span><strong>{{ number_format($host->revenue_share_bps / 100, 2) }}%</strong></div>
            <div class="stat-card"><span>Available / held</span><strong>{{ number_format($host->available_balance ?? 0) }} / {{ number_format($host->held_balance ?? 0) }} COIN</strong></div>
            <div class="stat-card"><span>Agency</span><strong>{{ $host->agency_name ?: 'Independent' }}</strong></div>
        </div>
        <div class="table-toolbar">
            <div><h2>Host controls</h2><p class="subtle">Changing to a non-active status ends the host’s live rooms and group rooms.</p></div>
        </div>
        <form class="inline-form" method="post" action="{{ route('admin.hosts.status', $host->user_id) }}" data-confirm="Change host status and close rooms if non-active?">
            @csrf
            <select class="select" name="host_status" aria-label="Host status">
                <option value="active" @selected($host->host_status === 'active')>Active</option>
                <option value="paused" @selected($host->host_status === 'paused')>Paused</option>
                <option value="terminated" @selected($host->host_status === 'terminated')>Terminated</option>
            </select>
            <input class="field" name="reason" placeholder="Reason required" maxlength="1000" required>
            <button class="btn btn-soft" type="submit">Update status</button>
        </form>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Application history</h2><p class="subtle">The latest application record is shown without exposing submitted document payloads.</p></div></div>
        @if($application)
            <div class="table-wrap"><table><tbody>
                <tr><th>Application</th><td>#{{ $application->id }}</td><th>Status</th><td><span class="badge {{ $application->status }}">{{ $application->status }}</span></td></tr>
                <tr><th>Legal name</th><td>{{ $application->legal_name }}</td><th>Country</th><td>{{ $application->country_code }}</td></tr>
                <tr><th>Submitted</th><td>{{ $application->submitted_at }}</td><th>Reviewed</th><td>{{ $application->reviewed_at ?: '—' }}</td></tr>
                <tr><th>Review note</th><td colspan="3">{{ $application->review_note ?: '—' }}</td></tr>
            </tbody></table></div>
        @else
            <div class="empty">No host application is recorded for this profile.</div>
        @endif
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Earnings ledger summary</h2><p class="subtle">Each row references an immutable wallet transaction and the stored split.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Earned</th><th>Source</th><th>Gross</th><th>Host</th><th>Agency</th><th>Platform</th><th>Transaction</th></tr></thead><tbody>
            @forelse($earnings as $earning)
                <tr><td>{{ $earning->earned_at }}</td><td>{{ $earning->source_type }} #{{ $earning->source_id }}</td><td>{{ number_format($earning->gross_coins) }}</td><td>{{ number_format($earning->host_coins) }}</td><td>{{ number_format($earning->agency_coins) }}</td><td>{{ number_format($earning->platform_coins) }}</td><td>#{{ $earning->transaction_id }} · {{ $earning->transaction_status }}</td></tr>
            @empty
                <tr><td colspan="7" class="empty">No host earnings are recorded.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="table-footer"><span>{{ $earnings->total() }} earnings</span>{{ $earnings->links('admin.partials.pagination') }}</div>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Live room history</h2><p class="subtle">Room activity is read from the production live-room records.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Room</th><th>Status</th><th>Viewers</th><th>Peak</th><th>Started</th><th>Ended</th></tr></thead><tbody>
            @forelse($rooms as $room)
                <tr><td><a href="{{ route('admin.live-rooms.show', $room->id) }}">{{ $room->title ?: 'Untitled room' }} · #{{ $room->id }}</a></td><td><span class="badge {{ $room->status }}">{{ $room->status }}</span></td><td>{{ number_format($room->current_viewer_count) }}</td><td>{{ number_format($room->peak_viewer_count) }}</td><td>{{ $room->started_at ?: '—' }}</td><td>{{ $room->ended_at ?: '—' }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">No live rooms are recorded.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="table-footer"><span>{{ $rooms->total() }} rooms</span>{{ $rooms->links('admin.partials.pagination') }}</div>
    </section>
@endsection
