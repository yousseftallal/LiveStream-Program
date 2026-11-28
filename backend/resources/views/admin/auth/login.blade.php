<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin sign in · {{ config('app.name') }}</title><link rel="stylesheet" href="{{ asset('admin.css') }}">@if(app()->getLocale() === 'ar')<link rel="stylesheet" href="{{ asset('admin-rtl.css') }}">@endif
</head>
<body class="login-page">
    <main class="login-card">
        <form method="post" action="{{ route('admin.language') }}" class="auth-language-switch">@csrf<input type="hidden" name="locale" value="{{ app()->getLocale() === 'ar' ? 'en' : 'ar' }}"><button class="btn btn-soft btn-xs" type="submit" data-no-translate>{{ app()->getLocale() === 'ar' ? 'English' : 'العربية' }}</button></form>
        <a class="brand" href="{{ route('admin.login') }}"><span class="brand-mark">L</span><span>Live Platform<small>ADMIN OPERATIONS</small></span></a>
        <h1>Welcome back</h1><p>Sign in with your separate administrator account.</p>
        @if($errors->any())<div class="error-box" role="alert">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('admin.login.store') }}">
            @csrf
            <div class="form-field"><label for="identifier">Username or administrator email</label><input id="identifier" name="identifier" class="field" type="text" value="{{ old('identifier') }}" autocomplete="username" required autofocus></div>
            <div class="form-field"><label for="password">Password</label><input id="password" name="password" class="field" type="password" autocomplete="current-password" required></div>
            <button class="btn btn-primary" type="submit">Sign in securely</button>
        </form>
        <div class="notice">Administrator accounts are provisioned from the server command line. A normal user account or mobile API token cannot access this dashboard.</div>
    </main>
    @if(app()->getLocale() === 'ar')<script src="{{ asset('admin-ar.js') }}" defer></script>@endif
</body>
</html>
