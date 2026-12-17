<?php

namespace App\Livewire\Panel;

use App\Enums\DepartureStatus;
use App\Livewire\Panel\Concerns\ParsesMoney;
use App\Models\TourDeparture;
use App\Models\TourLedgerEntry;
use Livewire\Attributes\Url;

/**
 * Kasa: Gelir = kayıtlı yolcu × fiyat + ekstra gelir; Gider = araç ücretleri +
 * komisyon + ekstra gider. Ay, turun kalkış tarihine göredir.
 */
class Cash extends PanelPage
{
    use ParsesMoney;

    #[Url(as: 'donem', history: false)]
    public string $period = 'bu';

    public bool $showLedger = false;

    public string $ledgerTour = '';

    public string $ledgerType = TourLedgerEntry::TYPE_EXPENSE;

    public string $ledgerTitle = '';

    public string $ledgerAmount = '';

    public string $ledgerDate = '';

    public function mount(): void
    {
        abort_unless($this->user()->viewsReports(), 403);
    }

    /** @return array<string, array{label: string, from: ?\Illuminate\Support\Carbon, to: ?\Illuminate\Support\Carbon}> */
    private function periods(): array
    {
        $now = now()->startOfMonth();
        $make = fn ($month) => ['label' => $month->translatedFormat('F'), 'from' => $month->copy(), 'to' => $month->copy()->endOfMonth()];

        return [
            'onceki' => $make($now->copy()->subMonth()),
            'bu' => $make($now->copy()),
            'sonraki' => $make($now->copy()->addMonth()),
            'tumu' => ['label' => 'Tümü', 'from' => null, 'to' => null],
        ];
    }

    public function openLedger(?int $tourId = null): void
    {
        $this->ledgerTour = (string) ($tourId ?? '');
        $this->ledgerType = TourLedgerEntry::TYPE_EXPENSE;
        $this->ledgerTitle = '';
        $this->ledgerAmount = '';
        $this->ledgerDate = now()->toDateString();
        $this->resetValidation();
        $this->showLedger = true;
    }

    public function saveLedger(): void
    {
        $this->validate([
            'ledgerTour' => ['required', 'exists:tour_departures,id'],
            'ledgerType' => ['required', 'in:income,expense'],
            'ledgerTitle' => ['required', 'string', 'max:150'],
            'ledgerDate' => ['nullable', 'date'],
        ], [], ['ledgerTour' => 'tur', 'ledgerTitle' => 'açıklama', 'ledgerDate' => 'tarih']);

        $tour = TourDeparture::query()->findOrFail((int) $this->ledgerTour);
        $this->authorize('ledger', $tour);

        $amount = $this->parseMoney($this->ledgerAmount);

        if (! $amount) {
            $this->addError('ledgerAmount', 'Geçerli bir tutar gir.');

            return;
        }

        $tour->ledgerEntries()->create([
            'type' => $this->ledgerType,
            'title' => trim($this->ledgerTitle),
            'amount' => $amount,
            'entry_date' => $this->ledgerDate ?: now()->toDateString(),
        ]);

        $this->showLedger = false;
        $this->toast(($this->ledgerType === TourLedgerEntry::TYPE_INCOME ? 'Gelir' : 'Gider').' eklendi: '.money_label($amount));
    }

    public function deleteLedger(int $id): void
    {
        $entry = TourLedgerEntry::query()->with('departure')->findOrFail($id);
        $this->authorize('ledger', $entry->departure);
        $entry->delete();
        $this->toast('Hareket silindi.', 'info');
    }

    public function render()
    {
        $periods = $this->periods();
        $range = $periods[$this->period] ?? $periods['bu'];

        $tours = TourDeparture::query()
            ->withFinanceStats()
            ->where('status', '!=', DepartureStatus::Cancelled->value)
            ->when($range['from'], fn ($q) => $q->whereBetween('starts_at', [$range['from'], $range['to']]))
            ->orderBy('starts_at')
            ->limit(200)
            ->get();

        $income = (float) $tours->sum(fn ($t) => $t->total_income);
        $expense = (float) $tours->sum(fn ($t) => $t->total_expense);

        $entries = TourLedgerEntry::query()
            ->whereIn('tour_departure_id', $tours->pluck('id'))
            ->with('departure:id,title,starts_at')
            ->orderByDesc('entry_date')->orderByDesc('id')
            ->limit(30)
            ->get();

        return $this->page('livewire.panel.cash', [
            'periods' => $periods,
            'tours' => $tours,
            'income' => $income,
            'expense' => $expense,
            'net' => $income - $expense,
            'breakdown' => [
                ['Araç ücretleri', (float) $tours->sum(fn ($t) => $t->vehicle_cost), '#0d2544'],
                ['Komisyonlar', (float) $tours->sum(fn ($t) => $t->commission_total), '#ffc530'],
                ['Ekstra giderler', (float) $tours->sum(fn ($t) => $t->extra_expense), '#e0452b'],
            ],
            'entries' => $entries,
            'canLedger' => $this->user()->can('ledger', new TourDeparture),
            'ledgerTours' => $this->showLedger ? TourDeparture::query()->where('status', '!=', DepartureStatus::Cancelled->value)->orderByDesc('starts_at')->limit(40)->get(['id', 'title', 'starts_at']) : collect(),
        ], 'Kasa');
    }
}
