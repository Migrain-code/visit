<?php

namespace App\Livewire\Panel\Tours;

use App\Livewire\Panel\PanelPage;
use App\Models\DepartureVehicle;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Allocation\DepartureAllocator;
use App\Support\Notifications\Notify;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use RuntimeException;

/**
 * Turun araçları ve grupların araçlara dağılımı.
 *
 * GRUP BÖLÜNMEZ: "Otomatik yerleştir" yalnız bekleyen grupları boş koltuklara koyar
 * (yerleşmiş ve elle taşınmış gruplara dokunmaz). "Taşı" grubu bir araca SABİTLER.
 * Araç silinirse ya da küçülürse içindeki gruplar bekleyenlere döner.
 */
class Vehicles extends PanelPage
{
    #[Locked]
    public int $tourId;

    /** Son otomatik yerleştirmeden önceki durum (Geri al): grup => [araç, sabit] */
    #[Locked]
    public array $undo = [];

    public ?int $moveGroupId = null;

    public bool $showVehicleForm = false;

    #[Locked]
    public ?int $editingVehicleId = null;

    /** @var array<string, mixed> */
    public array $vehicle = [];

    public function mount(TourDeparture $tour): void
    {
        $this->authorize('view', $tour);
        abort_unless($this->user()->seesPassengers(), 403);
        $this->tourId = $tour->getKey();
    }

    private function tour(): TourDeparture
    {
        return TourDeparture::query()->withSeatStats()->findOrFail($this->tourId);
    }

    private function canOperate(): bool
    {
        return $this->user()->can('allocate', $this->tour());
    }

    // ---------------------------------------------------------------- dağıtım

    public function autoPlace(): void
    {
        $allocator = app(DepartureAllocator::class);
        abort_unless($this->canOperate(), 403);
        $tour = $this->tour();

        if ($tour->vehicles()->doesntExist()) {
            $this->toast('Önce tura araç ekle.', 'error');

            return;
        }

        $before = $tour->groups()->get(['id', 'departure_vehicle_id', 'is_pinned'])
            ->mapWithKeys(fn (TourGroup $g) => [$g->id => [$g->departure_vehicle_id, (bool) $g->is_pinned]])->all();

        $report = $allocator->allocate($tour, keepExisting: true);

        $this->undo = $report->movedGroups > 0 ? $before : [];

        Notify::groupsPlaced($tour, array_map(fn ($row) => $row[0], $before), $this->user());

        $this->toast($report->headline(), $report->allPlaced() ? 'ok' : 'warn');

        if (! $report->allPlaced() && $report->suggestion) {
            $this->toast($report->suggestion, 'warn');
        }
    }

    /** Baştan dağıt: sabitlenmemiş tüm gruplar araçtan çıkar ve yeniden yerleşir. */
    public function redistribute(): void
    {
        $allocator = app(DepartureAllocator::class);
        abort_unless($this->canOperate(), 403);
        $tour = $this->tour();

        $before = $tour->groups()->get(['id', 'departure_vehicle_id', 'is_pinned'])
            ->mapWithKeys(fn (TourGroup $g) => [$g->id => [$g->departure_vehicle_id, (bool) $g->is_pinned]])->all();

        $report = $allocator->allocate($tour, keepExisting: false);
        $this->undo = $before;

        Notify::groupsPlaced($tour, array_map(fn ($row) => $row[0], $before), $this->user());
        $this->toast($report->headline(), $report->allPlaced() ? 'ok' : 'warn');
    }

    public function undoPlace(): void
    {
        abort_unless($this->canOperate(), 403);

        $vehicleIds = $this->tour()->vehicles()->pluck('id')->all();

        DB::transaction(function () use ($vehicleIds) {
            foreach ($this->undo as $groupId => [$vehicleId, $pinned]) {
                TourGroup::query()->whereKey($groupId)->where('tour_departure_id', $this->tourId)->update([
                    'departure_vehicle_id' => in_array($vehicleId, $vehicleIds, true) ? $vehicleId : null,
                    'is_pinned' => $pinned && in_array($vehicleId, $vehicleIds, true),
                ]);
            }
        });

        $this->undo = [];
        $this->toast('Yerleştirme geri alındı.');
    }

    public function openMove(int $groupId): void
    {
        abort_unless($this->canOperate(), 403);
        $this->moveGroupId = $this->tour()->groups()->whereKey($groupId)->value('id');
    }

    public function closeMove(): void
    {
        $this->moveGroupId = null;
    }

    public function moveTo(?int $vehicleId = null): void
    {
        $allocator = app(DepartureAllocator::class);
        abort_unless($this->canOperate(), 403);

        $tour = $this->tour();
        $group = $tour->groups()->findOrFail($this->moveGroupId);
        $vehicle = $vehicleId ? $tour->vehicles()->findOrFail($vehicleId) : null;

        try {
            $allocator->move($group, $vehicle);
        } catch (RuntimeException $e) {
            $this->toast($e->getMessage(), 'error');

            return;
        }

        $this->undo = [];
        $this->moveGroupId = null;
        $this->toast($vehicle ? $group->name.' '.$vehicle->shortLabel().' aracına sabitlendi.' : $group->name.' araçtan çıkarıldı.');
    }

    // ---------------------------------------------------------------- araç ekle / düzenle

