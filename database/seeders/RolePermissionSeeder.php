<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'locations.view',
            'locations.manage',
            'items.view',
            'items.manage',
            'users.view',
            'users.manage',
            'stocks.view',
            'movements.view',
            'movements.create',
            'movements.adjust',
            'movements.verify',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $rolePermissions = [
            'super-admin' => $permissions,
            'location-admin' => [
                'locations.view',
                'items.view',
                'stocks.view',
                'movements.view',
                'movements.adjust',
                'movements.verify',
            ],
            'operator' => [
                'locations.view',
                'items.view',
                'stocks.view',
                'movements.view',
                'movements.create',
            ],
        ];

        foreach ($rolePermissions as $roleName => $assignedPermissions) {
            $role = Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);

            $role->syncPermissions($assignedPermissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
