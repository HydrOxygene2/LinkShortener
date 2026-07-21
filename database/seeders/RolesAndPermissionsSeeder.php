<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the application's initial roles and permissions (issue #48).
 *
 * Idempotent: uses firstOrCreate so re-running (or running after users already
 * exist) never duplicates rows or throws.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /** Permissions granted to the admin role. */
    public const ADMIN_PERMISSIONS = [
        'access admin',
        'manage users',
    ];

    public function run(): void
    {
        // Reset the cached roles/permissions so newly created ones resolve.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ADMIN_PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin->syncPermissions(self::ADMIN_PERMISSIONS);

        // Baseline authenticated role. No elevated permissions by default.
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
    }
}
