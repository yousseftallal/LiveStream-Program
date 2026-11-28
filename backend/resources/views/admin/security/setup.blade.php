@extends('admin.layout', ['title' => 'Set up authenticator'])

@section('content')
<div class="page-head"><div><div class="eyebrow">Account security</div><h1>Set up authenticator</h1><p>Add this account to an authenticator app using the provisioning URI or enter the secret manually.</p></div></div>
<section class="panel table-panel"><div class="stack-form">
    <div class="form-field"><label for="totp-secret">Manual setup key</label><input class="field" id="totp-secret" type="text" value="{{ $secret }}" readonly autocomplete="off"><small class="subtle">Do not share this key. The setup expires in 10 minutes.</small></div>
    <div class="form-field"><label for="totp-uri">Authenticator link</label><textarea class="textarea" id="totp-uri" rows="3" readonly>{{ $provisioningUri }}</textarea></div>
    <form class="stack-form" method="post" action="{{ route('admin.security.mfa.enable') }}">@csrf
        <div class="form-row"><div class="form-field"><label for="current-password">Current password</label><input class="field" id="current-password" name="current_password" type="password" autocomplete="current-password" required></div><div class="form-field"><label for="code">Authenticator code</label><input class="field" id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></div></div>
        <div><button class="btn btn-primary" type="submit">Verify and enable</button></div>
    </form>
</div></section>
@endsection
