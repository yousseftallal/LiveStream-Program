<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Authenticator check · {{ config('app.name') }}</title><link rel="stylesheet" href="{{ asset('admin.css') }}">@if(app()->getLocale() === 'ar')<link rel="stylesheet" href="{{ asset('admin-rtl.css') }}">@endif
</head>
<body class="login-page">
    <main class="login-card">
        <form method="post" action="{{ route('admin.language') }}" class="auth-language-switch">@csrf<input type="hidden" name="locale" value="{{ app()->getLocale() === 'ar' ? 'en' : 'ar' }}"><button class="btn btn-soft btn-xs" type="submit" data-no-translate>{{ app()->getLocale() === 'ar' ? 'English' : 'العربية' }}</button></form>
        <a class="brand" href="{{ route('admin.login') }}"><span class="brand-mark">L</span><span>Live Platform<small>ADMIN OPERATIONS</small></span></a>
        <h1>Authenticator check</h1><p>Enter a six-digit authenticator code or one unused recovery code. This sign-in challenge expires after five minutes.</p>
        @if($errors->any())<div class="error-box" role="alert">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('admin.mfa.complete') }}">
            @csrf
            <div class="form-field"><label for="code">Authenticator or recovery code</label><input id="code" name="code" class="field" type="text" inputmode="text" maxlength="20" autocomplete="one-time-code" required autofocus></div>
            <button class="btn btn-primary" type="submit">Verify and sign in</button>
        </form>
    </main>
    @if(app()->getLocale() === 'ar')<script src="{{ asset('admin-ar.js') }}" defer></script>@endif
</body>
</html>
