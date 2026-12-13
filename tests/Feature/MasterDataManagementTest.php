<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ItemStock;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\LegacyTahap1Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class MasterDataManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LegacyTahap1Seeder::class);
    }

    public function test_super_admin_can_manage_locations(): void
    {
        $superAdmin = User::where('email', 'superadmin@inventaris.test')->firstOrFail();
        $this->actingAs($superAdmin);

        $this->get(route('locations.index'))->assertOk();

        Volt::test('locations.index')
            ->call('openCreate')
            ->set('code', 'cbg-mlg')
            ->set('name', 'Cabang Malang')
            ->set('address', 'Jl. Ijen No. 12')
            ->set('latitude', '-7.96662000')
            ->set('longitude', '112.63263200')
            ->set('is_active', true)
            ->call('save')
            ->assertHasNoErrors();

        $location = Location::where('code', 'CBG-MLG')->firstOrFail();
        $this->assertSame('Cabang Malang', $location->name);
        $this->assertTrue($location->is_active);

        Volt::test('locations.index')
            ->call('toggleActive', $location->id);

        $this->assertFalse($location->fresh()->is_active);
    }

    public function test_super_admin_can_manage_items_and_cannot_delete_item_with_stock(): void
    {
        $superAdmin = User::where('email', 'superadmin@inventaris.test')->firstOrFail();
        $this->actingAs($superAdmin);

        $this->get(route('items.index'))->assertOk();

        Volt::test('items.index')
            ->call('openCreate')
            ->set('sku', 'brg-999')
            ->set('name', 'Tinta Printer Hitam')
            ->set('unit', 'pcs')
            ->set('description', 'Botol tinta 100ml')
            ->call('save')
            ->assertHasNoErrors();

        $item = Item::where('sku', 'BRG-999')->firstOrFail();
        $location = Location::where('code', 'GDG-JKT')->firstOrFail();

        ItemStock::create([
            'location_id' => $location->id,
            'item_id' => $item->id,
            'quantity' => 5,
        ]);

        Volt::test('items.index')
            ->call('delete', $item->id);

        $this->assertDatabaseHas('items', ['id' => $item->id]);

        $item->itemStocks()->delete();

        Volt::test('items.index')
            ->call('delete', $item->id);

        $this->assertDatabaseMissing('items', ['id' => $item->id]);
    }

    public function test_super_admin_can_create_user_and_sync_assigned_locations(): void
    {
        $superAdmin = User::where('email', 'superadmin@inventaris.test')->firstOrFail();
        $this->actingAs($superAdmin);

        $this->get(route('users.index'))->assertOk();

        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $sby = Location::where('code', 'CBG-SBY')->firstOrFail();

        Volt::test('users.index')
            ->call('openCreate')
            ->set('name', 'Operator Surabaya')
            ->set('email', 'ops.sby@inventaris.test')
            ->set('password', 'password123')
            ->set('role', 'operator')
            ->set('is_active', true)
            ->set('selectedLocations', [(string) $jkt->id, (string) $sby->id])
            ->call('save')
            ->assertHasNoErrors();

        $newUser = User::where('email', 'ops.sby@inventaris.test')->firstOrFail();
        $this->assertTrue($newUser->hasRole('operator'));
        $this->assertEqualsCanonicalizing([$jkt->id, $sby->id], $newUser->locations()->pluck('locations.id')->all());
    }

    public function test_non_super_admin_cannot_manage_master_data_and_only_sees_assigned_locations(): void
    {
        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();
        $pic = User::where('email', 'pic@inventaris.test')->firstOrFail();

        $this->actingAs($operator);
        $this->get(route('users.index'))->assertForbidden();

        $this->get(route('locations.index'))
            ->assertOk()
            ->assertSee('GDG-JKT')
            ->assertDontSee('CBG-SBY');

        Volt::test('locations.index')
            ->call('openCreate')
            ->assertForbidden();

        Volt::test('items.index')
            ->call('openCreate')
            ->assertForbidden();

        $this->actingAs($pic);
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('locations.index'))
            ->assertOk()
            ->assertSee('GDG-JKT')
            ->assertSee('CBG-BDG')
            ->assertDontSee('CBG-SBY');
    }

    public function test_dashboard_scopes_stock_summary_to_user_locations(): void
    {
        $jkt = Location::where('code', 'GDG-JKT')->firstOrFail();
        $sby = Location::where('code', 'CBG-SBY')->firstOrFail();
        $item1 = Item::where('sku', 'BRG-001')->firstOrFail();
        $item2 = Item::where('sku', 'BRG-002')->firstOrFail();

        ItemStock::create([
            'location_id' => $jkt->id,
            'item_id' => $item1->id,
            'quantity' => 25,
        ]);

        ItemStock::create([
            'location_id' => $sby->id,
            'item_id' => $item2->id,
            'quantity' => 99,
        ]);

        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();

        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('BRG-001')
            ->assertDontSee('BRG-002');
    }
}
