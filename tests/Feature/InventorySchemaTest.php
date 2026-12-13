<?php

namespace Tests\Feature;

use App\Enums\EvidenceMediaType;
use App\Enums\MovementType;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\Location;
use App\Models\MovementEvidence;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\LegacyTahap1Seeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventorySchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_unique_constraints_are_enforced_on_locations_items_and_stocks(): void
    {
        $location = Location::create([
            'code' => 'GDG-TEST',
            'name' => 'Gudang Test',
        ]);

        $item = Item::create([
            'sku' => 'SKU-TEST-1',
            'name' => 'Barang Test',
            'unit' => 'pcs',
        ]);

        ItemStock::create([
            'location_id' => $location->id,
            'item_id' => $item->id,
            'quantity' => 10,
        ]);

        $this->expectException(QueryException::class);

        ItemStock::create([
            'location_id' => $location->id,
            'item_id' => $item->id,
            'quantity' => 5,
        ]);
    }

    public function test_stock_movement_supports_multiple_image_and_video_evidences(): void
    {
        $this->seed(LegacyTahap1Seeder::class);

        $location = Location::where('code', 'GDG-JKT')->firstOrFail();
        $item = Item::where('sku', 'BRG-001')->firstOrFail();
        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();

        $movement = StockMovement::create([
            'reference_number' => 'MOV-20261212-0001',
            'location_id' => $location->id,
            'item_id' => $item->id,
            'user_id' => $operator->id,
            'type' => MovementType::IN,
            'quantity' => 12.50,
            'notes' => 'Penerimaan barang dengan 3 foto dan 1 video',
            'captured_latitude' => -6.14867300,
            'captured_longitude' => 106.87584200,
            'location_accuracy_m' => 8.5,
            'captured_at' => now(),
        ]);

        foreach (range(1, 3) as $index) {
            MovementEvidence::create([
                'stock_movement_id' => $movement->id,
                'media_type' => EvidenceMediaType::Image,
                'file_path' => "evidences/photo-{$index}.jpg",
                'mime_type' => 'image/jpeg',
                'file_size_bytes' => 102400 * $index,
            ]);
        }

        MovementEvidence::create([
            'stock_movement_id' => $movement->id,
            'media_type' => EvidenceMediaType::Video,
            'file_path' => 'evidences/unboxing.mp4',
            'mime_type' => 'video/mp4',
            'file_size_bytes' => 2048000,
        ]);

        $movement->refresh();

        $this->assertCount(4, $movement->evidences);
        $this->assertCount(3, $movement->imageEvidences);
        $this->assertCount(1, $movement->videoEvidences);
        $this->assertSame(MovementType::IN, $movement->type);
        $this->assertTrue($movement->location->is($location));
        $this->assertTrue($movement->item->is($item));
        $this->assertTrue($movement->user->is($operator));
    }

    public function test_user_accessible_locations_scope_by_role_and_assignment(): void
    {
        $this->seed(LegacyTahap1Seeder::class);

        $superAdmin = User::where('email', 'superadmin@inventaris.test')->firstOrFail();
        $pic = User::where('email', 'pic@inventaris.test')->firstOrFail();
        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();

        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $bdg = Location::where('code', 'CBG-BDG')->firstOrFail();
        $sby = Location::where('code', 'CBG-SBY')->firstOrFail();

        $this->assertCount(3, $superAdmin->accessibleLocations()->get());
        $this->assertTrue($superAdmin->hasAccessToLocation($sby));

        $this->assertEqualsCanonicalizing([$jkt->id, $bdg->id], $pic->accessibleLocationIds()->all());
        $this->assertTrue($pic->hasAccessToLocation($bdg));
        $this->assertFalse($pic->hasAccessToLocation($sby));

        $this->assertSame([$jkt->id], $operator->accessibleLocationIds()->all());
        $this->assertTrue($operator->hasAccessToLocation($jkt));
        $this->assertFalse($operator->hasAccessToLocation($bdg));
    }
}
