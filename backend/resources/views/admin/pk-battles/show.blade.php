@extends('admin.layout', ['title' => 'PK battle detail'])

@section('content')
    <div class="page-head">
        <div><div class="eyebrow">Live competition</div><h1>PK battle #{{ $battle->id }}</h1><p>{{ $battle->room_title }} · Room #{{ $battle->room_id }} · Created by &#64;{{ $battle->creator_username }}</p></div>
        <a class="btn btn-soft" href="{{ route('admin.pk-battles.index') }}">Back to battles</a>
    </div>

    <section class="panel">
        <div class="stats-grid">
            <div class="stat-card"><span>Status</span><strong>{{ $battle->status }}</strong></div>
            <div class="stat-card"><span>Duration</span><strong>{{ number_format($battle->duration_seconds) }} seconds</strong></div>
            <div class="stat-card"><span>Winner</span><strong>{{ $battle->winner_username ? '@'.$battle->winner_username : 'Undecided' }}</strong></div>
            <div class="stat-card"><span>Started / ended</span><strong>{{ $battle->starts_at ?: '—' }} / {{ $battle->ends_at ?: '—' }}</strong></div>
        </div>
        @if(in_array($battle->status, ['pending', 'active'], true))
            <form class="inline-form" method="post" action="{{ route('admin.pk-battles.cancel', $battle->id) }}" data-confirm="Cancel this PK battle and record the moderation action?">
                @csrf
                <input class="field" name="reason" placeholder="Reason required" maxlength="1000" required>
                <button class="btn btn-danger" type="submit">Cancel battle</button>
            </form>
        @endif
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Participants and scores</h2><p class="subtle">Scores are server-calculated from the stored PK score rows.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Side</th><th>User</th><th>Room</th><th>Score</th><th>Gift coin value</th><th>Updated</th></tr></thead><tbody>
            @forelse($participants as $participant)
                <tr><td>{{ $participant->side_number }}</td><td>&#64;{{ $participant->username }} · #{{ $participant->user_id }}</td><td>#{{ $participant->room_id }}</td><td>{{ number_format($participant->score ?? 0) }}</td><td>{{ number_format($participant->gift_coin_value ?? 0) }}</td><td>{{ $participant->score_updated_at ?: '—' }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">No battle participants are recorded.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Rewards</h2><p class="subtle">PK rewards and fulfillment state.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>User</th><th>Reward</th><th>Amount</th><th>Granted</th></tr></thead><tbody>
            @forelse($rewards as $reward)
                <tr><td>&#64;{{ $reward->username }}</td><td>{{ $reward->reward_type }}</td><td>{{ number_format($reward->reward_amount) }}</td><td>{{ $reward->granted_at ?: 'Pending' }}</td></tr>
            @empty
                <tr><td colspan="4" class="empty">No rewards are recorded.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Battle events</h2><p class="subtle">Event history is immutable and includes score deltas and provider payloads.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Time</th><th>Event</th><th>Actor</th><th>Score delta</th><th>Payload</th></tr></thead><tbody>
            @forelse($events as $event)
                <tr><td>{{ $event->occurred_at }}</td><td>{{ $event->event_type }}</td><td>{{ $event->username ? '@'.$event->username : 'System / admin' }}</td><td>{{ number_format($event->score_delta) }}</td><td>{{ $event->payload }}</td></tr>
            @empty
                <tr><td colspan="5" class="empty">No battle events are recorded.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="table-footer"><span>{{ $events->total() }} events</span>{{ $events->links('admin.partials.pagination') }}</div>
    </section>
@endsection
