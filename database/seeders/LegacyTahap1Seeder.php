<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class LegacyTahap1Seeder extends Seeder
{
    /**
     * Seed legacy Tahap 1 roles, permissions, master data, and users for legacy stock tests.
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

        $this->call([
            LocationSeeder::class,
            ItemSeeder::class,
        ]);

        $users = [
            [
                'name' => 'Super Admin',
                'email' => 'superadmin@inventaris.test',
                'is_active' => true,
                'role' => 'super-admin',
                'location_codes' => [],
            ],
            [
                'name' => 'Admin Lokasi',
                'email' => 'pic@inventaris.test',
                'is_active' => true,
                'role' => 'location-admin',
                'location_codes' => ['GDG-JKT', 'CBG-BDG'],
            ],
            [
                'name' => 'Operator Lapangan',
                'email' => 'operator@inventaris.test',
                'is_active' => true,
                'role' => 'operator',
                'location_codes' => ['GDG-JKT'],
            ],
            [
                'name' => 'Akun Nonaktif',
                'email' => 'inactive@inventaris.test',
                'is_active' => false,
                'role' => 'operator',
                'location_codes' => ['GDG-JKT'],
            ],
        ];

        foreach ($users as $userData) {
            $user = User::updateOrCreate(
                ['email' => $userData['email']],
                [
                    'name' => $userData['name'],
                    'password' => Hash::make('password'),
                    'is_active' => $userData['is_active'],
                    'email_verified_at' => now(),
                ],
            );

            $user->syncRoles([$userData['role']]);

            if ($userData['location_codes'] !== []) {
                $locationIds = Location::query()
                    ->whereIn('code', $userData['location_codes'])
                    ->pluck('id');

                if ($locationIds->isNotEmpty()) {
                    $user->locations()->sync($locationIds);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
