<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('admin.css') }}">
    @if(app()->getLocale() === 'ar')<link rel="stylesheet" href="{{ asset('admin-rtl.css') }}">@endif
</head>
<body>
@php($admin = auth('admin')->user())
<div class="admin-shell">
    <aside class="sidebar">
        <a class="brand" href="{{ route('admin.dashboard') }}"><span class="brand-mark">L</span><span>Live Platform<small>OPERATIONS CONSOLE</small></span></a>
        <div class="nav-caption">Workspace</div>
        <nav class="nav-list" aria-label="Admin navigation">
            @if($admin->hasPermission('*'))<a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><span class="nav-icon">◈</span>Overview</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}"><span class="nav-icon">◉</span>Users</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.live-rooms.*') ? 'active' : '' }}" href="{{ route('admin.live-rooms.index') }}"><span class="nav-icon">◍</span>Live rooms</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.group-rooms.*') ? 'active' : '' }}" href="{{ route('admin.group-rooms.index') }}"><span class="nav-icon">◉</span>Group rooms</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.pk-battles.*') ? 'active' : '' }}" href="{{ route('admin.pk-battles.index') }}"><span class="nav-icon">⚔</span>PK battles</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.rankings.*') ? 'active' : '' }}" href="{{ route('admin.rankings.index') }}"><span class="nav-icon">♜</span>Rankings & levels</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.gifts.*') ? 'active' : '' }}" href="{{ route('admin.gifts.index') }}"><span class="nav-icon">✦</span>Gift catalog</a>@endif
            @if($admin->hasPermission('finance.read'))<a class="nav-link {{ request()->routeIs('admin.finance.*') ? 'active' : '' }}" href="{{ route('admin.finance.index') }}"><span class="nav-icon">◌</span>Finance</a>@endif
            @if($admin->hasPermission('finance.read'))<a class="nav-link {{ request()->routeIs('admin.analytics.*') ? 'active' : '' }}" href="{{ route('admin.analytics.index') }}"><span class="nav-icon">▥</span>Reports & analytics</a>@endif
            @if($admin->hasPermission('finance.withdrawals.review'))<a class="nav-link {{ request()->routeIs('admin.withdrawals.*') ? 'active' : '' }}" href="{{ route('admin.withdrawals.index') }}"><span class="nav-icon">↗</span>Withdrawals</a>@endif
            @if($admin->hasPermission('finance.withdrawals.review'))<a class="nav-link {{ request()->routeIs('admin.withdrawal-methods.*') ? 'active' : '' }}" href="{{ route('admin.withdrawal-methods.index') }}"><span class="nav-icon">◇</span>Payout methods</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.hosts.*') ? 'active' : '' }}" href="{{ route('admin.hosts.index') }}"><span class="nav-icon">♙</span>Host applications</a>@endif
            @if($admin->hasPermission('settings.manage'))<a class="nav-link {{ request()->routeIs('admin.agencies.*') ? 'active' : '' }}" href="{{ route('admin.agencies.index') }}"><span class="nav-icon">⌂</span>Agencies</a>@endif
            @if($admin->hasPermission('settings.manage'))<a class="nav-link {{ request()->routeIs('admin.startup-advertisements.*') ? 'active' : '' }}" href="{{ route('admin.startup-advertisements.index') }}"><span class="nav-icon">▧</span>Startup ads</a>@endif
            @if($admin->hasPermission('moderation.reports.review'))<a class="nav-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" href="{{ route('admin.reports.index') }}"><span class="nav-icon">⚑</span>Reports</a>@endif
            @if($admin->hasPermission('moderation.reports.review'))<a class="nav-link {{ request()->routeIs('admin.videos.*') ? 'active' : '' }}" href="{{ route('admin.videos.index') }}"><span class="nav-icon">▣</span>Short videos</a>@endif
            @if($admin->hasPermission('settings.manage'))<a class="nav-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}" href="{{ route('admin.settings.index') }}"><span class="nav-icon">⚙</span>System settings</a>@endif
            @if($admin->hasPermission('settings.manage'))<a class="nav-link {{ request()->routeIs('admin.notifications.*') ? 'active' : '' }}" href="{{ route('admin.notifications.index') }}"><span class="nav-icon">✉</span>Notifications</a>@endif
            @if($admin->hasPermission('settings.manage'))<a class="nav-link {{ request()->routeIs('admin.audit-logs.*') ? 'active' : '' }}" href="{{ route('admin.audit-logs.index') }}"><span class="nav-icon">◷</span>Audit logs</a>@endif
            @if($admin->hasPermission('*'))<a class="nav-link {{ request()->routeIs('admin.access-control.*') ? 'active' : '' }}" href="{{ route('admin.access-control.index') }}"><span class="nav-icon">♙</span>Access control</a>@endif
        </nav>
        <div class="nav-caption">System</div>
        <div class="sidebar-footer">Independent admin session · API tokens cannot sign in here.</div>
    </aside>
    <div class="main-column">
        <header class="topbar">
            <div class="breadcrumb">Operations <span aria-hidden="true">/</span> {{ $title ?? 'Dashboard' }}</div>
            <div class="top-actions"><form method="post" action="{{ route('admin.language') }}" class="language-switch">@csrf<input type="hidden" name="locale" value="{{ app()->getLocale() === 'ar' ? 'en' : 'ar' }}"><button class="btn btn-soft btn-xs" type="submit" lang="{{ app()->getLocale() === 'ar' ? 'en' : 'ar' }}" data-no-translate>{{ app()->getLocale() === 'ar' ? 'English' : 'العربية' }}</button></form><span class="environment">{{ app()->environment() }} MODE</span><span class="admin-avatar">{{ mb_strtoupper(mb_substr($admin->name, 0, 1)) }}</span><span class="admin-name">{{ $admin->name }}</span><a class="btn btn-soft btn-xs" href="{{ route('admin.security.index') }}">Security</a><form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn btn-soft btn-xs" type="submit">Sign out</button></form></div>
        </header>
        <main class="content">
            @if(session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())<div class="error-box" role="alert">{{ $errors->first() }}</div>@endif
            @yield('content')
        </main>
    </div>
</div>
<script>
document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) event.preventDefault();
});
</script>
@if(app()->getLocale() === 'ar')<script src="{{ asset('admin-ar.js') }}" defer></script>@endif
</body>
</html>