    public function newVehicle(): void
    {
        abort_unless($this->canOperate(), 403);

        $this->editingVehicleId = null;
        $this->vehicle = ['vehicle_id' => '', 'name' => '', 'plate' => '', 'seat_count' => '', 'reserved_seats' => '0', 'driver_name' => '', 'driver_phone' => '', 'cost' => '', 'guide_id' => '', 'notes' => ''];
        $this->resetValidation();
        $this->showVehicleForm = true;
    }

    public function editVehicle(int $id): void
    {
        abort_unless($this->canOperate(), 403);

        $v = $this->tour()->vehicles()->findOrFail($id);
        $this->editingVehicleId = $v->getKey();
        $this->vehicle = [
            'vehicle_id' => (string) $v->vehicle_id,
            'name' => (string) $v->name,
            'plate' => (string) $v->plate,
            'seat_count' => (string) $v->seat_count,
            'reserved_seats' => (string) $v->reserved_seats,
            'driver_name' => (string) $v->driver_name,
            'driver_phone' => (string) $v->driver_phone,
            'cost' => $v->cost !== null ? (string) (float) $v->cost : '',
            'guide_id' => (string) $v->guide_id,
            'notes' => (string) $v->notes,
        ];
        $this->resetValidation();
        $this->showVehicleForm = true;
    }

    /** Filodan seçilince ad, koltuk, plaka ve şoför dolar. */
    public function updatedVehicleVehicleId($value): void
    {
        $fleet = $value ? Vehicle::query()->find($value) : null;

        if ($fleet) {
            $this->vehicle['name'] = (string) $fleet->name;
            $this->vehicle['seat_count'] = (string) $fleet->seat_count;
            $this->vehicle['plate'] = (string) $fleet->plate;
            $this->vehicle['driver_name'] = (string) $fleet->driver_name;
            $this->vehicle['driver_phone'] = (string) $fleet->driver_phone;
        }
    }

    public function saveVehicle(): void
    {
        abort_unless($this->canOperate(), 403);
        $tour = $this->tour();

        $data = validator($this->vehicle, [
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'name' => ['required', 'string', 'max:100'],
            'plate' => ['nullable', 'string', 'max:20'],
            'seat_count' => ['required', 'integer', 'min:1', 'max:100'],
            'reserved_seats' => ['nullable', 'integer', 'min:0', 'lt:seat_count'],
            'driver_name' => ['nullable', 'string', 'max:100'],
            'driver_phone' => ['nullable', 'string', 'max:30'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'guide_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], [
            'name' => 'araç adı', 'seat_count' => 'koltuk', 'reserved_seats' => 'görevli koltuğu', 'cost' => 'ücret', 'plate' => 'plaka',
        ])->validate();

        $attributes = [
            'vehicle_id' => $data['vehicle_id'] ?: null,
            'name' => trim($data['name']),
            'plate' => filled($data['plate']) ? mb_strtoupper(trim($data['plate']), 'UTF-8') : null,
            'seat_count' => (int) $data['seat_count'],
            'reserved_seats' => (int) ($data['reserved_seats'] ?? 0),
            'driver_name' => $data['driver_name'] ?: null,
            'driver_phone' => $data['driver_phone'] ?: null,
            'cost' => filled($data['cost']) ? (float) $data['cost'] : null,
            'guide_id' => $data['guide_id'] ?: null,
            'notes' => $data['notes'] ?: null,
        ];

        $previousGuide = null;

        if ($this->editingVehicleId) {
            $model = $tour->vehicles()->findOrFail($this->editingVehicleId);
            $previousGuide = $model->guide_id;
            $model->update($attributes);
        } else {
            $model = $tour->vehicles()->create($attributes);
        }

        if ($model->guide_id && (int) $model->guide_id !== (int) $previousGuide) {
            Notify::guideAssigned($tour, $model->guide_id, $model, $this->user());
        }

        $this->showVehicleForm = false;
        $this->toast($this->editingVehicleId ? 'Araç güncellendi.' : 'Araç eklendi. "Otomatik yerleştir" ile grupları yerleştirebilirsin.');
        $this->editingVehicleId = null;
    }

    public function deleteVehicle(int $id): void
    {
        abort_unless($this->canOperate(), 403);

        $vehicle = $this->tour()->vehicles()->findOrFail($id);
        $count = $vehicle->groups()->count();
        $vehicle->delete();

        $this->undo = [];
        $this->showVehicleForm = false;
        $this->editingVehicleId = null;
        $this->toast('Araç turdan çıkarıldı'.($count ? '; '.$count.' grup bekleyenlere döndü.' : '.'));
    }

    public function render()
    {
        $tour = $this->tour();
        $vehicles = $tour->vehicles()->withOccupancy()->with(['guide:id,name', 'groups' => fn ($q) => $q->seatHolding()])->get();
        $waiting = $tour->groups()->seatHolding()->whereNull('departure_vehicle_id')->where('passenger_count', '>', 0)->orderByDesc('passenger_count')->get();
        $moveGroup = $this->moveGroupId ? $tour->groups()->find($this->moveGroupId) : null;

        return $this->page('livewire.panel.tours.vehicles', [
            'tour' => $tour,
            'vehicles' => $vehicles,
            'waiting' => $waiting,
            'canOperate' => $this->canOperate(),
            'seesCost' => $this->user()->viewsReports() || $this->canOperate(),
            'moveGroup' => $moveGroup,
            'fleet' => $this->showVehicleForm ? Vehicle::query()->active()->ordered()->get() : collect(),
            'staff' => $this->showVehicleForm ? User::query()->active()->ordered()->get(['id', 'name']) : collect(),
        ], 'Araçlar · '.$tour->title);
    }
}
