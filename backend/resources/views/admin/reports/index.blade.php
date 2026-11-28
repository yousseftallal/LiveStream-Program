@extends('admin.layout', ['title' => 'User reports'])

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Trust and safety</div>
            <h1>User reports</h1>
            <p>Review reports and record a moderation outcome in the audit trail.</p>
        </div>
        <span class="badge pending">{{ $reports->total() }} records</span>
    </div>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Reports</h2><p class="subtle">Resolving a report records the outcome; it does not suspend an account.</p></div><form class="filters" method="get" action="{{ route('admin.reports.index') }}"><input class="field" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Reporter, user, reason, details" aria-label="Search reports"><select class="select" name="context_type"><option value="">All contexts</option>@foreach(['short_video','profile','post','live_room','message'] as $context)<option value="{{ $context }}" @selected(($filters['context_type'] ?? '') === $context)>{{ str_replace('_',' ',ucfirst($context)) }}</option>@endforeach</select><select class="select" name="status"><option value="">All statuses</option>@foreach(['open','resolved','dismissed'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select><button class="btn btn-soft" type="submit">Filter</button><a class="btn btn-soft" href="{{ route('admin.reports.index') }}">Clear</a></form></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Reporter</th><th>Reported user</th><th>Context</th><th>Reason</th><th>Details</th><th>Created</th><th>Status / action</th></tr></thead>
                <tbody>
                @forelse($reports as $report)
                    <tr>
                        <td>&#64;{{ $report->reporter_username }} <small>#{{ $report->reporter_user_id }}</small></td>
                        <td>&#64;{{ $report->target_username }} <small>#{{ $report->reported_user_id }}</small></td>
                        <td>@if($report->context_type === 'short_video' && $report->context_id)<a href="{{ route('admin.videos.show', $report->context_id) }}">Short video #{{ $report->context_id }}</a>@else{{ $report->context_type ?: 'profile' }} {{ $report->context_id ? '#'.$report->context_id : '' }}@endif</td>
                        <td>{{ str_replace('_', ' ', $report->reason_code) }}</td>
                        <td style="white-space:normal;min-width:220px">{{ $report->details ?: 'No additional details' }}</td>
                        <td>{{ $report->created_at }}</td>
                        <td>
                            @if($report->status === 'open' && auth('admin')->user()->hasPermission('moderation.reports.review'))
                                <form class="inline-form" method="post" action="{{ route('admin.reports.review', $report->id) }}" data-confirm="Resolve this report?">
                                    @csrf
                                    <input type="hidden" name="decision" value="resolved">
                                    <input type="hidden" name="note" value="Reviewed by moderator">
                                    <button class="btn btn-success btn-xs" type="submit">Resolve</button>
                                </form>
                                <form class="inline-form" method="post" action="{{ route('admin.reports.review', $report->id) }}" data-confirm="Dismiss this report?">
                                    @csrf
                                    <input type="hidden" name="decision" value="dismissed">
                                    <input type="hidden" name="note" value="No policy violation found">
                                    <button class="btn btn-soft btn-xs" type="submit">Dismiss</button>
                                </form>
                            @else
                                <span class="badge {{ $report->status }}">{{ $report->status }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty">No reports have been filed.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-footer"><span>Showing {{ $reports->firstItem() ?? 0 }}–{{ $reports->lastItem() ?? 0 }} of {{ $reports->total() }}</span>{{ $reports->links('admin.partials.pagination') }}</div>
    </section>
@endsection
