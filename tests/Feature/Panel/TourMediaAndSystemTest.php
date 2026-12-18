<?php

namespace Tests\Feature\Panel;

use App\Enums\Permission;
use App\Livewire\Panel\SystemCommands;
use App\Livewire\Panel\Tours\Form as TourForm;
use App\Livewire\Panel\Tours\Index as ToursIndex;
use App\Models\CommandRun;
use App\Models\TourDeparture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Tur galerisi (kapak + kayan görseller), ana sayfada öne çıkan tur (panelden sabitleme),
 * paneldeki Sistem komutları ve giriş ekranı düzeni.
 */
class TourMediaAndSystemTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function tour(array $attributes = []): TourDeparture
    {
        return TourDeparture::create($attributes + [
            'title' => 'Ayder Yaylası', 'starts_at' => now()->addDays(5)->setTime(8, 0), 'price' => 750,
            'image' => 'tours/ayder.webp',
        ]);
    }

    // ---------- Galeri ----------

    public function test_gallery_images_are_uploaded_ordered_and_saved(): void
    {
        Storage::fake('public');
        $tour = $this->tour();
        $this->actingAs($this->admin());

        $component = Livewire::test(TourForm::class, ['tour' => $tour])
            ->set('galleryUploads', [UploadedFile::fake()->image('vadi.jpg', 800, 600), UploadedFile::fake()->image('kale.jpg', 800, 600)])
            ->assertHasNoErrors()
            ->assertCount('gallery', 2);

        [$first, $second] = $component->get('gallery');
        $this->assertStringStartsWith('tours/gallery/vadi-', $first);
        Storage::disk('public')->assertExists([$first, $second]);

        $component->call('moveGalleryImage', 0, 1)->call('save')->assertHasNoErrors();

        $this->assertSame([$second, $first], $tour->fresh()->gallery);
        $this->assertSame(['tours/ayder.webp', $second, $first], $tour->fresh()->slides);
    }

    public function test_removed_gallery_image_is_deleted_from_disk_on_save(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('tours/gallery/eski.webp', 'x');
        Storage::disk('public')->put('tours/gallery/kalan.webp', 'x');
        $tour = $this->tour(['gallery' => ['tours/gallery/eski.webp', 'tours/gallery/kalan.webp']]);
        $this->actingAs($this->admin());

        Livewire::test(TourForm::class, ['tour' => $tour])
            ->call('removeGalleryImage', 0)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['tours/gallery/kalan.webp'], $tour->fresh()->gallery);
        Storage::disk('public')->assertMissing('tours/gallery/eski.webp');
        Storage::disk('public')->assertExists('tours/gallery/kalan.webp');
    }

    public function test_gallery_image_can_become_the_cover(): void
    {
        $tour = $this->tour(['gallery' => ['tours/gallery/kale.webp']]);
        $this->actingAs($this->admin());

        Livewire::test(TourForm::class, ['tour' => $tour])
            ->call('makeCover', 0)
            ->assertSet('image', 'tours/gallery/kale.webp')
            ->assertSet('gallery', ['tours/ayder.webp'])
            ->call('save');

        $this->assertSame('tours/gallery/kale.webp', $tour->fresh()->image);
        $this->assertSame(['tours/ayder.webp'], $tour->fresh()->gallery);
    }

    public function test_browser_cannot_write_image_paths_directly(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->admin());

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(TourForm::class, ['tour' => $tour])->set('gallery', ['../../.env']);
    }

    public function test_tour_page_slides_through_cover_and_gallery(): void
    {
        $withGallery = $this->tour(['gallery' => ['tours/gallery/a.webp', 'tours/gallery/b.webp']]);
        $single = $this->tour(['title' => 'Uzungöl']);

        $html = $this->get($withGallery->public_url)->assertOk()->assertSee('data-slider', false)->getContent();
        $this->assertSame(3, substr_count($html, 'class="tour-slide"'));
        $this->assertStringContainsString('1 / 3', $html);

        $this->get($single->public_url)->assertOk()->assertDontSee('data-slider', false);
    }

    // ---------- Öne çıkan tur (sabitle) ----------

    public function test_pinned_tour_is_featured_on_the_home_page(): void
    {
        TourDeparture::query()->update(['is_public' => false]);
        $soon = $this->tour(['title' => 'Uzungöl Turu', 'starts_at' => now()->addDays(2)]);
        $later = $this->tour(['title' => 'Batum Tiflis Turu', 'starts_at' => now()->addDays(9), 'image' => 'tours/ozel-kapak-test.jpg']);
        $this->actingAs($this->admin());

        $heroImage = fn (string $html) => \Illuminate\Support\Str::between($html, 'class="hero-media"', 'class="hero-next"');

        // Sabit tur yokken büyük görsel ayarlardaki üst görseldir.
        $html = $this->get('/')->assertSee('Sıradaki tur')->assertDontSee('Öne çıkan tur')->getContent();
        $this->assertStringNotContainsString('ozel-kapak-test', $heroImage($html));

        Livewire::test(ToursIndex::class)->call('pin', $later->id);
        $this->assertTrue($later->fresh()->is_featured);

        // Sitenin tur listesi istek başına bir kez okunur (scoped); testte istekler aynı uygulamada.
        $this->app->forgetScopedInstances();
        $this->get('/')->assertSee('Öne çıkan tur')
            ->assertSeeInOrder(['hero-next', 'Batum Tiflis Turu'], false)
            ->assertSeeInOrder(['hero-media', 'hero-next'], false);

        // Büyük görsel artık sabitlenen turun kapağıdır.
        $this->assertStringContainsString('ozel-kapak-test', $heroImage($this->get('/')->getContent()));
        $this->app->forgetScopedInstances();

        // Tek sabit turda kaydırma yoktur.
        $this->assertStringNotContainsString('data-hero-slider', $this->get('/')->getContent());

        // İkinci tur da sabitlenir (önceki kalmaz değil, ikisi birlikte kayar).
        Livewire::test(ToursIndex::class)->call('pin', $soon->id);
        $this->assertTrue($later->fresh()->is_featured);
        $this->assertTrue($soon->fresh()->is_featured);

        $this->app->forgetScopedInstances();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-hero-slider', $html);
        $this->assertSame(2, substr_count($html, 'data-hero-card'));
        $this->assertSame(2, substr_count($html, 'data-hero-bar'));
        $this->assertSame(2, substr_count($html, 'data-hero-chip'));
        $this->assertStringContainsString('1 / 2', $html);
        // Kartlardan yalnız ilki açık gelir; diğerleri JS ile sırayla açılır.
        $this->assertSame(1, preg_match_all('/data-hero-card\s+hidden/', $html));

        // Aynısına yeniden basınca yalnız o kalkar.
        Livewire::test(ToursIndex::class)->call('pin', $soon->id);
        $this->assertFalse($soon->fresh()->is_featured);
        $this->assertSame(1, TourDeparture::query()->where('is_featured', true)->count());
    }

    public function test_at_most_six_tours_can_be_pinned(): void
    {
        TourDeparture::query()->update(['is_featured' => false]);
        foreach (range(1, TourDeparture::FEATURED_MAX) as $i) {
            $this->tour(['title' => 'Sabit '.$i, 'starts_at' => now()->addDays($i), 'is_featured' => true]);
        }
        // Kalkmış bir turun eski işareti sınırı doldurmaz.
        $this->tour(['title' => 'Eski Tur', 'starts_at' => now()->subDays(5), 'is_featured' => true]);
        $extra = $this->tour(['title' => 'Fazla Tur', 'starts_at' => now()->addDays(30)]);
        $this->actingAs($this->admin());

        Livewire::test(ToursIndex::class)->call('pin', $extra->id)->assertDispatched('toast', type: 'error');
        $this->assertFalse($extra->fresh()->is_featured);

        // Biri kaldırılınca yer açılır.
        $first = TourDeparture::query()->where('title', 'Sabit 1')->firstOrFail();
        Livewire::test(ToursIndex::class)->call('pin', $first->id)->call('pin', $extra->id);
        $this->assertTrue($extra->fresh()->is_featured);
        $this->assertSame(TourDeparture::FEATURED_MAX, TourDeparture::featuredCount());
    }

    public function test_pinned_tour_is_listed_first_with_a_marker(): void
    {
        $this->tour(['title' => 'Erken Tur', 'starts_at' => now()->addDays(1)]);
        $pinned = $this->tour(['title' => 'Sabit Tur', 'starts_at' => now()->addDays(20), 'is_featured' => true]);
        $this->actingAs($this->admin());

        Livewire::test(ToursIndex::class)
            ->assertSeeInOrder(['Öne çıkan', 'Sabit Tur', 'Erken Tur'])
            ->assertSeeHtml('aria-pressed="true"');
    }

    public function test_only_tour_managers_can_pin(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->staff([Permission::GroupsManage]));

        Livewire::test(ToursIndex::class)->call('pin', $tour->id)->assertForbidden();
        $this->assertFalse($tour->fresh()->is_featured);
    }

    // ---------- Sistem komutları ----------

    public function test_system_commands_run_only_after_confirmation(): void
    {
        $this->actingAs($this->admin());

        $component = Livewire::test(SystemCommands::class)
            ->assertSee('Zamanlayıcı')
            ->assertSee('Günlük özeti gönder')
            ->call('ask', 'schedule-list')
            ->assertSet('confirmKey', 'schedule-list')
            ->assertSee('Evet, çalıştır');

        $this->assertSame(0, CommandRun::query()->count());

        $component->call('run')->assertSet('confirmKey', null);

        $run = CommandRun::query()->latest('id')->firstOrFail();
        $this->assertSame('schedule-list', $run->command_key);
        $this->assertSame(CommandRun::SUCCEEDED, $run->status);
        $component->assertSee('Zamanlanmış görevler');
    }

    public function test_unknown_command_is_never_run(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(SystemCommands::class)->call('ask', 'migrate:fresh')->assertSet('confirmKey', null)->call('run');

        $this->assertSame(0, CommandRun::query()->count());
    }

    public function test_system_commands_need_settings_permission(): void
    {
        $this->actingAs($this->operations())->get('/panel/sistem')->assertForbidden();
        $this->actingAs($this->staff([Permission::SettingsManage]))->get('/panel/sistem')->assertOk();
        $this->actingAs($this->admin())->get('/panel/ayarlar')->assertSee(route('panel.system'), false)->assertDontSee('/admin/system-commands', false);
    }

    // ---------- Giriş ekranı ----------

    public function test_login_page_is_not_squeezed_into_the_sidebar_column(): void
    {
        $this->get('/giris')->assertOk()->assertSee('class="p-app is-guest"', false)->assertDontSee('has-side', false);
    }
}
