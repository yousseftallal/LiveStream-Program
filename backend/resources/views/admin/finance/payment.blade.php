@extends('admin.layout', ['title' => 'Payment detail'])
@section('content')
<div class="page-head"><div><div class="eyebrow">Finance investigation</div><h1>Payment #{{ $payment->id }}</h1><p>Order {{ $payment->public_order_id }} · user &#64;{{ $payment->username }} (#{{ $payment->user_id }})</p></div><a class="btn btn-soft" href="{{ route('admin.finance.index') }}">Back to finance</a></div>
<section class="stat-grid">
    @foreach([['Payment state', $payment->status], ['Order state', $payment->order_status], ['Amount', number_format((float) $payment->amount, 2).' '.$payment->currency_code], ['Coin issuance', number_format((int) $payment->coin_amount + (int) $payment->bonus_coin_amount).' COIN']] as [$label, $value])
        <article class="stat-card"><div class="stat-label">{{ $label }}</div><div class="stat-value">{{ $value }}</div><div class="stat-note">Database record</div></article>
    @endforeach
</section>
<section class="panel table-panel"><div class="table-toolbar"><div><h2>Provider and order details</h2><p class="subtle">Raw provider payloads and secrets are intentionally excluded from the dashboard.</p></div></div><div class="table-wrap"><table><tbody>
<tr><th>Provider</th><td>{{ $payment->provider }}</td><th>Provider transaction</th><td>{{ $payment->provider_transaction_id ?: 'Not assigned' }}</td></tr>
<tr><th>Provider order</th><td>{{ $payment->provider_order_id ?: 'Not assigned' }}</td><th>Verified at</th><td>{{ $payment->verified_at ?: 'Not verified' }}</td></tr>
<tr><th>Order price snapshot</th><td>{{ number_format((float) $payment->order_price_amount, 2) }} {{ $payment->order_currency_code }}</td><th>Coin package snapshot</th><td>{{ number_format((int) $payment->coin_amount) }} + {{ number_format((int) $payment->bonus_coin_amount) }} bonus COIN</td></tr>
<tr><th>Created</th><td>{{ $payment->created_at }}</td><th>Paid / fulfilled</th><td>{{ $payment->paid_at ?: '—' }} / {{ $payment->fulfilled_at ?: '—' }}</td></tr>
</tbody></table></div></section>
<section class="panel table-panel"><div class="table-toolbar"><div><h2>Recharge ledger settlement</h2><p class="subtle">Only a verified settlement creates an external issuance ledger entry. A sandbox settlement does not represent received fiat.</p></div></div>
@if($walletTransaction)<p class="text-note">Wallet transaction <a href="{{ route('admin.finance.transactions.show', $walletTransaction->id) }}">#{{ $walletTransaction->id }}</a></p><div class="table-wrap"><table><thead><tr><th>Entry</th><th>Wallet</th><th>Type</th><th>Available delta</th><th>Balance after</th><th>Created</th></tr></thead><tbody>@foreach($ledger as $entry)<tr><td>#{{ $entry->id }}</td><td>{{ $entry->wallet_type }} · @if($entry->user_id) user #{{ $entry->user_id }} @else platform @endif</td><td>{{ $entry->entry_type }}</td><td>{{ $entry->available_delta > 0 ? '+' : '' }}{{ number_format($entry->available_delta) }} {{ $entry->unit_code }}</td><td>{{ number_format($entry->available_balance_after) }}</td><td>{{ $entry->created_at }}</td></tr>@endforeach</tbody></table></div>
@else<p class="empty">This payment has no posted recharge issuance.</p>@endif
</section>
@endsection
