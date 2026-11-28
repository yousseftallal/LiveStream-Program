<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccessControlController extends Controller
{
    public function index(): View
    {
        $roles = AdminRole::query()->with('permissions')->orderBy('name')->get();
        $permissions = DB::table('admin_permissions')->orderBy('name')->get();
        $admins = AdminUser::query()->with('roles')->orderBy('name')->paginate(25);

        return view('admin.access-control.index', compact('admins', 'permissions', 'roles'));
    }

    public function storeRole(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:64'], 'slug' => ['required', 'alpha_dash:ascii', 'max:64', 'unique:admin_roles,slug'],
            'description' => ['nullable', 'string', 'max:255'], 'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', 'distinct', Rule::exists('admin_permissions', 'id')],
        ]);
        DB::transaction(function () use ($request, $data, $auditLogger): void {
            $roleId = (int) DB::table('admin_roles')->insertGetId([
                'name' => trim($data['name']), 'slug' => strtolower($data['slug']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'is_system' => false, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $permissionIds = array_map('intval', $data['permission_ids'] ?? []);
            foreach ($permissionIds as $permissionId) {
                DB::table('admin_role_permissions')->insert([
                    'admin_role_id' => $roleId, 'admin_permission_id' => $permissionId, 'created_at' => now('UTC'),
                ]);
            }
            $auditLogger->record($request->user('admin'), 'admin_roles.created', 'admin_role', $roleId, null,
                ['name' => $data['name'], 'slug' => $data['slug'], 'permission_ids' => $permissionIds]);
        }, 3);

        return back()->with('status', 'Administrator role created and audited.');
    }

    public function destroyRole(Request $request, int $roleId, AuditLogger $auditLogger): RedirectResponse
    {
        DB::transaction(function () use ($request, $roleId, $auditLogger): void {
            $role = AdminRole::query()->whereKey($roleId)->lockForUpdate()->firstOrFail();
            abort_if($role->is_system || $role->slug === 'super_admin', 403, 'System roles cannot be deleted.');
            abort_if(DB::table('admin_user_roles')->where('admin_role_id', $roleId)->exists(), 409,
                'Remove this role from administrator accounts before deleting it.');
            $permissionIds = DB::table('admin_role_permissions')->where('admin_role_id', $roleId)->pluck('admin_permission_id')->all();
            DB::table('admin_role_permissions')->where('admin_role_id', $roleId)->delete();
            DB::table('admin_roles')->where('id', $roleId)->delete();
            $auditLogger->record($request->user('admin'), 'admin_roles.deleted', 'admin_role', $roleId,
                ['name' => $role->name, 'slug' => $role->slug, 'permission_ids' => $permissionIds], null);
        }, 3);

        return back()->with('status', 'Unused administrator role deleted and audited.');
    }

    public function storeAdmin(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:254', 'unique:admin_users,email'],
            'password' => ['required', 'string', 'min:14', 'max:255'], 'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'distinct', Rule::exists('admin_roles', 'id')],
        ]);
        $roleIds = array_map('intval', $data['role_ids']);
        DB::transaction(function () use ($request, $data, $roleIds, $auditLogger): void {
            $roles = AdminRole::query()->whereIn('id', $roleIds)->get(['id', 'slug']);
            abort_unless($roles->count() === count(array_unique($roleIds)), 422, 'One or more administrator roles are invalid.');
            abort_if($roles->contains('slug', 'super_admin'), 422, 'Create super administrators with the secure CLI provisioning command.');
            $adminId = (int) DB::table('admin_users')->insertGetId([
                'name' => trim($data['name']), 'email' => strtolower($data['email']), 'password_hash' => Hash::make($data['password']),
                'status' => 'active', 'mfa_secret_encrypted' => null, 'last_login_at' => null,
                'created_at' => now('UTC'), 'updated_at' => now('UTC'), 'deleted_at' => null,
            ]);
            foreach ($roleIds as $roleId) {
                DB::table('admin_user_roles')->insert([
                    'admin_user_id' => $adminId, 'admin_role_id' => $roleId,
                    'assigned_by' => $request->user('admin')->id, 'created_at' => now('UTC'),
                ]);
            }
            $auditLogger->record($request->user('admin'), 'admin_users.created', 'admin_user', $adminId, null,
                ['name' => trim($data['name']), 'email' => strtolower($data['email']), 'role_ids' => $roleIds]);
        }, 3);

        return back()->with('status', 'Administrator account created. Share its initial password through a secure channel.');
    }

    public function updateAdminStatus(Request $request, int $adminId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'disabled', 'locked'])], 'reason' => ['required', 'string', 'min:8', 'max:1000']]);
        $actor = $request->user('admin');
        abort_if((int) $actor->id === $adminId, 409, 'You cannot change your own administrator account status.');
        DB::transaction(function () use ($request, $adminId, $data, $auditLogger): void {
            $target = AdminUser::query()->whereKey($adminId)->lockForUpdate()->firstOrFail();
            // Serialize super-admin status changes on the shared role row. Without
            // this lock, two concurrent requests could each observe the other as
            // active and disable the last two active super administrators.
            $superAdminRoleId = DB::table('admin_roles')->where('slug', 'super_admin')->lockForUpdate()->value('id');
            if ($target->status === 'active' && $data['status'] !== 'active' && $superAdminRoleId !== null
                && DB::table('admin_user_roles')->where('admin_user_id', $adminId)->where('admin_role_id', $superAdminRoleId)->exists()) {
                $otherActiveSuperAdmins = DB::table('admin_user_roles')->join('admin_roles', 'admin_roles.id', '=', 'admin_user_roles.admin_role_id')
                    ->join('admin_users', 'admin_users.id', '=', 'admin_user_roles.admin_user_id')
                    ->where('admin_roles.id', $superAdminRoleId)->where('admin_users.status', 'active')
                    ->whereNull('admin_users.deleted_at')->where('admin_users.id', '!=', $adminId)->count();
                abort_if($otherActiveSuperAdmins === 0, 409, 'At least one other active super administrator must remain.');
            }
            DB::table('admin_users')->where('id', $adminId)->update(['status' => $data['status'], 'updated_at' => now('UTC')]);
            $auditLogger->record($request->user('admin'), 'admin_users.status_changed', 'admin_user', $adminId,
                ['status' => $target->status], ['status' => $data['status'], 'reason' => $data['reason']]);
        }, 3);

        return back()->with('status', 'Administrator account status changed and audited.');
    }

    public function updatePermissions(Request $request, int $roleId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', 'distinct', Rule::exists('admin_permissions', 'id')],
        ]);
        $permissionIds = array_map('intval', $data['permission_ids'] ?? []);

        DB::transaction(function () use ($request, $roleId, $permissionIds, $auditLogger): void {
            $role = AdminRole::query()->whereKey($roleId)->lockForUpdate()->firstOrFail();
            abort_if($role->slug === 'super_admin', 403, 'The super administrator role is managed through secure provisioning.');
            $before = $role->permissions()->pluck('admin_permissions.id')->map(static fn ($id): int => (int) $id)->all();

            $role->permissions()->sync($permissionIds);
            $auditLogger->record($request->user('admin'), 'admin_roles.permissions_updated', 'admin_role', $roleId,
                ['permission_ids' => $before], ['permission_ids' => $permissionIds]);
        }, 3);

        return back()->with('status', 'Role permissions updated and audited.');
    }

    public function updateAdminRoles(Request $request, int $adminId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['integer', 'distinct', Rule::exists('admin_roles', 'id')],
        ]);
        $selectedIds = array_map('intval', $data['role_ids'] ?? []);
        $actor = $request->user('admin');

        abort_if((int) $actor->id === $adminId, 409, 'You cannot change your own administrator roles.');

        DB::transaction(function () use ($request, $adminId, $selectedIds, $actor, $auditLogger): void {
            $target = AdminUser::query()->whereKey($adminId)->lockForUpdate()->firstOrFail();
            $roles = AdminRole::query()->whereIn('id', $selectedIds)->get(['id', 'slug']);
            abort_if($roles->count() !== count(array_unique($selectedIds)), 422, 'One or more roles are invalid.');
            abort_if($roles->contains('slug', 'super_admin'), 422, 'The super administrator role cannot be assigned from this screen.');

            $superAdminId = AdminRole::query()->where('slug', 'super_admin')->value('id');
            $before = $target->roles()->pluck('admin_roles.id')->map(static fn ($id): int => (int) $id)->all();
            $preservedSuperAdmin = $superAdminId !== null && in_array((int) $superAdminId, $before, true) ? [(int) $superAdminId] : [];
            $finalIds = array_values(array_unique([...$selectedIds, ...$preservedSuperAdmin]));

            $target->roles()->sync(array_fill_keys($finalIds, ['assigned_by' => $actor->id]));
            $auditLogger->record($request->user('admin'), 'admin_users.roles_updated', 'admin_user', $adminId,
                ['role_ids' => $before], ['role_ids' => $finalIds]);
        }, 3);

        return back()->with('status', 'Administrator roles updated and audited.');
    }
}
