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
            'events.manage',
            'users.view',
            'users.manage',
            'field-members.manage',
            'attendances.view',
            'attendances.create',
            'activities.view',
            'activities.create',
            'activities.submit',
            'activities.review',
            'activities.download-zip',
            'monitoring.view',
            'monitoring.download',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $rolePermissions = [
            'administrator' => [
                'events.manage',
                'users.view',
                'users.manage',
                'attendances.view',
                'activities.view',
                'monitoring.view',
                'monitoring.download',
            ],
            'pimpinan-bkn' => [
                'attendances.view',
                'activities.view',
                'monitoring.view',
                'monitoring.download',
            ],
            'inspektorat' => [
                'attendances.view',
                'activities.view',
                'monitoring.view',
                'monitoring.download',
            ],
            'ppk' => [
                'attendances.view',
                'activities.view',
                'monitoring.view',
                'monitoring.download',
            ],
            'pengawas' => [
                'attendances.view',
                'attendances.create',
                'activities.view',
                'activities.review',
                'activities.download-zip',
            ],
            'koordinator' => [
                'field-members.manage',
                'attendances.view',
                'attendances.create',
                'activities.view',
                'activities.create',
                'activities.submit',
                'activities.download-zip',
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
