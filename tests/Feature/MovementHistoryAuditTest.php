<?php

namespace Tests\Feature;

use App\Enums\EvidenceMediaType;
use App\Enums\MovementType;
use App\Models\Item;
use App\Models\Location;
use App\Models\MovementEvidence;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\LegacyTahap1Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Volt\Volt;
use Tests\TestCase;

class MovementHistoryAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LegacyTahap1Seeder::class);
    }

    public function test_guests_redirected_and_history_scopes_by_assigned_locations(): void
    {
        $this->get(route('movements.index'))->assertRedirect(route('login'));

        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $bdg = Location::where('code', 'CBG-BDG')->firstOrFail();
        $sby = Location::where('code', 'CBG-SBY')->firstOrFail();
        $item = Item::where('sku', 'BRG-001')->firstOrFail();

        $superAdmin = User::where('email', 'superadmin@inventaris.test')->firstOrFail();
        $pic = User::where('email', 'pic@inventaris.test')->firstOrFail();
        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();

        $this->createMovement($jkt, $item, $operator, 'MOV-20261212-JKT001', MovementType::IN, 10);
        $this->createMovement($bdg, $item, $pic, 'MOV-20261212-BDG001', MovementType::OUT, 4);
        $this->createMovement($sby, $item, $superAdmin, 'MOV-20261212-SBY001', MovementType::IN, 25);

        $this->actingAs($operator);
        $this->get(route('movements.index'))
            ->assertOk()
            ->assertSee('MOV-20261212-JKT001')
            ->assertDontSee('MOV-20261212-BDG001')
            ->assertDontSee('MOV-20261212-SBY001');

        $this->actingAs($pic);
        $this->get(route('movements.index'))
            ->assertOk()
            ->assertSee('MOV-20261212-JKT001')
            ->assertSee('MOV-20261212-BDG001')
            ->assertDontSee('MOV-20261212-SBY001');

        $this->actingAs($superAdmin);
        $this->get(route('movements.index'))
            ->assertOk()
            ->assertSee('MOV-20261212-JKT001')
            ->assertSee('MOV-20261212-BDG001')
            ->assertSee('MOV-20261212-SBY001');
    }

    public function test_opening_detail_for_unassigned_location_is_forbidden(): void
    {
        $bdg = Location::where('code', 'CBG-BDG')->firstOrFail();
        $sby = Location::where('code', 'CBG-SBY')->firstOrFail();
        $item = Item::where('sku', 'BRG-001')->firstOrFail();

        $superAdmin = User::where('email', 'superadmin@inventaris.test')->firstOrFail();
        $pic = User::where('email', 'pic@inventaris.test')->firstOrFail();
        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();

        $bdgMovement = $this->createMovement($bdg, $item, $superAdmin, 'MOV-20261212-BDG999', MovementType::IN, 5);
        $sbyMovement = $this->createMovement($sby, $item, $superAdmin, 'MOV-20261212-SBY999', MovementType::IN, 8);

        $this->actingAs($operator);
        Volt::test('movements.index')
            ->call('openDetail', $bdgMovement->id)
            ->assertForbidden();

        $this->actingAs($pic);
        Volt::test('movements.index')
            ->call('openDetail', $sbyMovement->id)
            ->assertForbidden();
    }

    public function test_history_filters_by_location_type_date_range_and_search(): void
    {
        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $bdg = Location::where('code', 'CBG-BDG')->firstOrFail();
        $item1 = Item::where('sku', 'BRG-001')->firstOrFail();
        $item2 = Item::where('sku', 'BRG-002')->firstOrFail();

        $superAdmin = User::where('email', 'superadmin@inventaris.test')->firstOrFail();
        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();

        $yesterday = CarbonImmutable::now(config('app.timezone'))->subDay();
        $today = CarbonImmutable::now(config('app.timezone'));

        $this->createMovement($jkt, $item1, $operator, 'MOV-20261211-AAA111', MovementType::IN, 10, $yesterday);
        $this->createMovement($bdg, $item2, $superAdmin, 'MOV-20261212-BBB222', MovementType::OUT, 3, $today);

        $this->actingAs($superAdmin);

        // Filter by location
        Volt::test('movements.index')
            ->set('locationFilter', (string) $bdg->id)
            ->assertSee('MOV-20261212-BBB222')
            ->assertDontSee('MOV-20261211-AAA111');

        // Filter by type
        Volt::test('movements.index')
            ->set('typeFilter', MovementType::IN->value)
            ->assertSee('MOV-20261211-AAA111')
            ->assertDontSee('MOV-20261212-BBB222');

        // Filter by date range
        Volt::test('movements.index')
            ->set('dateFrom', $today->format('Y-m-d'))
            ->set('dateTo', $today->format('Y-m-d'))
            ->assertSee('MOV-20261212-BBB222')
            ->assertDontSee('MOV-20261211-AAA111');

        // Case-insensitive search by SKU, operator name, or reference number + resetFilters
        Volt::test('movements.index')
            ->set('search', 'brg-001')
            ->assertSee('MOV-20261211-AAA111')
            ->assertDontSee('MOV-20261212-BBB222')
            ->call('resetFilters')
            ->assertSee('MOV-20261211-AAA111')
            ->assertSee('MOV-20261212-BBB222');
    }

    public function test_detail_modal_displays_photo_video_officer_metadata_and_map_links(): void
    {
        Storage::fake('public');

        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $item = Item::where('sku', 'BRG-001')->firstOrFail();
        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();

        $movement = $this->createMovement($jkt, $item, $operator, 'MOV-20261212-DET001', MovementType::IN, 12);

        $photoPath = UploadedFile::fake()->image('bukti-audit.jpg')->store('evidences/2026/12/MOV-20261212-DET001', 'public');
        $videoPath = UploadedFile::fake()->create('video-audit.mp4', 512, 'video/mp4')->store('evidences/2026/12/MOV-20261212-DET001', 'public');

        MovementEvidence::create([
            'stock_movement_id' => $movement->id,
            'media_type' => EvidenceMediaType::Image,
            'file_path' => $photoPath,
            'mime_type' => 'image/jpeg',
            'file_size_bytes' => 102400,
        ]);

        MovementEvidence::create([
            'stock_movement_id' => $movement->id,
            'media_type' => EvidenceMediaType::Video,
            'file_path' => $videoPath,
            'mime_type' => 'video/mp4',
            'file_size_bytes' => 524288,
        ]);

        $this->actingAs($operator);

        Volt::test('movements.index')
            ->call('openDetail', $movement->id)
            ->assertSet('showDetailModal', true)
            ->assertSee('MOV-20261212-DET001')
            ->assertSee($operator->name)
            ->assertSee($operator->email)
            ->assertSee('-6.14867300, 106.87584200')
            ->assertSee(asset('storage/'.ltrim($photoPath, '/')))
            ->assertSee(asset('storage/'.ltrim($videoPath, '/')))
            ->assertSee('https://www.google.com/maps?q=-6.14867300,106.87584200')
            ->assertSee('https://www.openstreetmap.org/?mlat=-6.14867300&mlon=106.87584200');
    }

    public function test_detail_modal_asset_urls_follow_active_request_host_and_port(): void
    {
        Storage::fake('public');

        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $item = Item::where('sku', 'BRG-001')->firstOrFail();
        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();

        $movement = $this->createMovement($jkt, $item, $operator, 'MOV-20261212-PORT01', MovementType::IN, 5);
        $photoPath = UploadedFile::fake()->image('bukti-port.jpg')->store('evidences/2026/12/MOV-20261212-PORT01', 'public');

        MovementEvidence::create([
            'stock_movement_id' => $movement->id,
            'media_type' => EvidenceMediaType::Image,
            'file_path' => $photoPath,
            'mime_type' => 'image/jpeg',
            'file_size_bytes' => 51200,
        ]);

        $this->actingAs($operator);

        URL::forceRootUrl('http://127.0.0.1:8000');

        try {
            Volt::test('movements.index')
                ->call('openDetail', $movement->id)
                ->assertSee('http://127.0.0.1:8000/storage/'.ltrim($photoPath, '/'))
                ->assertDontSee('http://localhost/storage/'.ltrim($photoPath, '/'));
        } finally {
            URL::forceRootUrl(null);
        }
    }

    public function test_location_admin_can_verify_assigned_movement_and_operator_cannot(): void
    {
        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $item = Item::where('sku', 'BRG-001')->firstOrFail();
        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();
        $pic = User::where('email', 'pic@inventaris.test')->firstOrFail();

        $movement = $this->createMovement($jkt, $item, $operator, 'MOV-20261212-VER001', MovementType::IN, 7);

        $this->actingAs($operator);
        Volt::test('movements.index')
            ->call('openDetail', $movement->id)
            ->call('verifySelectedMovement')
            ->assertForbidden();

        $this->assertNull($movement->fresh()->verified_at);

        $this->actingAs($pic);
        Volt::test('movements.index')
            ->call('openDetail', $movement->id)
            ->set('verificationNotes', 'Foto jelas dan titik GPS sesuai gudang.')
            ->call('verifySelectedMovement')
            ->assertHasNoErrors();

        $movement->refresh();
        $this->assertSame($pic->id, $movement->verified_by);
        $this->assertNotNull($movement->verified_at);
        $this->assertSame('Foto jelas dan titik GPS sesuai gudang.', $movement->verification_notes);
    }

    protected function createMovement(
        Location $location,
        Item $item,
        User $user,
        string $referenceNumber,
        MovementType $type,
        float $quantity,
        ?CarbonImmutable $timestamp = null,
    ): StockMovement {
        $time = $timestamp ?? CarbonImmutable::now(config('app.timezone'));

        $movement = StockMovement::create([
            'reference_number' => $referenceNumber,
            'location_id' => $location->id,
            'item_id' => $item->id,
            'user_id' => $user->id,
            'type' => $type,
            'quantity' => $quantity,
            'notes' => 'Catatan pengujian '.$referenceNumber,
            'captured_latitude' => -6.14867300,
            'captured_longitude' => 106.87584200,
            'location_accuracy_m' => 11.2,
            'captured_at' => $time,
        ]);

        if ($timestamp !== null) {
            $movement->forceFill([
                'created_at' => $time,
                'updated_at' => $time,
            ])->saveQuietly();
        }

        return $movement;
    }
}
