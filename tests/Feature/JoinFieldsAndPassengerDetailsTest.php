<?php

namespace Tests\Feature;

use App\Livewire\Panel\Groups\Form as GroupForm;
use App\Livewire\Panel\Settings;
use App\Models\Passenger;
use App\Models\ReservationRequest;
use App\Models\Setting;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Services\Instagram\InstagramFeed;
use App\Support\BirthDate;
use App\Support\Site\JoinFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Yolcu bilgileri: doğum tarihi (yaş yerine), yazılabilir biniş yeri, sitedeki katılım
 * formunda panelde istenen bilgiler (ayarlanabilir), yolcu listesinde sütun seçimi ve
 * ana sayfadaki Instagram bandı.
 */
class JoinFieldsAndPassengerDetailsTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    private function tour(array $attributes = []): TourDeparture
    {
        return TourDeparture::create(array_merge([
            'title' => 'Batum Tiflis Turu',
            'starts_at' => now()->addDays(10)->setTime(7, 0),
            'price' => 1500,
            'meeting_point' => 'Zihni Derin Yerleşkesi',
        ], $attributes));
    }

    /** @return array<string, mixed> */
    private function row(array $values = []): array
    {
        return array_merge([
            'id' => null, 'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'phone' => '05321112233', 'tc_no' => '12345678901',
            'passport_no' => '', 'is_foreign' => false, 'pickup_point' => '', 'gender' => 'female', 'age' => '', 'birth_date' => '', 'notes' => '',
        ], $values);
    }

    /** @return array<string, mixed> Bütün bilgileri dolu bir katılım formu (başvuran + 1 arkadaş). */
    private function joinFields(TourDeparture $tour, array $overrides = []): array
    {
        return array_replace_recursive([
            'form' => 'join',
            'tour_departure_id' => $tour->id,
            'name' => 'Ayşe Nur Yılmaz',
            'phone' => '0532 111 22 33',
            'tc_no' => '123 456 789 01',
            'birth_date' => '12.05.2004',
            'gender' => 'female',
            'companions' => [
                ['name' => 'Mehmet Kaya', 'phone' => '', 'tc_no' => '10987654321', 'birth_date' => '03.11.2003', 'gender' => 'male'],
            ],
            'kvkk' => '1',
        ], $overrides);
    }

    // ---------- Doğum tarihi ----------

    public function test_birth_dates_are_read_in_common_formats(): void
    {
        $this->assertSame('2004-05-12', BirthDate::toDate('12.05.2004'));
        $this->assertSame('2004-05-12', BirthDate::toDate('12/5/2004'));
        $this->assertSame('2004-05-12', BirthDate::toDate('12052004'));
        $this->assertSame('2004-05-12', BirthDate::toDate('2004-05-12'));
        $this->assertNull(BirthDate::toDate('31.02.2004'));
        $this->assertNull(BirthDate::toDate('12.05.1890'));
        $this->assertNull(BirthDate::toDate(now()->addDay()->format('d.m.Y')));
        $this->assertNull(BirthDate::toDate('dün'));
        $this->assertSame('12.05.2004', BirthDate::format('2004-05-12'));
    }

    public function test_panel_saves_the_birth_date_instead_of_the_age(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->admin());

        Livewire::test(GroupForm::class)
            ->set('tourId', $tour->id)
            ->set('passengers', [$this->row(['birth_date' => '12.05.2004', 'pickup_point' => 'Otel Kaçkar, Rize'])])
            ->call('save')
            ->assertHasNoErrors();

        $passenger = Passenger::query()->latest('id')->firstOrFail();
        $this->assertSame('2004-05-12', $passenger->birth_date->toDateString());
        $this->assertNull($passenger->age);
        $this->travelTo(now()->setDate(2026, 12, 18));
        $this->assertSame(22, $passenger->age_years);
        $this->assertSame('12.05.2004', $passenger->birth_label);
        // Listede olmayan biniş yeri elle yazılabilir.
        $this->assertSame('Otel Kaçkar, Rize', $passenger->pickup_point);

        // Formu yeniden açınca doğum tarihi aynı biçimde gelir.
        Livewire::test(GroupForm::class, ['group' => $passenger->group])
            ->assertSet('passengers.0.birth_date', '12.05.2004');
    }

    public function test_panel_rejects_an_impossible_birth_date_and_keeps_old_ages(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->admin());

        Livewire::test(GroupForm::class)
            ->set('tourId', $tour->id)
            ->set('passengers', [$this->row(['birth_date' => '31.02.2004'])])
            ->call('save')
            ->assertHasErrors('passengers.0.birth_date');

        // Doğum tarihi girilmemiş eski kayıtta elle yazılmış yaş korunur.
        Livewire::test(GroupForm::class)
            ->set('tourId', $tour->id)
            ->set('passengers', [$this->row(['age' => '21'])])
            ->call('save')
            ->assertHasNoErrors();

        $passenger = Passenger::query()->latest('id')->firstOrFail();
        $this->assertNull($passenger->birth_date);
        $this->assertSame(21, $passenger->age_years);
        $this->assertSame('21 yaş', $passenger->birth_label);
    }

    // ---------- Sitedeki katılım formu ----------

    public function test_join_form_asks_for_the_panel_fields_by_default(): void
    {
        $tour = $this->tour();

        $this->get(route('join', ['tur' => $tour->id]))->assertOk()
            ->assertSee('name="tc_no"', false)
            ->assertSee('name="birth_date"', false)
            ->assertSee('name="gender"', false)
            ->assertSee('name="companions[__INDEX__][tc_no]"', false)
            ->assertSee('name="pickup_other"', false);

        $this->post(route('contact.store'), [
            'form' => 'join', 'tour_departure_id' => $tour->id, 'name' => 'Ayşe', 'phone' => '0532 111 22 33', 'kvkk' => '1',
            'companions' => [['name' => 'Mehmet', 'phone' => '']],
        ])->assertSessionHasErrors(['tc_no', 'birth_date', 'gender', 'companions.0.tc_no', 'companions.0.birth_date', 'companions.0.gender']);

        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_join_form_stores_every_persons_details_and_they_reach_the_group_form(): void
    {
        Mail::fake();
        $tour = $this->tour();

        $this->post(route('contact.store'), $this->joinFields($tour, ['pickup_other' => 'Otel Kaçkar']))
            ->assertRedirect(route('contact.thanks'))
            ->assertSessionHasNoErrors();

        $request = ReservationRequest::query()->firstOrFail();
        $this->assertSame(['tc_no' => '12345678901', 'birth_date' => '2004-05-12', 'gender' => 'female'], $request->applicant);
        $this->assertSame([['name' => 'Mehmet Kaya', 'phone' => null, 'tc_no' => '10987654321', 'birth_date' => '2003-11-03', 'gender' => 'male']], $request->companions);
        // Elle yazılan biniş yeri seçimin önüne geçer.
        $this->assertSame('Otel Kaçkar', $request->pickup_point);

        $this->actingAs($this->admin());

        // Talepler ekranında TC maskeli görünür.
        Livewire::test(\App\Livewire\Panel\Requests::class)
            ->assertSee('TC 123******01')
            ->assertSee('12.05.2004')
            ->assertDontSee('12345678901');

        // "Gruba dönüştür": bilgiler yolcu kartlarına dolar.
        $this->withoutVite();
        $page = Livewire::withQueryParams(['talep' => $request->id])->test(GroupForm::class);
        $page->assertSet('passengers.0.first_name', 'Ayşe Nur')
            ->assertSet('passengers.0.last_name', 'Yılmaz')
            ->assertSet('passengers.0.tc_no', '12345678901')
            ->assertSet('passengers.0.birth_date', '12.05.2004')
            ->assertSet('passengers.0.gender', 'female')
            ->assertSet('passengers.0.pickup_point', 'Otel Kaçkar')
            ->assertSet('passengers.1.tc_no', '10987654321')
            ->assertSet('passengers.1.birth_date', '03.11.2003')
            ->assertSet('passengers.1.gender', 'male');

        $page->call('save')->assertHasNoErrors();
        $group = TourGroup::query()->where('reservation_request_id', $request->id)->firstOrFail();
        $this->assertSame(['2004-05-12', '2003-11-03'], $group->passengers()->orderBy('sort_order')->get()->map(fn ($p) => $p->birth_date->toDateString())->all());
    }

    public function test_foreign_guests_give_a_passport_and_a_tc_cannot_repeat_in_one_form(): void
    {
        Mail::fake();
        $tour = $this->tour();

        // Aynı TC iki kişiye yazılamaz.
        $this->post(route('contact.store'), $this->joinFields($tour, ['companions' => [['tc_no' => '12345678901']]]))
            ->assertSessionHasErrors('companions.0.tc_no')
            ->assertSessionDoesntHaveErrors('tc_no');

        // Yabancı uyruklu: TC değil pasaport istenir.
        $this->post(route('contact.store'), $this->joinFields($tour, ['companions' => [['tc_no' => '', 'is_foreign' => '1']]]))
            ->assertSessionHasErrors('companions.0.passport_no')
            ->assertSessionDoesntHaveErrors('companions.0.tc_no');

        $this->post(route('contact.store'), $this->joinFields($tour, ['companions' => [['tc_no' => '', 'is_foreign' => '1', 'passport_no' => 'U1234567']]]))
            ->assertSessionHasNoErrors();

        $companion = ReservationRequest::query()->firstOrFail()->companions[0];
        $this->assertTrue($companion['is_foreign']);
        $this->assertSame('U1234567', $companion['passport_no']);
        $this->assertArrayNotHasKey('tc_no', $companion);
    }

    public function test_settings_choose_which_fields_are_asked_and_which_are_required(): void
    {
        Mail::fake();
        $tour = $this->tour();
        $this->actingAs($this->superAdmin());

        Livewire::test(Settings::class)
            ->set('tab', 'katilim')
            ->assertSet('data.'.JoinFields::settingKey('identity'), JoinFields::REQUIRED)
            ->set('data.'.JoinFields::settingKey('identity'), 'herkes')
            ->call('save')
            ->assertHasErrors('data.'.JoinFields::settingKey('identity'))
            ->set('data.'.JoinFields::settingKey('identity'), JoinFields::OFF)
            ->set('data.'.JoinFields::settingKey('birth_date'), JoinFields::OPTIONAL)
            ->set('data.'.JoinFields::settingKey('gender'), JoinFields::OFF)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(JoinFields::OFF, JoinFields::mode('identity'));

        $this->get(route('join', ['tur' => $tour->id]))->assertOk()
            ->assertDontSee('name="tc_no"', false)
            ->assertDontSee('name="gender"', false)
            ->assertSee('name="birth_date"', false)
            ->assertSee('(isteğe bağlı)', false);

        // İsteğe bağlı alan boş geçilebilir ama yanlış yazılamaz.
        $base = ['form' => 'join', 'tour_departure_id' => $tour->id, 'name' => 'Ayşe', 'phone' => '0532 111 22 33', 'kvkk' => '1'];
        $this->post(route('contact.store'), $base + ['birth_date' => '31.02.2004'])->assertSessionHasErrors('birth_date');
        $this->post(route('contact.store'), $base)->assertSessionHasNoErrors()->assertRedirect(route('contact.thanks'));
        $this->assertNull(ReservationRequest::query()->firstOrFail()->applicant);
    }

    // ---------- Yolcu listesi (PDF) ----------

    public function test_manifest_lets_staff_choose_the_columns_to_print(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->admin());

        Livewire::test(GroupForm::class)
            ->set('tourId', $tour->id)
            ->set('passengers', [$this->row(['birth_date' => '12.05.2004', 'notes' => 'Vejetaryen'])])
            ->call('save');

        $html = $this->get(route('admin.manifest', $tour))->assertOk()->getContent();

        $this->assertStringContainsString('data-columns', $html);
        foreach (array_keys(\App\Http\Controllers\ManifestController::COLUMNS) as $column) {
            $this->assertStringContainsString('value="'.$column.'"', $html);
            $this->assertStringContainsString('.hide-'.$column.' [data-col="'.$column.'"]', $html);
        }
        $this->assertStringContainsString('12.05.2004', $html);
        $this->assertStringContainsString('Vejetaryen', $html);
    }

    // ---------- Instagram ----------

    private bool $tokenExpired = false;

    private function fakeInstagram(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        Http::fake([
            'graph.instagram.com/*' => fn () => $this->tokenExpired
                ? Http::response(['error' => ['message' => 'Error validating access token: Session has expired', 'code' => 190]], 400)
                : null,
            'graph.instagram.com/refresh_access_token*' => Http::response(['access_token' => 'YENI-ANAHTAR', 'token_type' => 'bearer', 'expires_in' => 5184000]),
            'graph.instagram.com/me/media*' => Http::response(['data' => [
                ['id' => '17918195224117851', 'media_type' => 'IMAGE', 'media_url' => 'https://scontent.cdninstagram.com/a.jpg', 'permalink' => 'https://www.instagram.com/p/AAA/', 'caption' => 'Ayder'],
                ['id' => '17895695668004550', 'media_type' => 'VIDEO', 'thumbnail_url' => 'https://scontent.cdninstagram.com/b.jpg', 'media_url' => 'https://scontent.cdninstagram.com/b.mp4', 'permalink' => 'https://www.instagram.com/reel/BBB/'],
                ['id' => '17899305451014820', 'media_type' => 'CAROUSEL_ALBUM', 'media_url' => 'javascript:alert(1)'],
            ]]),
            'scontent.cdninstagram.com/*' => Http::response($png, 200, ['Content-Type' => 'image/png']),
        ]);
    }

    public function test_instagram_posts_are_pulled_into_the_home_page_band(): void
    {
        Storage::fake('public');
        $this->fakeInstagram();
        Setting::set('instagram_url', 'https://www.instagram.com/rteugeziyor/');
        Setting::set(InstagramFeed::TOKEN, 'ESKI-ANAHTAR');
        Setting::flush();

        $this->artisan('instagram:sync')->assertSuccessful();

        $feed = app(InstagramFeed::class);
        $this->assertCount(2, $feed->posts());
        Storage::disk('public')->assertExists($feed->photos()[0]);
        // Anahtar haftada bir yenilenir.
        $this->assertSame('YENI-ANAHTAR', Setting::get(InstagramFeed::TOKEN));

        $this->withoutVite();
        $this->app->forgetScopedInstances();
        $this->get('/')->assertOk()->assertSee('17918195224117851', false);
    }

    public function test_the_instagram_token_never_reaches_the_browser_and_a_blank_save_keeps_it(): void
    {
        Storage::fake('public');
        $this->fakeInstagram();
        $this->actingAs($this->superAdmin());

        $page = Livewire::test(Settings::class)
            ->set('data.'.InstagramFeed::TOKEN, 'GIZLI-ANAHTAR-123')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('data.'.InstagramFeed::TOKEN, '');

        $this->assertSame('GIZLI-ANAHTAR-123', Setting::get(InstagramFeed::TOKEN));
        $this->assertCount(2, app(InstagramFeed::class)->posts());

        $fresh = Livewire::test(Settings::class);
        $fresh->assertSet('data.'.InstagramFeed::TOKEN, '')->assertDontSee('GIZLI-ANAHTAR-123')->assertSee('kayıtlı');
        $fresh->call('save');
        $this->assertSame('GIZLI-ANAHTAR-123', Setting::get(InstagramFeed::TOKEN));

        // Kaldırınca liste ve görseller de gider; bant tur görsellerine döner.
        $fresh->call('forgetInstagram');
        $this->assertNull(Setting::get(InstagramFeed::TOKEN));
        $this->assertSame([], app(InstagramFeed::class)->posts());
        $this->assertSame([], Storage::disk('public')->files('instagram'));
    }

    public function test_an_expired_instagram_token_keeps_the_old_posts_and_explains_why(): void
    {
        Storage::fake('public');
        $this->fakeInstagram();
        Setting::set(InstagramFeed::TOKEN, 'ANAHTAR');
        Setting::flush();
        app(InstagramFeed::class)->sync();
        $this->assertCount(2, app(InstagramFeed::class)->posts());

        $this->tokenExpired = true;

        $result = app(InstagramFeed::class)->sync();
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('süresi dolmuş', $result['message']);
        $this->assertCount(2, app(InstagramFeed::class)->posts());
        $this->assertStringContainsString('Son deneme başarısız', (string) app(InstagramFeed::class)->status());
    }
}
