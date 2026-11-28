@extends('admin.layout', ['title' => 'Notifications'])
@section('content')
<div class="page-head"><div><div class="eyebrow">Audience messaging</div><h1>Notifications</h1><p>Compose a user notice; in-app and push delivery follow each account's preferences.</p></div></div>
<section class="panel table-panel"><div class="table-toolbar"><div><h2>Compose notification</h2><p class="subtle">FCM push needs valid Firebase credentials. In-app delivery is stored per user.</p></div></div>
    <form class="stack-form" method="post" action="{{ route('admin.notifications.send') }}" data-confirm="Queue this notification for the selected audience?">@csrf
        <div class="form-row">
            <div class="form-field"><label for="audience">Audience</label><select class="select" id="audience" name="audience"><option value="single_user">One active user</option><option value="all_active">All active users</option><option value="active_hosts">Active hosts</option><option value="country">Users in a country</option></select></div>
            <div class="form-field"><label for="notify-user">User</label><select class="select" id="notify-user" name="user_id"><option value="">Choose a user</option>@foreach($users as $user)<option value="{{ $user->id }}">&#64;{{ $user->username }} · #{{ $user->id }}</option>@endforeach</select><small class="subtle">The current dropdown includes the latest 200 active users.</small></div>
            <div class="form-field"><label for="notify-country">Country</label><select class="select" id="notify-country" name="country_code"><option value="">Choose a country</option>@foreach($countries as $country)<option value="{{ $country }}">{{ $country }}</option>@endforeach</select></div>
            <div class="form-field"><label for="notify-title">Title</label><input class="field" id="notify-title" name="title" maxlength="160" required></div>
            <div class="form-field"><label for="notify-body">Message</label><textarea class="textarea" id="notify-body" name="body" maxlength="1000" required></textarea></div>
        </div>
        <div><button class="btn btn-primary" type="submit">Queue notification</button></div>
    </form>
</section>
<section class="stat-grid">
    @foreach([['Push attempts', $deliveryStats->total ?? 0], ['Queued / retrying', $deliveryStats->queued ?? 0], ['Accepted by FCM', $deliveryStats->sent ?? 0], ['Failed', $deliveryStats->failed ?? 0], ['Skipped', $deliveryStats->skipped ?? 0]] as [$label, $value])
        <article class="stat-card"><div class="stat-label">{{ $label }}</div><div class="stat-value">{{ number_format((int) $value) }}</div><div class="stat-note">Recorded per registered device</div></article>
    @endforeach
</section>
<section class="panel table-panel"><div class="table-toolbar"><div><h2>Push delivery attempts</h2><p class="subtle">“Accepted by FCM” means the provider accepted the request; it does not confirm display on a device.</p></div>
    <form method="get" action="{{ route('admin.notifications.index') }}"><label class="sr-only" for="delivery-status">Delivery status</label><select class="select" id="delivery-status" name="delivery_status" onchange="this.form.submit()"><option value="">All statuses</option>@foreach(['queued' => 'Queued', 'sent' => 'Accepted by FCM', 'failed' => 'Failed', 'skipped' => 'Skipped'] as $value => $label)<option value="{{ $value }}" @selected(($filters['delivery_status'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></form>
</div><div class="table-wrap"><table><thead><tr><th>ID</th><th>User / device</th><th>Message</th><th>Status</th><th>Attempts</th><th>Queued</th><th>Last attempt</th><th>Accepted</th><th>Error code</th></tr></thead><tbody>
@forelse($deliveryAttempts as $delivery)<tr><td>#{{ $delivery->id }}</td><td>&#64;{{ $delivery->username }} · #{{ $delivery->user_id }}<br><span class="subtle">{{ $delivery->platform ?: 'Device removed' }}</span></td><td>{{ $delivery->notification_title ?: 'Push-only notification' }}</td><td><span class="badge {{ $delivery->status }}">{{ $delivery->status === 'sent' ? 'Accepted by FCM' : ucfirst($delivery->status) }}</span></td><td>{{ $delivery->attempt_count }}</td><td>{{ $delivery->queued_at }}</td><td>{{ $delivery->attempted_at ?: '—' }}</td><td>{{ $delivery->delivered_at ?: '—' }}</td><td>{{ $delivery->last_error_code ?: '—' }}</td></tr>@empty<tr><td colspan="9" class="empty">No push delivery attempts have been queued.</td></tr>@endforelse
</tbody></table></div><div class="table-footer"><span>{{ $deliveryAttempts->total() }} delivery attempts</span>{{ $deliveryAttempts->links('admin.partials.pagination') }}</div></section>
<section class="panel table-panel"><div class="table-toolbar"><div><h2>Recent user notifications</h2><p class="subtle">Rows are actual notifications from the shared inbox table.</p></div></div><div class="table-wrap"><table><thead><tr><th>ID</th><th>User</th><th>Type</th><th>Title</th><th>Message</th><th>Read</th><th>Created</th></tr></thead><tbody>
@forelse($notifications as $notification)<tr><td>#{{ $notification->id }}</td><td>&#64;{{ $notification->username }} · #{{ $notification->user_id }}</td><td>{{ $notification->notification_type }}</td><td>{{ $notification->title }}</td><td>{{ $notification->body }}</td><td>{{ $notification->read_at ? 'Read' : 'Unread' }}</td><td>{{ $notification->created_at }}</td></tr>@empty<tr><td colspan="7" class="empty">No notifications have been delivered.</td></tr>@endforelse
</tbody></table></div><div class="table-footer"><span>{{ $notifications->total() }} notifications</span>{{ $notifications->links('admin.partials.pagination') }}</div></section>
<script>
const audience = document.getElementById('audience');
const user = document.getElementById('notify-user');
const country = document.getElementById('notify-country');
const syncAudience = () => {
    user.required = audience.value === 'single_user'; user.disabled = audience.value !== 'single_user';
    country.required = audience.value === 'country'; country.disabled = audience.value !== 'country';
};
audience.addEventListener('change', syncAudience); syncAudience();
</script>
@endsection
