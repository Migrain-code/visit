<?php

namespace App\Livewire\Panel;

use App\Models\ReferralLink;
use App\Models\TourDeparture;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Kayıt linkleri (/panel/linkler). Her personel kayda açık bir tur için kendi linkini
 * oluşturur, paylaşır; linkten kaç kişinin açtığını, kaç talep ve kaydın geldiğini, ödemesi
 * tamamlanan yolcuları ve kazandığı link komisyonunu görür.
 *
 * Personel yalnız kendi linklerini görür; süper yönetici herkesinkini (kişiye göre süzer).
 * Linkin süresi ayarlardadır (ReferralLink::days()); personel başına tur başına tek geçerli link.
 */
class Links extends PanelPage
{
    #[Url(as: 'durum', history: false)]
    public string $tab = 'gecerli';

    #[Url(as: 'kisi', history: false)]
    public ?int $staffId = null;

    public string $tourId = '';

    /** Az önce oluşturulan (ya da zaten var olan) link: listede vurgulanır. */
    #[Locked]
    public ?int $highlightId = null;

    public function mount(): void
    {
        if (! in_array($this->tab, ['gecerli', 'dolan'], true)) {
            $this->tab = 'gecerli';
        }

        if (! $this->user()->isSuperAdmin()) {
            $this->staffId = null;
        }
    }

    public function create(): void
    {
        $this->validate(
            ['tourId' => ['required', 'integer']],
            ['tourId.required' => 'Önce bir tur seç.'],
        );

        $tour = TourDeparture::query()->bookable()->find((int) $this->tourId);

        if (! $tour) {
            $this->addError('tourId', 'Bu tur artık kayda açık değil.');

            return;
        }

        $existing = ReferralLink::query()->where('user_id', $this->user()->getKey())->where('tour_departure_id', $tour->getKey())->unexpired()->exists();
        $link = ReferralLink::forStaff($this->user(), $tour);

        $this->highlightId = $link->getKey();
        $this->tab = 'gecerli';
        $this->staffId = null;
        $this->tourId = '';
        $this->toast($existing ? 'Bu tur için geçerli linkin zaten var.' : 'Link hazır. Kopyala ya da paylaş.', $existing ? 'info' : 'ok');
    }

    /** Süresi dolan linkin turu hâlâ kayda açıksa aynı tur için yeni link. */
    public function renew(int $tourId): void
    {
        $this->tourId = (string) $tourId;
        $this->create();
    }

    private function scope(): Builder
    {
        $query = ReferralLink::query();

        if (! $this->user()->isSuperAdmin()) {
            return $query->where('user_id', $this->user()->getKey());
        }

        return $this->staffId ? $query->where('user_id', $this->staffId) : $query;
    }

    /** @return Collection<int, ReferralLink> */
    private function links(): Collection
    {
        return $this->scope()
            ->with(['departure:id,title,starts_at,status,is_public,image,price,referral_commission', 'user:id,name,is_active'])
            ->withCount('requests')
            ->withSum('requests as request_people', 'people_count')
            ->withCount(['groups as group_count' => fn ($q) => $q->where('status', '!=', 'cancelled')])
            ->withSum(['groups as passenger_total' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'passenger_count')
            ->withSum(['groups as paid_passengers' => fn ($q) => $q->fullyPaid()], 'passenger_count')
            ->latest('id')
            ->limit(300)
            ->get()
            ->each(function (ReferralLink $link) {
                $link->setAttribute('is_active', $link->isActive());
                $link->setAttribute('earned', round((int) $link->paid_passengers * (float) ($link->departure?->referral_commission ?? 0), 2));
            });
    }

    public function render()
    {
        $user = $this->user();
        $all = $this->links();
        [$active, $expired] = $all->partition(fn (ReferralLink $link) => $link->is_active);
        $shown = $this->tab === 'dolan' ? $expired : $active;

        $totals = [
            'clicks' => (int) $all->sum('clicks'),
            'requests' => (int) $all->sum('requests_count'),
            'people' => (int) $all->sum('request_people'),
            'passengers' => (int) $all->sum('passenger_total'),
            'paid' => (int) $all->sum('paid_passengers'),
            'earned' => (float) $all->sum('earned'),
        ];

        $mine = $all->where('user_id', $user->getKey())->filter(fn (ReferralLink $l) => $l->is_active)->pluck('tour_departure_id')->all();

        return $this->page('livewire.panel.links', [
            'shown' => $shown,
            'activeCount' => $active->count(),
            'expiredCount' => $expired->count(),
            'totals' => $totals,
            'tours' => TourDeparture::query()->bookable()->ordered()->get(['id', 'title', 'starts_at', 'referral_commission']),
            'toursWithLink' => $mine,
            'days' => ReferralLink::days(),
            'isSuper' => $user->isSuperAdmin(),
            'staff' => $user->isSuperAdmin()
                ? User::query()->whereIn('id', ReferralLink::query()->select('user_id'))->ordered()->get(['id', 'name'])
                : collect(),
        ], $user->isSuperAdmin() ? 'Kayıt linkleri' : 'Linklerim');
    }
}
