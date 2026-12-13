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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class StockMovementTransactionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LegacyTahap1Seeder::class);
    }

    public function test_guests_and_unauthorized_roles_cannot_access_movement_create(): void
    {
        $this->get(route('movements.create'))->assertRedirect(route('login'));

        $pic = User::where('email', 'pic@inventaris.test')->firstOrFail();
        $this->actingAs($pic);
        $this->get(route('movements.create'))->assertForbidden();
        $this->get(route('dashboard'))->assertDontSee('Catat Transaksi');

        Volt::test('movements.create')->assertForbidden();

        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();
        $this->actingAs($operator);
        $this->get(route('movements.create'))->assertOk();
        $this->get(route('dashboard'))->assertSee('Catat Transaksi');

        $superAdmin = User::where('email', 'superadmin@inventaris.test')->firstOrFail();
        $this->actingAs($superAdmin);
        $this->get(route('movements.create'))->assertOk();
    }

    public function test_operator_location_is_auto_selected_and_unassigned_or_inactive_locations_are_rejected(): void
    {
        Storage::fake('public');

        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();
        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $sby = Location::where('code', 'CBG-SBY')->firstOrFail();
        $item = Item::where('sku', 'BRG-001')->firstOrFail();

        $this->actingAs($operator);

        Volt::test('movements.create')
            ->assertSet('location_id', (string) $jkt->id)
            ->set('type', MovementType::IN->value)
            ->set('location_id', (string) $sby->id)
            ->set('item_id', (string) $item->id)
            ->set('quantity', '5')
            ->set('photos', [UploadedFile::fake()->image('foto-1.jpg')])
            ->set('capturedLatitude', '-6.14867300')
            ->set('capturedLongitude', '106.87584200')
            ->set('locationAccuracyM', '12.5')
            ->set('capturedAt', now()->toIso8601String())
            ->call('submit')
            ->assertForbidden();

        $this->assertDatabaseCount('stock_movements', 0);

        $jkt->update(['is_active' => false]);

        Volt::test('movements.create')
            ->set('type', MovementType::IN->value)
            ->set('location_id', (string) $jkt->id)
            ->set('item_id', (string) $item->id)
            ->set('quantity', '5')
            ->set('photos', [UploadedFile::fake()->image('foto-2.jpg')])
            ->set('capturedLatitude', '-6.14867300')
            ->set('capturedLongitude', '106.87584200')
            ->set('locationAccuracyM', '12.5')
            ->set('capturedAt', now()->toIso8601String())
            ->call('submit')
            ->assertForbidden();

        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_operator_can_record_stock_in_with_multiple_photos_video_and_gps(): void
    {
        Storage::fake('public');

        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();
        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $item = Item::where('sku', 'BRG-001')->firstOrFail();

        $this->actingAs($operator);

        $photo1 = UploadedFile::fake()->image('kedatangan-1.jpg', 800, 600);
        $photo2 = UploadedFile::fake()->image('kedatangan-2.png', 800, 600);
        $video = UploadedFile::fake()->create('unboxing.mp4', 1024, 'video/mp4');

        Volt::test('movements.create')
            ->set('type', MovementType::IN->value)
            ->set('location_id', (string) $jkt->id)
            ->set('item_id', (string) $item->id)
            ->set('quantity', '15.50')
            ->set('notes', 'Penerimaan batch pertama')
            ->set('newPhotos', [$photo1])
            ->set('newPhotos', [$photo2])
            ->set('video', $video)
            ->set('capturedLatitude', '-6.14867300')
            ->set('capturedLongitude', '106.87584200')
            ->set('locationAccuracyM', '9.45')
            ->set('capturedAt', '2026-12-12T10:15:00+07:00')
            ->call('submit')
            ->assertHasNoErrors();

        $movement = StockMovement::with('evidences')->firstOrFail();
        $this->assertStringStartsWith('MOV-', $movement->reference_number);
        $this->assertSame(MovementType::IN, $movement->type);
        $this->assertSame('15.50', number_format((float) $movement->quantity, 2, '.', ''));
        $this->assertSame('-6.14867300', (string) $movement->captured_latitude);
        $this->assertSame('106.87584200', (string) $movement->captured_longitude);
        $this->assertSame(9.45, $movement->location_accuracy_m);
        $this->assertCount(3, $movement->evidences);
        $this->assertCount(2, $movement->imageEvidences);
        $this->assertCount(1, $movement->videoEvidences);

        foreach ($movement->evidences as $evidence) {
            Storage::disk('public')->assertExists($evidence->file_path);
        }

        $stock = ItemStock::where('location_id', $jkt->id)->where('item_id', $item->id)->firstOrFail();
        $this->assertSame('15.50', number_format((float) $stock->quantity, 2, '.', ''));

        // Record a second IN movement to confirm accumulation on existing ItemStock row
        Volt::test('movements.create')
            ->set('type', MovementType::IN->value)
            ->set('location_id', (string) $jkt->id)
            ->set('item_id', (string) $item->id)
            ->set('quantity', '4.50')
            ->set('photos', [UploadedFile::fake()->image('kedatangan-3.webp')])
            ->set('capturedLatitude', '-6.14867300')
            ->set('capturedLongitude', '106.87584200')
            ->set('capturedAt', '2026-12-12T10:30:00+07:00')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame('20.00', number_format((float) $stock->fresh()->quantity, 2, '.', ''));
    }

    public function test_stock_out_reduces_balance_and_rejects_insufficient_stock(): void
    {
        Storage::fake('public');

        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();
        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $item = Item::where('sku', 'BRG-002')->firstOrFail();

        $stock = ItemStock::create([
            'location_id' => $jkt->id,
            'item_id' => $item->id,
            'quantity' => '10.00',
        ]);

        $this->actingAs($operator);

        // Valid OUT movement
        Volt::test('movements.create')
            ->call('setType', MovementType::OUT->value)
            ->set('location_id', (string) $jkt->id)
            ->set('item_id', (string) $item->id)
            ->set('quantity', '3.25')
            ->set('photos', [UploadedFile::fake()->image('keluar-1.jpg')])
            ->set('capturedLatitude', '-6.14867300')
            ->set('capturedLongitude', '106.87584200')
            ->set('capturedAt', now()->toIso8601String())
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame('6.75', number_format((float) $stock->fresh()->quantity, 2, '.', ''));
        $existingFilesCount = count(Storage::disk('public')->allFiles());
        $this->assertSame(1, $existingFilesCount);

        // Exceeding available stock must fail cleanly without creating movements or orphan files
        Volt::test('movements.create')
            ->call('setType', MovementType::OUT->value)
            ->set('location_id', (string) $jkt->id)
            ->set('item_id', (string) $item->id)
            ->set('quantity', '7.00')
            ->set('photos', [UploadedFile::fake()->image('keluar-gagal.jpg')])
            ->set('capturedLatitude', '-6.14867300')
            ->set('capturedLongitude', '106.87584200')
            ->set('capturedAt', now()->toIso8601String())
            ->call('submit')
            ->assertHasErrors(['quantity']);

        $this->assertSame('6.75', number_format((float) $stock->fresh()->quantity, 2, '.', ''));
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertCount($existingFilesCount, Storage::disk('public')->allFiles());

        // Exact remaining balance OUT should succeed down to 0.00
        Volt::test('movements.create')
            ->call('setType', MovementType::OUT->value)
            ->set('location_id', (string) $jkt->id)
            ->set('item_id', (string) $item->id)
            ->set('quantity', '6.75')
            ->set('photos', [UploadedFile::fake()->image('keluar-habis.jpg')])
            ->set('capturedLatitude', '-6.14867300')
            ->set('capturedLongitude', '106.87584200')
            ->set('capturedAt', now()->toIso8601String())
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame('0.00', number_format((float) $stock->fresh()->quantity, 2, '.', ''));

        // Further OUT when stock is 0.00 must be rejected
        Volt::test('movements.create')
            ->call('setType', MovementType::OUT->value)
            ->set('location_id', (string) $jkt->id)
            ->set('item_id', (string) $item->id)
            ->set('quantity', '1')
            ->set('photos', [UploadedFile::fake()->image('keluar-nol.jpg')])
            ->set('capturedLatitude', '-6.14867300')
            ->set('capturedLongitude', '106.87584200')
            ->set('capturedAt', now()->toIso8601String())
            ->call('submit')
            ->assertHasErrors(['quantity']);
    }

    public function test_validation_rejects_missing_photos_oversized_files_invalid_mimes_and_invalid_gps(): void
    {
        Storage::fake('public');

        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();
        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $item = Item::where('sku', 'BRG-001')->firstOrFail();

        $this->actingAs($operator);

        // Missing photo & missing GPS
        Volt::test('movements.create')
            ->set('type', MovementType::IN->value)
            ->set('location_id', (string) $jkt->id)
            ->set('item_id', (string) $item->id)
            ->set('quantity', '2')
            ->call('submit')
            ->assertHasErrors(['photos', 'capturedLatitude', 'capturedLongitude', 'capturedAt']);

        // Oversized photo (> 5120 KB) and out-of-range GPS on submit
        $oversizedPhoto = UploadedFile::fake()->create('terlalu-besar.jpg', 5500, 'image/jpeg');

        Volt::test('movements.create')
            ->set('type', MovementType::IN->value)
            ->set('location_id', (string) $jkt->id)
            ->set('item_id', (string) $item->id)
            ->set('quantity', '2')
            ->set('photos', [$oversizedPhoto])
            ->set('capturedLatitude', '95.12345678')
            ->set('capturedLongitude', '185.12345678')
            ->set('capturedAt', now()->toIso8601String())
            ->call('submit')
            ->assertHasErrors(['photos.0', 'capturedLatitude', 'capturedLongitude']);

        // Oversized video (> 30720 KB) is rejected at Livewire upload / updatedVideo validation
        $oversizedVideo = UploadedFile::fake()->create('terlalu-besar.mp4', 31000, 'video/mp4');
        Volt::test('movements.create')
            ->set('video', $oversizedVideo)
            ->assertHasErrors(['video']);

        // Invalid document mime uploaded as photo
        $invalidFile = UploadedFile::fake()->create('dokumen.pdf', 200, 'application/pdf');
        Volt::test('movements.create')
            ->set('newPhotos', [$invalidFile])
            ->assertHasErrors(['newPhotos.0']);

        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('movement_evidences', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
