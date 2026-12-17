<?php

namespace App\Livewire\Panel\Tours;

use App\Enums\DepartureStatus;
use App\Livewire\Panel\PanelPage;
use App\Models\TourCommission;
use App\Models\TourDeparture;
use App\Models\TourLedgerEntry;
use App\Models\User;
use App\Support\Notifications\Notify;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Tur özeti: koltuk durumu, hızlı işler, kasa, araç/rehber, yayın ve iptal.
 * Sekmeler: Özet · Gruplar · (Araçlar ayrı sayfa) · Kasa.
 */
class Show extends PanelPage
{
    #[Locked]
    public int $tourId;

    #[Url(as: 'sekme', history: false)]
    public string $tab = 'ozet';

    public bool $showCommission = false;

    /** @var array<int|string, string|null> kullanıcı kimliği => tutar */
    public array $commissions = [];

    public ?string $commissionAll = null;

    public bool $showLedger = false;

    public string $ledgerType = TourLedgerEntry::TYPE_EXPENSE;

    public string $ledgerTitle = '';

    public ?string $ledgerAmount = null;

    public ?string $ledgerDate = null;

    public function mount(TourDeparture $tour): void
    {
        $this->authorize('view', $tour);
        $this->tourId = $tour->getKey();

        if (! in_array($this->tab, ['ozet', 'gruplar', 'kasa'], true)) {
            $this->tab = 'ozet';
        }

        if ($this->tab === 'kasa' && ! $this->user()->viewsReports()) {
            $this->tab = 'ozet';
        }
    }

