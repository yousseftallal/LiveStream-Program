@extends('admin.layout', ['title' => 'Group room detail'])

@section('content')
    <div class="page-head">
        <div><div class="eyebrow">Audio and video rooms</div><h1>{{ $room->title }}</h1><p>Room #{{ $room->id }} · Owner &#64;{{ $room->owner_username }} · {{ $room->room_type }} via {{ $room->provider }}</p></div>
        <a class="btn btn-soft" href="{{ route('admin.group-rooms.index') }}">Back to rooms</a>
    </div>

    <section class="panel">
        <div class="stats-grid">
            <div class="stat-card"><span>Status</span><strong>{{ $room->status }}</strong></div>
            <div class="stat-card"><span>Active participants</span><strong>{{ number_format($activeParticipantCount) }} / {{ number_format($room->max_participants) }}</strong></div>
            <div class="stat-card"><span>Visibility</span><strong>{{ $room->is_public ? 'Public' : 'Private' }}</strong></div>
            <div class="stat-card"><span>Started</span><strong>{{ $room->started_at ?: '—' }}</strong></div>
        </div>
        @if($room->status === 'live')
            <form class="inline-form" method="post" action="{{ route('admin.group-rooms.moderate', $room->id) }}" data-confirm="Close this group room and clear its active seats?">
                @csrf
                <select class="select" name="action" aria-label="Moderation action"><option value="end">End room</option><option value="suspend">Suspend room</option></select>
                <input class="field" name="reason" placeholder="Reason required" maxlength="1000" required>
                <button class="btn btn-danger" type="submit">Moderate room</button>
            </form>
        @endif
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Seats</h2><p class="subtle">Current seat assignment and media permissions.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Seat</th><th>Participant</th><th>Microphone</th><th>Camera</th><th>Assigned</th></tr></thead><tbody>
            @forelse($seats as $seat)
                <tr><td>{{ $seat->seat_number }}</td><td>{{ $seat->username ? '@'.$seat->username.' · #'.$seat->user_id : 'Empty' }}</td><td>{{ $seat->microphone_enabled ? 'Enabled' : 'Disabled' }}</td><td>{{ $seat->camera_enabled ? 'Enabled' : 'Disabled' }}</td><td>{{ $seat->assigned_at ?: '—' }}</td></tr>
            @empty
                <tr><td colspan="5" class="empty">No room seats are configured.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Participants</h2><p class="subtle">Participation history, media state, and audited provider removal.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>User</th><th>Joined</th><th>Left</th><th>Microphone muted</th><th>Camera</th><th>Moderate</th></tr></thead><tbody>
            @forelse($participants as $participant)
                <tr><td>&#64;{{ $participant->username }} · #{{ $participant->user_id }}</td><td>{{ $participant->joined_at }}</td><td>{{ $participant->left_at ?: 'In room' }}</td><td>{{ $participant->microphone_muted ? 'Yes' : 'No' }}</td><td>{{ $participant->camera_enabled ? 'Enabled' : 'Disabled' }}</td><td>
                    @if(!$participant->left_at && (int) $participant->user_id !== (int) $room->owner_user_id && auth('admin')->user()->hasPermission('moderation.actions.create'))
                        <form class="stack-form" method="post" action="{{ route('admin.group-rooms.participants.moderate', [$room->id, $participant->user_id]) }}" data-confirm="Apply this moderation action to the participant's media session?">
                            @csrf<select class="select" name="action"><option value="kick">Kick once</option><option value="ban">Ban from this room</option>@if($participant->microphone_muted)<option value="unmute">Unmute microphone</option>@else<option value="mute">Mute microphone</option>@endif</select>
                            <input class="field" name="ban_minutes" type="number" min="1" max="525600" placeholder="Minutes; blank means permanent">
                            <input class="field" name="reason" minlength="8" maxlength="1000" placeholder="Reason" required><button class="btn btn-danger" type="submit">Apply</button>
                        </form>
                    @else—@endif
                </td></tr>
            @empty
                <tr><td colspan="6" class="empty">No participant history is recorded.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="table-footer"><span>{{ $participants->total() }} participants</span>{{ $participants->links('admin.partials.pagination') }}</div>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Participant bans</h2><p class="subtle">Expired bans no longer block joins. Lifting a ban lets the user request a fresh room token.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>User</th><th>Reason</th><th>Issued by</th><th>Expires</th><th>Created</th><th>Action</th></tr></thead><tbody>
            @forelse($participantBans as $ban)
                <tr><td>&#64;{{ $ban->username }} · #{{ $ban->user_id }}</td><td>{{ $ban->reason }}</td><td>{{ $ban->admin_name ?: 'Admin' }}</td><td>{{ $ban->banned_until ?: 'Permanent' }}</td><td>{{ $ban->created_at }}</td>
                    <td>@if(auth('admin')->user()->hasPermission('moderation.actions.create'))<form method="post" action="{{ route('admin.group-rooms.participants.moderate', [$room->id, $ban->user_id]) }}" data-confirm="Lift this group room ban?">@csrf<input type="hidden" name="action" value="unban"><input type="hidden" name="reason" value="Group room ban lifted after admin review."><button class="btn btn-soft" type="submit">Lift ban</button></form>@else—@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">No participant bans are recorded.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Room roles</h2><p class="subtle">Moderator, speaker, and listener grants from the room role table.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>User</th><th>Role</th><th>Granted by user</th><th>Expires</th></tr></thead><tbody>
            @forelse($roles as $role)
                <tr><td>&#64;{{ $role->username }} · #{{ $role->user_id }}</td><td>{{ $role->role }}</td><td>#{{ $role->granted_by }}</td><td>{{ $role->expires_at ?: 'No expiry' }}</td></tr>
            @empty
                <tr><td colspan="4" class="empty">No room role grants are recorded.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Room event history</h2><p class="subtle">Participant removal is sent to the configured provider; new tokens are refused while a ban is active.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Time</th><th>Event</th><th>Actor</th><th>Payload</th></tr></thead><tbody>
            @forelse($events as $event)
                <tr><td>{{ $event->occurred_at }}</td><td>{{ $event->event_type }}</td><td>{{ $event->username ? '@'.$event->username : 'System / admin' }}</td><td>{{ $event->payload }}</td></tr>
            @empty
                <tr><td colspan="4" class="empty">No room events are recorded.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="table-footer"><span>{{ $events->total() }} events</span>{{ $events->links('admin.partials.pagination') }}</div>
    </section>
@endsection
