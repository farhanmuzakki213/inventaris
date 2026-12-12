<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = [
            [
                'name' => 'Super Admin',
                'email' => 'superadmin@inventaris.test',
                'is_active' => true,
                'role' => 'super-admin',
            ],
            [
                'name' => 'Admin Lokasi',
                'email' => 'pic@inventaris.test',
                'is_active' => true,
                'role' => 'location-admin',
            ],
            [
                'name' => 'Operator Lapangan',
                'email' => 'operator@inventaris.test',
                'is_active' => true,
                'role' => 'operator',
            ],
            [
                'name' => 'Akun Nonaktif',
                'email' => 'inactive@inventaris.test',
                'is_active' => false,
                'role' => 'operator',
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
        }
    }
}
