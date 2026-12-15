<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandingAndFooterTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_main_layouts_display_milenia_branding_bkn_partner_logo_and_footer(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'koordinator@event.test')->firstOrFail();

        $urls = [
            route('login'),
            route('auth.portal.login', ['portal' => 'koordinator']),
        ];

        foreach ($urls as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('logo/logo-milenia.png', false)
                ->assertSee('logo/logo BKN.png', false)
                ->assertSee('logo/Logo TTI.png', false)
                ->assertSee('Milenia Sarana Solusi')
                ->assertSee('Copyright &copy; 2026 MILENIA SARANA SOLUSI.', false)
                ->assertSee('Versi 1.0');
        }

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('logo/logo-milenia.png', false)
            ->assertSee('logo/logo BKN.png', false)
            ->assertSee('logo/Logo TTI.png', false)
            ->assertSee('Milenia Sarana Solusi')
            ->assertSee('Copyright &copy; 2026 MILENIA SARANA SOLUSI.', false)
            ->assertSee('Versi 1.0');
    }
}
