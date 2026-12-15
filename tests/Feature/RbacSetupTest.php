<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RbacSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_six_roles_permissions_and_test_users_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(6, Role::count());
        $this->assertSame(13, Permission::count());
        $this->assertSame(7, User::count());
        $this->assertSame(6, User::active()->count());

        $admin = User::where('email', 'admin@event.test')->firstOrFail();
        $pimpinan = User::where('email', 'pimpinan@event.test')->firstOrFail();
        $inspektorat = User::where('email', 'inspektorat@event.test')->firstOrFail();
        $ppk = User::where('email', 'ppk@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $inactive = User::where('email', 'inactive.event@event.test')->firstOrFail();

        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->hasRole('administrator'));
        $this->assertTrue($admin->can('events.manage'));
        $this->assertTrue($admin->can('users.manage'));
        $this->assertTrue($admin->can('monitoring.view'));
        $this->assertFalse($admin->can('activities.review'));
        $this->assertFalse($admin->can('activities.create'));

        foreach ([$pimpinan, $inspektorat, $ppk] as $monitorUser) {
            $this->assertTrue($monitorUser->is_active);
            $this->assertTrue($monitorUser->can('attendances.view'));
            $this->assertTrue($monitorUser->can('activities.view'));
            $this->assertTrue($monitorUser->can('monitoring.view'));
            $this->assertTrue($monitorUser->can('monitoring.download'));
            $this->assertFalse($monitorUser->can('events.manage'));
            $this->assertFalse($monitorUser->can('attendances.create'));
            $this->assertFalse($monitorUser->can('activities.create'));
            $this->assertFalse($monitorUser->can('activities.submit'));
            $this->assertFalse($monitorUser->can('activities.review'));
        }

        $this->assertTrue($pimpinan->hasRole('pimpinan-bkn'));
        $this->assertTrue($inspektorat->hasRole('inspektorat'));
        $this->assertTrue($ppk->hasRole('ppk'));

        $this->assertTrue($pengawas->is_active);
        $this->assertTrue($pengawas->hasRole('pengawas'));
        $this->assertTrue($pengawas->can('attendances.create'));
        $this->assertTrue($pengawas->can('attendances.view'));
        $this->assertTrue($pengawas->can('activities.review'));
        $this->assertTrue($pengawas->can('activities.download-zip'));
        $this->assertFalse($pengawas->can('monitoring.download'));
        $this->assertFalse($pengawas->can('monitoring.view'));
        $this->assertFalse($pengawas->can('activities.create'));
        $this->assertFalse($pengawas->can('events.manage'));

        $this->assertTrue($koordinator->is_active);
        $this->assertTrue($koordinator->hasRole('koordinator'));
        $this->assertTrue($koordinator->can('field-members.manage'));
        $this->assertTrue($koordinator->can('attendances.create'));
        $this->assertTrue($koordinator->can('activities.create'));
        $this->assertTrue($koordinator->can('activities.submit'));
        $this->assertTrue($koordinator->can('activities.download-zip'));
        $this->assertFalse($koordinator->can('monitoring.download'));
        $this->assertFalse($koordinator->can('monitoring.view'));
        $this->assertFalse($koordinator->can('activities.review'));
        $this->assertFalse($koordinator->can('events.manage'));

        $this->assertFalse($inactive->is_active);
        $this->assertTrue($inactive->hasRole('koordinator'));
    }

    public function test_spatie_role_and_permission_middleware_protects_routes(): void
    {
        $this->seed(DatabaseSeeder::class);

        Route::middleware(['web', 'auth', 'permission:events.manage'])
            ->get('/_test/events-manage', fn () => 'ok');

        Route::middleware(['web', 'auth', 'permission:activities.review'])
            ->get('/_test/activities-review', fn () => 'ok');

        Route::middleware(['web', 'auth', 'permission:activities.create'])
            ->get('/_test/activities-create', fn () => 'ok');

        Route::middleware(['web', 'auth', 'role:pimpinan-bkn|inspektorat|ppk'])
            ->get('/_test/monitoring-exec', fn () => 'ok');

        $admin = User::where('email', 'admin@event.test')->firstOrFail();
        $pimpinan = User::where('email', 'pimpinan@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();

        $this->actingAs($admin)->get('/_test/events-manage')->assertOk();
        $this->actingAs($pengawas)->get('/_test/events-manage')->assertForbidden();
        $this->actingAs($koordinator)->get('/_test/events-manage')->assertForbidden();

        $this->actingAs($pengawas)->get('/_test/activities-review')->assertOk();
        $this->actingAs($koordinator)->get('/_test/activities-review')->assertForbidden();

        $this->actingAs($koordinator)->get('/_test/activities-create')->assertOk();
        $this->actingAs($pengawas)->get('/_test/activities-create')->assertForbidden();

        $this->actingAs($pimpinan)->get('/_test/monitoring-exec')->assertOk();
        $this->actingAs($koordinator)->get('/_test/monitoring-exec')->assertForbidden();
    }
}
