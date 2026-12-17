<?php

namespace App\Livewire\Panel;

use App\Models\TourCommission;
use App\Models\TourGroup;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** Kazancım: herkes yalnız kendi komisyonunu görür (tur tarihine göre ay). */
class Earnings extends PanelPage
{
    #[Url(as: 'donem', history: false)]
    public string $period = 'bu';

    /** @return Collection<int, TourCommission> */
    private function commissions(): Collection
    {
        return TourCommission::query()
            ->where('user_id', $this->user()->getKey())
            ->with('departure:id,title,image,starts_at,guide_id')
            ->get()
            ->filter(fn (TourCommission $c) => $c->departure !== null)
            ->sortByDesc(fn (TourCommission $c) => $c->departure->starts_at)
            ->values();
    }

    public function render()
    {
        $all = $this->commissions();
        $now = now();
        $previous = $now->copy()->startOfMonth()->subMonth();

        $selected = match ($this->period) {
            'onceki' => $all->filter(fn ($c) => $c->departure->starts_at->isSameMonth($previous)),
            'tumu' => $all,
            default => $all->filter(fn ($c) => $c->departure->starts_at->isSameMonth($now)),
        };

        $months = collect([2, 1, 0])->map(function (int $back) use ($all, $now) {
            $month = $now->copy()->startOfMonth()->subMonths($back);

            return [
                'label' => $month->translatedFormat('M'),
                'total' => (float) $all->filter(fn ($c) => $c->departure->starts_at->isSameMonth($month))->sum('amount'),
                'is_now' => ($this->period === 'onceki' && $back === 1) || ($this->period !== 'onceki' && $back === 0),
            ];
        });
        $max = max(1, $months->max('total'));

        $tourIds = $selected->pluck('tour_departure_id')->unique();
        $groupCounts = TourGroup::query()
            ->whereIn('tour_departure_id', $tourIds)
            ->where('created_by', $this->user()->getKey())
            ->where('status', '!=', 'cancelled')
            ->selectRaw('tour_departure_id, count(*) as groups_count, coalesce(sum(passenger_count), 0) as passengers_sum')
            ->groupBy('tour_departure_id')
            ->get()
            ->keyBy('tour_departure_id');

        return $this->page('livewire.panel.earnings', [
            'selected' => $selected,
            'total' => (float) $selected->sum('amount'),
            'months' => $months->map(fn ($m) => $m + ['height' => (int) max(6, round($m['total'] / $max * 100))]),
            'groupCounts' => $groupCounts,
            'passengerTotal' => (int) $groupCounts->sum('passengers_sum'),
            'labels' => [
                'bu' => $now->translatedFormat('F'),
                'onceki' => $previous->translatedFormat('F'),
                'tumu' => 'Tümü',
            ],
        ], 'Kazancım');
    }
}

