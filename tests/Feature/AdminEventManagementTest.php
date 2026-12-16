<?php

namespace Tests\Feature;

use App\Enums\AssignmentRole;
use App\Models\Event;
use App\Models\EventLocation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class AdminEventManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_administrator_can_create_event_with_two_distinct_locations_assignments_and_items(): void
    {
        $admin = User::where('email', 'admin@event.test')->firstOrFail();

        $koordinator1 = User::factory()->create(['name' => 'Koordinator 1', 'email' => 'koor1@event.test']);
        $koordinator1->assignRole('koordinator');

        $pengawas1 = User::factory()->create(['name' => 'Pengawas 1', 'email' => 'pengawas1@event.test']);
        $pengawas1->assignRole('pengawas');

        $koordinator2 = User::factory()->create(['name' => 'Koordinator 2', 'email' => 'koor2@event.test']);
        $koordinator2->assignRole('koordinator');

        $pengawas2 = User::factory()->create(['name' => 'Pengawas 2', 'email' => 'pengawas2@event.test']);
        $pengawas2->assignRole('pengawas');

        $this->actingAs($admin);

        $this->get(route('admin.events.index'))->assertOk();

        Volt::test('admin.events.index')
            ->call('openCreate')
            ->set('code', 'ev-tes-2026')
            ->set('name', 'Tes CPNS Regional Riau')
            ->set('start_date', '2026-12-15')
            ->set('end_date', '2026-12-18')
            ->set('description', 'Event dengan 2 titik lokasi berbeda')
            ->call('save')
            ->assertHasNoErrors();

        $event = Event::where('code', 'EV-TES-2026')->firstOrFail();

        $this->get(route('admin.events.locations', $event))->assertOk();

        // Create 2 locations in the same event
        Volt::test('admin.events.locations', ['event' => $event])
            ->call('openCreateLocation')
            ->set('location_code', 'loc-a')
            ->set('location_name', 'Titik Lokasi A')
            ->set('address', 'Jl. Sudirman No. 1')
            ->set('latitude', '0.51000000')
            ->set('longitude', '101.44000000')
            ->call('saveLocation')
            ->assertHasNoErrors()
            ->call('openCreateLocation')
            ->set('location_code', 'loc-b')
            ->set('location_name', 'Titik Lokasi B')
            ->set('address', 'Jl. Riau No. 2')
            ->set('latitude', '0.52000000')
            ->set('longitude', '101.45000000')
            ->call('saveLocation')
            ->assertHasNoErrors();

        $locA = EventLocation::where('event_id', $event->id)->where('location_code', 'LOC-A')->firstOrFail();
        $locB = EventLocation::where('event_id', $event->id)->where('location_code', 'LOC-B')->firstOrFail();

        // Assign distinct Coordinator & Supervisor to each location
        Volt::test('admin.events.locations', ['event' => $event])
            ->call('openAssignments', $locA->id)
            ->set('selectedCoordinatorId', (string) $koordinator1->id)
            ->set('selectedSupervisorId', (string) $pengawas1->id)
            ->call('saveAssignments')
            ->assertHasNoErrors()
            ->call('openAssignments', $locB->id)
            ->set('selectedCoordinatorId', (string) $koordinator2->id)
            ->set('selectedSupervisorId', (string) $pengawas2->id)
            ->call('saveAssignments')
            ->assertHasNoErrors();

        // Add distinct items per location
        Volt::test('admin.events.locations', ['event' => $event])
            ->call('openItems', $locA->id)
            ->set('item_code', 'a-01')
            ->set('item_name', 'Laptop Meja Registrasi A')
            ->set('unit', 'unit')
            ->set('sort_order', 1)
            ->call('saveItem')
            ->assertHasNoErrors()
            ->call('openItems', $locB->id)
            ->set('item_code', 'b-01')
            ->set('item_name', 'Genset Cadangan B')
            ->set('unit', 'set')
            ->set('sort_order', 1)
            ->call('saveItem')
            ->assertHasNoErrors();

        $this->assertTrue($koordinator1->hasAccessToEventLocation($locA, AssignmentRole::Coordinator));
        $this->assertFalse($koordinator1->hasAccessToEventLocation($locB, AssignmentRole::Coordinator));
        $this->assertTrue($koordinator2->hasAccessToEventLocation($locB, AssignmentRole::Coordinator));

        $this->assertTrue($pengawas1->hasAccessToEventLocation($locA, AssignmentRole::Supervisor));
        $this->assertTrue($pengawas2->hasAccessToEventLocation($locB, AssignmentRole::Supervisor));

        $this->assertSame(['ITM-LOC-A-001'], $locA->items()->pluck('item_code')->all());
        $this->assertSame(['ITM-LOC-B-001'], $locB->items()->pluck('item_code')->all());
    }

    public function test_administrator_can_manage_users_across_six_roles_and_cannot_deactivate_self(): void
    {
        $admin = User::where('email', 'admin@event.test')->firstOrFail();
        $this->actingAs($admin);

        $this->get(route('admin.users.index'))->assertOk();

        Volt::test('admin.users.index')
            ->call('openCreate')
            ->set('name', 'Pengawas Baru')
            ->set('email', 'pengawas.baru@event.test')
            ->set('password', 'password123')
            ->set('role', 'pengawas')
            ->set('is_active', true)
            ->call('save')
            ->assertHasNoErrors();

        $created = User::where('email', 'pengawas.baru@event.test')->firstOrFail();
        $this->assertTrue($created->hasRole('pengawas'));
        $this->assertTrue($created->is_active);

        Volt::test('admin.users.index')
            ->call('openEdit', $admin->id)
            ->set('is_active', false)
            ->call('save')
            ->assertHasErrors(['is_active']);

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_non_administrator_roles_cannot_access_admin_event_or_user_management(): void
    {
        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $nonAdminEmails = [
            'pimpinan@event.test',
            'inspektorat@event.test',
            'ppk@event.test',
            'pengawas@event.test',
            'koordinator@event.test',
        ];

        foreach ($nonAdminEmails as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->actingAs($user);

            $this->get(route('admin.events.index'))->assertForbidden();
            $this->get(route('admin.events.locations', $event))->assertForbidden();
            $this->get(route('admin.users.index'))->assertForbidden();

            Volt::test('admin.events.index')->assertForbidden();
            Volt::test('admin.events.locations', ['event' => $event])->assertForbidden();
            Volt::test('admin.users.index')->assertForbidden();
        }
    }
}
