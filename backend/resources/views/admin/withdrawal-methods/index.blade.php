@extends('admin.layout', ['title' => 'Payout methods'])

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Finance controls</div>
            <h1>Payout methods</h1>
            <p>Verify ownership before hosts can request a withdrawal. Account details are encrypted and are not shown here.</p>
        </div>
        <span class="badge pending">{{ $methods->total() }} records</span>
    </div>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Verification queue</h2><p class="subtle">Confirm account ownership through the approved operational process before verifying.</p></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>User</th><th>Method</th><th>Provider</th><th>Account holder</th><th>Default</th><th>Status</th><th>Submitted</th><th>Review</th></tr></thead>
                <tbody>
                @forelse($methods as $method)
                    <tr>
                        <td>&#64;{{ $method->username }} <small class="subtle">#{{ $method->user_id }}</small></td>
                        <td>{{ str_replace('_', ' ', $method->method_type) }}</td>
                        <td>{{ $method->provider }}</td>
                        <td>{{ $method->account_holder_name }}</td>
                        <td>{{ $method->is_default ? 'Yes' : 'No' }}</td>
                        <td><span class="badge {{ $method->status }}">{{ $method->status }}</span></td>
                        <td>{{ $method->created_at }}</td>
                        <td>
                            @if($method->status === 'pending')
                                <form class="inline-form" method="post" action="{{ route('admin.withdrawal-methods.review', $method->id) }}" data-confirm="Verify this payout method after checking ownership?">
                                    @csrf<input type="hidden" name="decision" value="verified"><input type="hidden" name="review_note" value="Ownership verified"><button class="btn btn-success btn-xs" type="submit">Verify</button>
                                </form>
                                <form class="inline-form" method="post" action="{{ route('admin.withdrawal-methods.review', $method->id) }}" data-confirm="Reject this payout method?">
                                    @csrf<input type="hidden" name="decision" value="rejected"><input type="hidden" name="review_note" value="Ownership could not be verified"><button class="btn btn-danger btn-xs" type="submit">Reject</button>
                                </form>
                            @else
                                <span class="text-note">Reviewed</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty">No payout methods have been submitted.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-footer"><span>Showing {{ $methods->firstItem() ?? 0 }}–{{ $methods->lastItem() ?? 0 }} of {{ $methods->total() }}</span>{{ $methods->links('admin.partials.pagination') }}</div>
    </section>
@endsection
