<?php

namespace Tests\Feature;

use App\Livewire\Panel\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** Ekip girişi (/giris). */
class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_seeded_admin_password_is_valid(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertTrue(Hash::check('password', $admin->password), 'seed edilen yönetici parolası "password" olmalı');
    }

    public function test_seeded_admin_can_log_in_through_the_login_form(): void
    {
        Livewire::test(Login::class)
            ->set('email', 'admin@example.com')
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('panel.home'));

        $this->assertAuthenticated();
    }

    public function test_wrong_password_is_rejected(): void
    {
        Livewire::test(Login::class)
            ->set('email', 'admin@example.com')
            ->set('password', 'yanlis-parola')
            ->call('login')
            ->assertHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_closed_account_cannot_log_in(): void
    {
        User::where('email', 'admin@example.com')->update(['is_active' => false]);

        Livewire::test(Login::class)
            ->set('email', 'admin@example.com')
            ->set('password', 'password')
            ->call('login')
            ->assertHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_repeated_wrong_passwords_are_throttled(): void
    {
        foreach (range(1, 5) as $_) {
            Livewire::test(Login::class)->set('email', 'admin@example.com')->set('password', 'yanlis')->call('login');
        }

        // Altıncı denemede doğru parola bile bekletilir.
        Livewire::test(Login::class)
            ->set('email', 'admin@example.com')
            ->set('password', 'password')
            ->call('login')
            ->assertHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_old_admin_addresses_lead_to_the_new_panel(): void
    {
        $this->get('/admin/login')->assertRedirect('/giris');
        $this->get('/admin')->assertRedirect(route('panel.home'));
        $this->get('/admin/turlar/5/arac-dagilimi')->assertRedirect(route('panel.home'));

        // Telefona eskiden eklenen uygulama simgesi de yeni panele açılır.
        $this->get('/admin/manifest.webmanifest')->assertOk()->assertJsonPath('start_url', route('panel.home', absolute: false));
    }
}
