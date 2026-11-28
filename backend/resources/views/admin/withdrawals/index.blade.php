@extends('admin.layout', ['title' => 'Withdrawals'])
@section('content')
<div class="page-head"><div><div class="eyebrow">Finance review</div><h1>Withdrawal requests</h1><p>Review each request against the held wallet amount and settlement records.</p></div></div>
<section class="panel table-panel">
    <div class="table-toolbar"><h2>Withdrawal queue <span class="subtle">{{ number_format($withdrawals->total()) }} records</span></h2><span class="badge pending">Approval is not disbursement</span></div>
    <div class="table-wrap"><table><thead><tr><th>Request</th><th>Host</th><th>Coin amount</th><th>Fiat snapshot</th><th>State</th><th>Requested</th><th>Action</th></tr></thead><tbody>
    @forelse($withdrawals as $withdrawal)
        <tr>
            <td>{{ $withdrawal->public_request_id }}<small class="subtle">#{{ $withdrawal->id }}</small></td>
            <td>&#64;{{ $withdrawal->username }}<small class="subtle">user #{{ $withdrawal->user_id }}</small></td>
            <td>{{ number_format($withdrawal->coin_amount) }} {{ $withdrawal->unit_code }}</td>
            <td>{{ number_format((float) $withdrawal->fiat_amount, 2) }} {{ $withdrawal->currency_code }}<small class="subtle">fee {{ number_format((float) $withdrawal->fee_amount, 2) }}</small></td>
            <td><span class="badge {{ $withdrawal->status }}">{{ str_replace('_', ' ', $withdrawal->status) }}</span></td>
            <td>{{ \\Illuminate\\Support\\Carbon::parse($withdrawal->requested_at)->diffForHumans() }}</td>
            <td>
                @if(in_array($withdrawal->status, ['requested', 'under_review'], true))
                    <form method="post" action="{{ route('admin.withdrawals.review', $withdrawal->id) }}" class="stack-form" data-confirm="Record this withdrawal decision?">@csrf
                        <select class="select" name="decision"><option value="approved">Approve for settlement</option><option value="rejected">Reject and release hold</option></select>
                        <input class="field" name="review_note" maxlength="1000" placeholder="Required review note" required>
                        <button class="btn btn-primary btn-xs" type="submit">Record decision</button>
                    </form>
                @elseif(in_array($withdrawal->status, ['approved', 'processing'], true))
                    <form method="post" action="{{ route('admin.withdrawals.settle', $withdrawal->id) }}" class="stack-form" data-confirm="Record the payout as completed? Continue only after your payout provider confirms it.">@csrf
                        <input class="field" name="settlement_reference" minlength="4" maxlength="191" placeholder="Verified provider payout reference" required>
                        <input class="field" name="admin_note" maxlength="1000" placeholder="Payout confirmation note" required>
                        <button class="btn btn-primary btn-xs" type="submit">Record paid settlement</button>
                    </form>
                @else
                    <span class="subtle">{{ $withdrawal->review_note ?? 'Reviewed' }}</span>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">No withdrawal requests.</td></tr>
    @endforelse
    </tbody></table></div>
    <div class="table-footer"><span>{{ $withdrawals->total() }} requests</span>{{ $withdrawals->links() }}</div>
</section>
@endsection
