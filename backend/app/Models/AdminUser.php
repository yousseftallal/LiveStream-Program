<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class AdminUser extends Authenticatable
{
    use Notifiable, SoftDeletes;

    protected $table = 'admin_users';

    protected $fillable = ['name', 'email', 'password_hash', 'status'];

    protected $hidden = ['password_hash', 'mfa_secret_encrypted'];

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    protected function casts(): array
    {
        return ['password_hash' => 'hashed'];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AdminRole::class, 'admin_user_roles', 'admin_user_id', 'admin_role_id')
            ->withPivot(['assigned_by', 'created_at']);
    }

    public function hasPermission(string $permission): bool
    {
        if ($permission === '*') {
            return $this->roles()->where('admin_roles.slug', 'super_admin')->exists();
        }

        return $this->roles()
            ->whereHas('permissions', static function ($query) use ($permission): void {
                $query->where('admin_permissions.slug', $permission);
            })
            ->exists();
    }
}
