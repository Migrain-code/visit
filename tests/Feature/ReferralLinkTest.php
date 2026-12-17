<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Livewire\Panel\Groups\Form as GroupForm;
use App\Livewire\Panel\Groups\Index as GroupIndex;
use App\Livewire\Panel\Links;
use App\Livewire\Panel\Settings;
use App\Livewire\Panel\Tours\Form as TourForm;
use App\Models\ReferralLink;
use App\Models\ReservationRequest;
use App\Models\Setting;
use App\Models\TourCommission;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\User;
use App\Support\Notifications\NotificationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Personelin kayıt linkleri: oluşturma, sitede açılma/sayma, talebin linkin sahibine
 * düşmesi, süre dolunca normal forma dönüş ve ödeme tamamlanınca link komisyonu.
 */
class ReferralLinkTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    private function tour(array $attributes = []): TourDeparture
    {
        return TourDeparture::create(array_merge([
            'title' => 'Uzungöl',
            'starts_at' => now()->addDays(20)->setTime(8, 0),
            'price' => 1000,
            'referral_commission' => 100,
        ], $attributes));
    }

    private function join(ReferralLink $link, array $fields = []): \Illuminate\Testing\TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->post(route('contact.store'), $fields + [
            'form' => 'join',
            'ref' => $link->code,
            'tour_departure_id' => $link->tour_departure_id,
            'name' => 'Ayşe Yılmaz',
            'phone' => '0532 111 22 33',
            'companions' => [['name' => 'Mehmet Kaya', 'phone' => ''], ['name' => 'Zeynep Demir', 'phone' => '']],
            'kvkk' => '1',
        ]);
    }

    /** Linkten gelen talebi gruba dönüştürür (3 yolcu, ödeme alınmadan). */
    private function convert(ReservationRequest $request, User $by): TourGroup
    {
        $this->actingAs($by);

        $page = Livewire::withQueryParams(['talep' => $request->id])->test(GroupForm::class);
        $rows = collect($page->get('passengers'))->map(fn (array $row, int $i) => array_merge($row, [
            'first_name' => $row['first_name'] ?: 'Yolcu',
            'last_name' => $row['last_name'] ?: (string) $i,
            'tc_no' => '1000000014'.$i,
            'gender' => 'female',
            'is_foreign' => false,
        ]))->all();

        $page->set('passengers', $rows)->set('paidAmount', null)->call('save')->assertHasNoErrors();

        return TourGroup::where('reservation_request_id', $request->id)->firstOrFail();
    }

    private function pay(TourGroup $group, User $by, string $amount): void
    {
        $this->actingAs($by);
        Livewire::test(GroupIndex::class)->call('openPayment', $group->id)->set('paymentAmount', $amount)->call('savePayment')->assertHasNoErrors();
    }

    private function notificationTypes(User $user): array
    {
        return $user->notifications()->get()->map(fn ($n) => $n->data['type'] ?? null)->all();
    }

    // ---------- Panel: link oluşturma ----------

    public function test_any_staff_member_creates_one_link_per_tour_and_only_sees_their_own(): void
    {
        $tour = $this->tour();
        $ahmet = $this->guide(['name' => 'Ahmet Yıldız']);
        $elif = $this->registrar(['name' => 'Elif Kaya']);

        $this->actingAs($ahmet);
        $this->get(route('panel.links'))->assertOk()->assertSee('Linklerim')->assertSee('Uzungöl');

        Livewire::test(Links::class)->set('tourId', (string) $tour->id)->call('create')->assertHasNoErrors();
        $link = ReferralLink::query()->sole();

        $this->assertSame($ahmet->id, $link->user_id);
        $this->assertMatchesRegularExpression('/^ahmet\d{8}$/', $link->code);
        $this->assertSame(route('join', ['tur' => $tour->id, 'ref' => $link->code]), $link->url);

        // Aynı tur için tekrar istemek yeni link açmaz.
        Livewire::test(Links::class)->set('tourId', (string) $tour->id)->call('create')->assertDispatched('toast', message: 'Bu tur için geçerli linkin zaten var.');
        $this->assertSame(1, ReferralLink::count());

        $this->get(route('panel.links'))->assertSee($link->code);

        // Başka personel görmez; süper yönetici herkesinkini görür.
        $this->actingAs($elif);
        $this->get(route('panel.links'))->assertOk()->assertDontSee($link->code);

        $this->actingAs($this->admin());
        $this->get(route('panel.links'))->assertOk()->assertSee('Kayıt linkleri')->assertSee($link->code)->assertSee('Ahmet Yıldız');
    }

    public function test_links_cannot_be_made_for_closed_or_past_tours(): void
    {
        $closed = $this->tour(['status' => 'closed']);
        $past = $this->tour(['starts_at' => now()->subDay()]);
        $this->actingAs($this->guide());

        Livewire::test(Links::class)->set('tourId', (string) $closed->id)->call('create')->assertHasErrors('tourId');
        Livewire::test(Links::class)->set('tourId', (string) $past->id)->call('create')->assertHasErrors('tourId');
        Livewire::test(Links::class)->call('create')->assertHasErrors('tourId');

        $this->assertSame(0, ReferralLink::count());
    }

    public function test_links_menu_item_is_there_for_everyone(): void
    {
        $this->tour();

        foreach ([$this->guide(), $this->registrar(), $this->admin()] as $user) {
            $this->actingAs($user);
            $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.links'), false);
        }
    }

    // ---------- Site: linkle katılım ----------

    public function test_link_opens_the_join_form_for_its_tour_and_counts_each_browser_once(): void
    {
        $tour = $this->tour();
        $other = $this->tour(['title' => 'Ayder']);
        $link = ReferralLink::forStaff($this->guide(['name' => 'Ahmet Yıldız']), $tour);

        // ?tur= başka bir tur gösterse de linkin turu açılır.
        $this->get(route('join', ['tur' => $other->id, 'ref' => $link->code]))->assertOk()
            ->assertSee('name="ref" value="'.$link->code.'"', false)
            ->assertSee('name="tour_departure_id" value="'.$tour->id.'"', false)
            ->assertSee('Davet eden')
            ->assertSee('Ahmet');

        $this->app->forgetScopedInstances();
        $this->get(route('join', ['tur' => $tour->id, 'ref' => $link->code]))->assertOk();

        $this->assertSame(1, $link->fresh()->clicks);

        // Linksiz form ref taşımaz.
        $this->app->forgetScopedInstances();
        $this->get(route('join', ['tur' => $tour->id]))->assertOk()->assertDontSee('name="ref"', false);
    }

    public function test_request_from_a_link_is_assigned_to_its_owner_who_is_notified(): void
    {
        Mail::fake();

        $tour = $this->tour();
        $other = $this->tour(['title' => 'Ayder']);
        $ahmet = $this->guide(['name' => 'Ahmet Yıldız']);
        $link = ReferralLink::forStaff($ahmet, $tour);

        // Gizli alanla oynansa da talep linkin turuna yazılır.
        $this->join($link, ['tour_departure_id' => $other->id])->assertRedirect(route('contact.thanks'));

        $request = ReservationRequest::query()->sole();
        $this->assertSame($tour->id, $request->tour_departure_id);
        $this->assertSame($link->id, $request->referral_link_id);
        $this->assertSame($ahmet->id, $request->referred_by);
        $this->assertSame($ahmet->id, $request->assigned_to);
        $this->assertSame(ReservationRequest::STATUS_NEW, $request->status, 'arayana kadar "Yeni" kalır');
        $this->assertSame(3, $request->people_count);

        // Linkin sahibine "linkinden kayıt geldi", talepleri yönetene her zamanki bildirim.
        $this->assertSame([NotificationType::RequestAssigned->value], $this->notificationTypes($ahmet));
        $this->assertSame('Linkinden yeni kayıt geldi', $ahmet->notifications()->first()->data['title']);
        $this->assertContains(NotificationType::RequestReceived->value, $this->notificationTypes($this->admin()));

        // Talep linkin sahibinin "Taleplerim" ekranında, yönetende "Linkten" etiketiyle görünür.
        $this->actingAs($ahmet);
        $this->get(route('panel.requests'))->assertOk()->assertSee('Ayşe Yılmaz');

        $this->actingAs($this->admin());
        $this->get(route('panel.requests'))->assertOk()->assertSee('Linkten · Ahmet Yıldız');

        $this->actingAs($ahmet);
        $this->get(route('panel.links'))->assertOk()->assertSee('talep · 3 kişi');
    }

    public function test_expired_or_unknown_link_shows_the_expired_page_and_falls_back_to_the_normal_form(): void
    {
        Mail::fake();

        $tour = $this->tour();
        $link = ReferralLink::forStaff($this->guide(), $tour);

        $this->get(route('join', ['tur' => $tour->id, 'ref' => 'yok12345678']))->assertOk()->assertSee('Bu bağlantının süresi doldu');

        $this->travel(ReferralLink::DEFAULT_DAYS + 1)->days();
        $this->assertFalse($link->fresh()->isActive());

        $this->app->forgetScopedInstances();
        $this->get(route('join', ['tur' => $tour->id, 'ref' => $link->code]))->assertOk()
            ->assertSee('Bu bağlantının süresi doldu')
            ->assertSee(route('join', ['tur' => $tour->id]), false)
            ->assertDontSee('data-join-form', false);

        // Sayfa açıkken süresi dolan linkle gönderilen form: bilgiler kaybolmadan normal forma döner.
        $this->join($link)
            ->assertRedirect(route('join', ['tur' => $tour->id]))
            ->assertSessionHasErrors('ref')
            ->assertSessionHasInput('name', 'Ayşe Yılmaz');

        $this->assertSame(0, ReservationRequest::count());

        // Normal formdan gönderince talep linksiz alınır.
        $this->app->forgetScopedInstances();
        $this->join($link, ['ref' => ''])->assertRedirect(route('contact.thanks'));
        $this->assertNull(ReservationRequest::query()->sole()->referred_by);
    }

    public function test_link_stops_when_its_tour_leaves_sale_or_the_owner_is_deactivated(): void
    {
        $tour = $this->tour();
        $owner = $this->guide();
        $link = ReferralLink::forStaff($owner, $tour);
        $this->assertTrue($link->isActive());

        $owner->forceFill(['is_active' => false])->save();
        $this->get(route('join', ['ref' => $link->code]))->assertOk()->assertSee('Bu bağlantının süresi doldu')->assertDontSee('data-join-form', false);

        $owner->forceFill(['is_active' => true])->save();
        $tour->update(['status' => 'closed']);
        $this->app->forgetScopedInstances();
        $this->get(route('join', ['ref' => $link->code]))->assertOk()->assertSee('Bu bağlantının süresi doldu')->assertDontSee(route('join', ['tur' => $tour->id]), false);
    }

    public function test_link_duration_comes_from_settings_and_only_the_super_admin_changes_it(): void
    {
        $tour = $this->tour();
        $link = ReferralLink::forStaff($this->guide(), $tour);

        // Ayarlar yetkisi olan yönetici değiştiremez.
        $this->actingAs($this->staff([Permission::SettingsManage]));
        Livewire::test(Settings::class)->set('tab', 'operasyon')->set('data.referral_link_days', '30')->call('save')->assertHasNoErrors();
        $this->assertNull(Setting::query()->where('key', 'referral_link_days')->value('value'));
        $this->get(route('panel.settings', ['bolum' => 'operasyon']))->assertOk()->assertSee('Kayıt linki süresi');

        $this->actingAs($this->admin());
        Livewire::test(Settings::class)->set('data.referral_link_days', '0')->call('save')->assertHasErrors('data.referral_link_days');
        Livewire::test(Settings::class)->set('data.referral_link_days', '2')->call('save')->assertHasNoErrors();
        Setting::flush();

        $this->assertSame(2, ReferralLink::days());
        $this->travel(3)->days();
        $this->assertFalse($link->fresh()->isActive(), 'kısalan süre eski linklere de uygulanır');

        // Süresi dolunca aynı tur için yeni link açılabilir.
        $this->assertNotSame($link->id, ReferralLink::forStaff($link->user, $tour)->id);
    }

    // ---------- Komisyon ----------

    public function test_commission_is_written_to_the_link_owner_once_the_group_is_fully_paid(): void
    {
        Mail::fake();

        $tour = $this->tour();
        $ahmet = $this->guide(['name' => 'Ahmet Yıldız']);
        $registrar = $this->registrar();
        $link = ReferralLink::forStaff($ahmet, $tour);

        $this->join($link)->assertRedirect(route('contact.thanks'));
        $group = $this->convert(ReservationRequest::query()->sole(), $registrar);

        $this->assertSame($link->id, $group->referral_link_id);
        $this->assertSame($ahmet->id, $group->referred_by);
        $this->assertSame(3000.0, (float) $group->total_price);
        $this->assertSame(0, TourCommission::count(), 'ödeme alınmadan komisyon yok');

        $this->pay($group, $registrar, '2000');
        $this->assertSame(0, TourCommission::count(), 'eksik ödemede komisyon yok');

        $this->pay($group, $registrar, '1000');
        $commission = TourCommission::query()->sole();
        $this->assertSame([$ahmet->id, 300.0, 300.0], [$commission->user_id, (float) $commission->amount, (float) $commission->referral_amount]);
        $this->assertContains(NotificationType::CommissionWritten->value, $this->notificationTypes($ahmet));

        // Kazancım ve linkler ekranı görür; grup kartında getiren yazar.
        $this->actingAs($ahmet);
        $this->get(route('panel.earnings'))->assertOk()->assertSee('kayıt linkinden');
        $this->get(route('panel.links'))->assertOk()->assertSee('ödemesi tamam');

        $this->actingAs($this->admin());
        $this->get(route('panel.groups'))->assertOk()->assertSee('Getiren: Ahmet Yıldız');

        // İptal edilen grubun komisyonu düşer.
        $group->fresh()->update(['status' => 'cancelled']);
        $this->assertSame(0, TourCommission::count());
    }

    public function test_manual_commission_is_kept_and_rate_changes_recalculate(): void
    {
        $tour = $this->tour(['referral_commission' => 50]);
        $ahmet = $this->guide();
        $link = ReferralLink::forStaff($ahmet, $tour);

        TourCommission::create(['tour_departure_id' => $tour->id, 'user_id' => $ahmet->id, 'amount' => 500]);

        $group = TourGroup::create(['tour_departure_id' => $tour->id, 'referral_link_id' => $link->id, 'referred_by' => $ahmet->id, 'total_price' => 2000]);
        $group->passengers()->createMany([['first_name' => 'A', 'last_name' => 'B'], ['first_name' => 'C', 'last_name' => 'D']]);
        $group->refreshPassengerCount();

        $group->update(['paid_amount' => 2000]);
        $this->assertSame([600.0, 100.0], $this->commissionOf($tour, $ahmet));

        // Kişi başı tutar değişince yeniden hesaplanır; elle yazılan 500 korunur.
        $tour->update(['referral_commission' => 150]);
        $this->assertSame([800.0, 300.0], $this->commissionOf($tour, $ahmet));

        // Grup silinince yalnız linkten gelen kısım düşer.
        $group->passengers()->delete();
        $group->delete();
        $this->assertSame([500.0, 0.0], $this->commissionOf($tour, $ahmet));
    }

    public function test_tour_form_link_commission_needs_the_commission_permission(): void
    {
        $tour = $this->tour(['referral_commission' => null]);

        $this->actingAs($this->staff([Permission::ToursManage]));
        Livewire::test(TourForm::class, ['tour' => $tour])->assertDontSee('Link komisyonu')
            ->set('referralCommission', '250')->call('save')->assertHasNoErrors();
        $this->assertNull($tour->fresh()->referral_commission);

        $this->actingAs($this->staff([Permission::ToursManage, Permission::CommissionsManage]));
        Livewire::test(TourForm::class, ['tour' => $tour])->assertSee('Link komisyonu')
            ->set('referralCommission', '250')->call('save')->assertHasNoErrors();
        $this->assertSame(250.0, (float) $tour->fresh()->referral_commission);
    }

    /** @return array{0: float, 1: float} [tutar, linkten gelen] */
    private function commissionOf(TourDeparture $tour, User $user): array
    {
        $row = TourCommission::query()->where('tour_departure_id', $tour->id)->where('user_id', $user->id)->first();

        return [(float) $row?->amount, (float) $row?->referral_amount];
    }
}
