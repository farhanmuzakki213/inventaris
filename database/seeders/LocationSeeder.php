<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $locations = [
            [
                'code' => 'GDG-JKT',
                'name' => 'Gudang Pusat Jakarta',
                'address' => 'Jl. Industri Raya No. 10, Jakarta Utara',
                'latitude' => -6.14867300,
                'longitude' => 106.87584200,
                'is_active' => true,
            ],
            [
                'code' => 'CBG-BDG',
                'name' => 'Cabang Bandung',
                'address' => 'Jl. Soekarno Hatta No. 215, Bandung',
                'latitude' => -6.94420100,
                'longitude' => 107.60382100,
                'is_active' => true,
            ],
            [
                'code' => 'CBG-SBY',
                'name' => 'Cabang Surabaya',
                'address' => 'Jl. Rungkut Industri III No. 45, Surabaya',
                'latitude' => -7.32645100,
                'longitude' => 112.76239000,
                'is_active' => true,
            ],
        ];

        foreach ($locations as $location) {
            Location::updateOrCreate(
                ['code' => $location['code']],
                $location,
            );
        }
    }
}
