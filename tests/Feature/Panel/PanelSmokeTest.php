<?php

namespace Tests\Feature\Panel;

use App\Enums\Permission;
use App\Models\JobApplication;
use App\Models\ReservationRequest;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Yeni panelin bütün ekranları her rol için hatasız açılır; yetkisiz olan 403 alır. */
class PanelSmokeTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function scenario(): array
    {
        $guide = $this->guide(['name' => 'Rehber Zeynep']);
        $registrar = $this->staff([Permission::GroupsCreate], ['name' => 'Kayıt Elif']);

        $tour = TourDeparture::create([
            'title' => 'Ayder Yaylası', 'starts_at' => now()->addDays(5)->setTime(7, 30), 'price' => 900,
            'guide_id' => $guide->id, 'program' => [['time' => '07:30', 'title' => 'Hareket', 'text' => null]],
            'included' => ['Ulaşım'], 'excluded' => ['Yemek'],
        ]);
        $vehicle = $tour->vehicles()->create(['name' => 'Otobüs', 'seat_count' => 46, 'plate' => '53 ABC 01', 'guide_id' => $guide->id, 'cost' => 8000]);
        $group = TourGroup::create(['tour_departure_id' => $tour->id, 'created_by' => $registrar->id, 'departure_vehicle_id' => $vehicle->id]);
        $group->passengers()->create(['first_name' => 'Ali', 'last_name' => 'Veli', 'phone' => '05321112233', 'age' => 21, 'gender' => 'male', 'pickup_point' => 'Rize Merkez']);
        $group->refresh();
        $tour->commissions()->create(['user_id' => $registrar->id, 'amount' => 300]);
        $tour->ledgerEntries()->create(['type' => 'expense', 'title' => 'Mola', 'amount' => 500, 'entry_date' => now()->toDateString()]);

        $request = ReservationRequest::create([
            'name' => 'Sena Yıldız', 'phone' => '05052718814', 'tour_departure_id' => $tour->id, 'people_count' => 2,
            'companions' => [['name' => 'Ece Yıldız', 'phone' => null]], 'pickup_point' => 'Rize Merkez', 'message' => 'Merhaba', 'status' => 'new',
        ]);
        JobApplication::create(['name' => 'Can Er', 'phone' => '05000000000', 'position' => 'Rehber', 'status' => 'new']);
        Vehicle::create(['name' => 'Midibüs', 'seat_count' => 27]);

        return compact('guide', 'registrar', 'tour', 'vehicle', 'group', 'request');
    }

    public function test_login_page_renders(): void
    {
        $this->get('/giris')->assertOk()->assertSee('Ekip girişi');
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/panel')->assertRedirect(route('panel.login'));
    }

    public function test_every_screen_renders_for_super_admin(): void
    {
        ['tour' => $tour, 'group' => $group, 'registrar' => $registrar, 'request' => $request] = $this->scenario();
        $admin = $this->admin();

        $urls = [
            '/panel', '/panel/turlar', '/panel/turlar?liste=gecmis', '/panel/turlar?liste=sira', '/panel/turlar/yeni',
            "/panel/turlar/{$tour->id}", "/panel/turlar/{$tour->id}?sekme=gruplar", "/panel/turlar/{$tour->id}?sekme=kasa",
            "/panel/turlar/{$tour->id}/duzenle", "/panel/turlar/{$tour->id}/araclar", "/panel/turlar/{$tour->id}/yoklama", "/panel/turlar/{$tour->id}/harita",
            '/panel/yolcu-ekle', "/panel/yolcu-ekle?tur={$tour->id}&talep={$request->id}", '/panel/gruplar', "/panel/gruplar/{$group->id}/duzenle",
            '/panel/kazancim', '/panel/kazancim?donem=tumu', '/panel/linkler', '/panel/linkler?durum=dolan', '/panel/kasa', '/panel/kasa?donem=tumu', '/panel/komisyonlar', '/panel/komisyonlar?gorunum=tur',
            '/panel/talepler', '/panel/talepler?durum=arandi', '/panel/basvurular', '/panel/personel', '/panel/personel/yeni',
            "/panel/personel/{$registrar->id}", '/panel/filo', '/panel/ayarlar', '/panel/ayarlar?bolum=operasyon', '/panel/sistem', '/panel/daha-fazla',
            '/panel/bildirimler', '/panel/hesabim', '/panel/turum',
        ];

        foreach ($urls as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }

        $this->actingAs($admin)->get("/panel/yolcu-ekle?tur={$tour->id}&talep={$request->id}")
            ->assertSee('Gruba dönüştür')->assertSee('Ece Yıldız');
    }

    public function test_registrar_sees_only_own_screens(): void
    {
        ['tour' => $tour, 'registrar' => $registrar, 'group' => $group] = $this->scenario();

        foreach (['/panel', '/panel/yolcu-ekle', '/panel/gruplar', "/panel/gruplar/{$group->id}/duzenle", '/panel/kazancim', '/panel/linkler', '/panel/hesabim', '/panel/bildirimler'] as $url) {
            $this->actingAs($registrar)->get($url)->assertOk();
        }

        $this->actingAs($registrar)->get('/panel/kazancim?donem=tumu')->assertSee('Ayder Yaylası');

        foreach (['/panel/turlar', "/panel/turlar/{$tour->id}/araclar", '/panel/kasa', '/panel/komisyonlar', '/panel/talepler', '/panel/basvurular', '/panel/personel', '/panel/ayarlar', '/panel/sistem', '/panel/filo', '/panel/turlar/yeni'] as $url) {
            $this->actingAs($registrar)->get($url)->assertForbidden();
        }
    }

    public function test_guide_sees_own_tour_and_roll_call(): void
    {
        ['tour' => $tour, 'guide' => $guide] = $this->scenario();

        $this->actingAs($guide)->get('/panel')->assertOk()->assertSee('Ayder Yaylası');
        $this->actingAs($guide)->get('/panel/turum')->assertOk()->assertSee('Ali Veli');
        $this->actingAs($guide)->get("/panel/turlar/{$tour->id}/yoklama")->assertOk();
        $this->actingAs($guide)->get("/panel/turlar/{$tour->id}/harita")->assertOk();
        $this->actingAs($guide)->get('/panel/kazancim')->assertOk();
        // Rehber yalnız kendi turunun gruplarını görür (TourGroup::scopeVisibleTo).
        $this->actingAs($guide)->get('/panel/gruplar')->assertOk();
        $this->actingAs($guide)->get('/panel/yolcu-ekle')->assertForbidden();
    }

    public function test_other_guide_cannot_open_someone_elses_roll_call(): void
    {
        ['tour' => $tour] = $this->scenario();
        $stranger = $this->guide();

        $this->actingAs($stranger)->get("/panel/turlar/{$tour->id}/yoklama")->assertForbidden();
        $this->actingAs($stranger)->get("/panel/turlar/{$tour->id}")->assertForbidden();
        $this->actingAs($stranger)->get("/panel/turlar/{$tour->id}/harita")->assertForbidden();
    }

    public function test_inactive_user_is_logged_out_of_the_panel(): void
    {
        $user = $this->operations(['is_active' => false]);

        $this->actingAs($user)->get('/panel')->assertRedirect(route('panel.login'));
        $this->assertGuest();
    }

    public function test_pwa_files_are_served(): void
    {
        $this->get('/manifest.webmanifest')->assertOk()->assertJsonPath('start_url', '/?kaynak=uygulama');
        $this->get('/panel/manifest.webmanifest')->assertOk()->assertJsonPath('start_url', '/panel');
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('images/brand/icon-192.png'));
        $this->assertFileExists(public_path('images/brand/icon-maskable-512.png'));
    }
}
