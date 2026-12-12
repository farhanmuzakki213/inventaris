<?php

namespace Database\Seeders;

use App\Models\Item;
use Illuminate\Database\Seeder;

class ItemSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $items = [
            [
                'sku' => 'BRG-001',
                'name' => 'Kertas A4 80gsm',
                'unit' => 'box',
                'description' => 'Kertas fotokopi ukuran A4 80 gram (1 box = 5 rim)',
            ],
            [
                'sku' => 'BRG-002',
                'name' => 'Lakban Bening 48mm',
                'unit' => 'pcs',
                'description' => 'Lakban packing standar ukuran 48mm x 90 yard',
            ],
            [
                'sku' => 'BRG-003',
                'name' => 'Plastik Bubble Wrap 125cm',
                'unit' => 'roll',
                'description' => 'Pelindung kemasan barang pecah belah lebar 125cm',
            ],
            [
                'sku' => 'BRG-004',
                'name' => 'Biji Plastik HDPE',
                'unit' => 'kg',
                'description' => 'Bahan baku produksi kemasan HDPE curah per kilogram',
            ],
            [
                'sku' => 'BRG-005',
                'name' => 'Pallet Kayu Standar',
                'unit' => 'unit',
                'description' => 'Pallet kayu ukuran 120x100cm untuk penyimpanan gudang',
            ],
        ];

        foreach ($items as $item) {
            Item::updateOrCreate(
                ['sku' => $item['sku']],
                $item,
            );
        }
    }
}
