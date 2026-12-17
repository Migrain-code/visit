<?php

namespace App\Services\Referrals;

use App\Models\TourCommission;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Support\Notifications\Notify;
use Illuminate\Support\Facades\DB;

/**
 * Kayıt linki komisyonu: bir personelin linkinden gelen ve ödemesi TAMAMLANAN gruplardaki
 * yolcu sayısı × turun kişi başı link komisyonu (`tour_departures.referral_commission`).
 *
 * Tutar personelin o turdaki komisyon satırına (tour_commissions) yazılır; böylece Kazancım,
 * Komisyonlar ve Kasa ekranları ayrıca bir şey bilmeden görür. Satırdaki `referral_amount`
 * linkten gelen kısımdır: yönetici aynı satıra elle ekleme yaptıysa yeniden hesapta yalnız
 * linkten gelen kısım değişir, elle yazılan fark korunur.
 *
 * Hesap her zaman baştan yapılır (artırarak değil): aynı grup için iki kez çalışması sonucu
 * değiştirmez; ödeme geri alınır, grup iptal edilir ya da silinirse komisyon düşer.
 */
final class ReferralCommission
{
    /**
     * Grup kaydedildi ya da silindi: grubun eski ve yeni (tur, getiren) çiftleri yeniden
     * hesaplanır. Veritabanı işlemi sürüyorsa bitince çalışır (yolcu satırları da yazılmış olur).
     */
    public static function afterGroupChange(TourGroup $group): void
    {
        $pairs = collect([
            [$group->getOriginal('tour_departure_id'), $group->getOriginal('referred_by')],
            [$group->tour_departure_id, $group->referred_by],
        ])
            ->filter(fn (array $pair) => filled($pair[0]) && filled($pair[1]))
            ->map(fn (array $pair) => [(int) $pair[0], (int) $pair[1]])
            ->unique(fn (array $pair) => $pair[0].':'.$pair[1])
            ->values();

        if ($pairs->isEmpty()) {
            return;
        }

        DB::afterCommit(function () use ($pairs) {
            foreach ($pairs as [$departureId, $userId]) {
                self::sync($departureId, $userId);
            }
        });
    }

    /** Turun kişi başı link komisyonu değişti: o turdaki bütün getirenler yeniden hesaplanır. */
    public static function syncDeparture(int $departureId): void
    {
        $users = TourGroup::query()->where('tour_departure_id', $departureId)->whereNotNull('referred_by')->distinct()->pluck('referred_by')
            ->merge(TourCommission::query()->where('tour_departure_id', $departureId)->where('referral_amount', '>', 0)->pluck('user_id'))
            ->map(fn ($id) => (int) $id)
            ->unique();

        DB::afterCommit(function () use ($departureId, $users) {
            foreach ($users as $userId) {
                self::sync($departureId, $userId);
            }
        });
    }

    /** Getirenin bu turda ödemesi tamamlanmış, linkle gelen yolcu sayısı. */
    public static function paidPassengers(int $departureId, int $userId): int
    {
        return (int) TourGroup::query()
            ->where('tour_departure_id', $departureId)
            ->where('referred_by', $userId)
            ->fullyPaid()
            ->sum('passenger_count');
    }

    /** Hesaplar ve yazar. Tutar arttıysa personele "kazancına ekleme var" bildirimi gider. */
    public static function sync(int $departureId, int $userId): ?TourCommission
    {
        $departure = TourDeparture::query()->find($departureId);

        if (! $departure) {
            return null;
        }

        $target = round((float) ($departure->referral_commission ?? 0) * self::paidPassengers($departureId, $userId), 2);

        [$commission, $increased] = DB::transaction(function () use ($departureId, $userId, $target) {
            $commission = TourCommission::query()
                ->where('tour_departure_id', $departureId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            $previous = (float) ($commission?->referral_amount ?? 0);

            if (abs($previous - $target) < 0.005) {
                return [null, false];
            }

            $commission ??= new TourCommission(['tour_departure_id' => $departureId, 'user_id' => $userId, 'amount' => 0]);
            $amount = max(0.0, round((float) $commission->amount - $previous + $target, 2));

            if ($amount < 0.005 && $target < 0.005) {
                $commission->exists && $commission->delete();

                return [null, false];
            }

            $commission->forceFill(['amount' => $amount, 'referral_amount' => $target])->save();

            return [$commission, $target > $previous];
        });

        if ($commission && $increased) {
            Notify::commissionWritten($commission);
        }

        return $commission;
    }
}
