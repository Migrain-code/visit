<?php

namespace App\Livewire\Panel\Tours;

use App\Enums\DepartureStatus;
use App\Http\Controllers\Panel\LocationController;
use App\Livewire\Panel\PanelPage;
use App\Models\Passenger;
use App\Models\TourDeparture;
use App\Services\Tracking\Tracking;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Rehber ekranı (Turum): aracın yolcu listesi ve yoklama.
 *
 * /panel/turum → rehberi olduğun en yakın tur. Araç rehberi yalnız kendi aracını,
 * tur rehberi ve yönetici bütün araçları görür. Yolcuya dokununca "bindi" işaretlenir.
 */
class RollCall extends PanelPage
{
    #[Locked]
    public ?int $tourId = null;

    #[Url(as: 'arac', history: false)]
    public ?int $vehicleId = null;

    public function mount(?TourDeparture $tour = null): void
    {
        $user = $this->user();

        if (! $tour?->exists) {
            $tour = TourDeparture::query()
                ->where('starts_at', '>=', now()->subHours(18))
                ->where('status', '!=', DepartureStatus::Cancelled->value)
                ->where(fn (Builder $q) => $q->where('guide_id', $user->getKey())
                    ->orWhereHas('vehicles', fn (Builder $v) => $v->where('guide_id', $user->getKey())))
                ->orderBy('starts_at')
                ->first();
        }

        if (! $tour) {
            return;
        }

        $this->authorize('view', $tour);
        $this->tourId = $tour->getKey();

        $vehicles = $this->allowedVehicles($tour);

        if (! $this->vehicleId || ! $vehicles->contains('id', $this->vehicleId)) {
            $this->vehicleId = $vehicles->firstWhere('guide_id', $user->getKey())?->id ?? $vehicles->first()?->id;
        }
    }

    /** Kişinin yoklamasını alabileceği araçlar. */
    private function allowedVehicles(TourDeparture $tour)
    {
        $user = $this->user();
        $vehicles = $tour->vehicles()->withOccupancy()->with('guide:id,name')->get();

        $seesAll = $user->seesPassengers() || (int) $tour->guide_id === (int) $user->getKey();

        return $seesAll ? $vehicles : $vehicles->where('guide_id', $user->getKey())->values();
    }

    private function tour(): TourDeparture
    {
        return TourDeparture::query()->withSeatStats()->findOrFail($this->tourId);
    }

    public function pickVehicle(?int $id): void
    {
        $this->vehicleId = $id;
    }

    public function toggle(int $passengerId): void
    {
        $tour = $this->tour();
        $this->authorize('view', $tour);

        $passenger = Passenger::query()
            ->whereKey($passengerId)
            ->whereHas('group', fn (Builder $g) => $g->where('tour_departure_id', $tour->getKey())->seatHolding())
            ->with('group')
            ->firstOrFail();

        $allowed = $this->allowedVehicles($tour)->pluck('id');
        $seesAll = $this->user()->seesPassengers() || (int) $tour->guide_id === (int) $this->user()->getKey();

        abort_unless($seesAll || $allowed->contains($passenger->group->departure_vehicle_id), 403);

        $passenger->forceFill([
            'boarded_at' => $passenger->boarded_at ? null : now(),
            'boarded_by' => $passenger->boarded_at ? null : $this->user()->getKey(),
        ])->saveQuietly();
    }

    public function render()
    {
        if (! $this->tourId) {
            return $this->page('livewire.panel.tours.rollcall-empty', [], 'Turum');
        }

        $tour = $this->tour();
        $vehicles = $this->allowedVehicles($tour);
        $vehicle = $vehicles->firstWhere('id', $this->vehicleId);
        $seesAll = $this->user()->seesPassengers() || (int) $tour->guide_id === (int) $this->user()->getKey();

        $groups = $tour->groups()->seatHolding()
            ->when($vehicle, fn (Builder $q) => $q->where('departure_vehicle_id', $vehicle->getKey()))
            ->when(! $vehicle && $seesAll, fn (Builder $q) => $q->whereNull('departure_vehicle_id'))
            ->when(! $vehicle && ! $seesAll, fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->with('passengers')
            ->orderBy('id')
            ->get();

        $passengers = $groups->flatMap->passengers;
        $boarded = $passengers->filter(fn ($p) => $p->boarded_at !== null)->count();
        $waitingCount = $seesAll ? $tour->groups()->seatHolding()->whereNull('departure_vehicle_id')->count() : 0;

        $days = (int) now()->startOfDay()->diffInDays($tour->starts_at->copy()->startOfDay(), false);
        $vehicle?->setRelation('departure', $tour);

        return $this->page('livewire.panel.tours.rollcall', [
            'tour' => $tour,
            'vehicles' => $vehicles,
            'vehicle' => $vehicle,
            'groups' => $groups,
            'total' => $passengers->count(),
            'boarded' => $boarded,
            'pct' => $passengers->count() ? round($boarded * 100 / $passengers->count()) : 0,
            'seesAll' => $seesAll,
            'waitingCount' => $waitingCount,
            'canShare' => $vehicle && LocationController::canShare($this->user(), $vehicle),
            'live' => Tracking::isLive($tour),
            'opensAt' => Tracking::window($tour)[0],
            'when' => match (true) {
                $days < 0 => 'Tur başladı',
                $days === 0 => 'Bugün '.$tour->starts_at->format('H:i').' kalkış',
                $days === 1 => 'Yarın '.$tour->starts_at->format('H:i'),
                default => $tour->starts_at->translatedFormat('D H:i').' kalkış',
            },
        ], 'Yoklama · '.$tour->title);
    }
}
