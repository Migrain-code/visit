<?php

namespace Tests\Feature\Panel;

use App\Console\Commands\SendDailySummary;
use App\Enums\Permission;
use App\Livewire\Panel\Account;
use App\Livewire\Panel\Notifications as NotificationsPage;
use App\Models\ReservationRequest;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\User;
use App\Notifications\DailySummary;
use App\Notifications\GroupCreated;
use App\Notifications\GroupsUnpaid;
use App\Notifications\RequestOverdue;
use App\Services\Groups\GroupSaver;
use App\Support\Notifications\NotificationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Sonradan eklenen bildirimler: 24 saattir aranmamış talep, yeni grup kaydı,
 * ödemesi eksik grup ve yöneticiye günlük özet.
 */
class NotificationRemindersTest extends TestCase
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
        $tour = TourDeparture::create($attributes + ['title' => 'Uzungöl', 'starts_at' => now()->addDays(6)->setTime(7, 0), 'price' => 800]);
        $tour->vehicles()->create(['name' => 'Araç 1', 'seat_count' => 46]);

        return $tour;
    }

    private function request(array $attributes, int $hoursAgo): ReservationRequest
    {
        $request = ReservationRequest::create($attributes + ['phone' => '05320000000', 'people_count' => 2, 'status' => 'new']);
        $request->forceFill(['created_at' => now()->subHours($hoursAgo)])->save();

        return $request;
    }

    private function group(TourDeparture $tour, array $attributes, int $passengers = 2): TourGroup
    {
        $group = TourGroup::create($attributes + ['tour_departure_id' => $tour->id, 'status' => 'confirmed']);

        for ($i = 1; $i <= $passengers; $i++) {
            $group->passengers()->create(['first_name' => 'Yolcu', 'last_name' => (string) $i, 'gender' => 'female']);
        }

        return $group->refresh();
    }

    // ---------- 24 saattir aranmamış talep ----------

    public function test_overdue_requests_are_reported_once(): void
    {
        Notification::fake();
        $tour = $this->tour(['title' => 'Batum']);
        $manager = $this->staff([Permission::RequestsManage]);
        $other = $this->staff([Permission::GroupsCreate]);

        $this->request(['name' => 'Elif Kaya', 'tour_departure_id' => $tour->id], 26);
        $this->request(['name' => 'Yeni Gelen'], 2);
        $this->request(['name' => 'Arandı', 'status' => 'contacted'], 30);
        $this->request(['name' => 'Çok Eski'], 24 * 40);

        $this->artisan('requests:remind-overdue')->assertSuccessful();

        Notification::assertSentTo($manager, RequestOverdue::class, function (RequestOverdue $n) use ($manager) {
            $data = $n->toArray($manager);

            return $n->count === 1
                && $data['title'] === 'Talep 24 saattir aranmadı'
                && str_contains($data['body'], 'Batum')
                && ! str_contains($data['body'], 'Elif')          // kilit ekranında ad yok
                && str_contains((string) $data['detail'], 'Elif Kaya');
        });
        Notification::assertNotSentTo($other, RequestOverdue::class);

        // Aynı talep için ikinci kez haber verilmez.
        $this->artisan('requests:remind-overdue')->assertSuccessful();
        Notification::assertSentToTimes($manager, RequestOverdue::class, 1);
    }

    public function test_overdue_request_is_reported_to_the_assigned_staff_member(): void
    {
        Notification::fake();
        $staff = $this->staff([Permission::GroupsCreate]);
        $request = $this->request(['name' => 'Kerem Ak'], 25);
        $request->forceFill(['assigned_to' => $staff->id])->save();

        $this->artisan('requests:remind-overdue')->assertSuccessful();

        Notification::assertSentTo($staff, RequestOverdue::class);
        Notification::assertSentTo($this->admin(), RequestOverdue::class);
    }

    // ---------- Yeni grup kaydı ----------

    public function test_new_group_notifies_group_managers_but_not_the_creator(): void
    {
        Notification::fake();
        $tour = $this->tour(['quota' => 40]);
        $manager = $this->staff([Permission::GroupsManage]);
        $registrar = $this->registrar();
        $viewer = $this->staff([Permission::ReportsView]);

        $data = [
            'tour_departure_id' => $tour->id, 'status' => 'confirmed', 'name' => 'Kaya ailesi',
            'passengers' => [
                ['first_name' => 'Elif', 'last_name' => 'Kaya', 'tc_no' => '10000000146', 'gender' => 'female'],
                ['first_name' => 'Ali', 'last_name' => 'Kaya', 'tc_no' => '10000000214', 'gender' => 'male'],
            ],
        ];

        $group = app(GroupSaver::class)->save($data, $registrar)['group'];

        Notification::assertSentTo($manager, GroupCreated::class, function (GroupCreated $n) use ($manager, $group, $registrar) {
            $data = $n->toArray($manager);

            return $data['body'] === 'Uzungöl · 2 yolcu eklendi. Tur 2/40 dolu.'
                && ! str_contains($data['body'], 'Kaya')          // grup adı kilit ekranında yok
                && str_contains((string) $data['detail'], 'Kaya ailesi')
                && str_contains((string) $data['detail'], $registrar->name.' girdi')
                && $data['url'] === route('panel.groups.edit', $group);
        });
        Notification::assertSentTo($this->admin(), GroupCreated::class);
        Notification::assertNotSentTo($registrar, GroupCreated::class);
        Notification::assertNotSentTo($viewer, GroupCreated::class);

        // Düzenlemek yeni kayıt değildir.
        $data['passengers'][0]['id'] = $group->passengers()->orderBy('sort_order')->first()->id;
        $data['passengers'][1]['id'] = $group->passengers()->orderBy('sort_order')->skip(1)->first()->id;
        app(GroupSaver::class)->save($data, $registrar, $group);
        Notification::assertSentToTimes($manager, GroupCreated::class, 1);
    }

    // ---------- Ödemesi eksik grup ----------

    public function test_unpaid_groups_are_reported_before_departure(): void
    {
        Notification::fake();
        $manager = $this->staff([Permission::GroupsManage]);
        $registrar = $this->registrar();
        $tour = $this->tour(['title' => 'Ayder', 'starts_at' => now()->addDays(2)->setTime(7, 0)]);
        $later = $this->tour(['title' => 'Batum', 'starts_at' => now()->addDays(10)->setTime(7, 0)]);

        $this->group($tour, ['name' => 'Yılmaz ailesi', 'total_price' => 1600, 'paid_amount' => 500, 'created_by' => $registrar->id]);
        $this->group($tour, ['name' => 'Grup 2', 'total_price' => 1600, 'paid_amount' => 1600, 'created_by' => $registrar->id]);
        $this->group($tour, ['name' => 'Grup 3', 'total_price' => 800, 'paid_amount' => 0, 'status' => 'cancelled']);
        $this->group($later, ['name' => 'Grup 4', 'total_price' => 800, 'paid_amount' => 0]);

        $this->artisan('groups:remind-unpaid')->assertSuccessful();

        Notification::assertSentTo($manager, GroupsUnpaid::class, function (GroupsUnpaid $n) use ($manager, $tour) {
            $data = $n->toArray($manager);

            return $n->count === 1 && ! $n->own && $n->tourId === $tour->id
                && $data['body'] === 'Ayder · 1 grubun ödemesi tamamlanmadı. Kalkış 2 gün sonra.'
                && ! str_contains($data['body'], 'Yılmaz')
                && str_contains((string) $data['detail'], 'Yılmaz ailesi · 1.100 ₺ kaldı');
        });
        Notification::assertSentTo($registrar, GroupsUnpaid::class, fn (GroupsUnpaid $n) => $n->own
            && str_contains($n->toArray($registrar)['body'], 'girdiğin 1 grubun'));

        // Aynı gün ikinci kez gönderilmez; uzak tur hiç sayılmaz.
        $this->artisan('groups:remind-unpaid')->assertSuccessful();
        Notification::assertSentToTimes($manager, GroupsUnpaid::class, 1);
    }

    // ---------- Günlük özet ----------

    public function test_daily_summary_goes_to_report_viewers_once_a_day(): void
    {
        Notification::fake();
        $viewer = $this->staff([Permission::ReportsView]);
        $operations = $this->operations();
        $tour = $this->tour(['title' => 'Ayder', 'starts_at' => now()->addDays(3)->setTime(7, 0), 'quota' => 40]);
        $this->group($tour, ['name' => 'Grup 1', 'total_price' => 1600, 'paid_amount' => 0], 2)
            ->forceFill(['created_at' => now()->subDay()])->save();
        $this->request(['name' => 'Elif Kaya', 'tour_departure_id' => $tour->id], 24);

        $this->artisan('reports:daily-summary')->assertSuccessful();

        Notification::assertSentTo($viewer, DailySummary::class, function (DailySummary $n) use ($viewer) {
            $data = $n->toArray($viewer);

            return $data['title'] === 'Günlük özet'
                && str_contains($data['body'], 'talep aranmayı bekliyor')
                && ! str_contains($data['body'], 'Elif')
                && str_contains((string) $data['detail'], 'Ayder')
                && str_contains((string) $data['detail'], 'ödemesi eksik');
        });
        Notification::assertNotSentTo($operations, DailySummary::class);

        $this->artisan('reports:daily-summary')->assertSuccessful();
        Notification::assertSentToTimes($viewer, DailySummary::class, 1);

        $this->artisan('reports:daily-summary', ['--force' => true])->assertSuccessful();
        Notification::assertSentToTimes($viewer, DailySummary::class, 2);
    }

    public function test_daily_summary_is_skipped_on_a_quiet_day(): void
    {
        Notification::fake();
        TourDeparture::query()->update(['status' => 'cancelled']);

        $this->assertTrue(SendDailySummary::isQuiet(SendDailySummary::collect()));
        $this->artisan('reports:daily-summary')->assertSuccessful();

        Notification::assertNothingSent();
    }

    // ---------- Arayüz ----------

    public function test_new_types_appear_in_preferences_for_the_right_people(): void
    {
        $registrar = $this->registrar();
        $types = array_map(fn (NotificationType $t) => $t->value, NotificationType::preferable($registrar));

        $this->assertContains('groups.unpaid', $types);
        $this->assertContains('request.overdue', $types);
        $this->assertNotContains('daily.summary', $types);
        $this->assertNotContains('group.created', $types);

        $this->actingAs($this->admin());
        Livewire::test(Account::class)
            ->assertSee('Günlük özet')
            ->assertSee('Yeni grup kaydı')
            ->assertSee('Ödemesi eksik grup')
            ->assertSee('24 saattir aranmamış talep');
    }

    public function test_multi_line_summary_is_listed_in_the_panel(): void
    {
        $admin = $this->admin();
        $this->tour(['title' => 'Ayder', 'starts_at' => now()->addDays(3)->setTime(7, 0)]);
        $admin->notify(new DailySummary(SendDailySummary::collect()));

        $this->actingAs($admin);
        Livewire::test(NotificationsPage::class)
            ->assertSee('Günlük özet')
            ->assertSee('Bu hafta:');
    }
}
