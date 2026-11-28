@extends('admin.layout', ['title' => 'Change admin password'])

@section('content')
<div class="page-head"><div><div class="eyebrow">Account security</div><h1>Change admin password</h1><p>Confirm your current password before setting a new one. New passwords must contain at least 12 characters.</p></div></div>
<section class="panel table-panel"><form class="stack-form" method="post" action="{{ route('admin.password.update') }}">@csrf @method('PUT')
    <div class="form-row">
        <div class="form-field"><label for="current-password">Current password</label><input class="field" id="current-password" name="current_password" type="password" autocomplete="current-password" required></div>
        <div class="form-field"><label for="new-password">New password</label><input class="field" id="new-password" name="password" type="password" autocomplete="new-password" minlength="12" required></div>
        <div class="form-field"><label for="password-confirmation">Confirm new password</label><input class="field" id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required></div>
    </div>
    <div><button class="btn btn-primary" type="submit">Update password</button></div>
</form></section>
@endsection
