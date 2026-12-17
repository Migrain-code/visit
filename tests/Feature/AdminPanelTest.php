<?php

namespace Tests\Feature;

use App\Livewire\Panel\Settings;
use App\Livewire\Panel\Tours\Form as TourForm;
use App\Models\Setting;
use App\Models\TourDeparture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Yönetim paneli (/panel): menü, site ayarları, tur formu. Eski /admin adresleri
 * (Filament) kaldırıldı ve yeni panele yönlenir.
 */
class AdminPanelTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    public function test_guests_are_redirected_to_login(): void
    {
        foreach (['/panel', '/panel/turlar', '/panel/gruplar', '/panel/talepler', '/panel/kasa', '/panel/ayarlar', '/panel/sistem'] as $url) {
            $this->get($url)->assertRedirect(route('panel.login'));
        }

        $this->get('/giris')->assertOk();
    }

    public function test_old_admin_panel_is_gone(): void
    {
        $this->actingAs($this->admin());

        foreach (['/admin', '/admin/turlar', '/admin/site-settings', '/admin/system-commands', '/admin/gruplar/create'] as $url) {
            $this->get($url)->assertRedirect(route('panel.home'));
        }

        $this->assertFalse(class_exists(\Filament\Facades\Filament::class), 'Filament paketi kaldırıldı');
        $this->assertFalse(class_exists('App\Providers\Filament\AdminPanelProvider'));
    }

    public function test_admin_menu_has_every_module_and_no_removed_ones(): void
    {
        $html = $this->actingAs($this->admin())->get('/panel')->assertOk()->getContent();

        foreach (['SEO &amp; AI', 'Blog', 'Galeri', 'Bölgeler', 'Sık Sorulan Sorular', 'Klasik panel'] as $label) {
            $this->assertStringNotContainsString($label, $html, $label.' menüde kalmamalı');
        }

        foreach (['panel.tours', 'panel.groups.create', 'panel.groups', 'panel.requests', 'panel.applications', 'panel.cash',
            'panel.commissions', 'panel.earnings', 'panel.staff', 'panel.fleet', 'panel.settings', 'panel.system'] as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $html, $route.' menüde olmalı');
        }
    }

    public function test_settings_page_saves_and_site_reflects_change(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Settings::class)
            ->set('data.site_name', 'Deneme Geziyor')
            ->set('data.site_tagline', 'Gez · Gör · Anlat')
            ->set('data.phone', '+90 532 999 88 77')
            ->set('data.whatsapp', '905329998877')
            ->set('data.instagram_handle', 'denemegeziyor')
            ->set('data.hero_title', 'Bu Ayın')
            ->set('data.hero_highlight', 'Rotaları')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Deneme Geziyor', Setting::where('key', 'site_name')->value('value'));
        Setting::flush();

        $this->get('/')
            ->assertSee('DENEME')
            ->assertSee('GEZİYOR')
            ->assertSee('Gez · Gör · Anlat')
            ->assertSee('tel:+905329998877', false)
            ->assertSee('https://wa.me/905329998877', false)
            ->assertSee('@denemegeziyor')
            ->assertSee('https://www.instagram.com/denemegeziyor/', false)
            ->assertSee('Bu Ayın');
    }

    public function test_seeded_settings_can_be_saved_unchanged(): void
    {
        $this->actingAs($this->admin());

        $before = Setting::pluck('value', 'key')->all();

        Livewire::test(Settings::class)->call('save')->assertHasNoErrors();

        foreach (['hero_image', 'hero_title', 'whatsapp_message', 'site_name'] as $key) {
            $this->assertSame($before[$key], Setting::where('key', $key)->value('value'), $key.' değişmemeli');
        }
    }

    public function test_settings_need_the_settings_permission(): void
    {
        $this->actingAs($this->operations())->get('/panel/ayarlar')->assertForbidden();
        $this->actingAs($this->staff(['settings.manage']))->get('/panel/ayarlar')->assertOk();
    }

    public function test_tour_can_be_created_from_the_panel_and_appears_on_the_site(): void
    {
        $this->actingAs($this->admin());
        $date = now()->addDays(12);

        Livewire::test(TourForm::class)
            ->set('title', 'Karadeniz Sahil Turu')
            ->set('badge', 'Yeni')
            ->set('shortDescription', 'Sahil boyunca bir gün.')
            ->set('date', $date->toDateString())
            ->set('time', '09:00')
            ->set('price', '850')
            ->set('meetingPoints.0.name', 'Yerleşke önü')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $tour = TourDeparture::where('title', 'Karadeniz Sahil Turu')->firstOrFail();

        $this->assertSame('KAR-'.$date->format('dmy'), $tour->code);
        $this->assertSame($date->toDateString(), $tour->ends_on->toDateString(), 'günübirlik: dönüş = kalkış günü');
        $this->assertTrue($tour->is_public);

        $this->app->forgetScopedInstances();
        $this->get('/')->assertOk()
            ->assertSee('Karadeniz Sahil Turu')
            ->assertSee('850 ₺')
            ->assertSee('Yeni');

        // Kısa açıklama tur sayfasında görünür (ana sayfa kartı yalnız ad, tarih, fiyat taşır).
        $this->get($tour->public_url)->assertOk()->assertSee('Sahil boyunca bir gün.');
    }

    public function test_seeded_tours_can_be_saved_unchanged_from_the_panel(): void
    {
        $this->actingAs($this->admin());
        $plain = fn (?string $html) => trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string) $html, ENT_QUOTES | ENT_HTML5))));

        foreach (TourDeparture::all() as $tour) {
            Livewire::test(TourForm::class, ['tour' => $tour])
                ->call('save')
                ->assertHasNoErrors();

            $fresh = $tour->fresh();
            $this->assertSame($tour->image, $fresh->image, $tour->title.': görsel değişmemeli');
            $this->assertSame((string) $tour->price, (string) $fresh->price, $tour->title.': fiyat değişmemeli');
            $this->assertSame($tour->starts_at->toDateTimeString(), $fresh->starts_at->toDateTimeString(), $tour->title.': tarih değişmemeli');
            $this->assertSame($tour->included, $fresh->included, $tour->title.': dahil listesi değişmemeli');
            $this->assertSame($plain($tour->description), $plain($fresh->description), $tour->title.': açıklama metni değişmemeli');
            $this->assertSame(substr_count((string) $tour->description, '<li>'), substr_count((string) $fresh->description, '<li>'), $tour->title.': madde listesi korunmalı');
        }
    }

    public function test_panel_carries_pwa_manifest_and_mobile_tabs(): void
    {
        $html = $this->actingAs($this->admin())->get('/panel')->assertOk()->getContent();

        $this->assertStringContainsString('rel="manifest"', $html);
        $this->assertStringContainsString('apple-mobile-web-app-capable', $html);
        $this->assertStringContainsString('class="p-tabs"', $html);

        $this->get('/panel/manifest.webmanifest')->assertOk()
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('start_url', '/panel');
    }
}
