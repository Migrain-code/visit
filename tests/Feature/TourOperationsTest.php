<?php

namespace Tests\Feature;

use App\Enums\GroupStatus;
use App\Livewire\Panel\Groups\Form as GroupForm;
use App\Livewire\Panel\Tours\Vehicles as VehicleBoard;
use App\Models\Passenger;
use App\Models\ReservationRequest;
use App\Models\Setting;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\Vehicle;
use App\Services\Allocation\DepartureAllocator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Tur operasyonunun temel kuralları.
 *
 * EN ÖNEMLİSİ: bir grup asla iki araca bölünmez ve hiçbir araç kapasitesini aşmaz.
 */
class TourOperationsTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    /** Biçimce geçerli, kurgusal T.C. kimlik numaraları. */
    private const TC = ['10000000146', '10000000214', '10000000382', '10000000450', '10000000528', '10000000696'];

    private int $tcSerial = 0;

    /** @param array<int, int> $seats tura atanacak araçların koltuk sayıları */
    private function departure(array $seats = [], array $attributes = []): TourDeparture
    {
        $departure = TourDeparture::create(array_merge([
            'title' => 'Batum',
            'starts_at' => now()->addDays(20)->setTime(7, 0),
            'price' => 1250,
        ], $attributes));

        foreach ($seats as $count) {
            $departure->vehicles()->create(['name' => $count.' koltuklu', 'seat_count' => $count]);
        }

        return $departure;
    }

    private function group(TourDeparture $departure, int $size, array $attributes = []): TourGroup
    {
        $group = TourGroup::create(array_merge(['tour_departure_id' => $departure->getKey()], $attributes));

        for ($i = 0; $i < $size; $i++) {
            $group->passengers()->create(['first_name' => 'Yolcu', 'last_name' => (string) ++$this->tcSerial, 'age' => 21, 'gender' => 'male']);
        }

        return $group->refresh();
    }

    /** Hiçbir araç taşmamalı; her grup TEK bir araçta olmalı. */
    private function assertNoVehicleOverflows(TourDeparture $departure): void
    {
        foreach ($departure->vehicles()->get() as $vehicle) {
            $this->assertLessThanOrEqual($vehicle->usable_seats, $vehicle->occupied_seats, $vehicle->name.' kapasitesini aştı.');
        }
    }

    // ---------- Tur ----------

    public function test_tour_gets_a_code_and_defaults_to_a_day_trip(): void
    {
        $tour = $this->departure([], ['starts_at' => '2027-05-14 07:00:00']);

        $this->assertSame('BAT-140527', $tour->code);
        $this->assertSame('2027-05-14', $tour->ends_on->toDateString(), 'dönüş tarihi girilmediyse günübirlik');

        $second = $this->departure([], ['starts_at' => '2027-05-14 08:00:00']);
        $this->assertSame('BAT-140527-2', $second->code, 'aynı güne ikinci tur ayrı kod almalı');
    }

    public function test_vehicle_details_are_copied_so_history_survives_fleet_changes(): void
    {
        $fleet = Vehicle::create(['name' => 'Sprinter', 'seat_count' => 19, 'plate' => '53 ABC 123', 'driver_name' => 'Ali Usta']);
        $departure = $this->departure();
        $assigned = $departure->vehicles()->create(['vehicle_id' => $fleet->id, 'cost' => 4500]);

        $this->assertSame([19, '53 ABC 123', 'Ali Usta'], [$assigned->seat_count, $assigned->plate, $assigned->driver_name]);

        $fleet->update(['seat_count' => 16]);
        $fleet->delete();

        $assigned->refresh();
        $this->assertSame(19, $assigned->seat_count, 'filodaki değişiklik geçmiş turu bozmamalı');
        $this->assertNull($assigned->vehicle_id);
        $this->assertSame('4500.00', (string) $assigned->cost);
    }

    public function test_fleet_vehicles_are_added_to_a_tour_from_the_vehicles_screen(): void
    {
        $this->actingAs($this->admin());

        $departure = $this->departure();
        $fleet = Vehicle::query()->whereIn('seat_count', [19, 50])->get();

        $board = Livewire::test(VehicleBoard::class, ['tour' => $departure]);

        foreach ($fleet as $vehicle) {
            // Filodan seçilince ad, koltuk ve plaka kendiliğinden dolar.
            $board->call('newVehicle')
                ->set('vehicle.vehicle_id', (string) $vehicle->id)
                ->assertSet('vehicle.seat_count', (string) $vehicle->seat_count)
                ->assertSet('vehicle.name', (string) $vehicle->name)
                ->call('saveVehicle')
                ->assertHasNoErrors();
        }

        $this->assertSame([19, 50], $departure->vehicles()->orderBy('seat_count')->pluck('seat_count')->all());
        $this->assertSame($fleet->sortBy('seat_count')->pluck('id')->all(), $departure->vehicles()->orderBy('seat_count')->pluck('vehicle_id')->all());
        $this->assertSame(69, $departure->fresh()->capacity);
    }

    public function test_seat_statistics_and_public_availability(): void
    {
        $departure = $this->departure([19, 24]);
        $departure->vehicles()->first()->update(['reserved_seats' => 1]); // rehber koltuğu

        $this->group($departure, 5);
        $this->group($departure, 4, ['status' => GroupStatus::Pending->value]);   // opsiyon da koltuk tutar
        $this->group($departure, 3, ['status' => GroupStatus::Cancelled->value]); // iptal tutmaz

        $fresh = TourDeparture::query()->withSeatStats()->findOrFail($departure->id);

        $this->assertSame(42, $fresh->capacity, '19 + 24 - 1 ayrılmış koltuk');
        $this->assertSame(9, $fresh->seats_taken);
        $this->assertSame(33, $fresh->seats_left);
        $this->assertSame(33, $fresh->empty_seats);
        $this->assertSame(9, $fresh->unassigned_passengers);

        // Kontenjan girilirse satış sınırı odur.
        $departure->update(['quota' => 9]);
        $this->assertTrue(TourDeparture::query()->withSeatStats()->findOrFail($departure->id)->is_full);
    }

    // ---------- Dağıtım ----------

    public function test_groups_are_never_split_between_vehicles(): void
    {
        $departure = $this->departure([19, 19]);

        // 5+5+5 = 15. Kalan 4 koltuğa bir 4'lü sığar; ikinci 4'lü BÖLÜNMEDEN ikinci araca gider.
        foreach ([5, 5, 5, 4, 4] as $size) {
            $this->group($departure, $size);
        }

        $report = app(DepartureAllocator::class)->allocate($departure);

        $this->assertTrue($report->allPlaced());
        $this->assertSame(5, $report->placedGroups);
        $this->assertSame(23, $report->placedPassengers);
        $this->assertNoVehicleOverflows($departure);

        [$first, $second] = $departure->vehicles()->get()->all();
        $this->assertSame(19, $first->occupied_seats, 'ilk araç tam dolmalı');
        $this->assertSame(4, $second->occupied_seats);

        // Veri modelinde araç ataması GRUPTADIR: bir grubun yolcuları farklı araçta olamaz.
        $this->assertFalse(Schema::hasColumn('passengers', 'departure_vehicle_id'));
        $this->assertNotNull($departure->fresh()->allocated_at);
    }

    public function test_a_group_that_fits_nowhere_waits_instead_of_being_split(): void
    {
        $departure = $this->departure([4, 3]);
        $group = $this->group($departure, 5);

        $report = app(DepartureAllocator::class)->allocate($departure);

        $this->assertFalse($report->allPlaced());
        $this->assertNull($group->fresh()->departure_vehicle_id, '7 boş koltuk olsa da 5 kişilik grup bölünmez');
        $this->assertStringContainsString('BÖLÜNMEDEN', $report->headline());
        $this->assertStringContainsString('en büyük araçta 4', $report->reasons[$group->id]);
        // Filoda bu grubu alacak araç var: öneri sunulmalı.
        $this->assertStringContainsString('19 Koltuklu', (string) $report->suggestion);
    }

    public function test_cancelled_groups_take_no_seat_and_leave_their_vehicle(): void
    {
        $departure = $this->departure([10]);
        $staying = $this->group($departure, 6);
        $leaving = $this->group($departure, 4);

        app(DepartureAllocator::class)->allocate($departure);
        $this->assertNotNull($leaving->fresh()->departure_vehicle_id);

        $leaving->fresh()->update(['status' => GroupStatus::Cancelled->value]);

        $this->assertNull($leaving->fresh()->departure_vehicle_id, 'iptal edilen grup araçtaki yerini bırakmalı');
        $this->assertSame(6, $departure->vehicles()->first()->occupied_seats);

        // Boşalan yere yeni grup yerleşebilir.
        $newcomer = $this->group($departure, 4);
        app(DepartureAllocator::class)->allocate($departure, keepExisting: true);

        $this->assertNotNull($newcomer->fresh()->departure_vehicle_id);
        $this->assertNotNull($staying->fresh()->departure_vehicle_id);
    }

    public function test_filling_gaps_never_moves_groups_that_are_already_seated(): void
    {
        $departure = $this->departure([10, 10]);
        [$first, $second] = $departure->vehicles()->get()->all();

        // Kullanıcı bu grubu bilerek İKİNCİ araca koymuş (sabitlemeden).
        $seated = $this->group($departure, 3);
        $seated->forceFill(['departure_vehicle_id' => $second->id])->saveQuietly();

        $waiting = $this->group($departure, 8);

        app(DepartureAllocator::class)->allocate($departure, keepExisting: true);

        $this->assertSame($second->id, $seated->fresh()->departure_vehicle_id, 'yerleşmiş grup yerinde kalmalı');
        $this->assertSame($first->id, $waiting->fresh()->departure_vehicle_id);

        app(DepartureAllocator::class)->allocate($departure, keepExisting: false);
        $this->assertNoVehicleOverflows($departure);
    }

    public function test_pinned_groups_survive_a_full_reallocation(): void
    {
        $departure = $this->departure([10, 10]);
        [, $second] = $departure->vehicles()->get()->all();

        $pinned = $this->group($departure, 2);
        app(DepartureAllocator::class)->move($pinned, $second);

        foreach ([4, 4, 3] as $size) {
            $this->group($departure, $size);
        }

        app(DepartureAllocator::class)->allocate($departure, keepExisting: false);

        $pinned->refresh();
        $this->assertTrue($pinned->is_pinned);
        $this->assertSame($second->id, $pinned->departure_vehicle_id, 'elle sabitlenen grup yerinden oynamaz');
        $this->assertNoVehicleOverflows($departure);
        $this->assertSame(0, $departure->fresh()->unassigned_passengers);
    }

    public function test_manual_move_refuses_to_overfill_or_cross_tours(): void
    {
        $departure = $this->departure([6]);
        $vehicle = $departure->vehicles()->first();
        $this->group($departure, 4)->forceFill(['departure_vehicle_id' => $vehicle->id])->saveQuietly();
        $big = $this->group($departure, 3);

        try {
            app(DepartureAllocator::class)->move($big, $vehicle);
            $this->fail('Sığmayan grup taşınmamalıydı.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('2 boş koltuk', $e->getMessage());
            $this->assertStringContainsString('bölünmeden sığmıyor', $e->getMessage());
        }

        $this->assertNull($big->fresh()->departure_vehicle_id);

        $foreign = $this->departure([50], ['starts_at' => now()->addDays(60)])->vehicles()->first();

        $this->expectException(RuntimeException::class);
        app(DepartureAllocator::class)->move($big, $foreign);
    }

    public function test_a_group_that_outgrows_its_vehicle_is_released_not_split(): void
    {
        $departure = $this->departure([6, 10]);
        $small = $departure->vehicles()->orderBy('seat_count')->first();

        $family = $this->group($departure, 4);
        $couple = $this->group($departure, 2);
        app(DepartureAllocator::class)->move($family, $small);
        app(DepartureAllocator::class)->move($couple, $small);

        // Gruba bir kişi daha eklendi: 5 + 2 = 7 > 6.
        $family->passengers()->create(['first_name' => 'Yeni', 'last_name' => 'Yolcu']);

        $family->refresh();
        $this->assertSame(5, $family->passenger_count);
        $this->assertNull($family->departure_vehicle_id, 'büyüyen grup taşan araçta kalmamalı');
        $this->assertFalse($family->is_pinned);
        $this->assertSame($small->id, $couple->fresh()->departure_vehicle_id, 'diğer grup etkilenmemeli');

        // Yeniden dağıtınca bütün hâlinde büyük araca gider.
        app(DepartureAllocator::class)->allocate($departure, keepExisting: true);
        $this->assertSame(10, $family->fresh()->vehicle->seat_count);
    }

    public function test_shrinking_or_removing_a_vehicle_releases_its_groups(): void
    {
        $departure = $this->departure([10, 10]);
        [$first, $second] = $departure->vehicles()->get()->all();

        $a = $this->group($departure, 6);
        $b = $this->group($departure, 5);
        app(DepartureAllocator::class)->move($a, $first);
        app(DepartureAllocator::class)->move($b, $second);

        $first->update(['seat_count' => 5]);
        $this->assertNull($a->fresh()->departure_vehicle_id);

        $second->delete();
        $b->refresh();
        $this->assertNull($b->departure_vehicle_id);
        $this->assertFalse($b->is_pinned);
        $this->assertSame(5, $b->passenger_count);
    }

    public function test_moving_a_group_to_another_tour_clears_its_vehicle(): void
    {
        $from = $this->departure([10]);
        $to = $this->departure([10], ['starts_at' => now()->addDays(50)]);

        $group = $this->group($from, 3);
        app(DepartureAllocator::class)->move($group, $from->vehicles()->first());

        $group->fresh()->update(['tour_departure_id' => $to->id]);

        $this->assertNull($group->fresh()->departure_vehicle_id, 'eski turun aracı yeni turda geçersizdir');
    }

    public function test_reset_clears_every_assignment_but_keeps_the_records(): void
    {
        $departure = $this->departure([19]);
        $this->group($departure, 4);
        $this->group($departure, 5);
        app(DepartureAllocator::class)->allocate($departure);

        $cleared = app(DepartureAllocator::class)->reset($departure);

        $this->assertSame(2, $cleared);
        $this->assertSame(9, $departure->fresh()->unassigned_passengers);
        $this->assertSame(2, $departure->groups()->count());
        $this->assertSame(9, Passenger::query()->whereIn('tour_group_id', $departure->groups()->pluck('id'))->count());
    }

    public function test_scheduled_command_seats_waiting_groups_shortly_before_departure(): void
    {
        $soon = $this->departure([19], ['starts_at' => now()->addHours(30)]);
        $later = $this->departure([19], ['starts_at' => now()->addDays(30)]);
        $soonGroup = $this->group($soon, 4);
        $laterGroup = $this->group($later, 4);

        $this->artisan('tours:allocate-upcoming')->assertSuccessful();

        $this->assertNotNull($soonGroup->fresh()->departure_vehicle_id, 'kalkışa 48 saatten az kalan tur yerleştirilmeli');
        $this->assertNull($laterGroup->fresh()->departure_vehicle_id, 'uzak tarihli tura dokunulmamalı');

        // Ayarlardan kapatılabilir.
        Setting::set('auto_allocate_hours', '0');
        Setting::flush();
        $another = $this->group($soon, 3);

        $this->artisan('tours:allocate-upcoming')->assertSuccessful();
        $this->assertNull($another->fresh()->departure_vehicle_id);
    }

    /**
     * Hosting proc_open'ı kapatıyor; görev ayrı süreçte başlatılsaydı cron her saat
     * çalışsa da hiçbir grup yerleşmezdi. Zamanlayıcının kendisi üzerinden sınanır.
     */
    public function test_scheduler_seats_waiting_groups_on_the_hour(): void
    {
        Queue::fake();
        $this->travelTo(now()->setTime(13, 0));

        $group = $this->group($this->departure([19], ['starts_at' => now()->addHours(30)]), 4);

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertNotNull($group->fresh()->departure_vehicle_id, 'saatlik dağıtım zamanlayıcının içinde çalışmadı');
    }

    // ---------- Yolcu Ekle ----------

    private function passenger(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'tc_no' => self::TC[0],
            'phone' => '05321112233', 'pickup_point' => 'Yerleşke önü', 'age' => 21, 'gender' => 'female', 'is_foreign' => false,
        ], $overrides);
    }

    /**
     * Paneldeki "Yolcu ekle" formunu doldurup kaydeder.
     *
     * @param  array<int, array<string, mixed>>  $passengers
     * @param  array<string, mixed>  $fields
     */
    private function addGroup(int $departureId, array $passengers, array $fields = []): Testable
    {
        $page = Livewire::test(GroupForm::class)->set('tourId', $departureId);

        foreach ($fields + ['status' => 'confirmed'] as $key => $value) {
            $page->set($key, $value);
        }

        return $page->set('passengers', array_map(fn (array $p) => $this->row($p), $passengers))->call('save');
    }

    /** Formdaki bir yolcu satırı (boş alanlar formdaki gibi boş metin). */
    private function row(array $passenger): array
    {
        $row = array_merge([
            'id' => null, 'first_name' => '', 'last_name' => '', 'phone' => '', 'tc_no' => '', 'passport_no' => '',
            'is_foreign' => false, 'pickup_point' => '', 'gender' => null, 'age' => '', 'notes' => '',
        ], $passenger);

        foreach (['phone', 'tc_no', 'passport_no', 'pickup_point', 'age'] as $key) {
            $row[$key] = (string) ($row[$key] ?? '');
        }

        return $row;
    }

    public function test_staff_adds_passengers_and_they_become_an_auto_named_group(): void
    {
        $registrar = $this->registrar();
        $this->actingAs($registrar);

        $departure = $this->departure([19]);

        $this->addGroup($departure->id, [
            $this->passenger(),
            $this->passenger(['first_name' => 'Mehmet', 'tc_no' => self::TC[1], 'gender' => 'male', 'phone' => null, 'pickup_point' => 'Rize Otogar']),
            $this->passenger(['first_name' => 'Elif', 'tc_no' => self::TC[2], 'phone' => null]),
        ])->assertHasNoErrors()->assertRedirect();

        $group = TourGroup::query()->where('tour_departure_id', $departure->id)->firstOrFail();

        $this->assertSame('Grup 1', $group->name, 'ad verilmediyse sırayla "Grup 1"');
        $this->assertSame(3, $group->passenger_count, 'grup büyüklüğü yolcu satırlarından türemeli');
        $this->assertSame('Ayşe Yılmaz', $group->contact_name, 'iletişim kişisi ilk yolcudur');
        $this->assertSame('05321112233', $group->contact_phone);
        $this->assertSame('Yerleşke önü, Rize Otogar', $group->pickup_point, 'biniş noktaları yolculardan derlenir');
        $this->assertSame($registrar->id, $group->created_by);
        $this->assertSame('Grup 1 (3 kişi)', $group->display_name);

        $first = $group->passengers()->first();
        $this->assertSame(['Ayşe', 'Yılmaz', self::TC[0], 'Yerleşke önü'], [$first->first_name, $first->last_name, $first->tc_no, $first->pickup_point]);
        $this->assertSame('100******46', $first->masked_identity, 'liste ekranlarında kimlik maskelenir');

        // İkinci kayıt "Grup 2" olur; ad verilirse o kullanılır.
        $this->addGroup($departure->id, [$this->passenger(['tc_no' => self::TC[3], 'first_name' => 'Can'])])->assertHasNoErrors();
        $this->addGroup($departure->id, [$this->passenger(['tc_no' => self::TC[4], 'first_name' => 'Ece'])], ['name' => 'Turizm 2. sınıf'])->assertHasNoErrors();

        $this->assertSame(['Grup 1', 'Grup 2', 'Turizm 2. sınıf'], $departure->groups()->pluck('name')->all());
        $this->assertSame('Grup 3', TourGroup::nextName($departure->id));
    }

    public function test_identity_numbers_are_validated(): void
    {
        $this->actingAs($this->admin());

        $departure = $this->departure([19]);

        // 11 haneden kısa numara reddedilir.
        $this->addGroup($departure->id, [$this->passenger(['tc_no' => '1234567890'])])->assertHasErrors('passengers.0.tc_no');

        // Aynı kişi aynı forma iki kez yazılamaz (boşluklu yazılsa da).
        $this->addGroup($departure->id, [$this->passenger(), $this->passenger(['first_name' => 'Kopya', 'tc_no' => '100 000 001 46'])])
            ->assertHasErrors(['passengers.0.tc_no', 'passengers.1.tc_no']);

        // Kesin kayıtta kimlik ve cinsiyet zorunludur.
        $this->addGroup($departure->id, [$this->passenger(['tc_no' => null, 'gender' => null])])
            ->assertHasErrors(['passengers.0.tc_no', 'passengers.0.gender']);

        $this->assertSame(0, TourGroup::where('tour_departure_id', $departure->id)->count());
    }

    public function test_the_same_person_cannot_be_registered_twice_on_one_tour(): void
    {
        $this->actingAs($this->admin());

        $departure = $this->departure([19]);
        $other = $this->departure([19], ['starts_at' => now()->addDays(60)]);

        $existing = $this->group($departure, 0);
        $existing->passengers()->create($this->passenger());

        $this->addGroup($departure->id, [$this->passenger()])->assertHasErrors('passengers.0.tc_no');

        // Aynı kişi BAŞKA bir tura elbette kaydolabilir.
        $this->addGroup($other->id, [$this->passenger()])->assertHasNoErrors();

        // İptal edilen kayıt engel olmaz.
        $existing->update(['status' => GroupStatus::Cancelled->value]);
        $this->addGroup($departure->id, [$this->passenger()])->assertHasNoErrors();
    }

    public function test_option_holds_seats_before_identity_details_are_known(): void
    {
        $this->actingAs($this->admin());

        $departure = $this->departure([19]);

        $this->addGroup($departure->id, [
            ['first_name' => 'Hasan', 'last_name' => 'Kaya', 'phone' => '05321112233'],
            ['first_name' => 'Misafir', 'last_name' => '2'],
        ], ['status' => 'pending'])->assertHasNoErrors();

        $this->assertSame(2, TourDeparture::query()->withSeatStats()->findOrFail($departure->id)->seats_taken, 'opsiyon da koltuk tutar');
    }

    public function test_foreign_passengers_use_a_passport_number(): void
    {
        $this->actingAs($this->admin());

        $departure = $this->departure([19]);

        $this->addGroup($departure->id, [
            ['first_name' => 'John', 'last_name' => 'Smith', 'is_foreign' => true, 'passport_no' => 'P1234567', 'gender' => 'male'],
        ])->assertHasNoErrors();

        $passenger = Passenger::where('passport_no', 'P1234567')->firstOrFail();
        $this->assertNull($passenger->tc_no);
        $this->assertSame('P1234567', $passenger->identity);
    }

    public function test_editing_a_group_keeps_passengers_and_its_vehicle(): void
    {
        $this->actingAs($this->admin());

        $departure = $this->departure([3]);
        $group = $this->group($departure, 0);
        foreach ([0, 1, 2] as $i) {
            $group->passengers()->create($this->passenger(['first_name' => 'Yolcu'.$i, 'tc_no' => self::TC[$i]]));
        }
        app(DepartureAllocator::class)->move($group->refresh(), $departure->vehicles()->first());

        // Değiştirmeden kaydetmek hiçbir şeyi bozmamalı.
        Livewire::test(GroupForm::class, ['group' => $group])->call('save')->assertHasNoErrors()->assertRedirect();

        $group->refresh();
        $this->assertSame(3, $group->passenger_count);
        $this->assertNotNull($group->departure_vehicle_id);
        $this->assertSame([self::TC[0], self::TC[1], self::TC[2]], $group->passengers()->pluck('tc_no')->all());

        // Dördüncü yolcu eklenince 3 kişilik araca sığmaz: grup bölünmez, araçtan çıkar.
        $page = Livewire::test(GroupForm::class, ['group' => $group])->call('addPassenger');
        $page->set('passengers.3', $this->row($this->passenger(['first_name' => 'Dördüncü', 'tc_no' => self::TC[3]])))
            ->call('save')->assertHasNoErrors();

        $group->refresh();
        $this->assertSame(4, $group->passenger_count);
        $this->assertNull($group->departure_vehicle_id, 'sığmayan grup araçtan çıkmalı');
    }

    public function test_contact_request_becomes_a_group(): void
    {
        $this->actingAs($this->admin());

        $departure = $this->departure([19]);
        $request = ReservationRequest::create([
            'name' => 'Zeynep Demir', 'phone' => '05329998877', 'email' => 'zeynep@ornek.test',
            'tour_departure_id' => $departure->id,
            'people_count' => 3, 'message' => 'Cam kenarı olursa seviniriz.', 'kvkk_accepted' => true,
        ]);

        $page = Livewire::withQueryParams(['talep' => $request->id])->test(GroupForm::class);

        // Form talepten ön doldurulur: tur ve kişi sayısı kadar yolcu satırı.
        $page->assertSet('tourId', $departure->id);
        $this->assertCount(3, $page->get('passengers'));

        // İlk satır başvuranın adı ve telefonuyla gelir.
        $this->assertSame(['Zeynep', 'Demir', '05329998877'], [$page->get('passengers.0.first_name'), $page->get('passengers.0.last_name'), $page->get('passengers.0.phone')]);

        $page->set('passengers', [
            $this->row($this->passenger(['first_name' => 'Zeynep', 'last_name' => 'Demir', 'phone' => '05329998877'])),
            $this->row($this->passenger(['first_name' => 'Can', 'last_name' => 'Demir', 'tc_no' => self::TC[1], 'gender' => 'male'])),
            $this->row($this->passenger(['first_name' => 'Ece', 'last_name' => 'Demir', 'tc_no' => self::TC[2]])),
        ])->call('save')->assertHasNoErrors()->assertRedirect(route('panel.requests'));

        $group = TourGroup::where('reservation_request_id', $request->id)->firstOrFail();

        $this->assertSame(3, $group->passenger_count);
        $this->assertSame('Zeynep Demir', $group->contact_name);
        $this->assertSame(ReservationRequest::STATUS_RESERVED, $request->fresh()->status, 'talep "kayda dönüştü" olmalı');
        $this->assertSame($group->id, $request->fresh()->group->id);
    }

    // ---------- Dağılım (panel: /panel/turlar/{id}/araclar) ----------

    public function test_allocation_board_actions(): void
    {
        $this->actingAs($this->admin());

        $departure = $this->departure([19, 19]);
        [$first, $second] = $departure->vehicles()->get()->all();
        $groups = collect([5, 5, 5, 4, 4])->map(fn (int $size) => $this->group($departure, $size));

        $board = Livewire::test(VehicleBoard::class, ['tour' => $departure])
            ->assertSee('Otomatik yerleştir')
            ->assertSee('bölünmez');

        $board->call('autoPlace');
        $this->assertSame(0, $departure->fresh()->unassigned_passengers);
        $this->assertNoVehicleOverflows($departure);

        // Elle taşıma: 4'lü bir grubu boş koltuğu çok olan araca al ve sabitle.
        $target = $departure->vehicles()->withOccupancy()->get()->sortByDesc(fn ($v) => $v->seat_count - $v->occupied_seats)->first();
        $mover = $groups->map->refresh()->first(fn (TourGroup $g) => $g->passenger_count === 4 && $g->departure_vehicle_id !== $target->id);
        $board->call('openMove', $mover->id)->call('moveTo', $target->id);

        $mover->refresh();
        $this->assertSame($target->id, $mover->departure_vehicle_id);
        $this->assertTrue($mover->is_pinned);

        // "Baştan dağıt" sabitlenen gruba dokunmaz.
        $board->call('redistribute');
        $this->assertSame($target->id, $mover->fresh()->departure_vehicle_id);
        $this->assertNoVehicleOverflows($departure);

        // Sığmayacağı araca taşıma reddedilir, grup yerinde kalır.
        $full = $target->is($first) ? $second : $first;
        $full->update(['seat_count' => $full->fresh()->occupied_seats + 3]);
        $board->call('openMove', $mover->id)->call('moveTo', $full->id);
        $this->assertSame($target->id, $mover->fresh()->departure_vehicle_id);

        // Araçtan çıkarılan grup bekleyenlere döner.
        $board->call('openMove', $mover->id)->call('moveTo', null);
        $mover->refresh();
        $this->assertNull($mover->departure_vehicle_id);
        $this->assertFalse($mover->is_pinned);
        $this->assertSame(4, $departure->fresh()->unassigned_passengers);
    }

    public function test_group_manager_sees_the_board_but_cannot_change_it(): void
    {
        $this->actingAs($this->staff([\App\Enums\Permission::GroupsManage]));

        $departure = $this->departure([19]);
        $group = $this->group($departure, 4);

        Livewire::test(VehicleBoard::class, ['tour' => $departure])
            ->assertOk()
            ->assertDontSee('Otomatik yerleştir')
            ->assertDontSee('Baştan dağıt')
            ->call('autoPlace')
            ->assertForbidden();

        Livewire::test(VehicleBoard::class, ['tour' => $departure])->call('openMove', $group->id)->assertForbidden();
        $this->assertNull($group->fresh()->departure_vehicle_id);
    }

    public function test_manifest_lists_passengers_vehicle_by_vehicle_with_pickup_points(): void
    {
        // 4 + 8 = 12 yolcu: tek araca sığmaz, iki araç da kullanılır.
        $departure = $this->departure([4, 10]);
        $family = $this->group($departure, 3, ['name' => 'Manifesto Grubu']);
        $family->passengers()->create($this->passenger(['first_name' => 'Fatma', 'last_name' => 'Manifesto', 'pickup_point' => 'Çayeli Meydan']));
        $this->group($departure, 8, ['name' => 'Kalabalık Grup']);

        app(DepartureAllocator::class)->allocate($departure);

        $this->actingAs($this->admin())->get(route('admin.manifest', $departure))
            ->assertOk()
            ->assertSeeInOrder(['1. Araç', 'Manifesto Grubu', 'Fatma Manifesto', self::TC[0], '2. Araç', 'Kalabalık Grup'])
            ->assertSee('Çayeli Meydan')
            ->assertSee('KVKK')
            ->assertDontSee('Sefer kodu');
    }
}
