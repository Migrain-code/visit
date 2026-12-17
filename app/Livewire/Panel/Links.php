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
 * Linkin süresi ayarlardadır (ReferralLink::hours(), saat); kontenjanı (en çok kaç talep) linki
 * açan personel seçer. Personel başına tur başına tek geçerli link; kontenjan dolunca yenisi açılabilir.
 * "Talep" kutusuna dokununca o linkten gelen talepler açılır.
 *
 * Silinen link listeden kalkar ve kayıt almaz; linkten gelen talepler, gruplar ve komisyon durur,
 * üstteki toplamlar da onları saymaya devam eder.
 */
class Links extends PanelPage
{
    #[Url(as: 'durum', history: false)]
    public string $tab = 'gecerli';

    #[Url(as: 'kisi', history: false)]
    public ?int $staffId = null;

    /** Yeni link penceresi açık mı? */
    public bool $creating = false;

    public string $tourId = '';

    /** Bu linkten en çok kaç talep gelsin (ReferralLink::DEFAULT_QUOTA). */
    public string $quota = '10';

    /** Talepleri açık olan link (pencerede listelenir). */
    #[Locked]
    public ?int $requestsFor = null;

    /** Silinmesi onay bekleyen link. */
    #[Locked]
    public ?int $deletingId = null;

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

    public function openCreate(?int $tourId = null): void
    {
        $this->resetErrorBag();
        $this->tourId = $tourId ? (string) $tourId : '';
        $this->quota = (string) ReferralLink::DEFAULT_QUOTA;
        $this->creating = true;
    }

    public function closeCreate(): void
    {
        $this->creating = false;
        $this->resetErrorBag();
    }

    public function create(): void
    {
        $this->validate(
            [
                'tourId' => ['required', 'integer'],
                'quota' => ['required', 'integer', 'min:1', 'max:'.ReferralLink::MAX_QUOTA],
            ],
            [
                'tourId.required' => 'Önce bir tur seç.',
                'quota.required' => 'Bu linkten en çok kaç talep gelsin?',
                'quota.integer' => 'Kontenjanı sayı olarak yaz.',
                'quota.min' => 'Kontenjan en az 1 olmalı.',
                'quota.max' => 'Kontenjan en çok '.ReferralLink::MAX_QUOTA.' olabilir.',
            ],
        );

        $tour = TourDeparture::query()->bookable()->find((int) $this->tourId);

        if (! $tour) {
            $this->addError('tourId', 'Bu tur artık kayda açık değil.');

            return;
        }

        $existing = ReferralLink::currentFor($this->user(), $tour) !== null;
        $link = ReferralLink::forStaff($this->user(), $tour, (int) $this->quota);

        $this->highlightId = $link->getKey();
        $this->tab = 'gecerli';
        $this->staffId = null;
        $this->tourId = '';
        $this->creating = false;
        $this->toast($existing ? 'Bu tur için geçerli linkin zaten var.' : 'Link hazır. Kopyala ya da paylaş.', $existing ? 'info' : 'ok');
    }

    /** Biten linkin turu hâlâ kayda açıksa aynı tur için yeni link (pencere tur seçili açılır). */
    public function renew(int $tourId): void
    {
        $this->openCreate($tourId);
    }

    public function openRequests(int $id): void
    {
        $this->requestsFor = (int) $this->scope()->findOrFail($id)->getKey();
    }

    public function closeRequests(): void
    {
        $this->requestsFor = null;
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = (int) $this->scope()->findOrFail($id)->getKey();
    }

    public function cancelDelete(): void
    {
        $this->deletingId = null;
    }

    /** Link yalnız listeden kalkar (yumuşak silme); linkten gelen kayıtlar ve komisyon durur. */
    public function delete(): void
    {
        $link = $this->scope()->findOrFail((int) $this->deletingId);
        $link->delete();

        $this->deletingId = null;
        $this->requestsFor = $this->requestsFor === $link->getKey() ? null : $this->requestsFor;
        $this->highlightId = $this->highlightId === $link->getKey() ? null : $this->highlightId;
        $this->toast('Link silindi. Linkten gelen kayıtlar duruyor.');
    }

    private function scope(): Builder
    {
        $query = ReferralLink::query();

        if (! $this->user()->isSuperAdmin()) {
            return $query->where('user_id', $this->user()->getKey());
        }

        return $this->staffId ? $query->where('user_id', $this->staffId) : $query;
    }

    /**
     * Silinenler dahil linkler (toplamlar onları da sayar; listede görünmezler).
     *
     * @return Collection<int, ReferralLink>
     */
    private function links(): Collection
    {
        return $this->scope()
            ->withTrashed()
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
                $link->setAttribute('end_reason', $link->endReason());
                $link->setAttribute('is_active', $link->end_reason === null);
                $link->setAttribute('earned', round((int) $link->paid_passengers * (float) ($link->departure?->referral_commission ?? 0), 2));
            });
    }

    public function render()
    {
        $user = $this->user();
        $all = $this->links();
        $listed = $all->reject(fn (ReferralLink $link) => $link->trashed());
        [$active, $expired] = $listed->partition(fn (ReferralLink $link) => $link->is_active);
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
        $tours = TourDeparture::query()->bookable()->ordered()->get(['id', 'title', 'starts_at', 'referral_commission']);
        $openLink = $this->requestsFor ? $listed->firstWhere('id', $this->requestsFor) : null;

        return $this->page('livewire.panel.links', [
            'shown' => $shown,
            'tourOptions' => $tours->map(fn (TourDeparture $tour) => [
                'value' => (string) $tour->id,
                'label' => $tour->title,
                'hint' => $tour->starts_at->translatedFormat('j M D')
                    .((float) $tour->referral_commission > 0 ? ' · kişi başı '.money_label($tour->referral_commission) : ''),
                'badge' => in_array($tour->id, $mine, true) ? 'Linkin var' : null,
            ])->values()->all(),
            'openLink' => $openLink,
            'deleting' => $this->deletingId ? $listed->firstWhere('id', $this->deletingId) : null,
            'deletedCount' => $all->count() - $listed->count(),
            'linkRequests' => $openLink
                ? $openLink->requests()->latest('id')->limit(100)->get(['id', 'name', 'phone', 'people_count', 'status', 'assigned_to', 'created_at'])
                : collect(),
            'seesAllRequests' => $user->managesRequests(),
            'opensRequests' => $user->managesRequests() || $user->assignedRequests()->exists(),
            'activeCount' => $active->count(),
            'expiredCount' => $expired->count(),
            'totals' => $totals,
            'tours' => $tours,
            'maxQuota' => ReferralLink::MAX_QUOTA,
            'toursWithLink' => $mine,
            'duration' => ReferralLink::durationLabel(),
            'isSuper' => $user->isSuperAdmin(),
            'staff' => $user->isSuperAdmin()
                ? User::query()->whereIn('id', ReferralLink::withTrashed()->select('user_id'))->ordered()->get(['id', 'name'])
                : collect(),
        ], $user->isSuperAdmin() ? 'Kayıt linkleri' : 'Linklerim');
    }
}
