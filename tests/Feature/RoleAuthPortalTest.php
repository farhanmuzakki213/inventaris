<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class RoleAuthPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_each_role_can_render_and_login_through_its_dedicated_portal_url(): void
    {
        $cases = [
            ['portal' => 'admin', 'email' => 'admin@event.test', 'title' => 'Portal Login Administrator', 'menu' => 'Manajemen Event'],
            ['portal' => 'pimpinan-bkn', 'email' => 'pimpinan@event.test', 'title' => 'Portal Login Pimpinan BKN', 'menu' => 'Monitoring & Unduhan'],
            ['portal' => 'inspektorat', 'email' => 'inspektorat@event.test', 'title' => 'Portal Login Inspektorat', 'menu' => 'Monitoring & Unduhan'],
            ['portal' => 'ppk', 'email' => 'ppk@event.test', 'title' => 'Portal Login PPK', 'menu' => 'Monitoring & Unduhan'],
            ['portal' => 'pengawas', 'email' => 'pengawas@event.test', 'title' => 'Portal Login Pengawas', 'menu' => 'Pemeriksaan Pengawas'],
            ['portal' => 'koordinator', 'email' => 'koordinator@event.test', 'title' => 'Portal Login Koordinator', 'menu' => 'Anggota Lapangan'],
        ];

        foreach ($cases as $case) {
            $portalUrl = route('auth.portal.login', ['portal' => $case['portal']]);

            $this->get($portalUrl)
                ->assertOk()
                ->assertSee($case['title']);

            Volt::test('auth.portal-login', ['portal' => $case['portal']])
                ->set('email', $case['email'])
                ->set('password', 'password')
                ->call('login')
                ->assertHasNoErrors()
                ->assertRedirect(route('dashboard', absolute: false));

            $user = User::where('email', $case['email'])->firstOrFail();
            $this->assertAuthenticatedAs($user);
            $this->assertSame($case['portal'], session('auth_portal'));

            $this->get(route('dashboard'))
                ->assertOk()
                ->assertSee($case['menu'])
                ->assertDontSee('Master Lokasi')
                ->assertDontSee('Master Barang')
                ->assertDontSee('Catat Transaksi')
                ->assertDontSee('Riwayat Transaksi');

            $this->post('/logout')
                ->assertRedirect($portalUrl);

            $this->assertGuest();
        }
    }

    public function test_cross_portal_login_is_rejected_by_backend_role_validation(): void
    {
        $mismatches = [
            ['portal' => 'admin', 'email' => 'koordinator@event.test'],
            ['portal' => 'koordinator', 'email' => 'pengawas@event.test'],
            ['portal' => 'pengawas', 'email' => 'admin@event.test'],
            ['portal' => 'pimpinan-bkn', 'email' => 'inspektorat@event.test'],
            ['portal' => 'inspektorat', 'email' => 'ppk@event.test'],
            ['portal' => 'ppk', 'email' => 'pimpinan@event.test'],
        ];

        foreach ($mismatches as $mismatch) {
            Volt::test('auth.portal-login', ['portal' => $mismatch['portal']])
                ->set('email', $mismatch['email'])
                ->set('password', 'password')
                ->call('login')
                ->assertHasErrors(['email']);

            $this->assertGuest();
        }
    }

    public function test_inactive_user_and_unknown_portal_are_rejected(): void
    {
        $this->get('/auth/unknown-portal')->assertNotFound();
        $this->get('/auth/super-admin')->assertNotFound();

        Volt::test('auth.portal-login', ['portal' => 'koordinator'])
            ->set('email', 'inactive.event@event.test')
            ->set('password', 'password')
            ->call('login')
            ->assertHasErrors(['email']);

        $this->assertGuest();
    }
}
