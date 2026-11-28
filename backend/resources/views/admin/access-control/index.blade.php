@extends('admin.layout', ['title' => 'Access control'])

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Security administration</div>
            <h1>Roles and permissions</h1>
            <p>Changes require super administrator access and are recorded in the audit log.</p>
        </div>
        <span class="badge active">{{ $roles->count() }} roles · {{ $permissions->count() }} permissions</span>
    </div>

    <section class="panel">
        <div class="panel-head"><div><h2>Role permissions</h2><p class="subtle">The super administrator role is protected from dashboard edits.</p></div></div>
        <form method="post" action="{{ route('admin.access-control.roles.store') }}" class="stack-form">
            @csrf
            <h3>Create a role</h3>
            <div class="form-row"><div class="form-field"><label for="role-name">Name</label><input class="field" id="role-name" name="name" maxlength="64" required></div><div class="form-field"><label for="role-slug">Slug</label><input class="field" id="role-slug" name="slug" maxlength="64" required></div><div class="form-field"><label for="role-description">Description</label><input class="field" id="role-description" name="description" maxlength="255"></div></div>
            <fieldset class="permission-list"><legend>Initial permissions</legend>@foreach($permissions as $permission)<label class="permission-option"><input type="checkbox" name="permission_ids[]" value="{{ $permission->id }}"><span><strong>{{ $permission->name }}</strong><small>{{ $permission->slug }}</small></span></label>@endforeach</fieldset>
            <button class="btn btn-primary" type="submit">Create role</button>
        </form>
        <div class="role-grid">
            @foreach($roles as $role)
                <div class="role-card"><form method="post" action="{{ route('admin.access-control.roles.permissions', $role->id) }}">
                    @csrf @method('PATCH')
                    <div class="role-card-head"><div><h3>{{ $role->name }}</h3><span class="text-note">{{ $role->slug }}</span></div><span class="badge {{ $role->is_system ? 'private' : 'active' }}">{{ $role->is_system ? 'System role' : 'Custom role' }}</span></div>
                    @if($role->description)<p class="text-note">{{ $role->description }}</p>@endif
                    <fieldset class="permission-list" @disabled($role->slug === 'super_admin')>
                        <legend class="sr-only">Permissions for {{ $role->name }}</legend>
                        @foreach($permissions as $permission)
                            <label class="permission-option">
                                <input type="checkbox" name="permission_ids[]" value="{{ $permission->id }}" @checked($role->permissions->contains('id', $permission->id)) @disabled($role->slug === 'super_admin')>
                                <span><strong>{{ $permission->name }}</strong><small>{{ $permission->slug }}</small></span>
                            </label>
                        @endforeach
                    </fieldset>
                    @if($role->slug === 'super_admin')<p class="text-note">Provision this role with the protected CLI workflow.</p>@else<button class="btn btn-primary" type="submit" data-confirm="Save these permissions for {{ $role->name }}?">Save permissions</button>@endif
                </form>@if(!$role->is_system && $role->slug !== 'super_admin')<form method="post" action="{{ route('admin.access-control.roles.destroy', $role->id) }}" data-confirm="Delete this unused role?">@csrf @method('DELETE')<button class="btn btn-danger btn-xs" type="submit">Delete unused role</button></form>@endif</div>
            @endforeach
        </div>
    </section>

    <section class="panel table-panel">
        <div class="panel-head"><div><h2>Create an administrator</h2><p class="subtle">Use a unique 14+ character initial password and send it through a secure channel. Super administrator access stays in the CLI provisioning workflow.</p></div></div>
        <form method="post" action="{{ route('admin.access-control.admins.store') }}" class="stack-form">@csrf
            <div class="form-row"><div class="form-field"><label for="admin-name">Name</label><input class="field" id="admin-name" name="name" maxlength="120" required></div><div class="form-field"><label for="admin-email">Email</label><input class="field" id="admin-email" name="email" type="email" maxlength="254" required></div><div class="form-field"><label for="admin-password">Initial password</label><input class="field" id="admin-password" name="password" type="password" minlength="14" maxlength="255" autocomplete="new-password" required></div></div>
            <fieldset class="permission-list"><legend>Administrator roles</legend>@foreach($roles->where('slug', '!=', 'super_admin') as $role)<label class="permission-option"><input type="checkbox" name="role_ids[]" value="{{ $role->id }}"><span><strong>{{ $role->name }}</strong><small>{{ $role->slug }}</small></span></label>@endforeach</fieldset>
            <button class="btn btn-primary" type="submit">Create administrator</button>
        </form>
    </section>

    <section class="panel table-panel">
        <div class="table-toolbar"><div><h2>Administrator role assignments</h2><p class="subtle">Self changes and granting super administrator are disabled.</p></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Administrator</th><th>Status</th><th>Current roles</th><th>Assign roles</th></tr></thead>
                <tbody>
                @forelse($admins as $target)
                    <tr>
                        <td><div class="person"><span class="person-avatar">{{ mb_strtoupper(mb_substr($target->name, 0, 1)) }}</span><div><strong>{{ $target->name }}</strong><small>{{ $target->email }}</small></div></div></td>
                        <td><span class="badge {{ $target->status }}">{{ $target->status }}</span>@if((int) $target->id !== (int) auth('admin')->id())<form method="post" action="{{ route('admin.access-control.admins.status', $target->id) }}" class="stack-form" data-confirm="Save this administrator status change?">@csrf @method('PATCH')<select class="select" name="status"><option value="active" @selected($target->status === 'active')>Active</option><option value="disabled" @selected($target->status === 'disabled')>Disabled</option><option value="locked" @selected($target->status === 'locked')>Locked</option></select><input class="field" name="reason" placeholder="Reason, at least 8 characters" minlength="8" maxlength="1000" required><button class="btn btn-soft btn-xs" type="submit">Update status</button></form>@endif</td>
                        <td><div class="role-tags">@forelse($target->roles as $role)<span class="badge private">{{ $role->name }}</span>@empty<span class="text-note">No roles</span>@endforelse</div></td>
                        <td>
                            @if((int) $target->id === (int) auth('admin')->id())
                                <span class="text-note">Your own roles cannot be changed here.</span>
                            @else
                                <form class="assignment-form" method="post" action="{{ route('admin.access-control.admins.roles', $target->id) }}">
                                    @csrf @method('PATCH')
                                    <div class="assignment-options">
                                        @foreach($roles->where('slug', '!=', 'super_admin') as $role)
                                            <label><input type="checkbox" name="role_ids[]" value="{{ $role->id }}" @checked($target->roles->contains('id', $role->id))> {{ $role->name }}</label>
                                        @endforeach
                                    </div>
                                    <button class="btn btn-soft btn-xs" type="submit" data-confirm="Update roles for {{ $target->name }}?">Save roles</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4"><div class="empty">No administrator accounts found.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-footer"><span>Showing {{ $admins->firstItem() ?? 0 }}–{{ $admins->lastItem() ?? 0 }} of {{ $admins->total() }}</span>{{ $admins->links('admin.partials.pagination') }}</div>
    </section>
@endsection
