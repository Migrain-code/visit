<?php

namespace App\Livewire\Panel;

use App\Models\TourCommission;
use App\Models\User;
use Livewire\Attributes\Url;

/** Komisyon raporu: toplam, personele ve tura göre (reports.view). */
class Commissions extends PanelPage
{
    #[Url(as: 'donem', history: false)]
    public string $period = 'bu';

    #[Url(as: 'kisi', history: false)]
    public string $staff = '';

    #[Url(as: 'gorunum', history: false)]
    public string $view = 'kisi';

    public function mount(): void
    {
        abort_unless($this->user()->viewsReports(), 403);
    }

    public function render()
    {
        $now = now()->startOfMonth();
        $periods = [
            'onceki' => ['label' => $now->copy()->subMonth()->translatedFormat('F'), 'from' => $now->copy()->subMonth(), 'to' => $now->copy()->subMonth()->endOfMonth()],
            'bu' => ['label' => $now->translatedFormat('F'), 'from' => $now->copy(), 'to' => $now->copy()->endOfMonth()],
            'yil' => ['label' => $now->format('Y'), 'from' => $now->copy()->startOfYear(), 'to' => $now->copy()->endOfYear()],
            'tumu' => ['label' => 'Tümü', 'from' => null, 'to' => null],
        ];
        $range = $periods[$this->period] ?? $periods['bu'];

        $rows = TourCommission::query()
            ->with(['user:id,name', 'departure:id,title,starts_at'])
            ->whereHas('departure', fn ($q) => $q->when($range['from'], fn ($q) => $q->whereBetween('starts_at', [$range['from'], $range['to']])))
            ->when(filled($this->staff), fn ($q) => $q->where('user_id', (int) $this->staff))
            ->get();

        $byStaff = $rows->groupBy('user_id')
            ->map(fn ($items) => ['name' => $items->first()->user?->name ?? 'Silinmiş hesap', 'id' => $items->first()->user_id, 'total' => (float) $items->sum('amount'), 'count' => $items->count()])
            ->sortByDesc('total')->values();

        $byTour = $rows->groupBy('tour_departure_id')
            ->map(fn ($items) => ['tour' => $items->first()->departure, 'total' => (float) $items->sum('amount'), 'count' => $items->count(),
                'people' => $items->map(fn ($c) => ($c->user?->name ?? '-').' · '.money_label($c->amount))->implode(', ')])
            ->sortByDesc(fn ($row) => $row['tour']?->starts_at)->values();

        return $this->page('livewire.panel.commissions', [
            'periods' => $periods,
            'total' => (float) $rows->sum('amount'),
            'byStaff' => $byStaff,
            'byTour' => $byTour,
            'staffOptions' => User::query()->ordered()->get(['id', 'name']),
            'max' => max(1, (float) ($byStaff->max('total') ?? 1)),
        ], 'Komisyonlar');
    }
}
