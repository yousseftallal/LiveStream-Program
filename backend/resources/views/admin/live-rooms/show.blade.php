@extends('admin.layout', ['title' => 'Live room detail'])
@section('content')
<div class="page-head">
    <div><div class="eyebrow">Broadcast operations</div><h1>{{ $room->title }}</h1><p>Room #{{ $room->id }} · hosted by &#64;{{ $room->host_username }} (#{{ $room->host_user_id }})</p></div>
    <a class="btn btn-soft" href="{{ route('admin.live-rooms.index') }}">Back to rooms</a>
</div>
<section class="stat-grid">
    @foreach([['Status', $room->status], ['Current viewers', number_format($room->current_viewer_count)], ['Peak viewers', number_format($room->peak_viewer_count)], ['Viewer samples', number_format($statistics->viewer_samples)], ['Unique viewer samples', number_format($statistics->unique_viewer_samples)], ['Messages', number_format($statistics->messages)], ['Gift value', number_format($statistics->gifts_coin_value).' COIN'], ['Watch time', number_format((int) floor($statistics->watch_seconds / 60)).' min']] as [$label, $value])
        <article class="stat-card"><div class="stat-label">{{ $label }}</div><div class="stat-value">{{ $value }}</div><div class="stat-note">{{ $label === 'Unique viewer samples' ? 'Summed hourly/daily buckets' : 'From stored room records' }}</div></article>
    @endforeach
</section>
<section class="panel table-panel">
    <div class="table-toolbar"><div><h2>Room details</h2><p class="subtle">Provider credentials, room secrets and provider metadata are not shown.</p></div><span class="badge {{ $room->status }}">{{ $room->status }}</span></div>
    <div class="table-wrap"><table><tbody>
        <tr><th>Host</th><td>{{ $room->host_display_name ?: $room->host_username }} · &#64;{{ $room->host_username }}</td><th>Category</th><td>{{ $room->category_name ?: 'Uncategorized' }}</td></tr>
        <tr><th>Provider</th><td>{{ $room->provider }}</td><th>Visibility</th><td>{{ $room->visibility }}</td></tr>
        <tr><th>Started</th><td>{{ $room->started_at ?: 'Not started' }}</td><th>Ended</th><td>{{ $room->ended_at ?: 'Still open' }}</td></tr>
    </tbody></table></div>
    @if(in_array($room->status, ['scheduled', 'live'], true) && auth('admin')->user()->hasPermission('moderation.actions.create'))
        <form class="stack-form" method="post" action="{{ route('admin.live-rooms.moderate', $room->id) }}" data-confirm="End or suspend this room? A live provider room will be terminated first.">
            @csrf<div class="form-row"><div class="form-field"><label for="room-action">Action</label><select class="select" id="room-action" name="action"><option value="end">End room</option><option value="suspend">Suspend room</option></select></div>
            <div class="form-field"><label for="room-reason">Reason</label><input class="field" id="room-reason" name="reason" minlength="8" maxlength="1000" required></div></div><button class="btn btn-danger" type="submit">Apply moderation</button>
        </form>
    @endif
</section>
<section class="panel table-panel">
    <div class="table-toolbar"><div><h2>Active speakers and participants</h2><p class="subtle">{{ $participants->count() }} currently active.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>User</th><th>Role</th><th>Joined</th></tr></thead><tbody>
        @forelse($participants as $participant)<tr><td>&#64;{{ $participant->username }} · #{{ $participant->user_id }}</td><td>{{ $participant->role }}</td><td>{{ $participant->joined_at }}</td></tr>
        @empty<tr><td colspan="3" class="empty">No active participants.</td></tr>@endforelse
    </tbody></table></div>
