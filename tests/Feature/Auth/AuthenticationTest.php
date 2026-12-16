<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt as LivewireVolt;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_portal_selection_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200)
            ->assertSee('Pilih Portal Login')
            ->assertDontSee('Administrator')
            ->assertSee('Pimpinan BKN')
            ->assertSee('Inspektorat')
            ->assertSee('PPK')
            ->assertSee('Pengawas')
            ->assertSee('Koordinator')
            ->assertDontSeeText('/auth/admin')
            ->assertDontSeeText('/auth/koordinator');
    }

    public function test_users_can_authenticate_using_their_role_portal_screen(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('administrator');

        $response = LivewireVolt::test('auth.portal-login', ['portal' => 'admin'])
            ->set('email', $user->email)
            ->set('password', 'password')
            ->call('login');

        $response
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('koordinator');

        $response = LivewireVolt::test('auth.portal-login', ['portal' => 'koordinator'])
            ->set('email', $user->email)
            ->set('password', 'wrong-password')
            ->call('login');

        $response->assertHasErrors(['email']);
        $this->assertGuest();
    }

    public function test_inactive_users_can_not_authenticate_using_the_login_screen(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->inactive()->create();
        $user->assignRole('pengawas');

        $response = LivewireVolt::test('auth.portal-login', ['portal' => 'pengawas'])
            ->set('email', $user->email)
            ->set('password', 'password')
            ->call('login');

        $response->assertHasErrors(['email']);
        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
