@extends('admin.layout', ['title' => 'System settings'])
@section('content')
<div class="page-head"><div><div class="eyebrow">Platform controls</div><h1>System settings</h1><p>Editable financial rules are stored in Phase 01 system settings and every change is audited.</p></div></div>
<section class="panel">
    <div class="panel-head"><div><h2>Login screen background</h2><p>Upload the full-screen photo used behind the mobile app sign-in page. JPG, PNG, or WebP up to 10 MB.</p></div></div>
    <form method="post" action="{{ route('admin.settings.login-background.update') }}" enctype="multipart/form-data" class="stack-form">
        @csrf
        @if(is_string($values['login_background_url']) && $values['login_background_url'] !== '')
            <div class="detail"><img src="{{ $values['login_background_url'] }}" alt="Current login background" loading="lazy" style="width:min(100%,280px);height:220px;object-fit:cover;border-radius:14px"><p class="subtle">Current login background. Upload a new image to replace it.</p></div>
        @else
            <p class="subtle">No login photo is set yet. The app will show its branded color fallback until you upload one.</p>
        @endif
        <div class="form-field"><label for="login-background-image">Background image</label><input class="field" id="login-background-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" required></div>
        <div><button class="btn btn-primary" type="submit">Save login background</button></div>
    </form>
</section>
<section class="panel table-panel">
    <div class="table-toolbar"><div><h2>Commission and payout quote rules</h2><p class="subtle">These values apply to new gift settlements and withdrawal requests. Existing snapshots are unchanged.</p></div></div>
    <form method="post" action="{{ route('admin.settings.financial.update') }}" class="stack-form" data-confirm="Save these financial rules?">@csrf @method('PUT')
        <div class="form-row">
            <div class="form-field"><label for="agency-bps">Agency commission (basis points)</label><input class="field" id="agency-bps" type="number" name="agency_commission_bps" min="0" max="10000" value="{{ old('agency_commission_bps', $values['agency_commission_bps']) }}" required><small class="subtle">Calculated from the host's gift pool, after the host revenue share is applied.</small></div>
            <div class="form-field"><label for="withdrawal-rate">Fiat units per COIN</label><input class="field" id="withdrawal-rate" name="withdrawal_fiat_per_coin" value="{{ old('withdrawal_fiat_per_coin', $values['withdrawal_fiat_per_coin']) }}" inputmode="decimal" placeholder="Leave blank to disable new withdrawals"></div>
            <div class="form-field"><label for="withdrawal-currency">Withdrawal currency</label><input class="field" id="withdrawal-currency" name="withdrawal_currency_code" value="{{ old('withdrawal_currency_code', $values['withdrawal_currency_code']) }}" maxlength="3" pattern="[A-Z]{3}" required></div>
        </div>
        <div><button class="btn btn-primary" type="submit">Save financial settings</button></div>
    </form>
</section>

<section class="panel table-panel">
    <div class="table-toolbar"><div><h2>User-facing feature toggles</h2><p class="subtle">Changes are stored in system_settings and audited. Turning a feature off rejects new requests with a service-unavailable response.</p></div></div>
    <form method="post" action="{{ route('admin.settings.features.update') }}" class="stack-form" data-confirm="Change the availability of platform features?">@csrf @method('PUT')
        <div class="form-row">
            @foreach($featureFlags as $feature => $enabled)
                <div class="form-field"><label for="feature-{{ $feature }}">{{ ucfirst(str_replace('_', ' ', $feature)) }}</label><input type="hidden" name="feature_{{ $feature }}" value="0"><label class="text-note"><input id="feature-{{ $feature }}" type="checkbox" name="feature_{{ $feature }}" value="1" @checked($enabled)> Enabled</label><small class="subtle">{{ $featureDescriptions[$feature] }}</small></div>
            @endforeach
        </div>
        <div><button class="btn btn-primary" type="submit">Save feature flags</button></div>
    </form>
</section>

<section class="stat-grid">
    <article class="stat-card"><div class="stat-label">Payment adapter</div><div class="stat-value">{{ $values['payment_gateway'] }}</div><div class="stat-note">Production settlement requires a provider adapter and real credentials.</div></article>
    <article class="stat-card"><div class="stat-label">Streaming adapter</div><div class="stat-value">{{ $values['streaming_mode'] }}</div><div class="stat-note">LiveKit credentials and media-client acceptance remain external.</div></article>
    <article class="stat-card"><div class="stat-label">FCM service account</div><div class="stat-value">{{ $values['fcm_configured'] ? 'Configured' : 'Not configured' }}</div><div class="stat-note">Credentials remain outside the admin database and are never displayed here.</div></article>
    <article class="stat-card"><div class="stat-label">Sandbox settlement</div><div class="stat-value">{{ config('payment.sandbox_settlement_enabled') ? 'Enabled' : 'Disabled' }}</div><div class="stat-note">Local/testing only; it does not process external money.</div></article>
</section>

<section class="panel table-panel"><div class="table-toolbar"><div><h2>Stored non-secret settings</h2><p class="subtle">Values come from the system_settings table.</p></div></div><div class="table-wrap"><table><thead><tr><th>Key</th><th>Value</th><th>Description</th><th>Updated by</th><th>Updated</th></tr></thead><tbody>
@forelse($stored as $setting)<tr><td>{{ $setting->setting_key }}</td><td>{{ $setting->setting_value }}</td><td>{{ $setting->description }}</td><td>{{ $setting->updated_by_name ?? 'Environment/default' }}</td><td>{{ $setting->updated_at }}</td></tr>@empty<tr><td colspan="5" class="empty">No database settings have been stored yet.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
