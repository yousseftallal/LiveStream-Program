@extends('admin.layout', ['title' => 'Admin security'])

@section('content')
<div class="page-head"><div><div class="eyebrow">Account security</div><h1>Admin security</h1><p>Use a time-based authenticator app to add a second verification step to future admin sign-ins.</p></div></div>
<section class="panel table-panel">
    @if($mfaEnabled)
        <div class="table-toolbar"><div><h2>Authenticator verification is enabled</h2><p class="subtle">Your next sign-in will request a six-digit code or one of your recovery codes. {{ $remainingRecoveryCodes }} recovery codes remain.</p></div></div>
        @if(session()->has('admin_mfa_recovery_codes'))
            <div class="flash" role="status"><strong>Save these recovery codes now.</strong> They are shown once and cannot be viewed again.<ul>@foreach(session('admin_mfa_recovery_codes') as $recoveryCode)<li><code>{{ $recoveryCode }}</code></li>@endforeach</ul></div>
        @endif
        <form class="stack-form" method="post" action="{{ route('admin.security.mfa.recovery-codes') }}" data-confirm="Replace all unused recovery codes?">@csrf
            <h3>Replace recovery codes</h3><div class="form-row"><div class="form-field"><label for="recovery-current-password">Current password</label><input class="field" id="recovery-current-password" name="current_password" type="password" autocomplete="current-password" required></div><div class="form-field"><label for="recovery-code">Current authenticator code</label><input class="field" id="recovery-code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></div></div>
            <div><button class="btn btn-soft" type="submit">Generate new recovery codes</button></div>
        </form>
        <form class="stack-form" method="post" action="{{ route('admin.security.mfa.disable') }}" data-confirm="Disable authenticator verification for this admin account?">@csrf @method('DELETE')
            <div class="form-row"><div class="form-field"><label for="current-password">Current password</label><input class="field" id="current-password" name="current_password" type="password" autocomplete="current-password" required></div><div class="form-field"><label for="code">Current authenticator code</label><input class="field" id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></div></div>
            <div><button class="btn btn-danger" type="submit">Disable authenticator</button></div>
        </form>
    @else
        @if(session()->has('admin_mfa_recovery_codes'))
            <div class="flash" role="status"><strong>Save these recovery codes now.</strong> They are shown once and cannot be viewed again.<ul>@foreach(session('admin_mfa_recovery_codes') as $recoveryCode)<li><code>{{ $recoveryCode }}</code></li>@endforeach</ul></div>
        @endif
        <div class="table-toolbar"><div><h2>Authenticator verification is disabled</h2><p class="subtle">Confirm your password to begin setup. The secret will be shown once in this session.</p></div></div>
        <form class="stack-form" method="post" action="{{ route('admin.security.mfa.setup') }}">@csrf
            <div class="form-field"><label for="current-password">Current password</label><input class="field" id="current-password" name="current_password" type="password" autocomplete="current-password" required></div>
            <div><button class="btn btn-primary" type="submit">Set up authenticator</button></div>
        </form>
    @endif
</section>
<section class="panel table-panel"><h2>Password</h2><p class="subtle">Update your password after verifying your current password. New passwords require at least 12 characters.</p><a class="btn btn-soft" href="{{ route('admin.password.edit') }}">Change password</a></section>
@endsection
