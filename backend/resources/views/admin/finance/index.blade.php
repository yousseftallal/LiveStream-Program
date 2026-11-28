@extends('admin.layout', ['title' => 'Finance'])
@section('content')
<div class="page-head"><div><div class="eyebrow">Financial controls</div><h1>Wallet & payments</h1><p>Database-backed wallet projections, append-only ledger entries, recharge orders, and payment states.</p></div><span class="badge active">Ledger writes: audited services</span></div>
<section class="stat-grid">
    @foreach([['Wallet accounts', $totals['wallets']], ['Ledger lines', $totals['ledger_entries']], ['Recharge orders', $totals['recharge_orders']], ['Captured payments', $totals['captured_payments']]] as [$label, $value])
        <article class="stat-card"><div class="stat-label">{{ $label }}</div><div class="stat-value">{{ number_format($value) }}</div><div class="stat-note">from the Phase 01 database</div></article>
    @endforeach
</section>

<section class="panel table-panel">
    <div class="table-toolbar"><div><h2>Find financial records</h2><p class="subtle">Search payment orders, provider references, wallet owners, or transaction types.</p></div></div>
    <form class="filters" method="get" action="{{ route('admin.finance.index') }}">
        <input class="field" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Username, order, provider reference, transaction" aria-label="Search financial records">
        <select class="select" name="status" aria-label="Payment status"><option value="">All payment states</option>@foreach(['pending','authorized','captured','failed','refunded','disputed'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select>
        <label class="form-field"><span>From</span><input class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
        <label class="form-field"><span>To</span><input class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
        <button class="btn btn-primary" type="submit">Search</button><a class="btn btn-soft" href="{{ route('admin.finance.index') }}">Clear</a>
    </form>
</section>

@if(auth('admin')->user()->hasPermission('finance.adjustments.create'))
<section class="panel table-panel">
    <div class="table-toolbar"><div><h2>Create audited wallet adjustment</h2><p class="subtle">The user wallet and platform treasury receive balanced COIN ledger lines. Credits cannot exceed treasury funds.</p></div></div>
    <form class="filters" method="get" action="{{ route('admin.finance.index') }}"><input class="field" name="wallet_q" value="{{ $filters['wallet_q'] ?? '' }}" maxlength="120" placeholder="Find wallet by username or ID" aria-label="Find wallet"><button class="btn btn-soft" type="submit">Find wallet</button></form>
    <form method="post" action="{{ route('admin.finance.adjustments.store') }}" class="stack-form" data-confirm="Post this balanced financial adjustment?">@csrf
        <div class="form-row">
        <div class="form-field"><label for="adjust-wallet">Target wallet ({{ $wallets->total() }} matches)</label><select class="select" id="adjust-wallet" name="wallet_id" required><option value="">Choose a user wallet</option>@foreach($wallets as $wallet)<option value="{{ $wallet->id }}">#{{ $wallet->id }} · &#64;{{ $wallet->username }} · {{ $wallet->wallet_type }} · {{ number_format($wallet->available_balance) }} {{ $wallet->unit_code }}</option>@endforeach</select></div>
        <div class="form-field"><label for="adjust-amount">Amount</label><input class="field" id="adjust-amount" type="number" name="amount" min="1" max="1000000000" required></div>
        <div class="form-field"><label for="adjust-direction">Direction</label><select class="select" id="adjust-direction" name="direction" required><option value="debit">Debit user wallet</option><option value="credit">Credit from treasury</option></select></div>
        <div class="form-field"><label for="adjust-type">Type</label><select class="select" id="adjust-type" name="adjustment_type" required>@foreach(['correction', 'reversal', 'chargeback', 'support_case', 'other'] as $type)<option value="{{ $type }}">{{ ucfirst(str_replace('_', ' ', $type)) }}</option>@endforeach</select></div>
        <div class="form-field"><label for="adjust-case">Case reference</label><input class="field" id="adjust-case" name="case_reference" maxlength="100"></div>
        <div class="form-field"><label for="adjust-key">Idempotency key</label><input class="field" id="adjust-key" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}" minlength="12" maxlength="128" required></div>
        <div class="form-field"><label for="adjust-reason">Reason</label><textarea class="textarea" id="adjust-reason" name="reason" maxlength="1000" minlength="8" required>{{ old('reason') }}</textarea></div>
        </div>
        <div><button class="btn btn-primary" type="submit">Post ledger adjustment</button></div>
    </form>
    <div class="table-footer"><span>Wallets {{ $wallets->firstItem() ?? 0 }}–{{ $wallets->lastItem() ?? 0 }} of {{ $wallets->total() }}</span>{{ $wallets->links('admin.partials.pagination') }}</div>
</section>
@endif

@if(auth('admin')->user()->hasPermission('settings.manage'))
<section class="panel table-panel">
    <div class="table-toolbar"><div><h2>Recharge packages</h2><p class="subtle">Catalog values apply to future orders only; order snapshots and settled payments stay unchanged.</p></div></div>
    <form method="post" action="{{ route('admin.coin-packages.store') }}" class="stack-form">@csrf
        <div class="form-row">
            <div class="form-field"><label for="package-code">Code</label><input class="field" id="package-code" name="code" maxlength="48" required></div>
            <div class="form-field"><label for="package-name">Display name</label><input class="field" id="package-name" name="display_name" maxlength="100" required></div>
            <div class="form-field"><label for="package-coins">Coins</label><input class="field" id="package-coins" type="number" name="coin_amount" min="1" required></div>
            <div class="form-field"><label for="package-bonus">Bonus coins</label><input class="field" id="package-bonus" type="number" name="bonus_coin_amount" min="0" value="0" required></div>
            <div class="form-field"><label for="package-price">Price</label><input class="field" id="package-price" name="price_amount" inputmode="decimal" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" required></div>
            <div class="form-field"><label for="package-currency">Currency</label><input class="field" id="package-currency" name="currency_code" maxlength="3" pattern="[A-Za-z]{3}" value="USD" required></div>
            <div class="form-field"><label for="package-store-product">Store product ID</label><input class="field" id="package-store-product" name="store_product_id" maxlength="191"></div>
            <div class="form-field"><label for="package-sort">Sort order</label><input class="field" id="package-sort" type="number" name="sort_order" min="0" max="65535" value="0" required></div>
        </div>
        <label class="text-note"><input type="checkbox" name="is_active" value="1" checked> Available to new recharge orders</label>
        <p><button class="btn btn-primary" type="submit">Create recharge package</button></p>
    </form>
    <div class="table-wrap"><table><thead><tr><th>Package</th><th>Coins</th><th>Bonus</th><th>Price</th><th>Store ID</th><th>Catalog update</th></tr></thead><tbody>
    @forelse($packages as $package)<tr><td><strong>{{ $package->display_name }}</strong><small class="subtle">{{ $package->code }} · #{{ $package->id }}</small></td><td>{{ number_format($package->coin_amount) }}</td><td>{{ number_format($package->bonus_coin_amount) }}</td><td>{{ number_format((float) $package->price_amount, 2) }} {{ $package->currency_code }}</td><td>{{ $package->store_product_id ?: '—' }}</td><td><form method="post" action="{{ route('admin.coin-packages.update', $package->id) }}" class="inline-form">@csrf @method('PATCH')<input class="field" name="display_name" value="{{ $package->display_name }}" aria-label="Package display name" maxlength="100" required><input class="field" name="coin_amount" type="number" value="{{ $package->coin_amount }}" aria-label="Coin amount" min="1" required><input class="field" name="bonus_coin_amount" type="number" value="{{ $package->bonus_coin_amount }}" aria-label="Bonus coin amount" min="0" required><input class="field" name="price_amount" value="{{ $package->price_amount }}" aria-label="Price" required><input class="field" name="currency_code" value="{{ $package->currency_code }}" aria-label="Currency" maxlength="3" required><input class="field" name="store_product_id" value="{{ $package->store_product_id }}" aria-label="Store product ID" maxlength="191"><input type="hidden" name="sort_order" value="{{ $package->sort_order }}"><input type="hidden" name="is_active" value="0"><label class="text-note"><input type="checkbox" name="is_active" value="1" @checked($package->is_active)>Active</label><button class="btn btn-soft btn-xs" type="submit">Save</button></form></td></tr>@empty<tr><td colspan="6" class="empty">No recharge packages are configured.</td></tr>@endforelse
    </tbody></table></div>
</section>
@endif

<section class="panel table-panel"><div class="table-toolbar"><div><h2>Recent ledger entries</h2><p class="subtle">Entries are immutable. Corrections use compensating transactions.</p></div></div><div class="table-wrap"><table><thead><tr><th>Entry</th><th>Account</th><th>Transaction</th><th>Actor</th><th>Available delta</th><th>Balance after</th><th>Unit</th><th>Time</th></tr></thead><tbody>
@forelse($ledger as $entry)<tr><td>#{{ $entry->id }}</td><td>{{ $entry->wallet_id }}</td><td><a href="{{ route('admin.finance.transactions.show', $entry->transaction_id) }}">{{ $entry->operation_type }} · #{{ $entry->transaction_id }}</a> <span class="badge {{ $entry->status }}">{{ $entry->status }}</span></td><td>{{ $entry->username ?? 'Admin/system' }}</td><td class="{{ $entry->available_delta < 0 ? 'text-note' : '' }}">{{ $entry->available_delta > 0 ? '+' : '' }}{{ number_format($entry->available_delta) }}</td><td>{{ number_format($entry->available_balance_after) }}</td><td>{{ $entry->unit_code }}</td><td>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->format('M j H:i') }}</td></tr>@empty<tr><td colspan="8" class="empty">No ledger entries match these filters.</td></tr>@endforelse
</tbody></table></div><div class="table-footer"><span>Ledger {{ $ledger->firstItem() ?? 0 }}–{{ $ledger->lastItem() ?? 0 }} of {{ $ledger->total() }}</span>{{ $ledger->links('admin.partials.pagination') }}</div></section>

<section class="panel table-panel"><div class="table-toolbar"><div><h2>Recent wallet adjustments</h2><p class="subtle">Every adjustment links to an admin actor, balanced ledger transaction, reason, and optional case reference.</p></div></div><div class="table-wrap"><table><thead><tr><th>Adjustment</th><th>User</th><th>Direction</th><th>Amount</th><th>Type</th><th>Reason</th><th>Case</th><th>Admin</th></tr></thead><tbody>
@forelse($adjustments as $adjustment)<tr><td>#{{ $adjustment->id }}</td><td>&#64;{{ $adjustment->username }} · wallet #{{ $adjustment->wallet_id }}</td><td>{{ ucfirst($adjustment->direction) }}</td><td>{{ number_format($adjustment->amount) }} COIN</td><td>{{ str_replace('_', ' ', $adjustment->adjustment_type) }}</td><td>{{ $adjustment->reason }}</td><td>{{ $adjustment->case_reference ?: '—' }}</td><td>{{ $adjustment->admin_name }}</td></tr>@empty<tr><td colspan="8" class="empty">No financial adjustments have been made.</td></tr>@endforelse
</tbody></table></div></section>

<section class="panel table-panel"><div class="table-toolbar"><div><h2>Payment transactions</h2><p class="subtle">A captured sandbox transaction is explicitly simulated and does not move real money.</p></div><a class="btn btn-soft btn-xs" href="{{ route('admin.withdrawals.index') }}">Review withdrawals →</a></div><div class="table-wrap"><table><thead><tr><th>Payment</th><th>Order</th><th>User</th><th>Amount</th><th>Provider</th><th>Payment state</th><th>Created</th></tr></thead><tbody>
@forelse($payments as $payment)<tr><td><a href="{{ route('admin.finance.payments.show', $payment->id) }}">#{{ $payment->id }}</a></td><td>{{ $payment->public_order_id }}</td><td>&#64;{{ $payment->username }} · #{{ $payment->user_id }}</td><td>{{ number_format((float) $payment->amount, 2) }} {{ $payment->currency_code }}</td><td>{{ $payment->provider }}</td><td><span class="badge {{ $payment->status }}">{{ $payment->status }}</span></td><td>{{ \Illuminate\Support\Carbon::parse($payment->created_at)->diffForHumans() }}</td></tr>@empty<tr><td colspan="7" class="empty">No payment records match these filters.</td></tr>@endforelse
</tbody></table></div><div class="table-footer"><span>Payments {{ $payments->firstItem() ?? 0 }}–{{ $payments->lastItem() ?? 0 }} of {{ $payments->total() }}</span>{{ $payments->links('admin.partials.pagination') }}</div></section>
@endsection
