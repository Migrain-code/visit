<?php

namespace App\Livewire\Panel\Groups;

use App\Enums\GroupStatus;
use App\Livewire\Panel\PanelPage;
use App\Models\DepartureVehicle;
use App\Models\TourGroup;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Gruplarım / Gruplar: kişinin görebildiği gruplar, tura göre bölümler hâlinde.
 * Yalnız yolcu ekleyen personel kendi girdiklerini, yönetici hepsini görür.
 */
class Index extends PanelPage
{
    #[Url(as: 'q', history: false)]
    public string $search = '';

    #[Url(as: 'tur', history: false)]
    public ?int $tourId = null;

    #[Url(as: 'acik', history: false)]
    public ?int $openId = null;

    #[Url(as: 'gecmis', history: false)]
    public bool $past = false;

    public ?int $paymentGroupId = null;

    public ?string $paymentAmount = null;

    public function toggle(int $id): void
    {
        $this->openId = $this->openId === $id ? null : $id;
    }

    public function filterTour(?int $id): void
    {
        $this->tourId = $id;
        $this->openId = null;
    }

    public function openPayment(int $id): void
    {
        $group = $this->visibleGroups()->findOrFail($id);
        $this->authorize('update', $group);

        $this->paymentGroupId = $group->getKey();
        $this->paymentAmount = $group->balance !== null && $group->balance > 0 ? (string) (int) round($group->balance) : null;
        $this->resetValidation();
    }

    public function closePayment(): void
    {
        $this->paymentGroupId = null;
        $this->paymentAmount = null;
    }

    public function savePayment(): void
    {
        $group = $this->visibleGroups()->findOrFail($this->paymentGroupId);
        $this->authorize('update', $group);

        $amount = (float) str_replace(['.', ','], ['', '.'], (string) $this->paymentAmount);

        if ($amount <= 0 || $amount > 9999999) {
            $this->addError('paymentAmount', 'Geçerli bir tutar gir.');

            return;
        }

        $group->forceFill(['paid_amount' => (float) $group->paid_amount + $amount])->save();

        $this->toast($group->name.': '.money_label($amount).' ödeme eklendi.');
        $this->closePayment();
    }

    private function visibleGroups(): Builder
    {
        // Sınırlı hesap: kendi girdikleri + rehberi olduğu turların grupları (TourGroup::scopeVisibleTo).
        return TourGroup::query()->visibleTo($this->user());
    }

    public function render()
    {
        $user = $this->user();

        $base = $this->visibleGroups()
            ->whereHas('departure', fn (Builder $d) => $this->past
                ? $d->where('starts_at', '<', now()->startOfDay())
                : $d->where('starts_at', '>=', now()->startOfDay()));

        $all = (clone $base)->with('departure:id,title,starts_at')->get(['id', 'tour_departure_id', 'passenger_count', 'status']);

        $chips = $all->groupBy('tour_departure_id')->map(fn ($groups) => [
            'id' => $groups->first()->tour_departure_id,
            'title' => $groups->first()->departure?->title,
            'starts_at' => $groups->first()->departure?->starts_at,
            'count' => $groups->count(),
        ])->sortBy('starts_at')->values();

        $term = trim($this->search);

        $groups = (clone $base)
            ->when($this->tourId, fn (Builder $q) => $q->where('tour_departure_id', $this->tourId))
            ->when($term !== '', function (Builder $q) use ($term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $digits = preg_replace('/\D/', '', $term);

                $q->where(fn (Builder $w) => $w
                    ->where('name', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->when(strlen((string) $digits) >= 3, fn (Builder $p) => $p->orWhere('contact_phone', 'like', '%'.$digits.'%'))
                    ->orWhereHas('passengers', fn (Builder $p) => $p
                        ->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->when(strlen((string) $digits) >= 3, fn (Builder $x) => $x
                            ->orWhere('phone', 'like', '%'.$digits.'%')
                            ->orWhere('tc_no', 'like', '%'.$digits.'%'))));
            })
            ->with(['departure:id,title,starts_at', 'vehicle', 'passengers', 'referrer:id,name'])
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        $sections = $groups->groupBy('tour_departure_id')
            ->sortBy(fn ($g) => $g->first()->departure?->starts_at)
            ->map(fn ($g) => ['tour' => $g->first()->departure, 'groups' => $g]);

        $siblings = DepartureVehicle::query()
            ->whereIn('tour_departure_id', $groups->pluck('tour_departure_id')->unique())
            ->orderBy('sort_order')->orderBy('id')->get()->groupBy('tour_departure_id');

        $holding = $all->filter(fn ($g) => $g->status !== GroupStatus::Cancelled);

        return $this->page('livewire.panel.groups.index', [
            'user' => $user,
            'title' => $user->seesPassengers() ? 'Gruplar' : 'Gruplarım',
            'totalGroups' => $holding->count(),
            'totalPassengers' => (int) $holding->sum('passenger_count'),
            'chips' => $chips,
            'sections' => $sections,
            'siblings' => $siblings,
            'paymentGroup' => $this->paymentGroupId ? $groups->firstWhere('id', $this->paymentGroupId) ?? TourGroup::find($this->paymentGroupId) : null,
        ], $user->seesPassengers() ? 'Gruplar' : 'Gruplarım');
    }
}
