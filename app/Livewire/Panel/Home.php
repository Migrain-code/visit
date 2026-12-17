<?php

namespace App\Livewire\Panel;

use App\Enums\DepartureStatus;
use App\Enums\GroupStatus;
use App\Models\DepartureVehicle;
use App\Models\JobApplication;
use App\Models\ReservationRequest;
use App\Models\TourCommission;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Ana sayfa. Yönetici görünümünde "Pano", personel/rehber görünümünde "Merhaba, X".
 */
class Home extends PanelPage
{
    public function render()
    {
        $user = $this->user();

        return $user->usesAdminPanel()
            ? $this->page('livewire.panel.home-admin', $this->adminData($user), 'Pano')
            : $this->page('livewire.panel.home-staff', $this->staffData($user), 'Ana sayfa');
    }

    /** @return array<string, mixed> */
    private function adminData(User $user): array
    {
        $tours = $user->seesPassengers()
            ? TourDeparture::query()
                ->withSeatStats()
                ->withCount('vehicles')
                ->upcoming()
                ->whereNotIn('status', [DepartureStatus::Cancelled->value, DepartureStatus::Completed->value])
                ->orderBy('starts_at')
                ->limit(10)
                ->get()
            : collect();

        $attention = collect();

        if ($user->seesPassengers()) {
            foreach ($tours as $tour) {
                if ($tour->unassigned_passengers > 0) {
                    $attention->push([
                        'tone' => 'warn', 'icon' => 'bus',
                        'title' => $tour->title.': '.$tour->unassigned_passengers.' yolcu araçsız',
                        'sub' => $tour->vehicles_count > 0 ? 'Araç ekle ya da otomatik yerleştir' : 'Bu tura henüz araç eklenmedi',
                        'url' => route('panel.tours.vehicles', $tour),
                    ]);
                }

                if ($tour->sale_limit !== null && $tour->seats_taken > $tour->sale_limit) {
                    $attention->push([
                        'tone' => 'danger', 'icon' => 'alert',
                        'title' => $tour->title.': kontenjan aşıldı',
                        'sub' => $tour->seats_taken.' yolcu, kapasite '.$tour->sale_limit,
                        'url' => route('panel.tours.show', $tour),
                    ]);
                }
            }
        }

        if ($user->managesRequests()) {
            $newRequests = ReservationRequest::query()->where('status', ReservationRequest::STATUS_NEW);
            $count = (clone $newRequests)->count();

            if ($count > 0) {
                $oldest = (clone $newRequests)->oldest()->value('created_at');
                $attention->push([
                    'tone' => 'info', 'icon' => 'msg',
                    'title' => $count.' yeni katılım talebi',
                    'sub' => 'Siteden geldi · en eskisi '.\Illuminate\Support\Carbon::parse($oldest)->diffForHumans(),
                    'url' => route('panel.requests'),
                ]);
            }

            $applications = JobApplication::query()->where('status', JobApplication::STATUS_NEW)->count();

            if ($applications > 0) {
                $attention->push([
                    'tone' => 'info', 'icon' => 'briefcase',
                    'title' => $applications.' yeni iş başvurusu',
                    'sub' => 'Ekibe katıl formundan',
                    'url' => route('panel.applications'),
                ]);
            }
        }

        if ($user->managesCommissions()) {
            $soon = $tours->filter(fn (TourDeparture $t) => $t->starts_at->lte(now()->addDays(7)) && $t->seats_taken > 0);
            $withCommission = TourCommission::query()->whereIn('tour_departure_id', $soon->pluck('id'))->pluck('tour_departure_id')->unique();

            foreach ($soon->reject(fn ($t) => $withCommission->contains($t->id))->take(2) as $tour) {
                $attention->push([
                    'tone' => 'info', 'icon' => 'user-plus',
                    'title' => $tour->title.' komisyonu girilmedi',
                    'sub' => 'Tur '.$tour->starts_at->diffForHumans(),
                    'url' => route('panel.tours.show', $tour),
                ]);
            }
        }

        $kasa = null;

        if ($user->viewsReports()) {
            $month = TourDeparture::query()
                ->withFinanceStats()
                ->whereBetween('starts_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->where('status', '!=', DepartureStatus::Cancelled->value)
                ->get();

            $kasa = [
                'month' => now()->translatedFormat('F'),
                'net' => $month->sum('net'),
                'income' => $month->sum('total_income'),
                'expense' => $month->sum('total_expense'),
            ];
        }

        return [
            'user' => $user,
            'today' => now()->translatedFormat('j F'),
            'tours' => $tours,
            'attention' => $attention,
            'kasa' => $kasa,
            'passengers' => $tours->sum('seats_taken'),
            'groupsCount' => $user->seesPassengers() ? TourGroup::query()->seatHolding()->whereIn('tour_departure_id', $tours->pluck('id'))->count() : 0,
            'emptySeats' => $tours->sum(fn ($t) => (int) $t->empty_seats),
            'waiting' => $tours->sum('unassigned_passengers'),
            'waitingTours' => $tours->filter(fn ($t) => $t->unassigned_passengers > 0)->pluck('title')->take(2)->implode(', '),
            'newRequests' => $user->managesRequests() ? ReservationRequest::query()->where('status', ReservationRequest::STATUS_NEW)->count() : 0,
            'activity' => $user->seesPassengers() ? $this->activity() : collect(),
        ];
    }

    /** Son kayıtlar: personelin eklediği gruplar ve siteden gelen talepler. */
    private function activity(): Collection
    {
        $groups = TourGroup::query()->with(['creator:id,name', 'departure:id,title'])->latest()->limit(6)->get()
            ->map(fn (TourGroup $g) => [
                'at' => $g->created_at,
                'initials' => $g->creator?->initials ?: 'SİT',
                'html' => $g->creator
                    ? '<b>'.e(\Illuminate\Support\Str::before($g->creator->name.' ', ' ')).'</b> '.$g->passenger_count.' yolcu ekledi · '.e((string) $g->departure?->title)
                    : e((string) $g->departure?->title).' için '.$g->passenger_count.' yolcu kaydı',
            ]);

        $requests = ReservationRequest::query()->latest()->limit(4)->get()
            ->map(fn (ReservationRequest $r) => [
                'at' => $r->created_at,
                'initials' => 'SİT',
                'html' => 'Siteden yeni talep: <b>'.e($this->shortName($r->name)).'</b>',
            ]);

        return $groups->concat($requests)->sortByDesc('at')->take(6)->values();
    }

    /** @return array<string, mixed> */
    private function staffData(User $user): array
    {
        $guided = TourDeparture::query()
            ->withSeatStats()
            ->where('starts_at', '>=', now()->subHours(12))
            ->whereNotIn('status', [DepartureStatus::Cancelled->value])
            ->where(fn (Builder $q) => $q->where('guide_id', $user->getKey())
                ->orWhereHas('vehicles', fn (Builder $v) => $v->where('guide_id', $user->getKey())))
            ->orderBy('starts_at')
            ->first();

        $guide = null;

        if ($guided) {
            $vehicles = $guided->vehicles()->withOccupancy()->get();
            $mine = $vehicles->firstWhere('guide_id', $user->getKey());
            $groupQuery = $guided->groups()->seatHolding();

            if ($mine && (int) $guided->guide_id !== (int) $user->getKey()) {
                $groupQuery->where('departure_vehicle_id', $mine->getKey());
            }

            $days = (int) now()->startOfDay()->diffInDays($guided->starts_at->copy()->startOfDay(), false);

            $guide = [
                'tour' => $guided,
                'when' => match (true) { $days <= 0 => 'Bugün', $days === 1 => 'Yarın', default => $days.' gün kaldı' },
                'vehicle' => $mine ? $mine->shortLabel($vehicles) : ($vehicles->count() ? $vehicles->count().' araç' : 'Araç yok'),
                'passengers' => $mine ? $mine->occupied_seats.' / '.$mine->usable_seats : $guided->seats_taken.($guided->sale_limit ? ' / '.$guided->sale_limit : ''),
                'groups' => $groupQuery->count(),
            ];
        }

        $myGroups = TourGroup::query()->where('created_by', $user->getKey())->seatHolding();

        $monthGroups = (clone $myGroups)->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]);

