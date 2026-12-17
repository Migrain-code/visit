<?php

namespace Tests\Feature;

use App\Livewire\Panel\Tours\LiveMap;
use App\Livewire\Panel\Tours\RollCall;
use App\Models\DepartureVehicle;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\VehiclePosition;
use App\Services\Sms\NetgsmSms;
use App\Services\Sms\SmsSender;
use App\Services\Tracking\PhoneLogin;
use App\Services\Tracking\Tracking;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Canlı takip: yolcu ve şoför telefona gelen kodla girer; şoför (ya da araç rehberi) konum
 * paylaşır, yolcu kendi aracını ve noktasına tahmini varış süresini görür, panel bütün araçları.
 */
class TrackingTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    private const STOP_LAT = 41.0201;

    private const STOP_LNG = 40.5234;

    private TourDeparture $tour;

    private DepartureVehicle $vehicle;

    private DepartureVehicle $otherVehicle;

    private TourGroup $group;

    private TourGroup $otherGroup;

    protected function setUp(): void
    {
        parent::setUp();

        // Cumartesi sabahı 06:00; tur 08:00'de, ilk alınış 07:30 → takip 04:30'da açılmış.
        $this->travelTo(Carbon::parse('2026-12-19 06:00:00'));

        // fetch() aynı sitede çerezi gönderir; test istemcisi JSON isteğinde göndermez.
        $this->withCredentials();

        $this->tour = TourDeparture::create([
            'title' => 'Ayder Yaylası',
            'starts_at' => '2026-12-19 08:00:00',
            'price' => 900,
            'meeting_points' => [
                ['name' => 'Zihni Derin Yerleşkesi', 'time' => '07:30', 'map' => '41.025500,40.515000', 'link' => null],
                ['name' => 'Rize Merkez', 'time' => '07:45', 'map' => sprintf('%.6f,%.6f', self::STOP_LAT, self::STOP_LNG), 'link' => null],
            ],
        ]);

        $this->vehicle = $this->tour->vehicles()->create(['name' => 'Otobüs', 'plate' => '53 ABC 123', 'seat_count' => 46, 'driver_name' => 'Hasan', 'driver_phone' => '0533 222 33 44']);
        $this->otherVehicle = $this->tour->vehicles()->create(['name' => 'Midibüs', 'plate' => '53 XYZ 9', 'seat_count' => 27, 'driver_phone' => '0544 777 66 55']);

        $this->group = TourGroup::create(['tour_departure_id' => $this->tour->id, 'departure_vehicle_id' => $this->vehicle->id]);
        $this->group->passengers()->create(['first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'phone' => '0532 111 22 33', 'pickup_point' => 'Rize Merkez', 'gender' => 'female', 'age' => 20]);

        $this->otherGroup = TourGroup::create(['tour_departure_id' => $this->tour->id, 'departure_vehicle_id' => $this->otherVehicle->id]);
        $this->otherGroup->passengers()->create(['first_name' => 'Mehmet', 'last_name' => 'Kaya', 'phone' => '+90 555 999 88 77', 'pickup_point' => 'Zihni Derin Yerleşkesi', 'gender' => 'male', 'age' => 21]);
    }

    /** SMS göndermeyen, gönderilenleri sayan sahte gönderici. */
    private function fakeSms(): object
    {
        $fake = new class implements SmsSender
        {
            public array $sent = [];

            public function ready(): bool
            {
                return true;
            }

            public function send(string $phone, string $message): bool
            {
                $this->sent[] = [$phone, $message];

                return true;
            }

            public function revealsCodes(): bool
            {
                return false;
            }
        };

        $this->app->instance(SmsSender::class, $fake);

        return $fake;
    }

    private function codeFrom(object $fake): string
    {
        preg_match('/(\d{6})/', end($fake->sent)[1], $m);

        return $m[1];
    }

    private function position(DepartureVehicle $vehicle, float $lat, float $lng, int $secondsAgo = 0, string $source = 'driver'): void
    {
        $vehicle->positions()->create(['lat' => $lat, 'lng' => $lng, 'accuracy' => 10, 'source' => $source, 'recorded_at' => now()->subSeconds($secondsAgo)]);
    }

    // ---------------------------------------------------------------- telefon

    public function test_phone_numbers_are_normalized_and_masked(): void
    {
        foreach (['0532 111 22 33', '+90 532 111 22 33', '905321112233', '0090 532 111 2233', '532-111-22-33', '(0532) 111 22 33'] as $raw) {
            $this->assertSame('5321112233', Phone::normalize($raw), $raw);
        }

        $this->assertNull(Phone::normalize('0212 111 22 33'), 'sabit hat');
        $this->assertNull(Phone::normalize('12345'));
        $this->assertNull(Phone::normalize(null));
        $this->assertSame('0532 *** ** 33', Phone::masked('5321112233'));
    }

    // ---------------------------------------------------------------- yolcu girişi

    public function test_traveler_logs_in_with_sms_code_and_sees_only_own_trip(): void
    {
        $sms = $this->fakeSms();

        $this->get('/yolculugum')->assertOk()->assertSee('Aracın nerede?')->assertSee('Kod gönder');

        $this->post('/yolculugum/kod', ['phone' => '0532 111 22 33'])->assertRedirect(route('trip.verify'));
        $this->assertCount(1, $sms->sent);
        $this->assertSame('5321112233', $sms->sent[0][0]);
        $this->assertMatchesRegularExpression('/^RTEU Geziyor giris kodun: \d{6}\. Kodu kimseyle paylasma\.$/', $sms->sent[0][1], 'Türkçe karaktersiz, tek SMS');

        $this->get('/yolculugum/dogrula')->assertOk()->assertSee('0532 *** ** 33')->assertSee('Numara kayıtlıysa kodu SMS ile gönderdik.');

        $this->post('/yolculugum/dogrula', ['code' => '000000'])->assertRedirect(route('trip.verify'))->assertSessionHasErrors('code');

        $this->post('/yolculugum/dogrula', ['code' => $this->codeFrom($sms)])
            ->assertRedirect(route('trip.index'))
            ->assertCookie('gz_yolcu', '5321112233');

        $page = $this->withCookie('gz_yolcu', '5321112233')->get('/yolculugum')->assertOk();
        $page->assertSee('Ayder Yaylası')->assertSee('53 ABC 123')->assertSee('Rize Merkez')->assertSee('Ayşe Y.')
            ->assertSee(route('trip.location', $this->group), false)
            ->assertDontSee('Mehmet')->assertDontSee('53 XYZ 9');
        $this->assertStringContainsString('noindex', $page->getContent());
    }

    public function test_unknown_number_gets_the_same_answer_but_no_sms(): void
    {
        $sms = $this->fakeSms();

        $this->post('/yolculugum/kod', ['phone' => '0505 000 00 00'])
            ->assertRedirect(route('trip.verify'))
            ->assertSessionHas('otp_status', 'Numara kayıtlıysa kodu SMS ile gönderdik.');
        $this->assertSame([], $sms->sent);

        $this->post('/yolculugum/dogrula', ['code' => '123456'])->assertSessionHasErrors('code');

        $this->post('/yolculugum/kod', ['phone' => '02121112233'])->assertSessionHasErrors('phone');
        $this->assertSame([], $sms->sent);
    }

    public function test_codes_have_cooldown_daily_limit_and_attempt_limit(): void
    {
        $sms = $this->fakeSms();
        $login = app(PhoneLogin::class);

        $this->assertSame('sent', $login->request('trip', '5321112233', true)['status']);
        $this->assertSame('wait', $login->request('trip', '5321112233', true)['status'], '60 sn dolmadan yeni kod yok');
        $this->assertCount(1, $sms->sent);

        for ($i = 2; $i <= PhoneLogin::DAILY_LIMIT; $i++) {
            $this->travel(61)->seconds();
            $this->assertSame('sent', $login->request('trip', '5321112233', true)['status']);
        }

        $this->travel(61)->seconds();
        $this->assertSame('limit', $login->request('trip', '5321112233', true)['status'], 'günde en çok 6 kod');

        // Beş yanlış denemeden sonra doğru kod da kabul edilmez.
        $code = $this->codeFrom($sms);
        for ($i = 0; $i < PhoneLogin::MAX_ATTEMPTS; $i++) {
            $this->assertFalse($login->verify('trip', '5321112233', '999999'));
        }
        $this->assertFalse($login->verify('trip', '5321112233', $code));

        // Kodun süresi dolar.
        $this->travel(1)->days();
        $login->request('trip', '5321112233', true);
        $code = $this->codeFrom($sms);
        $this->travel(PhoneLogin::CODE_TTL + 1)->seconds();
        $this->assertFalse($login->verify('trip', '5321112233', $code));
    }

    public function test_login_is_closed_in_production_without_sms_keys(): void
    {
        $this->app['env'] = 'production';
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        $this->get('/yolculugum')->assertOk()->assertSee('Kodla giriş şu an kapalı');
        $this->post('/yolculugum/kod', ['phone' => '0532 111 22 33'])->assertSessionHasErrors('phone');
        $this->get('/')->assertDontSee(route('trip.index'));

        $this->app['env'] = 'testing';
        $this->get('/')->assertSee(route('trip.index'));
    }

    // ---------------------------------------------------------------- varış tahmini

    public function test_traveler_sees_eta_to_own_pickup_point(): void
    {
        $url = route('trip.location', $this->group);

        $this->getJson($url)->assertStatus(401);
        $this->withCookie('gz_yolcu', '5321112233')->getJson(route('trip.location', $this->otherGroup))->assertNotFound();

        $this->withCookie('gz_yolcu', '5321112233')->getJson($url)->assertOk()
            ->assertJsonPath('live', true)
            ->assertJsonPath('vehicles', [])
            ->assertJsonPath('stops.0.name', 'Rize Merkez')
            ->assertJsonPath('status.text', 'Araç henüz konum paylaşmıyor. Şoför yola çıkınca burada görünür.');

        // Araç ~10 km uzakta; hız bilinmiyor → 40 km/sa varsayılır.
        $this->position($this->vehicle, self::STOP_LAT + 0.09, self::STOP_LNG);
        $km = Tracking::distanceKm(self::STOP_LAT + 0.09, self::STOP_LNG, self::STOP_LAT, self::STOP_LNG) * Tracking::ROAD_FACTOR;
        $minutes = (int) round($km / 40 * 60);

        $this->withCookie('gz_yolcu', '5321112233')->getJson($url)->assertOk()
            ->assertJsonPath('minutes', $minutes)
            ->assertJsonPath('vehicles.0.label', '53 ABC 123')
            ->assertJsonPath('vehicles.0.mine', true)
            ->assertJsonPath('status.tone', 'info')
            ->assertJsonPath('status.text', 'Araç noktana yaklaşık '.$minutes.' dk uzaklıkta (~'.number_format($km, 1, ',', '.').' km).');

        // Başka aracın konumu yolcuya gitmez.
        $this->position($this->otherVehicle, 41.03, 40.52);
        $this->withCookie('gz_yolcu', '5321112233')->getJson($url)->assertJsonCount(1, 'vehicles');

        // Son 10 dakikada 60 km/sa ile geliyor → süre hıza göre.
        VehiclePosition::query()->delete();
        $this->position($this->vehicle, self::STOP_LAT + 0.09 + 0.045, self::STOP_LNG, 300);   // 5 dk önce ~5 km geride
        $this->position($this->vehicle, self::STOP_LAT + 0.09, self::STOP_LNG);
        $speed = Tracking::averageSpeed($this->vehicle);
        $this->assertEqualsWithDelta(60, $speed, 1);
        $this->withCookie('gz_yolcu', '5321112233')->getJson($url)->assertJsonPath('minutes', (int) round($km / $speed * 60));

        // Konum 15 dk önce kaldıysa süre verilmez.
        VehiclePosition::query()->delete();
        $this->position($this->vehicle, self::STOP_LAT + 0.09, self::STOP_LNG, 900);
        $this->withCookie('gz_yolcu', '5321112233')->getJson($url)
            ->assertJsonPath('minutes', null)
            ->assertJsonPath('status.tone', 'warn')
            ->assertJsonPath('vehicles.0.stale', true);

        // Çok yakın.
        $this->position($this->vehicle, self::STOP_LAT + 0.001, self::STOP_LNG);
        $this->withCookie('gz_yolcu', '5321112233')->getJson($url)->assertJsonPath('status.text', 'Araç noktanda ya da çok yakın.');

        // Bindiyse.
        $this->group->passengers()->update(['boarded_at' => now()]);
        $this->withCookie('gz_yolcu', '5321112233')->getJson($url)->assertJsonPath('status.text', 'Araçtasın. İyi yolculuklar!');
    }

    public function test_tracking_window_opens_three_hours_before_first_pickup(): void
    {
        [$from, $until] = Tracking::window($this->tour);

        $this->assertSame('2026-12-19 04:30', $from->format('Y-m-d H:i'));
        $this->assertSame('2026-12-19 23:59', $until->format('Y-m-d H:i'));

        $this->travelTo(Carbon::parse('2026-12-19 04:00:00'));
        $this->withCookie('gz_yolcu', '5321112233')->getJson(route('trip.location', $this->group))
            ->assertJsonPath('live', false)
            ->assertJsonPath('status.text', 'Canlı takip bugün 04:30 itibarıyla açılır.');

        $this->travelTo(Carbon::parse('2026-12-20 00:30:00'));
        $this->withCookie('gz_yolcu', '5321112233')->getJson(route('trip.location', $this->group))
            ->assertJsonPath('live', false)
            ->assertJsonPath('status.text', 'Bu yolculuk tamamlandı.');
    }

    // ---------------------------------------------------------------- şoför

    public function test_driver_logs_in_and_sees_stops_with_passenger_counts(): void
    {
        $sms = $this->fakeSms();

        $this->post('/sofor/kod', ['phone' => '05332223344'])->assertRedirect(route('driver.verify'));
        $this->post('/sofor/dogrula', ['code' => $this->codeFrom($sms)])->assertCookie('gz_sofor', '5332223344');

        $this->withCookie('gz_sofor', '5332223344')->get('/sofor')->assertOk()
            ->assertSee('Ayder Yaylası')->assertSee('53 ABC 123')
            ->assertSee('Konumu paylaş')
            ->assertSeeInOrder(['Zihni Derin Yerleşkesi', 'Bu araçtan binen yok', 'Rize Merkez', '1 yolcu binecek'])
            ->assertSee(route('driver.location'), false)
            ->assertDontSee('Ayşe')->assertDontSee('0532');

        // Yolcu kodu şoför girişinde geçmez.
        $this->post('/sofor/kod', ['phone' => '0532 111 22 33']);
        $this->assertCount(1, $sms->sent, 'şoför olmayan numaraya SMS gitmez');
    }

    public function test_driver_shares_location_only_for_own_vehicle_while_tracking_is_open(): void
    {
        $fix = ['vehicle' => $this->vehicle->id, 'lat' => 41.05, 'lng' => 40.53, 'accuracy' => 12, 'speed' => 10, 'heading' => 90];

        $this->postJson('/sofor/konum', $fix)->assertStatus(401);

        $driver = fn () => $this->withCookie('gz_sofor', '5332223344');

        $driver()->postJson('/sofor/konum', $fix)->assertOk()->assertJsonPath('saved', true);
        $position = $this->vehicle->positions()->sole();
        $this->assertSame(36.0, $position->speed, 'm/sn → km/sa');
        $this->assertSame('driver', $position->source);
        $this->assertSame(41.05, $position->lat);

        $driver()->postJson('/sofor/konum', $fix)->assertOk()->assertJsonPath('saved', false)->assertJsonPath('reason', 'often');

        $this->travel(10)->seconds();
        $driver()->postJson('/sofor/konum', [...$fix, 'accuracy' => 5000])->assertOk()->assertJsonPath('reason', 'accuracy');
        $driver()->postJson('/sofor/konum', [...$fix, 'vehicle' => $this->otherVehicle->id])->assertForbidden();
        $driver()->postJson('/sofor/konum', [...$fix, 'lat' => 123])->assertUnprocessable();
        $this->assertSame(1, VehiclePosition::count());

        $this->travelTo(Carbon::parse('2026-12-19 04:00:00'));
        $driver()->postJson('/sofor/konum', $fix)->assertStatus(409)->assertJsonPath('reason', 'closed');
    }

    // ---------------------------------------------------------------- panel

    public function test_vehicle_guide_shares_from_roll_call_and_staff_see_the_live_map(): void
    {
        $guide = $this->guide(['name' => 'Elif Rehber']);
        $this->vehicle->update(['guide_id' => $guide->id]);

        $this->actingAs($guide);
        Livewire::test(RollCall::class, ['tour' => $this->tour])->assertSee('Konumu paylaş')->assertSee(route('panel.location'), false);

        $fix = ['vehicle' => $this->vehicle->id, 'lat' => 41.06, 'lng' => 40.54, 'accuracy' => 8];
        $this->postJson(route('panel.location'), $fix)->assertOk()->assertJsonPath('saved', true);
        $this->assertSame('guide', VehiclePosition::sole()->source);
        $this->postJson(route('panel.location'), [...$fix, 'vehicle' => $this->otherVehicle->id])->assertForbidden();

        // Rehber yalnız kendi aracını görür.
        $this->getJson(route('panel.tours.map.data', $this->tour))->assertOk();
        Livewire::test(LiveMap::class, ['tour' => $this->tour])->assertSee('53 ABC 123')->assertDontSee('53 XYZ 9');

        // Yolcu kaydı yapan personel konum yazamaz, başka turun rehberi haritayı göremez.
        $this->actingAs($this->registrar());
        $this->postJson(route('panel.location'), $fix)->assertForbidden();

        $this->actingAs($this->guide(['email' => 'baska@ornek.test']));
        $this->getJson(route('panel.tours.map.data', $this->tour))->assertForbidden();

        // Yönetici: bütün araçlar, son konum ve şoföre WhatsApp bağlantısı.
        $this->actingAs($this->admin());
        $this->getJson(route('panel.tours.map.data', $this->tour))->assertOk()
            ->assertJsonCount(1, 'vehicles')
            ->assertJsonPath('vehicles.0.lat', 41.06)
            ->assertJsonCount(2, 'stops')
            ->assertJsonPath('stops.1.name', 'Rize Merkez')
            ->assertJsonPath('status.text', '1 / 2 araç konum paylaşıyor.');

        $this->get(route('panel.tours.map', $this->tour))->assertOk()
            ->assertSee('Canlı harita')->assertSee('53 XYZ 9')->assertSee('rehberden')
            ->assertSee('https://wa.me/905332223344', false)->assertSee('Şoföre gönder');

        $this->get(route('panel.tours.show', $this->tour))->assertSee(route('panel.tours.map', $this->tour), false);
    }

    // ---------------------------------------------------------------- bakım

    public function test_positions_older_than_two_days_are_pruned(): void
    {
        $this->position($this->vehicle, 41.0, 40.5, 3 * 86400);
        $this->position($this->vehicle, 41.1, 40.6, 3600);

        $this->artisan('model:prune', ['--model' => [VehiclePosition::class]])->assertSuccessful();

        $this->assertSame([41.1], VehiclePosition::pluck('lat')->all());
    }

    public function test_netgsm_sends_otp_with_basic_auth_and_ascii_text(): void
    {
        Http::fake(['api.netgsm.com.tr/*' => Http::sequence()
            ->push(['code' => '00', 'jobid' => '123', 'description' => 'success'])
            ->push(['code' => '30', 'description' => 'auth'], 406)]);

        $sms = new NetgsmSms('8501112233', 'gizli', 'RTEUGEZIYOR');

        $this->assertTrue($sms->ready());
        $this->assertTrue($sms->send('5321112233', 'Giriş kodun: 123456. Kodu kimseyle paylaşma.'));

        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://api.netgsm.com.tr/sms/rest/v2/otp'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('8501112233:gizli'))
            && $request['msgheader'] === 'RTEUGEZIYOR'
            && $request['no'] === '5321112233'
            && $request['msg'] === 'Giris kodun: 123456. Kodu kimseyle paylasma.');

        $this->assertFalse($sms->send('5321112233', 'Kod'), 'code 30 = yetki hatası');

        $empty = new NetgsmSms('', '', '');
        $this->assertFalse($empty->ready());
        $this->assertFalse($empty->send('5321112233', 'Kod'));
        Http::assertSentCount(2);
    }
}
