@extends('admin.layout', ['title' => 'Host applications'])

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Creator operations</div>
            <h1>Host applications</h1>
            <p>Review identity and experience details before enabling host earnings.</p>
        </div>
        <span class="badge pending">{{ $applications->total() }} records</span>
    </div>

    <section class="panel table-panel">
        <div class="table-toolbar">
            <div><h2>Applications</h2><p class="subtle">Approval creates the host profile and earnings wallet.</p></div>
            <form class="filters" method="get" action="{{ route('admin.hosts.index') }}">
                <input class="field" name="app_q" value="{{ $filters['app_q'] ?? '' }}" maxlength="120" placeholder="Username, display or legal name" aria-label="Search applications">
                <select class="select" name="app_status"><option value="">All application states</option>@foreach(['submitted','under_review','approved','rejected','withdrawn'] as $status)<option value="{{ $status }}" @selected(($filters['app_status'] ?? '') === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>@endforeach</select>
                <button class="btn btn-soft" type="submit">Filter</button>
            </form>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Applicant</th><th>Country</th><th>Legal name</th><th>Experience</th><th>Consent</th><th>Selfie</th><th>Submitted</th><th>Status</th><th>Review</th></tr></thead>
                <tbody>
                @forelse($applications as $application)
                    <tr>
                        <td><div class="person"><span class="person-avatar">{{ mb_strtoupper(mb_substr($application->display_name ?: $application->username, 0, 1)) }}</span><div><strong>{{ $application->display_name ?: $application->username }}</strong><small>&#64;{{ $application->username }} · #{{ $application->user_id }}</small></div></div></td>
                        <td>{{ $application->country_code }}</td>
                        <td>{{ $application->legal_name }}</td>
                        <td>{{ $application->experience_level ?? '—' }}</td>
                        <td>{{ $application->face_consent_recorded ? 'Recorded' : 'Not recorded' }}</td>
                        <td>
                            @if($application->has_identity_photo && auth('admin')->user()->hasPermission('users.manage'))
                                <a class="btn btn-soft btn-xs" href="{{ route('admin.hosts.identity-photo', $application->id) }}" target="_blank" rel="noopener">View selfie</a>
                            @else
                                {{ $application->has_identity_photo ? 'Restricted' : 'Not provided' }}
                            @endif
                        </td>
                        <td>{{ $application->submitted_at }}</td>
                        <td><span class="badge {{ $application->status }}">{{ str_replace('_', ' ', $application->status) }}</span></td>
                        <td>
                            @if(in_array($application->status, ['submitted', 'under_review'], true))
                                <form class="inline-form" method="post" action="{{ route('admin.hosts.review', $application->id) }}" data-confirm="Approve this host application?">
                                    @csrf
                                    <input type="hidden" name="decision" value="approved">
                                    <input class="field" name="review_note" maxlength="1000" placeholder="Review note" aria-label="Approval note">
                                    <button class="btn btn-success btn-xs" type="submit">Approve</button>
                                </form>
                                <form class="inline-form" method="post" action="{{ route('admin.hosts.review', $application->id) }}" data-confirm="Reject this host application?">
                                    @csrf
                                    <input type="hidden" name="decision" value="rejected">
                                    <input type="hidden" name="review_note" value="Rejected by reviewer">
                                    <button class="btn btn-danger btn-xs" type="submit">Reject</button>
                                </form>
                            @else
                                <span class="text-note">{{ $application->review_note ?: 'Reviewed' }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9"><div class="empty">No host applications to review.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-footer"><span>Showing {{ $applications->firstItem() ?? 0 }}–{{ $applications->lastItem() ?? 0 }} of {{ $applications->total() }}</span>{{ $applications->links('admin.partials.pagination') }}</div>
    </section>
    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Host profiles and earnings</h2><p class="subtle">Available and held balances are live wallet values; lifetime host coins sum immutable host_earnings rows.</p></div><form class="filters" method="get" action="{{ route('admin.hosts.index') }}"><input class="field" name="host_q" value="{{ $filters['host_q'] ?? '' }}" maxlength="120" placeholder="Username or user ID" aria-label="Search host profiles"><select class="select" name="host_status"><option value="">All host states</option>@foreach(['active','paused','terminated'] as $status)<option value="{{ $status }}" @selected(($filters['host_status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select><button class="btn btn-soft" type="submit">Filter</button></form><span class="badge active">{{ number_format($hosts->total()) }} hosts</span></div>
        <div class="table-wrap"><table><thead><tr><th>Host</th><th>Status</th><th>Share</th><th>Rooms</th><th>Lifetime earned</th><th>Available / held</th><th>Agency</th><th>Started</th><th>Controls</th></tr></thead><tbody>
        @forelse($hosts as $host)
            <tr><td><a href="{{ route('admin.hosts.show', $host->user_id) }}">&#64;{{ $host->username }} · #{{ $host->user_id }}</a></td><td><span class="badge {{ $host->host_status }}">{{ $host->host_status }}</span></td><td>{{ number_format($host->revenue_share_bps / 100, 2) }}%</td><td>{{ number_format($host->room_count) }}</td><td>{{ number_format($host->lifetime_host_coins) }} COIN</td><td>{{ number_format($host->available_balance ?? 0) }} / {{ number_format($host->held_balance ?? 0) }} COIN</td><td>{{ $host->agency_id ? '#'.$host->agency_id : '—' }}</td><td>{{ $host->started_at ?: '—' }}</td><td>
                <form class="stack-form" method="post" action="{{ route('admin.hosts.status', $host->user_id) }}" data-confirm="Change host status and close rooms if non-active?">@csrf<select class="select" name="host_status"><option value="active" @selected($host->host_status === 'active')>Active</option><option value="paused" @selected($host->host_status === 'paused')>Paused</option><option value="terminated" @selected($host->host_status === 'terminated')>Terminated</option></select><input class="field" name="reason" placeholder="Reason required" maxlength="1000" required><button class="btn btn-soft btn-xs" type="submit">Update host</button></form>
            </td></tr>
        @empty<tr><td colspan="9" class="empty">No approved host profiles.</td></tr>@endforelse
        </tbody></table></div><div class="table-footer"><span>{{ $hosts->total() }} hosts</span>{{ $hosts->links('admin.partials.pagination') }}</div>
    </section>
@endsection