        $earnings = TourCommission::query()
            ->where('user_id', $user->getKey())
            ->whereHas('departure', fn (Builder $d) => $d->whereBetween('starts_at', [now()->startOfMonth(), now()->endOfMonth()]));

        $openTours = $user->registersGroups()
            ? TourDeparture::query()->withSeatStats()
                ->where('status', DepartureStatus::Open->value)
                ->where('starts_at', '>=', now())
                ->orderBy('starts_at')->limit(10)->get()
            : collect();

        $recent = $user->registersGroups()
            ? TourGroup::query()->where('created_by', $user->getKey())
                ->with(['departure:id,title', 'vehicle'])->latest()->limit(5)->get()
            : collect();

        $siblings = DepartureVehicle::query()
            ->whereIn('tour_departure_id', $recent->pluck('tour_departure_id')->unique())
            ->orderBy('sort_order')->orderBy('id')->get()->groupBy('tour_departure_id');

        return [
            'user' => $user,
            'today' => now()->translatedFormat('j F l'),
            'firstName' => \Illuminate\Support\Str::before(trim($user->name).' ', ' '),
            'guide' => $guide,
            'monthPassengers' => (int) (clone $monthGroups)->sum('passenger_count'),
            'monthGroupCount' => (clone $monthGroups)->count(),
            'monthEarning' => (float) (clone $earnings)->sum('amount'),
            'monthEarningTours' => (clone $earnings)->distinct('tour_departure_id')->count('tour_departure_id'),
            'monthName' => now()->translatedFormat('F'),
            'openTours' => $openTours,
            'recent' => $recent,
            'siblings' => $siblings,
            'unread' => $user->unreadNotifications()->count(),
        ];
    }

    private function shortName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [$name];
        $first = array_shift($parts);

        return trim($first.' '.($parts ? mb_substr((string) end($parts), 0, 1).'.' : ''));
    }
}