</section>
<section class="panel table-panel">
    <div class="table-toolbar"><div><h2>Audience sessions</h2><p class="subtle">Viewer session IDs are shown for support tracing; tokens are not stored here. A LiveKit removal must succeed before the moderation action is recorded.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>Session</th><th>User</th><th>Country</th><th>Joined</th><th>Left</th><th>Watch seconds</th><th>Moderate</th></tr></thead><tbody>
        @forelse($viewers as $viewer)
            <tr>
                <td>{{ $viewer->session_uuid }}</td><td>{{ $viewer->username ? '@'.$viewer->username : ($viewer->user_id ? 'User #'.$viewer->user_id : 'Guest') }}</td>
                <td>{{ $viewer->country_code ?: '—' }}</td><td>{{ $viewer->joined_at }}</td><td>{{ $viewer->left_at ?: 'Active' }}</td><td>{{ $viewer->watch_seconds ?? '—' }}</td>
                <td>
                    @if(!$viewer->left_at && $viewer->user_id && (int) $viewer->user_id !== (int) $room->host_user_id && auth('admin')->user()->hasPermission('moderation.actions.create'))
                        <form class="stack-form" method="post" action="{{ route('admin.live-rooms.viewers.moderate', [$room->id, $viewer->user_id]) }}" data-confirm="Remove or block this viewer? The provider will be asked to disconnect their media session.">
                            @csrf<select class="select" name="action"><option value="kick">Kick once</option><option value="ban">Ban from this room</option></select>
                            <input class="field" name="ban_minutes" type="number" min="1" max="525600" placeholder="Minutes; blank means permanent">
                            <input class="field" name="reason" minlength="8" maxlength="1000" placeholder="Reason" required><button class="btn btn-danger" type="submit">Apply</button>
                        </form>
                    @else{{ $viewer->user_id ? '—' : 'Guest session' }}@endif
                </td>
            </tr>
        @empty<tr><td colspan="7" class="empty">No audience sessions.</td></tr>@endforelse
    </tbody></table></div>
    <div class="table-footer"><span>Viewer sessions {{ $viewers->firstItem() ?? 0 }}–{{ $viewers->lastItem() ?? 0 }} of {{ $viewers->total() }}</span>{{ $viewers->links('admin.partials.pagination') }}</div>
</section>
<section class="panel table-panel">
    <div class="table-toolbar"><div><h2>Room bans</h2><p class="subtle">Expired bans no longer block joins. Lifting a ban lets the viewer request a fresh room token.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>User</th><th>Reason</th><th>Issued by</th><th>Expires</th><th>Created</th><th>Action</th></tr></thead><tbody>
        @forelse($viewerBans as $ban)
            <tr><td>&#64;{{ $ban->username }} · #{{ $ban->user_id }}</td><td>{{ $ban->reason }}</td><td>{{ $ban->admin_name ?: 'Admin' }}</td><td>{{ $ban->banned_until ?: 'Permanent' }}</td><td>{{ $ban->created_at }}</td>
                <td>@if(auth('admin')->user()->hasPermission('moderation.actions.create'))<form method="post" action="{{ route('admin.live-rooms.viewers.moderate', [$room->id, $ban->user_id]) }}" data-confirm="Lift this room ban?">@csrf<input type="hidden" name="action" value="unban"><input type="hidden" name="reason" value="Room ban lifted after admin review."><button class="btn btn-soft" type="submit">Lift ban</button></form>@else—@endif</td>
            </tr>
        @empty<tr><td colspan="6" class="empty">No room bans are recorded.</td></tr>@endforelse
    </tbody></table></div>
</section>
<section class="panel table-panel">
    <div class="table-toolbar"><div><h2>Co-hosts and moderators</h2></div></div>
    <div class="table-wrap"><table><thead><tr><th>User</th><th>Role</th><th>Joined / appointed</th><th>Left</th></tr></thead><tbody>
        @foreach($cohosts as $host)<tr><td>&#64;{{ $host->username }} · #{{ $host->id }}</td><td>{{ $host->host_role }}</td><td>{{ $host->joined_at }}</td><td>{{ $host->left_at ?: '—' }}</td></tr>@endforeach
        @foreach($moderators as $moderator)<tr><td>&#64;{{ $moderator->username }} · #{{ $moderator->user_id }}</td><td>Moderator</td><td>{{ $moderator->created_at }}</td><td>—</td></tr>@endforeach
        @if($cohosts->isEmpty() && $moderators->isEmpty())<tr><td colspan="4" class="empty">No co-hosts or moderators are assigned.</td></tr>@endif
    </tbody></table></div>
</section>
<section class="panel table-panel">
    <div class="table-toolbar"><div><h2>Room events and moderation history</h2></div></div>
    <div class="table-wrap"><table><thead><tr><th>Time</th><th>Record</th><th>Action</th><th>Details</th></tr></thead><tbody>
        @foreach($events as $event)<tr><td>{{ $event->occurred_at }}</td><td>Room event</td><td>{{ $event->event_type }}</td><td>{{ $event->payload }}</td></tr>@endforeach
        @foreach($moderationActions as $action)<tr><td>{{ $action->created_at }}</td><td>{{ $action->admin_name ?: 'Admin' }}</td><td>{{ $action->action_type }}</td><td>{{ $action->reason }} @if($action->metadata) · {{ $action->metadata }} @endif</td></tr>@endforeach
        @if($events->isEmpty() && $moderationActions->isEmpty())<tr><td colspan="4" class="empty">No room events or moderation actions are recorded.</td></tr>@endif
    </tbody></table></div>
</section>
@endsection
