<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('admin.css') }}?v=admin-home-banners-20261128">
    @if(app()->getLocale() === 'ar')<link rel="stylesheet" href="{{ asset('admin-rtl.css') }}?v=admin-home-banners-20261128">@endif
</head>
<body>
@php($admin = auth('admin')->user())
<div class="admin-shell">
    <aside class="sidebar">
        <a class="brand" href="{{ route('admin.dashboard') }}"><span class="brand-mark">L</span><span>Live Platform<small>OPERATIONS CONSOLE</small></span></a>
        <div class="nav-caption">Workspace</div>
        <nav class="nav-list" aria-label="Admin navigation">
            @if($admin->hasPermission('*'))<a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">@include('admin.partials.icon', ['name' => 'overview'])Overview</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}">@include('admin.partials.icon', ['name' => 'users'])Users</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.live-rooms.*') ? 'active' : '' }}" href="{{ route('admin.live-rooms.index') }}">@include('admin.partials.icon', ['name' => 'live-rooms'])Live rooms</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.group-rooms.*') ? 'active' : '' }}" href="{{ route('admin.group-rooms.index') }}">@include('admin.partials.icon', ['name' => 'group-rooms'])Group rooms</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.pk-battles.*') ? 'active' : '' }}" href="{{ route('admin.pk-battles.index') }}">@include('admin.partials.icon', ['name' => 'pk-battles'])PK battles</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.rankings.*') ? 'active' : '' }}" href="{{ route('admin.rankings.index') }}">@include('admin.partials.icon', ['name' => 'rankings'])Rankings & levels</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.gifts.*') ? 'active' : '' }}" href="{{ route('admin.gifts.index') }}">@include('admin.partials.icon', ['name' => 'gifts'])Gift catalog</a>@endif
            @if($admin->hasPermission('finance.read'))<a class="nav-link {{ request()->routeIs('admin.finance.*') ? 'active' : '' }}" href="{{ route('admin.finance.index') }}">@include('admin.partials.icon', ['name' => 'finance'])Finance</a>@endif
            @if($admin->hasPermission('finance.read'))<a class="nav-link {{ request()->routeIs('admin.analytics.*') ? 'active' : '' }}" href="{{ route('admin.analytics.index') }}">@include('admin.partials.icon', ['name' => 'analytics'])Reports & analytics</a>@endif
            @if($admin->hasPermission('finance.withdrawals.review'))<a class="nav-link {{ request()->routeIs('admin.withdrawals.*') ? 'active' : '' }}" href="{{ route('admin.withdrawals.index') }}">@include('admin.partials.icon', ['name' => 'withdrawals'])Withdrawals</a>@endif
            @if($admin->hasPermission('finance.withdrawals.review'))<a class="nav-link {{ request()->routeIs('admin.withdrawal-methods.*') ? 'active' : '' }}" href="{{ route('admin.withdrawal-methods.index') }}">@include('admin.partials.icon', ['name' => 'payout-methods'])Payout methods</a>@endif
            @if($admin->hasPermission('users.read'))<a class="nav-link {{ request()->routeIs('admin.hosts.*') ? 'active' : '' }}" href="{{ route('admin.hosts.index') }}">@include('admin.partials.icon', ['name' => 'hosts'])Host applications</a>@endif
            @if($admin->hasPermission('settings.manage'))<a class="nav-link {{ request()->routeIs('admin.agencies.*') ? 'active' : '' }}" href="{{ route('admin.agencies.index') }}">@include('admin.partials.icon', ['name' => 'agencies'])Agencies</a>@endif
            @if($admin->hasPermission('settings.manage'))<a class="nav-link {{ request()->routeIs('admin.startup-advertisements.*') ? 'active' : '' }}" href="{{ route('admin.startup-advertisements.index') }}">@include('admin.partials.icon', ['name' => 'startup-advertisements'])Startup ads</a>@endif
            @if($admin->hasPermission('settings.manage'))<a class="nav-link {{ request()->routeIs('admin.home-banners.*') ? 'active' : '' }}" href="{{ route('admin.home-banners.index') }}">@include('admin.partials.icon', ['name' => 'home-banners'])Home banners</a>@endif
            @if($admin->hasPermission('moderation.reports.review'))<a class="nav-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" href="{{ route('admin.reports.index') }}">@include('admin.partials.icon', ['name' => 'reports'])Reports</a>@endif
            @if($admin->hasPermission('moderation.reports.review'))<a class="nav-link {{ request()->routeIs('admin.videos.*') ? 'active' : '' }}" href="{{ route('admin.videos.index') }}">@include('admin.partials.icon', ['name' => 'videos'])Short videos</a>@endif
            @if($admin->hasPermission('settings.manage'))<a class="nav-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}" href="{{ route('admin.settings.index') }}">@include('admin.partials.icon', ['name' => 'settings'])System settings</a>@endif
            @if($admin->hasPermission('settings.manage'))<a class="nav-link {{ request()->routeIs('admin.notifications.*') ? 'active' : '' }}" href="{{ route('admin.notifications.index') }}">@include('admin.partials.icon', ['name' => 'notifications'])Notifications</a>@endif
            @if($admin->hasPermission('settings.manage'))<a class="nav-link {{ request()->routeIs('admin.audit-logs.*') ? 'active' : '' }}" href="{{ route('admin.audit-logs.index') }}">@include('admin.partials.icon', ['name' => 'audit-logs'])Audit logs</a>@endif
            @if($admin->hasPermission('*'))<a class="nav-link {{ request()->routeIs('admin.access-control.*') ? 'active' : '' }}" href="{{ route('admin.access-control.index') }}">@include('admin.partials.icon', ['name' => 'access-control'])Access control</a>@endif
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
@if(app()->getLocale() === 'ar')<script src="{{ asset('admin-ar.js') }}?v=admin-home-banners-20261128" defer></script>@endif
</body>
</html>
