<?php

namespace Database\Seeders;

use App\Enums\AssignmentRole;
use App\Models\Event;
use App\Models\EventLocation;
use App\Models\EventLocationAssignment;
use App\Models\EventLocationItem;
use App\Models\User;
use Illuminate\Database\Seeder;

class EventDemoSeeder extends Seeder
{
    /**
     * Seed an example multi-location event with distinct assignments and item checklists.
     */
    public function run(): void
    {
        $event = Event::updateOrCreate(
            ['code' => 'EV-CPNS-2026'],
            [
                'name' => 'Pelaksanaan Seleksi CPNS 2026',
                'start_date' => '2026-12-13',
                'end_date' => '2026-12-20',
                'description' => 'Event contoh multi-lokasi untuk pemantauan absensi, dokumentasi item, dan berita acara kegiatan.',
            ],
        );

        $locationOne = EventLocation::updateOrCreate(
            ['event_id' => $event->id, 'location_code' => 'PKU-01'],
            [
                'location_name' => 'Titik Lokasi Pekanbaru 1 (Gedung Utama)',
                'address' => 'Jl. Jenderal Sudirman No. 101, Pekanbaru',
                'latitude' => '0.50706770',
                'longitude' => '101.44777930',
            ],
        );

        $locationTwo = EventLocation::updateOrCreate(
            ['event_id' => $event->id, 'location_code' => 'PKU-02'],
            [
                'location_name' => 'Titik Lokasi Pekanbaru 2 (Kampus B)',
                'address' => 'Jl. HR Soebrantas Km 12, Pekanbaru',
                'latitude' => '0.46489120',
                'longitude' => '101.38495010',
            ],
        );

        $koordinator = User::where('email', 'koordinator@event.test')->first();
        $pengawas = User::where('email', 'pengawas@event.test')->first();

        if ($koordinator) {
            EventLocationAssignment::firstOrCreate([
                'event_location_id' => $locationOne->id,
                'user_id' => $koordinator->id,
                'assignment_role' => AssignmentRole::Coordinator->value,
            ]);
        }

        if ($pengawas) {
            EventLocationAssignment::firstOrCreate([
                'event_location_id' => $locationOne->id,
                'user_id' => $pengawas->id,
                'assignment_role' => AssignmentRole::Supervisor->value,
            ]);
        }

        $locationOneItems = [
            [
                'item_code' => 'ITM-PKU-01-001',
                'item_name' => 'Meja Registrasi & Scanner KTP',
                'quantity' => 4,
                'unit' => 'unit',
                'description' => 'Meja registrasi peserta lengkap dengan scanner KTP dan laptop verifikasi.',
                'sort_order' => 1,
            ],
            [
                'item_code' => 'ITM-PKU-01-002',
                'item_name' => 'Server & UPS Ruang CAT Utama',
                'quantity' => 2,
                'unit' => 'set',
                'description' => 'Server lokal ujian CAT beserta UPS cadangan daya utama.',
                'sort_order' => 2,
            ],
            [
                'item_code' => 'ITM-PKU-01-003',
                'item_name' => 'Papan Informasi & Alur Peserta',
                'quantity' => 3,
                'unit' => 'unit',
                'description' => 'Papan petunjuk ruang ujian dan jadwal sesi peserta.',
                'sort_order' => 3,
            ],
        ];

        foreach ($locationOneItems as $itemData) {
            EventLocationItem::updateOrCreate(
                ['event_location_id' => $locationOne->id, 'item_code' => $itemData['item_code']],
                [
                    'item_name' => $itemData['item_name'],
                    'quantity' => $itemData['quantity'],
                    'unit' => $itemData['unit'],
                    'description' => $itemData['description'],
                    'sort_order' => $itemData['sort_order'],
                ],
            );
        }

        $locationTwoItems = [
            [
                'item_code' => 'ITM-PKU-02-001',
                'item_name' => 'Tenda Tunggu Peserta',
                'quantity' => 2,
                'unit' => 'unit',
                'description' => 'Tenda tunggu peserta di area halaman Kampus B.',
                'sort_order' => 1,
            ],
            [
                'item_code' => 'ITM-PKU-02-002',
                'item_name' => 'Generator Cadangan Lokasi 2',
                'quantity' => 1,
                'unit' => 'unit',
                'description' => 'Genset cadangan berkapasitas minimal 20 kVA.',
                'sort_order' => 2,
            ],
        ];

        foreach ($locationTwoItems as $itemData) {
            EventLocationItem::updateOrCreate(
                ['event_location_id' => $locationTwo->id, 'item_code' => $itemData['item_code']],
                [
                    'item_name' => $itemData['item_name'],
                    'quantity' => $itemData['quantity'],
                    'unit' => $itemData['unit'],
                    'description' => $itemData['description'],
                    'sort_order' => $itemData['sort_order'],
                ],
            );
        }
    }
}
