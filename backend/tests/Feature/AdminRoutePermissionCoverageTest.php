<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminRoutePermissionCoverageTest extends TestCase
{
    public function test_every_admin_write_route_is_permission_checked_or_self_verified(): void
    {
        $authenticationOnly = ['admin.login.store', 'admin.mfa.complete'];
        $permissionExemptions = ['admin.logout', 'admin.password.update', 'admin.security.mfa.setup', 'admin.security.mfa.enable', 'admin.security.mfa.disable', 'admin.security.mfa.recovery-codes'];
        $publicSessionPreferences = ['admin.language'];
        $violations = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'admin.') || ! array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
                continue;
            }
            if (in_array($name, $publicSessionPreferences, true)) {
                continue;
            }
            $middleware = $route->gatherMiddleware();
            if (! in_array($name, $authenticationOnly, true) && ! in_array('auth:admin', $middleware, true)) {
                $violations[] = $name.' is missing admin authentication';
            }
            if (! in_array($name, array_merge($authenticationOnly, $permissionExemptions), true)
                && count(array_filter($middleware, static fn (string $entry): bool => str_starts_with($entry, 'admin.permission:'))) === 0) {
                $violations[] = $name.' is missing permission middleware';
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }
}