    private function tour(): TourDeparture
    {
        return TourDeparture::query()->withFinanceStats()->findOrFail($this->tourId);
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['ozet', 'gruplar', 'kasa'], true) && ($tab !== 'kasa' || $this->user()->viewsReports())) {
            $this->tab = $tab;
        }
    }

    // ---------------------------------------------------------------- yayın / iptal

    public function togglePublic(): void
    {
        $tour = $this->tour();
        $this->authorize('update', $tour);

        $tour->forceFill(['is_public' => ! $tour->is_public])->save();
        $this->toast($tour->is_public ? 'Tur sitede görünüyor.' : 'Tur siteden kaldırıldı; kayıt formunda görünmez.');
    }

    public function cancelTour(): void
    {
        $tour = $this->tour();
        $this->authorize('update', $tour);

        $tour->forceFill(['status' => DepartureStatus::Cancelled, 'is_public' => false])->save();
        $this->toast('Tur iptal edildi ve siteden kaldırıldı. Gruplar silinmedi.', 'warn');
    }

    public function reopenTour(): void
    {
        $tour = $this->tour();
        $this->authorize('update', $tour);

        $tour->forceFill(['status' => DepartureStatus::Open])->save();
        $this->toast('Tur yeniden kayda açıldı. Sitede göstermek için "Sitede göster"i aç.');
    }

    // ---------------------------------------------------------------- komisyon

    public function openCommission(): void
    {
        $tour = $this->tour();
        $this->authorize('commission', $tour);

        $existing = $tour->commissions()->pluck('amount', 'user_id');

        $this->commissions = User::query()->active()->ordered()->get()
            ->mapWithKeys(fn (User $u) => [$u->getKey() => isset($existing[$u->getKey()]) ? $this->plain($existing[$u->getKey()]) : null])
            ->all();

        $this->commissionAll = null;
        $this->showCommission = true;
    }

    public function applyCommissionToAll(): void
    {
        foreach (array_keys($this->commissions) as $userId) {
            $this->commissions[$userId] = $this->commissionAll;
        }
    }

    public function saveCommission(): void
    {
        $tour = $this->tour();
        $this->authorize('commission', $tour);

        $staff = User::query()->active()->pluck('id')->all();
        $changed = [];
        $errors = false;

        foreach ($this->commissions as $userId => $value) {
            $amount = $this->money($value);

            if ($amount === false) {
                $this->addError('commissions.'.$userId, 'Geçersiz tutar');
                $errors = true;
            }
        }

        if ($errors) {
            return;
        }

        DB::transaction(function () use ($tour, $staff, &$changed) {
            foreach ($this->commissions as $userId => $value) {
                if (! in_array((int) $userId, $staff, true)) {
                    continue;
                }

                $amount = $this->money($value);

                if (! $amount) {
                    $tour->commissions()->where('user_id', $userId)->delete();

                    continue;
                }

                $commission = TourCommission::query()->firstOrNew(['tour_departure_id' => $tour->getKey(), 'user_id' => (int) $userId]);

                if (! $commission->exists || abs((float) $commission->amount - $amount) > 0.009) {
                    $commission->fill(['amount' => $amount])->save();
                    $changed[] = $commission;
                }
            }
        });

        foreach ($changed as $commission) {
            Notify::commissionWritten($commission, $this->user());
        }

        $this->showCommission = false;
        $this->toast('Komisyonlar kaydedildi.');
    }

    // ---------------------------------------------------------------- kasa hareketi

    public function openLedger(string $type = TourLedgerEntry::TYPE_EXPENSE): void
    {
        $this->authorize('ledger', $this->tour());

        $this->ledgerType = in_array($type, [TourLedgerEntry::TYPE_INCOME, TourLedgerEntry::TYPE_EXPENSE], true) ? $type : TourLedgerEntry::TYPE_EXPENSE;
        $this->ledgerTitle = '';
        $this->ledgerAmount = null;
        $this->ledgerDate = now()->toDateString();
        $this->resetValidation();
        $this->showLedger = true;
    }

    public function saveLedger(): void
    {
        $tour = $this->tour();
        $this->authorize('ledger', $tour);

        $amount = $this->money($this->ledgerAmount);

        $this->validate([
            'ledgerType' => ['required', 'in:income,expense'],
            'ledgerTitle' => ['required', 'string', 'max:150'],
            'ledgerDate' => ['nullable', 'date'],
        ], [], ['ledgerTitle' => 'açıklama', 'ledgerDate' => 'tarih']);

        if (! $amount) {
            $this->addError('ledgerAmount', 'Tutar gir.');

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
        $tour = $this->tour();
        $this->authorize('ledger', $tour);

        $tour->ledgerEntries()->whereKey($id)->delete();
        $this->toast('Hareket silindi.');
    }

    // ---------------------------------------------------------------- yardımcılar

    /** "1.250,50" → 1250.5; boş → null; geçersiz → false */
    private function money(mixed $value): float|false|null
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $clean = str_replace([' ', '₺'], '', $value);
        $clean = str_contains($clean, ',') ? str_replace(['.', ','], ['', '.'], $clean) : $clean;

        if (! is_numeric($clean) || (float) $clean < 0 || (float) $clean > 9999999) {
            return false;
        }

        return (float) $clean;
    }

    private function plain(mixed $value): string
    {
        $value = (float) $value;

        return abs($value - round($value)) < 0.005 ? (string) (int) round($value) : number_format($value, 2, ',', '');
    }

    public function render()
    {
        $tour = $this->tour();
        $user = $this->user();
        $vehicles = $tour->vehicles()->withOccupancy()->with('guide:id,name')->get();

        $groups = $this->tab === 'gruplar'
            ? $tour->groups()->with('vehicle')->withCount('passengers')->get()
            : collect();

        return $this->page('livewire.panel.tours.show', [
            'tour' => $tour,
            'user' => $user,
            'vehicles' => $vehicles,
            'groups' => $groups,
            'groupCount' => $tour->seatHoldingGroups()->count(),
            'ledger' => $this->tab === 'kasa' ? $tour->ledgerEntries()->get() : collect(),
            'commissionRows' => $this->tab === 'kasa' || $this->showCommission ? $tour->commissions()->with('user:id,name')->get() : collect(),
            'staff' => $this->showCommission ? User::query()->active()->ordered()->get() : collect(),
            'referralShares' => $this->showCommission ? $tour->commissions()->where('referral_amount', '>', 0)->pluck('referral_amount', 'user_id') : collect(),
            'guides' => collect([$tour->guide()->first()])->merge($vehicles->pluck('guide'))->filter()->unique('id')->values(),
        ], $tour->title);
    }
}
