<?php

namespace Tests\Feature;

use App\Livewire\Panel\Fleet;
use App\Livewire\Panel\Tours\Vehicles as VehicleBoard;
use App\Models\DepartureVehicle;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Constraints\SeeInOrder;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Turun araçları (/panel/turlar/{id}/araclar) ve araç geçmişi (/panel/filo).
 */
class VehicleWizardTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    private function tour(array $attributes = []): TourDeparture
    {
        return TourDeparture::create(array_merge([
            'title' => 'Batum',
            'starts_at' => now()->addDays(10)->setTime(7, 0),
            'price' => 1250,
        ], $attributes));
    }

    private function group(TourDeparture $tour, int $size): TourGroup
    {
        $group = TourGroup::create(['tour_departure_id' => $tour->getKey()]);

        for ($i = 0; $i < $size; $i++) {
            $group->passengers()->create(['first_name' => 'Yolcu', 'last_name' => (string) $i]);
        }

        return $group->refresh();
    }

    public function test_vehicles_are_saved_with_details_and_the_groups_are_seated(): void
    {
        $this->actingAs($this->operations());

        $tour = $this->tour();
        $guide = $this->guide(['name' => 'Ali Kaya']);
        $fleet = Vehicle::where('seat_count', 19)->firstOrFail();

        foreach ([9, 8, 5] as $size) {
            $this->group($tour, $size);
        }

        $board = Livewire::test(VehicleBoard::class, ['tour' => $tour])
            ->call('newVehicle')
            ->set('vehicle.vehicle_id', (string) $fleet->id)
            ->set('vehicle.name', '19 Koltuklu Minibüs')
            ->set('vehicle.plate', '53 ab 123')
            ->set('vehicle.driver_name', 'Ali Usta, Veli Usta')
            ->set('vehicle.driver_phone', '05320000000')
            ->set('vehicle.cost', '4500')
            ->set('vehicle.guide_id', (string) $guide->id)
            ->set('vehicle.notes', 'Sabah 6:45 hazır')
            ->call('saveVehicle')
            ->assertHasNoErrors()
            ->call('newVehicle')
            ->set('vehicle.name', 'Kiralık Minibüs')
            ->set('vehicle.seat_count', '12')
            ->set('vehicle.reserved_seats', '1')
            ->set('vehicle.plate', '53 CD 456')
            ->set('vehicle.cost', '6000')
            ->call('saveVehicle')
            ->assertHasNoErrors();

        $vehicles = $tour->vehicles()->get();
        $this->assertCount(2, $vehicles);
        $this->assertSame(['19 Koltuklu Minibüs', 'Kiralık Minibüs'], $vehicles->pluck('name')->all());
        $this->assertSame('53 AB 123', $vehicles[0]->plate, 'plaka büyük harfle yazılır');
        $this->assertSame($fleet->id, $vehicles[0]->vehicle_id);
        $this->assertSame('Ali Usta, Veli Usta', $vehicles[0]->driver_name);
        $this->assertSame($guide->id, $vehicles[0]->guide_id);
        $this->assertSame('4500.00', (string) $vehicles[0]->cost);
        $this->assertSame(11, $vehicles[1]->usable_seats, 'görevliye ayrılan koltuk düşülür');
        $this->assertSame(10500.0, $tour->fresh()->vehicle_cost);

        // Grupları yerleştir: 22 yolcu tek araca sığmaz; 9+8 = 17 ilk araca, 5'lik ikinciye; kimse bölünmez.
        $board->call('autoPlace');

        $this->assertSame(0, $tour->fresh()->unassigned_passengers);
        $this->assertSame(17, $vehicles[0]->fresh()->occupied_seats);
        $this->assertSame(5, $vehicles[1]->fresh()->occupied_seats);

        // Araç kartında rehberin adı görünür.
        $board->assertSee('Rehber Ali');

        // Araç rehberi artık bu turu görür.
        $this->assertTrue(TourDeparture::query()->visibleTo($guide)->whereKey($tour->id)->exists());
    }

    public function test_editing_a_vehicle_in_place_and_removing_one_releases_its_groups(): void
    {
        $this->actingAs($this->operations());

        $tour = $this->tour();
        $keep = $tour->vehicles()->create(['name' => 'Kalan', 'seat_count' => 19]);
        $drop = $tour->vehicles()->create(['name' => 'Giden', 'seat_count' => 19]);
        $group = $this->group($tour, 4);
        $group->forceFill(['departure_vehicle_id' => $drop->id])->saveQuietly();

        $board = Livewire::test(VehicleBoard::class, ['tour' => $tour])
            ->call('editVehicle', $keep->id)
            ->assertSet('vehicle.name', 'Kalan')
            ->set('vehicle.name', 'Kalan (güncel)')
            ->set('vehicle.seat_count', '24')
            ->set('vehicle.cost', '3000')
            ->call('saveVehicle')
            ->assertHasNoErrors();

        $board->call('deleteVehicle', $drop->id);

        $this->assertSame(['Kalan (güncel)'], $tour->vehicles()->pluck('name')->all());
        $this->assertSame(24, $keep->fresh()->seat_count);
        $this->assertSame($keep->id, $tour->vehicles()->value('id'), 'araç yerinde güncellenir, yenisi açılmaz');
        $this->assertNull(DepartureVehicle::find($drop->id), 'kaldırılan araç turdan silinir');
        $this->assertNull($group->fresh()->departure_vehicle_id, 'içindeki grup silinmez, bekleyenlere döner');
        $this->assertSame(4, $group->fresh()->passenger_count);
    }

    public function test_changing_vehicles_requires_the_allocation_permission(): void
    {
        $tour = $this->tour();
        $vehicle = $tour->vehicles()->create(['name' => 'Minibüs', 'seat_count' => 19]);

        $this->actingAs($this->registrar())->get(route('panel.tours.vehicles', $tour))->assertForbidden();

        // Bütün grupları yöneten araçları görür ama değiştiremez.
        $this->actingAs($this->staff(['groups.manage']));
        Livewire::test(VehicleBoard::class, ['tour' => $tour])->call('newVehicle')->assertForbidden();
        Livewire::test(VehicleBoard::class, ['tour' => $tour])->call('deleteVehicle', $vehicle->id)->assertForbidden();
        $this->assertNotNull($vehicle->fresh());

        $this->actingAs($this->staff(['allocation.manage']))->get(route('panel.tours.vehicles', $tour))->assertOk()->assertSee('wire:click="newVehicle"', false);
    }

    public function test_vehicle_history_shows_which_tours_a_fleet_vehicle_went_to(): void
    {
        $batum = $this->tour(['title' => 'Batum', 'starts_at' => now()->subDays(20)]);
        $uzungol = $this->tour(['title' => 'Uzungöl', 'starts_at' => now()->subDays(6)]);
        $fleet = Vehicle::create(['name' => 'Geçmiş Minibüsü', 'seat_count' => 19, 'plate' => '53 AB 123']);

        $batum->vehicles()->create(['vehicle_id' => $fleet->id, 'plate' => '53 AB 123', 'cost' => 4000]);
        $b = $uzungol->vehicles()->create(['vehicle_id' => $fleet->id, 'plate' => '53 AB 123', 'cost' => 4200]);
        $uzungol->vehicles()->create(['name' => 'Kiralık Otobüs', 'seat_count' => 46, 'plate' => '61 ZZ 999']);
        $this->group($uzungol, 7)->forceFill(['departure_vehicle_id' => $b->id])->saveQuietly();

        // Rapor gören araç düzenleyemez ama geçmişi açabilir; ücreti de görür.
        $this->actingAs($this->staff(['reports.view']));

        $this->get(route('panel.fleet'))->assertOk()->assertSee('Geçmiş Minibüsü')->assertSee('· 2 tur', false);

        $page = Livewire::test(Fleet::class)->call('history', $fleet->id);
        $html = $page->html();

        // En yeni tur üstte; araçtaki yolcu / koltuk ve ücret görünür. Filo dışı araç listede yok.
        $this->assertThat(['Uzungöl', '7 / 19', money_label(4200), 'Batum', '0 / 19'], new SeeInOrder($html));
        $this->assertStringContainsString('2 tur, 7 yolcu', $html);
        $this->assertStringContainsString(money_label(8200), $html);
        $this->assertStringNotContainsString('Kiralık Otobüs', $html);

        $page->call('edit', $fleet->id)->assertForbidden();

        // Yalnız grup kaydı yapan filoyu ve geçmişini göremez.
        $this->actingAs($this->registrar())->get(route('panel.fleet'))->assertForbidden();
    }
}
