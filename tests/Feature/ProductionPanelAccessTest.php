<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Panel erişimi CANLI ortamda.
 *
 * Diğer testler yerel ortamda koşar; yerelde açık olup canlıda kapanan bir kapı
 * (ortama bağlı ara katman, hata ayıklama sayfası) onlardan kaçar. Bu dosya ortamı
 * canlıya çevirip dener.
 */
class ProductionPanelAccessTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.env' => 'production', 'app.debug' => false]);
        $this->app->detectEnvironment(fn () => 'production');
    }

    public function test_every_active_account_can_enter_the_panel_in_production(): void
    {
        foreach ([$this->superAdmin(), $this->operations(), $this->registrar(), $this->guide()] as $user) {
            $this->actingAs($user)->get('/panel')->assertOk();
            $this->actingAs($user)->get('/panel/hesabim')->assertOk();
        }
    }

    public function test_inactive_accounts_are_locked_out_in_production(): void
    {
        foreach ([$this->superAdmin(['is_active' => false]), $this->guide(['is_active' => false])] as $user) {
            $this->actingAs($user)->get('/panel')->assertRedirect(route('panel.login'));
            $this->assertGuest();
        }
    }

    public function test_guests_are_sent_to_the_login_page_in_production(): void
    {
        $this->get('/panel')->assertRedirect(route('panel.login'));
        $this->get('/giris')->assertOk()->assertSee('type="password"', false);
        $this->get('/admin')->assertRedirect(route('panel.home'));
    }

    public function test_production_refuses_to_create_an_admin_with_the_default_password(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        putenv('ADMIN_EMAIL=yeni-yonetici@canli.test');
        putenv('ADMIN_PASSWORD=password');

        try {
            $this->expectException(\RuntimeException::class);
            app(AdminUserSeeder::class)->run();
        } finally {
            putenv('ADMIN_EMAIL');
            putenv('ADMIN_PASSWORD');
        }
    }

    public function test_production_creates_an_admin_with_a_strong_password(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        putenv('ADMIN_EMAIL=guclu@canli.test');
        putenv('ADMIN_PASSWORD=Rize-Geziyor-2026!x');

        try {
            app(AdminUserSeeder::class)->run();
        } finally {
            putenv('ADMIN_EMAIL');
            putenv('ADMIN_PASSWORD');
        }

        $this->assertTrue(User::where('email', 'guclu@canli.test')->where('is_super_admin', true)->exists());
    }
}
