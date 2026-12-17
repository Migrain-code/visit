<?php

namespace App\Livewire\Panel;

use App\Models\DepartureVehicle;
use App\Models\Vehicle;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Araç filosu: tura atanacak araçların kalıcı listesi (ad, koltuk, plaka, şoför).
 * Her aracın geçmişi (hangi tura gitti, kaç kişi taşıdı, ücreti) aynı ekrandan açılır.
 */
class Fleet extends PanelPage
{
    public bool $showForm = false;

    public ?int $editId = null;

    public string $name = '';

    public string $seatCount = '';

    public string $plate = '';

    public string $driverName = '';

    public string $driverPhone = '';

    public string $notes = '';

    public bool $isActive = true;

    public bool $showInactive = false;

    /** Geçmişi açılan filo aracı. */
    #[Locked]
    public ?int $historyId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Vehicle::class);
    }

    public function create(): void
    {
        $this->authorize('create', Vehicle::class);
        $this->reset(['editId', 'name', 'seatCount', 'plate', 'driverName', 'driverPhone', 'notes']);
        $this->isActive = true;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $vehicle = Vehicle::query()->findOrFail($id);
        $this->authorize('update', $vehicle);
        $this->editId = $vehicle->id;
        $this->name = (string) $vehicle->name;
        $this->seatCount = (string) $vehicle->seat_count;
        $this->plate = (string) $vehicle->plate;
        $this->driverName = (string) $vehicle->driver_name;
        $this->driverPhone = (string) $vehicle->driver_phone;
        $this->notes = (string) $vehicle->notes;
        $this->isActive = (bool) $vehicle->is_active;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $vehicle = $this->editId ? Vehicle::query()->findOrFail($this->editId) : new Vehicle;
        $this->authorize($vehicle->exists ? 'update' : 'create', $vehicle->exists ? $vehicle : Vehicle::class);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'seatCount' => ['required', 'integer', 'min:1', 'max:120'],
            'plate' => ['nullable', 'string', 'max:20'],
            'driverName' => ['nullable', 'string', 'max:100'],
            'driverPhone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['name' => 'araç adı', 'seatCount' => 'koltuk', 'plate' => 'plaka', 'driverName' => 'şoför', 'driverPhone' => 'şoför telefonu']);

        $vehicle->fill([
            'name' => trim($data['name']),
            'seat_count' => (int) $data['seatCount'],
            'plate' => \App\Support\TurkishText::upper(trim((string) $data['plate'])) ?: null,
            'driver_name' => trim((string) $data['driverName']) ?: null,
            'driver_phone' => trim((string) $data['driverPhone']) ?: null,
            'notes' => trim((string) $data['notes']) ?: null,
            'is_active' => $this->isActive,
        ]);

        if (! $vehicle->exists) {
            $vehicle->sort_order = (int) Vehicle::query()->max('sort_order') + 1;
        }

        $vehicle->save();
        $this->showForm = false;
        $this->toast($vehicle->name.' kaydedildi.');
    }

    public function history(int $id): void
    {
        $this->authorize('viewAny', Vehicle::class);
        $this->historyId = Vehicle::query()->whereKey($id)->value('id');
        $this->showForm = false;
    }

    public function closeHistory(): void
    {
        $this->historyId = null;
    }

    /** Aracın gittiği turlar, en yeni önce. */
    private function trips(int $vehicleId): Collection
    {
        return DepartureVehicle::query()
            ->where('vehicle_id', $vehicleId)
            ->withOccupancy()
            ->with('departure:id,title,starts_at')
            ->get()
            ->sortByDesc(fn (DepartureVehicle $v) => $v->departure?->starts_at)
            ->values();
    }

    public function delete(): void
    {
        $vehicle = Vehicle::query()->findOrFail((int) $this->editId);
        $this->authorize('delete', $vehicle);
        // Turlardaki araç kayıtları korunur (bağlantı boşalır).
        $vehicle->delete();
        $this->showForm = false;
        $this->toast('Araç filodan silindi.', 'info');
    }

    public function render()
    {
        $vehicles = Vehicle::query()
            ->when(! $this->showInactive, fn ($q) => $q->where('is_active', true))
            ->ordered()
            ->get();

        $user = $this->user();
        $historyVehicle = $this->historyId ? Vehicle::query()->find($this->historyId) : null;

        return $this->page('livewire.panel.fleet', [
            'vehicles' => $vehicles,
            'tripCounts' => DepartureVehicle::query()->whereNotNull('vehicle_id')->selectRaw('vehicle_id, count(*) as total')->groupBy('vehicle_id')->pluck('total', 'vehicle_id'),
            'historyVehicle' => $historyVehicle,
            'trips' => $historyVehicle ? $this->trips($historyVehicle->id) : collect(),
            'seesCost' => $user->viewsReports() || $user->managesOperations() || $user->managesVehicles(),
            'inactiveCount' => Vehicle::query()->where('is_active', false)->count(),
            'canManage' => $this->user()->can('create', Vehicle::class),
            'totalSeats' => (int) $vehicles->where('is_active', true)->sum('seat_count'),
        ], 'Araç filosu');
    }
}
