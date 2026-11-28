@extends('admin.layout', ['title' => 'Wallet transaction'])
@section('content')
<div class="page-head"><div><div class="eyebrow">Immutable financial record</div><h1>Transaction #{{ $transaction->id }}</h1><p>{{ $transaction->operation_type }} · {{ $transaction->unit_code }}</p></div><a class="btn btn-soft" href="{{ route('admin.finance.index') }}">Back to finance</a></div>
<section class="stat-grid">
    @foreach([['Status', $transaction->status], ['Actor', $transaction->actor_username ? '@'.$transaction->actor_username : ($transaction->actor_admin_name ?: 'System')], ['Reference', ($transaction->reference_type ?: '—').' '.($transaction->reference_id ?: '')], ['Idempotency key', $transaction->idempotency_key]] as [$label, $value])
        <article class="stat-card"><div class="stat-label">{{ $label }}</div><div class="stat-value">{{ $value }}</div><div class="stat-note">{{ $label === 'Idempotency key' ? 'Retry protection' : 'Transaction record' }}</div></article>
    @endforeach
</section>
<section class="panel table-panel"><div class="table-toolbar"><div><h2>Ledger lines</h2><p class="subtle">Posted ledger records are immutable. Corrections must use a separately authorized compensating transaction.</p></div></div><div class="table-wrap"><table><thead><tr><th>Line</th><th>Wallet</th><th>Owner</th><th>Entry type</th><th>Available delta</th><th>Held delta</th><th>Available after</th><th>Held after</th></tr></thead><tbody>
@forelse($ledger as $entry)<tr><td>{{ $entry->line_number }} · #{{ $entry->id }}</td><td>{{ $entry->wallet_type }}@if($entry->account_code) · {{ $entry->account_code }}@endif</td><td>{{ $entry->username ? '@'.$entry->username : ($entry->user_id ? 'User #'.$entry->user_id : 'Platform') }}</td><td>{{ $entry->entry_type }}</td><td>{{ $entry->available_delta > 0 ? '+' : '' }}{{ number_format($entry->available_delta) }} {{ $entry->unit_code }}</td><td>{{ $entry->held_delta > 0 ? '+' : '' }}{{ number_format($entry->held_delta) }}</td><td>{{ number_format($entry->available_balance_after) }}</td><td>{{ number_format($entry->held_balance_after) }}</td></tr>@empty<tr><td colspan="8" class="empty">This transaction has no ledger lines.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
