<?php

namespace Tests\Feature\Panel;

use App\Enums\Permission;
use App\Livewire\Panel\Account;
use App\Livewire\Panel\Cash;
use App\Livewire\Panel\Fleet;
use App\Livewire\Panel\Groups\Form as GroupForm;
use App\Livewire\Panel\Notifications as NotificationsPage;
use App\Livewire\Panel\Requests;
use App\Livewire\Panel\Settings;
use App\Livewire\Panel\Staff\Form as StaffForm;
use App\Livewire\Panel\Tours\Form as TourForm;
use App\Livewire\Panel\Tours\Index as ToursIndex;
use App\Livewire\Panel\Tours\RollCall;
use App\Livewire\Panel\Tours\Show as TourShow;
use App\Models\PushSubscription;
use App\Models\ReservationRequest;
use App\Models\Setting;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\User;
use App\Notifications\CommissionWritten;
use App\Notifications\GuideAssigned;
use App\Notifications\RequestAssigned;
use App\Notifications\TestNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

class PanelFeaturesTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['webpush.vapid.public_key' => 'BPublicKeyForTests', 'webpush.vapid.private_key' => 'PrivateKeyForTests']);
    }

    private function tour(array $attributes = [], array $seats = [46]): TourDeparture
    {
        $tour = TourDeparture::create($attributes + ['title' => 'Uzungöl', 'starts_at' => now()->addDays(6)->setTime(7, 0), 'price' => 800]);

        foreach ($seats as $i => $count) {
            $tour->vehicles()->create(['name' => 'Araç '.($i + 1), 'seat_count' => $count]);
        }

        return $tour;
    }

    // ---------- Gruba dönüştür ----------

    public function test_request_is_converted_into_a_group_with_companions(): void
    {
        $tour = $this->tour();
        $request = ReservationRequest::create([
            'name' => 'Elif Kaya', 'phone' => '05321184007', 'tour_departure_id' => $tour->id, 'people_count' => 2,
            'companions' => [['name' => 'Ayşe Demir', 'phone' => '05320000000']], 'pickup_point' => 'Rize Merkez', 'status' => 'new',
        ]);

        $this->actingAs($this->operations());

        $component = Livewire::withQueryParams(['tur' => $tour->id, 'talep' => $request->id])->test(GroupForm::class)
            ->assertSet('requestId', $request->id)
            ->assertCount('passengers', 2)
            ->assertSet('passengers.0.first_name', 'Elif')
            ->assertSet('passengers.1.last_name', 'Demir')
            ->assertSet('passengers.1.pickup_point', 'Rize Merkez');

        $component
            ->set('passengers.0.tc_no', '10000000146')->set('passengers.0.gender', 'female')
            ->set('passengers.1.tc_no', '10000000214')->set('passengers.1.gender', 'female')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $group = TourGroup::query()->where('reservation_request_id', $request->id)->firstOrFail();
        $this->assertSame(2, $group->passenger_count);
        $this->assertSame('Elif Kaya', $group->contact_name);
        $this->assertSame(ReservationRequest::STATUS_RESERVED, $request->fresh()->status);
    }

    public function test_staff_without_request_permission_cannot_prefill_from_someone_elses_request(): void
    {
        $tour = $this->tour();
        $request = ReservationRequest::create(['name' => 'Gizli Kişi', 'phone' => '05000000001', 'tour_departure_id' => $tour->id, 'people_count' => 1, 'status' => 'new']);

        $this->actingAs($this->staff([Permission::GroupsCreate]));

        Livewire::withQueryParams(['talep' => $request->id])->test(GroupForm::class)
            ->assertSet('requestId', null)
            ->assertSet('passengers.0.first_name', '');
    }

    public function test_assigned_staff_can_convert_their_request(): void
    {
        $tour = $this->tour();
        $staff = $this->staff([Permission::GroupsCreate]);
        $request = ReservationRequest::create(['name' => 'Burak Demir', 'phone' => '05000000002', 'tour_departure_id' => $tour->id, 'people_count' => 1, 'status' => 'contacted', 'assigned_to' => $staff->id]);

        $this->actingAs($staff);
        $this->get('/panel/talepler')->assertOk()->assertSee('Burak Demir')->assertSee('Gruba dönüştür');

        Livewire::withQueryParams(['talep' => $request->id])->test(GroupForm::class)
            ->assertSet('requestId', $request->id)
            ->assertSet('passengers.0.first_name', 'Burak');
    }

    // ---------- Talepler ----------

    public function test_assigning_a_request_notifies_the_staff_member(): void
    {
        Notification::fake();
        $tour = $this->tour();
        $staff = $this->staff([Permission::GroupsCreate], ['name' => 'Kerem Taş']);
        $request = ReservationRequest::create(['name' => 'Sena', 'phone' => '05000000003', 'tour_departure_id' => $tour->id, 'people_count' => 1, 'status' => 'new']);

        $this->actingAs($this->operations());

        Livewire::test(Requests::class)
            ->call('openAssign', $request->id)
            ->set('assignTo', (string) $staff->id)
            ->call('saveAssign')
            ->assertHasNoErrors();

        $this->assertSame($staff->id, $request->fresh()->assigned_to);
        $this->assertSame(ReservationRequest::STATUS_CONTACTED, $request->fresh()->status);
        Notification::assertSentTo($staff, RequestAssigned::class);
    }

    public function test_request_status_changes(): void
    {
        $request = ReservationRequest::create(['name' => 'Can', 'phone' => '05000000004', 'people_count' => 1, 'status' => 'new']);
        $this->actingAs($this->operations());

        Livewire::test(Requests::class)->call('markContacted', $request->id);
        $this->assertSame('contacted', $request->fresh()->status);

        Livewire::test(Requests::class)->call('markCancelled', $request->id);
        $this->assertSame('cancelled', $request->fresh()->status);

        Livewire::test(Requests::class)->call('reopen', $request->id);
        $this->assertSame('new', $request->fresh()->status);
    }

    // ---------- Personel ----------

    public function test_preset_role_sets_permissions(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(StaffForm::class)
            ->set('name', 'Yeni Operasyon')->set('email', 'operasyon@ornek.test')->set('password', 'parola1234')
            ->call('pickPreset', 'operasyon')
            ->call('save')
            ->assertHasNoErrors();

        $user = User::query()->where('email', 'operasyon@ornek.test')->firstOrFail();
        $this->assertEqualsCanonicalizing(['tours.manage', 'vehicles.manage', 'allocation.manage', 'groups.create', 'groups.manage', 'requests.manage'], $user->permissions);
        $this->assertFalse($user->isSuperAdmin());
    }

    public function test_user_manager_cannot_make_a_super_admin_or_edit_one(): void
    {
        $manager = $this->staff([Permission::UsersManage]);
        $this->actingAs($manager);

        Livewire::test(StaffForm::class)
            ->set('name', 'Kurnaz')->set('email', 'kurnaz@ornek.test')->set('password', 'parola1234')
            ->set('isSuperAdmin', true)
            ->call('save');

        $this->assertFalse(User::query()->where('email', 'kurnaz@ornek.test')->firstOrFail()->isSuperAdmin());

        $this->get('/panel/personel/'.$this->admin()->id)->assertForbidden();
    }

    public function test_nobody_can_close_their_own_account(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(StaffForm::class, ['user' => $admin])->call('toggleActive')->assertForbidden();
        $this->assertTrue($admin->fresh()->is_active);
    }

    // ---------- Turlar ----------

    public function test_tour_is_created_and_the_guide_is_notified(): void
    {
        Notification::fake();
        $guide = $this->guide();
        $this->actingAs($this->operations());

        Livewire::test(TourForm::class)
            ->set('title', 'Sümela Manastırı')
            ->set('date', now()->addDays(10)->toDateString())
            ->set('time', '07:00')
            ->set('price', '1250')
            ->set('guideId', (string) $guide->id)
            ->set('description', "İlk paragraf <b>kalın değil</b>\n\nİkinci paragraf")
            ->set('included', "Ulaşım\n• Rehberlik\n")
            ->set('program.0.time', '07:00')->set('program.0.title', 'Hareket')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $tour = TourDeparture::query()->where('title', 'Sümela Manastırı')->firstOrFail();
        $this->assertSame('1250.00', (string) $tour->price);
        $this->assertSame(['Ulaşım', 'Rehberlik'], $tour->included);
        $this->assertSame([['time' => '07:00', 'title' => 'Hareket', 'text' => null]], $tour->program);
        $this->assertStringContainsString('&lt;b&gt;', $tour->description, 'açıklama kaçışlanmalı');
        $this->assertSame(2, substr_count($tour->description, '<p>'));
        Notification::assertSentTo($guide, GuideAssigned::class);
    }

    public function test_tour_form_validates_return_date(): void
    {
        $this->actingAs($this->operations());

        Livewire::test(TourForm::class)
            ->set('title', 'Batum')->set('date', '2027-05-10')->set('endsOn', '2027-05-09')
            ->call('save')
            ->assertHasErrors(['endsOn']);
    }

    public function test_site_order_can_be_moved(): void
    {
        TourDeparture::query()->update(['is_public' => false]);
        $a = $this->tour(['title' => 'A', 'sort_order' => 1]);
        $b = $this->tour(['title' => 'B', 'sort_order' => 2]);
        $this->actingAs($this->operations());

        Livewire::test(ToursIndex::class)->call('move', $b->id, -1);

        $this->assertSame([$b->id, $a->id], TourDeparture::query()->bookable()->ordered()->pluck('id')->all());
    }

    public function test_commission_notifies_the_staff_member(): void
    {
        Notification::fake();
        $tour = $this->tour();
        $staff = $this->staff([Permission::GroupsCreate]);
        $this->actingAs($this->admin());

        Livewire::test(TourShow::class, ['tour' => $tour])
            ->call('openCommission')
            ->set('commissions.'.$staff->id, '350')
            ->call('saveCommission')
            ->assertHasNoErrors();

        $this->assertSame('350.00', (string) $tour->commissions()->where('user_id', $staff->id)->value('amount'));
        Notification::assertSentTo($staff, CommissionWritten::class);
    }

    // ---------- Yoklama ----------

    public function test_vehicle_guide_marks_only_their_own_vehicle(): void
    {
        $guide = $this->guide();
        $tour = $this->tour([], [20, 20]);
        [$mine, $other] = $tour->vehicles()->get()->all();
        $mine->update(['guide_id' => $guide->id]);

        $groupMine = TourGroup::create(['tour_departure_id' => $tour->id, 'departure_vehicle_id' => $mine->id]);
        $p1 = $groupMine->passengers()->create(['first_name' => 'Ali', 'last_name' => 'Bir', 'age' => 20, 'gender' => 'male']);
        $groupOther = TourGroup::create(['tour_departure_id' => $tour->id, 'departure_vehicle_id' => $other->id]);
        $p2 = $groupOther->passengers()->create(['first_name' => 'Veli', 'last_name' => 'İki', 'age' => 20, 'gender' => 'male']);

        $this->actingAs($guide);

        Livewire::test(RollCall::class, ['tour' => $tour])->call('toggle', $p1->id)->assertOk();
        $this->assertNotNull($p1->fresh()->boarded_at);
        $this->assertSame($guide->id, $p1->fresh()->boarded_by);

        Livewire::test(RollCall::class, ['tour' => $tour])->call('toggle', $p2->id)->assertForbidden();
        $this->assertNull($p2->fresh()->boarded_at);
    }

    // ---------- Push abonelikleri ----------

    public function test_push_subscription_is_saved_only_for_known_push_services(): void
    {
        $user = $this->staff([Permission::GroupsCreate]);
        $keys = ['p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM', 'auth' => 'tBHItJI5svbpez7KI4CCXg'];

        $this->actingAs($user)->postJson('/panel/push/abonelik', ['endpoint' => 'https://evil.example.com/push', 'keys' => $keys])->assertStatus(422);
        $this->actingAs($user)->postJson('/panel/push/abonelik', ['endpoint' => 'http://fcm.googleapis.com/x', 'keys' => $keys])->assertStatus(422);
        $this->assertSame(0, PushSubscription::query()->count());

        $this->actingAs($user)->postJson('/panel/push/abonelik', ['endpoint' => self::ENDPOINT, 'keys' => $keys])->assertOk();
        $this->assertSame(1, $user->pushSubscriptions()->count());

        // Başkası bu cihazdan silemez.
        $other = $this->staff([Permission::GroupsCreate]);
        $this->actingAs($other)->deleteJson('/panel/push/abonelik', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(1, $user->pushSubscriptions()->count());
    }

    public function test_logout_and_deactivation_remove_push_subscriptions(): void
    {
        $user = $this->staff([Permission::GroupsCreate]);
        $user->updatePushSubscription(self::ENDPOINT, 'key', 'auth');
        $user->updatePushSubscription(self::ENDPOINT.'-2', 'key', 'auth');

        $this->actingAs($user)->post('/cikis', ['push_endpoint' => self::ENDPOINT])->assertRedirect(route('panel.login'));
        $this->assertSame(1, $user->pushSubscriptions()->count());

        $user->update(['is_active' => false]);
        $this->assertSame(0, $user->pushSubscriptions()->count());
    }

    public function test_test_notification_goes_to_the_user(): void
    {
        Notification::fake();
        $user = $this->staff([Permission::GroupsCreate]);

        $this->actingAs($user)->postJson('/panel/push/deneme')->assertOk();
        Notification::assertSentTo($user, TestNotification::class);
    }

    public function test_notification_preferences_turn_push_off_per_type(): void
    {
        $user = $this->operations();
        $this->actingAs($user);

        Livewire::test(Account::class)->call('togglePref', 'request.received');
        $this->assertFalse($user->fresh()->wantsPush('request.received'));
        $this->assertTrue($user->fresh()->wantsPush('guide.assigned'));

        Livewire::test(Account::class)->call('togglePref', 'not.a.type')->assertHasErrors();
    }

    public function test_opening_a_notification_marks_it_read_and_stays_on_site(): void
    {
        $user = $this->staff([Permission::GroupsCreate]);
        $user->notifyNow(new TestNotification);
        $notification = $user->notifications()->firstOrFail();

        $this->actingAs($user);
        Livewire::test(NotificationsPage::class)->call('open', $notification->id)->assertRedirect(route('panel.notifications'));
        $this->assertNotNull($notification->fresh()->read_at);

        $this->assertSame(route('panel.notifications'), NotificationsPage::safePath('https://evil.example.com/panel'.'/../x'));
        $this->assertSame(url('/panel/gruplar').'?acik=3', NotificationsPage::safePath('https://evil.example.com/panel/gruplar?acik=3'));
        $this->assertSame(route('panel.notifications'), NotificationsPage::safePath('https://evil.example.com/disari'));
    }

    // ---------- Kasa, filo, ayarlar ----------

    public function test_cash_ledger_entry_is_added(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->admin());

        Livewire::test(Cash::class)
            ->call('openLedger', $tour->id)
            ->set('ledgerTitle', 'Yakıt')->set('ledgerAmount', '1.250,50')
            ->call('saveLedger')
            ->assertHasNoErrors();

        $this->assertSame('1250.50', (string) $tour->ledgerEntries()->value('amount'));
    }

    public function test_fleet_vehicle_is_created(): void
    {
        $this->actingAs($this->operations());

        Livewire::test(Fleet::class)
            ->call('create')
            ->set('name', 'Sprinter')->set('seatCount', '19')->set('plate', '53 abc 123')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('vehicles', ['name' => 'Sprinter', 'seat_count' => 19, 'plate' => '53 ABC 123']);
    }

    public function test_settings_save_pickup_points(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Settings::class)
            ->set('data.pickup_points', "Yerleşke\n\nRize Merkez\nYerleşke\n")
            ->call('save')
            ->assertHasNoErrors();

        Setting::flush();
        $this->assertSame(['Yerleşke', 'Rize Merkez'], pickup_points());
    }
}
