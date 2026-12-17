<?php

namespace Tests\Feature\Panel;

use App\Enums\Permission;
use App\Livewire\Panel\SystemCommands;
use App\Support\Console\DatabaseState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Canlıda kod çekildi ama "Veritabanını güncelle" henüz çalışmadı: panel 500 vermemeli,
 * yetkili Sistem komutları'na ulaşıp göçü çalıştırabilmeli.
 */
class PendingMigrationsTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** Son göçü "çalışmamış" say (işlem sonunda RefreshDatabase geri alır). */
    private function markLatestMigrationPending(): string
    {
        $latest = (string) DB::table('migrations')->orderByDesc('id')->value('migration');
        DB::table('migrations')->where('migration', $latest)->delete();
        DatabaseState::forget();

        return $latest;
    }

    public function test_up_to_date_database_is_not_pending(): void
    {
        $this->assertSame(0, DatabaseState::pendingCount());

        $this->actingAs($this->superAdmin());
        $this->get(route('panel.home'))->assertOk();
    }

    public function test_admin_is_sent_to_system_commands_when_migrations_are_pending(): void
    {
        $this->markLatestMigrationPending();
        $this->assertSame(1, DatabaseState::pendingCount());

        $this->actingAs($this->superAdmin());

        $this->get(route('panel.home'))->assertRedirect(route('panel.system'));
        $this->get(route('panel.tours'))->assertRedirect(route('panel.system'));

        $this->get(route('panel.system'))
            ->assertOk()
            ->assertSee('Veritabanı güncel değil (1 değişiklik bekliyor)', false)
            ->assertSee('Veritabanını güncelle');
    }

    public function test_settings_manager_also_reaches_system_commands(): void
    {
        $this->markLatestMigrationPending();
        $this->actingAs($this->staff([Permission::SettingsManage]));

        $this->get(route('panel.home'))->assertRedirect(route('panel.system'));
        $this->get(route('panel.system'))->assertOk();
    }

    public function test_other_staff_see_maintenance_message(): void
    {
        $this->markLatestMigrationPending();
        $this->actingAs($this->staff([Permission::GroupsCreate]));

        $this->get(route('panel.home'))->assertStatus(503)->assertSee('Panel güncelleniyor');
        $this->get(route('panel.system'))->assertForbidden();
    }

    public function test_running_migrate_from_panel_unlocks_it(): void
    {
        // En son göç tekrar çalışmaya dayanıklıdır (tablo varsa çıkar); gerçekten panelden çalıştırılır.
        $latest = $this->markLatestMigrationPending();
        $this->actingAs($this->superAdmin());
        $this->get(route('panel.home'))->assertRedirect(route('panel.system'));

        Livewire::test(SystemCommands::class)
            ->call('ask', 'migrate')
            ->call('run')
            ->assertDontSee('Veritabanı güncel değil');

        $this->assertTrue(DB::table('migrations')->where('migration', $latest)->exists());
        DatabaseState::forget();
        $this->get(route('panel.home'))->assertOk();
    }
}
