<?php

namespace Tests\Feature;

use App\Enums\DepartureStatus;
use App\Enums\Permission;
use App\Models\JobApplication;
use App\Models\ReservationRequest;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Yeni site: tur sayfası (/tur/{id}-{slug}), katılım formu (/katil) ve
 * siteden gelen kayıtların panel bildirimleri.
 */
class SiteRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function tour(array $attributes = []): TourDeparture
    {
        return TourDeparture::create(array_merge([
            'title' => 'Ayder & Zilkale',
            'starts_at' => now()->addDays(6)->setTime(8, 30),
            'price' => 750,
            'meeting_point' => 'Zihni Derin Yerleşkesi önü',
            'short_description' => 'Fırtına Vadisi, Zilkale ve Ayder Yaylası.',
            'description' => '<p>Vadiden yaylaya uzanan günübirlik rota.</p>',
            'program' => [
                ['time' => '08:30', 'title' => 'Yerleşkeden kalkış', 'text' => 'Zihni Derin önü'],
                ['time' => '14:00', 'title' => 'Ayder Yaylası', 'text' => null],
            ],
            'included' => ['Gidiş-dönüş ulaşım', 'Rehberlik'],
            'excluded' => ['Yemekler'],
            'requirements' => 'Öğrenci kimliği',
        ], $attributes));
    }

    // ---------- Tur sayfası ----------

    public function test_tour_page_shows_program_inclusions_meeting_point_and_join_link(): void
    {
        $tour = $this->tour();

        $this->assertSame('/tur/'.$tour->id.'-ayder-zilkale', parse_url($tour->public_url, PHP_URL_PATH));

        $this->get($tour->public_url)->assertOk()
            ->assertSee('Ayder &amp; Zilkale', false)
            ->assertSee('Yerleşkeden kalkış')
            ->assertSee('Gidiş-dönüş ulaşım')
            ->assertSee('Yemekler')
            ->assertSee('Öğrenci kimliği')
            ->assertSee('Zihni Derin Yerleşkesi önü')
            ->assertSee('750 ₺')
            ->assertSee('<link rel="canonical" href="'.$tour->public_url.'">', false)
            ->assertSee('"@type":"TouristTrip"', false)
            ->assertSee(e(route('join', ['tur' => $tour->id])), false)
            ->assertSee('fetchpriority="high"', false);
    }

    public function test_tour_page_without_program_hides_the_program_section(): void
    {
        $tour = $this->tour(['program' => null, 'included' => null, 'excluded' => null]);

        $this->get($tour->public_url)->assertOk()
            ->assertDontSee('data-section="program"', false)
            ->assertDontSee('data-section="included"', false);
    }

    public function test_wrong_or_missing_slug_redirects_permanently(): void
    {
        $tour = $this->tour();

        $this->get('/tur/'.$tour->id.'-eski-baslik')->assertStatus(301)->assertRedirect($tour->public_url);
        $this->get('/tur/'.$tour->id)->assertStatus(301)->assertRedirect($tour->public_url);
    }

    public function test_hidden_past_cancelled_and_closed_tours_are_not_found(): void
    {
        $cases = [
            'gizli' => $this->tour(['title' => 'Gizli', 'is_public' => false]),
            'geçmiş' => $this->tour(['title' => 'Geçmiş', 'starts_at' => now()->subDay()]),
            'iptal' => $this->tour(['title' => 'İptal', 'status' => DepartureStatus::Cancelled]),
            'kapalı' => $this->tour(['title' => 'Kapalı', 'status' => DepartureStatus::Closed]),
        ];

        foreach ($cases as $why => $tour) {
            $this->get($tour->public_url)->assertNotFound();
            $this->get('/tur/'.$tour->id)->assertNotFound();
        }

        $this->get('/tur/999999-yok')->assertNotFound();
    }

    public function test_home_shows_at_most_ten_tours(): void
    {
        TourGroup::query()->delete();
        TourDeparture::query()->delete();

        foreach (range(1, 12) as $i) {
            $this->tour(['title' => 'Rota '.$i, 'sort_order' => $i]);
        }

        $response = $this->get('/')->assertOk();

        $response->assertViewHas('tours', fn ($tours) => $tours->count() === 10);
        $this->assertSame(10, substr_count($response->getContent(), '<article class="tour-card'));
        $response->assertSee('Rota 10')->assertDontSee('Rota 11');
    }

    // ---------- Katılım formu ----------

    public function test_join_page_with_a_tour_shows_the_picked_tour_and_pickup_points(): void
    {
        $tour = $this->tour();

        $this->get(route('join', ['tur' => $tour->id]))->assertOk()
            ->assertSee('data-join-form', false)
            ->assertSee('action="'.route('contact.store').'"', false)
            ->assertSee('name="form" value="join"', false)
            ->assertSee('name="tour_departure_id" value="'.$tour->id.'"', false)
            ->assertSee('data-companion-template', false)
            ->assertSee('companions[__INDEX__][name]', false)
            ->assertSee('name="pickup_point"', false)
            ->assertSee('name="kvkk"', false)
            ->assertSee('Ayder &amp; Zilkale', false)
            ->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_join_page_without_a_tour_lets_the_visitor_pick_one(): void
    {
        $tour = $this->tour();

        $this->get(route('join'))->assertOk()
            ->assertSee('type="radio" name="tour_departure_id" value="'.$tour->id.'"', false);
    }

    public function test_join_form_stores_companions_pickup_point_and_people_count(): void
    {
        Mail::fake();
        $this->askOnlyNamesInJoinForm();

        $tour = $this->tour();

        $this->post(route('contact.store'), [
            'form' => 'join',
            'tour_departure_id' => $tour->id,
            'name' => 'Ayşe Yılmaz',
            'phone' => '0532 111 22 33',
            'email' => '',
            'companions' => [
                ['name' => 'Mehmet Kaya', 'phone' => '0533 222 33 44'],
                ['name' => '', 'phone' => ''],            // boş satır yok sayılır
                ['name' => 'Zeynep Demir', 'phone' => ''],
            ],
            'pickup_point' => 'Zihni Derin Yerleşkesi',
            'people_count' => 99,                         // sunucu kendisi sayar
            'kvkk' => '1',
        ])->assertRedirect(route('contact.thanks'))->assertSessionHasNoErrors();

        $request = ReservationRequest::firstOrFail();

        $this->assertSame('join', $request->source);
        $this->assertSame(3, $request->people_count);
        $this->assertSame('Zihni Derin Yerleşkesi', $request->pickup_point);
        $this->assertSame([
            ['name' => 'Mehmet Kaya', 'phone' => '0533 222 33 44'],
            ['name' => 'Zeynep Demir', 'phone' => null],
        ], $request->companions);

        $this->get(route('contact.thanks'))->assertOk()->assertSee('Kaydın bize ulaştı');
    }

    public function test_join_form_validates_companions(): void
    {
        $tour = $this->tour();
        $base = ['form' => 'join', 'tour_departure_id' => $tour->id, 'name' => 'Ayşe', 'phone' => '0532 111 22 33', 'kvkk' => '1'];

        $this->post(route('contact.store'), $base + ['companions' => [['name' => '', 'phone' => '0533 222 33 44']]])
            ->assertSessionHasErrors('companions.0.name');

        $this->post(route('contact.store'), $base + ['companions' => [['name' => 'Mehmet', 'phone' => '12']]])
            ->assertSessionHasErrors('companions.0.phone');

        $this->post(route('contact.store'), $base + ['companions' => array_fill(0, 21, ['name' => 'Kişi', 'phone' => ''])])
            ->assertSessionHasErrors('companions');

        $this->post(route('contact.store'), $base + ['pickup_point' => str_repeat('a', 151)])
            ->assertSessionHasErrors('pickup_point');

        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_site_requests_notify_the_request_managers_in_the_panel(): void
    {
        Mail::fake();
        $this->askOnlyNamesInJoinForm();

        $manager = User::create([
            'name' => 'Talep Sorumlusu', 'email' => 'talep@ornek.test', 'password' => 'parola1234',
            'is_active' => true, 'permissions' => [Permission::RequestsManage->value],
        ]);
        $guide = User::create([
            'name' => 'Rehber', 'email' => 'rehber@ornek.test', 'password' => 'parola1234',
            'is_active' => true, 'permissions' => [],
        ]);

        $tour = $this->tour();

        $this->post(route('contact.store'), [
            'form' => 'join', 'tour_departure_id' => $tour->id, 'name' => 'Ayşe', 'phone' => '0532 111 22 33', 'kvkk' => '1',
        ])->assertRedirect(route('contact.thanks'));

        $this->post(route('jobs.store'), [
            'name' => 'Aday', 'phone' => '0532 111 22 33', 'email' => 'aday@ornek.test',
            'birth_date' => now()->subYears(20)->toDateString(), 'position' => 'Rehber', 'kvkk' => '1',
        ])->assertRedirect(route('jobs.thanks'));

        $this->assertSame(1, ReservationRequest::count());
        $this->assertSame(1, JobApplication::count());
        $this->assertSame(2, $manager->notifications()->count());
        $this->assertSame(0, $guide->notifications()->count());
    }

    // ---------- Düzen ----------

    public function test_layout_links_the_pwa_manifest_and_apple_meta(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<link rel="manifest" href="'.route('site.manifest').'">', false)
            ->assertSee('<meta name="theme-color" content="#0d2544">', false)
            ->assertSee('apple-mobile-web-app-capable', false)
            ->assertSee('apple-touch-icon.png?v=', false);
    }
}
