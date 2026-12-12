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

    public function test_database_seeder_creates_roles_permissions_and_test_users_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, Role::count());
        $this->assertSame(11, Permission::count());
        $this->assertSame(4, User::count());

        $superAdmin = User::where('email', 'superadmin@inventaris.test')->firstOrFail();
        $pic = User::where('email', 'pic@inventaris.test')->firstOrFail();
        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();
        $inactive = User::where('email', 'inactive@inventaris.test')->firstOrFail();

        $this->assertTrue($superAdmin->is_active);
        $this->assertTrue($superAdmin->hasRole('super-admin'));
        $this->assertTrue($superAdmin->can('locations.manage'));
        $this->assertTrue($superAdmin->can('movements.create'));

        $this->assertTrue($pic->is_active);
        $this->assertTrue($pic->hasRole('location-admin'));
        $this->assertTrue($pic->can('movements.adjust'));
        $this->assertTrue($pic->can('movements.verify'));
        $this->assertFalse($pic->can('locations.manage'));
        $this->assertFalse($pic->can('movements.create'));

        $this->assertTrue($operator->is_active);
        $this->assertTrue($operator->hasRole('operator'));
        $this->assertTrue($operator->can('movements.create'));
        $this->assertFalse($operator->can('movements.adjust'));
        $this->assertFalse($operator->can('locations.manage'));

        $this->assertFalse($inactive->is_active);
        $this->assertTrue($inactive->hasRole('operator'));
        $this->assertSame(3, User::active()->count());
    }

    public function test_spatie_role_and_permission_middleware_protects_routes(): void
    {
        $this->seed(DatabaseSeeder::class);

        Route::middleware(['web', 'auth', 'permission:locations.manage'])
            ->get('/_test/locations-manage', fn () => 'ok');

        Route::middleware(['web', 'auth', 'permission:movements.create'])
            ->get('/_test/movements-create', fn () => 'ok');

        Route::middleware(['web', 'auth', 'role:super-admin|location-admin'])
            ->get('/_test/admin-only', fn () => 'ok');

        $superAdmin = User::where('email', 'superadmin@inventaris.test')->firstOrFail();
        $pic = User::where('email', 'pic@inventaris.test')->firstOrFail();
        $operator = User::where('email', 'operator@inventaris.test')->firstOrFail();

        $this->actingAs($superAdmin)->get('/_test/locations-manage')->assertOk();
        $this->actingAs($pic)->get('/_test/locations-manage')->assertForbidden();
        $this->actingAs($operator)->get('/_test/locations-manage')->assertForbidden();

        $this->actingAs($operator)->get('/_test/movements-create')->assertOk();
        $this->actingAs($pic)->get('/_test/movements-create')->assertForbidden();

        $this->actingAs($superAdmin)->get('/_test/admin-only')->assertOk();
        $this->actingAs($pic)->get('/_test/admin-only')->assertOk();
        $this->actingAs($operator)->get('/_test/admin-only')->assertForbidden();
    }
}
