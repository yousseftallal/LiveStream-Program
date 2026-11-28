@extends('admin.layout', ['title' => 'Agencies'])

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Partner operations</div>
            <h1>Agencies</h1>
            <p>Approve agency applications and review host membership requests.</p>
        </div>
    </div>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Agency applications</h2><p class="subtle">Approval activates the owner's pending membership.</p></div><form class="filters" method="get" action="{{ route('admin.agencies.index') }}"><input class="field" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Agency, owner, code or email" aria-label="Search agencies"><select class="select" name="status"><option value="">All agency states</option>@foreach(['pending','active','suspended','closed'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select><button class="btn btn-soft" type="submit">Filter</button></form></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Agency</th><th>Owner</th><th>Country</th><th>Contact</th><th>Members</th><th>Commission earned</th><th>Available wallet</th><th>Created</th><th>Status / review</th></tr></thead>
                <tbody>
                @forelse($agencies as $agency)
                    <tr>
                        <td><a href="{{ route('admin.agencies.show', $agency->id) }}"><strong>{{ $agency->name }}</strong></a><small class="subtle">{{ $agency->code }}</small></td>
                        <td>&#64;{{ $agency->owner_username }}</td>
                        <td>{{ $agency->country_code ?: '—' }}</td>
                        <td>{{ $agency->contact_email ?: '—' }}</td>
                        <td>{{ $agency->active_member_count }}</td>
                        <td>{{ number_format($agency->commission_total_coins) }} COIN</td>
                        <td>{{ number_format($agency->available_earnings_coins) }} COIN</td>
                        <td>{{ $agency->created_at }}</td>
                        <td>
                            @if($agency->status === 'pending')
                                <form class="inline-form" method="post" action="{{ route('admin.agencies.review', $agency->id) }}" data-confirm="Approve this agency application?">
                                    @csrf<input type="hidden" name="decision" value="approved"><input type="hidden" name="review_note" value="Agency requirements verified"><button class="btn btn-success btn-xs" type="submit">Approve</button>
                                </form>
                                <form class="inline-form" method="post" action="{{ route('admin.agencies.review', $agency->id) }}" data-confirm="Reject and close this agency application?">
                                    @csrf<input type="hidden" name="decision" value="rejected"><input type="hidden" name="review_note" value="Agency requirements not met"><button class="btn btn-danger btn-xs" type="submit">Reject</button>
                                </form>
                            @else
                                <span class="badge {{ $agency->status }}">{{ $agency->status }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9"><div class="empty">No agency applications.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-footer"><span>{{ $agencies->total() }} agencies</span>{{ $agencies->links('admin.partials.pagination') }}</div>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Host membership requests</h2><p class="subtle">Only active agencies can accept new members.</p></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Host</th><th>Agency</th><th>Requested</th><th>Review</th></tr></thead>
                <tbody>
                @forelse($members as $member)
                    <tr>
                        <td>&#64;{{ $member->username }} <small class="subtle">#{{ $member->user_id }}</small></td>
                        <td>{{ $member->agency_name }}</td>
                        <td>{{ $member->created_at }}</td>
                        <td>
                            <form class="inline-form" method="post" action="{{ route('admin.agencies.members.review', $member->id) }}" data-confirm="Approve this host's agency membership?">
                                @csrf<input type="hidden" name="decision" value="approved"><input type="hidden" name="review_note" value="Membership approved"><button class="btn btn-success btn-xs" type="submit">Approve</button>
                            </form>
                            <form class="inline-form" method="post" action="{{ route('admin.agencies.members.review', $member->id) }}" data-confirm="Reject this host's agency membership?">
                                @csrf<input type="hidden" name="decision" value="rejected"><input type="hidden" name="review_note" value="Membership rejected"><button class="btn btn-danger btn-xs" type="submit">Reject</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4"><div class="empty">No pending membership requests.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-footer"><span>{{ $members->total() }} pending requests</span>{{ $members->links('admin.partials.pagination') }}</div>
    </section>
@endsection
