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
                'name' => 'Administrator',
                'email' => 'admin@event.test',
                'is_active' => true,
                'role' => 'administrator',
            ],
            [
                'name' => 'Pimpinan BKN',
                'email' => 'pimpinan@event.test',
                'is_active' => true,
                'role' => 'pimpinan-bkn',
            ],
            [
                'name' => 'Tim Inspektorat',
                'email' => 'inspektorat@event.test',
                'is_active' => true,
                'role' => 'inspektorat',
            ],
            [
                'name' => 'Pejabat Pembuat Komitmen (PPK)',
                'email' => 'ppk@event.test',
                'is_active' => true,
                'role' => 'ppk',
            ],
            [
                'name' => 'Pengawas Lapangan',
                'email' => 'pengawas@event.test',
                'is_active' => true,
                'role' => 'pengawas',
            ],
            [
                'name' => 'Koordinator Lapangan',
                'email' => 'koordinator@event.test',
                'is_active' => true,
                'role' => 'koordinator',
            ],
            [
                'name' => 'Akun Event Nonaktif',
                'email' => 'inactive.event@event.test',
                'is_active' => false,
                'role' => 'koordinator',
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
