<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

#[Signature('app:create-admin-user {name} {email} {--role=super_admin}')]
#[Description('Create an administrator account and assign its existing role')]
class CreateAdminUser extends Command
{
    public function handle(): int
    {
        $name = (string) $this->argument('name');
        $email = strtolower((string) $this->argument('email'));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->components->error('Enter a valid administrator email address.');

            return self::FAILURE;
        }

        if (DB::table('admin_users')->where('email', $email)->exists()) {
            $this->components->error('An administrator with this email already exists.');

            return self::FAILURE;
        }

        $roleSlug = (string) $this->option('role');

        if (! DB::table('admin_roles')->where('slug', $roleSlug)->exists()) {
            $this->components->error('No administrator roles exist. Apply the Phase 01 essential catalog seed first.');

            return self::FAILURE;
        }

        $password = $this->secret('Temporary password (minimum 14 characters)');

        if (! is_string($password) || strlen($password) < 14) {
            $this->components->error('The password must contain at least 14 characters.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $roleSlug, $password): void {
            $adminId = DB::table('admin_users')->insertGetId([
                'name' => $name,
                'email' => $email,
                'password_hash' => Hash::make($password),
                'status' => 'active',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
            $roleId = DB::table('admin_roles')->where('slug', $roleSlug)->value('id');

            DB::table('admin_user_roles')->insert([
                'admin_user_id' => $adminId,
                'admin_role_id' => $roleId,
                'assigned_by' => null,
                'created_at' => now('UTC'),
            ]);
        });

        $this->components->info('Administrator created. Store the temporary password in a secure vault and change it after first login.');

        return self::SUCCESS;
    }
}
