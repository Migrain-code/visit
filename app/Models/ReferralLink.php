<?php

namespace App\Models;

use App\Enums\DepartureStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Personelin bir tur için oluşturduğu kayıt linki: /katil?tur=9&ref=ahmet12345678
 *
 * Linkten gelen katılım talebi linki oluşturana atanır; talep gruba dönüşünce grup da
 * "getiren" olarak onu taşır, ödemesi tamamlanınca turun link komisyonu ona yazılır
 * (App\Services\Referrals\ReferralCommission).
 *
 * Süre tabloda tutulmaz: oluşturulduğu andan itibaren ayarlardaki `referral_link_days`
 * gün geçerlidir (süper yönetici değiştirince bütün linklere uygulanır) ve tur kalkınca ya
 * da kayda kapanınca biter. Personel başına tur başına aynı anda tek geçerli link olur.
 */
class ReferralLink extends Model
{
    /** Ayar girilmediyse link kaç gün geçerli. */
    public const DEFAULT_DAYS = 7;

    public const MAX_DAYS = 365;

    protected $fillable = ['code', 'user_id', 'tour_departure_id'];

    protected function casts(): array
    {
        return ['clicks' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function departure(): BelongsTo
    {
        return $this->belongsTo(TourDeparture::class, 'tour_departure_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(ReservationRequest::class);
    }

    public function groups(): HasMany
    {
        return $this->hasMany(TourGroup::class);
    }

    /** Ayarlardaki geçerlilik süresi (gün). */
    public static function days(): int
    {
        $days = (int) setting('referral_link_days', self::DEFAULT_DAYS);

        return $days > 0 ? min($days, self::MAX_DAYS) : self::DEFAULT_DAYS;
    }

    /** Linkin biteceği an: süre dolunca ya da tur kalkınca (hangisi önceyse). */
    public function getExpiresAtAttribute(): Carbon
    {
        $end = $this->created_at->copy()->addDays(self::days());
        $start = $this->departure?->starts_at;

        return $start && $start->lt($end) ? $start->copy() : $end;
    }

    /** Link hâlâ kayıt toplayabilir mi? Süre, tur (kayda açık mı) ve personel (hesabı açık mı). */
    public function isActive(): bool
    {
        $tour = $this->departure;

        return $tour !== null
            && $this->expires_at->isFuture()
            && $tour->is_public
            && $tour->status === DepartureStatus::Open
            && $tour->starts_at?->isFuture()
            && (bool) $this->user?->is_active;
    }

    /** "3 gün kaldı", "5 saat kaldı" */
    public function getRemainingLabelAttribute(): string
    {
        $expires = $this->expires_at;

        if (! $expires->isFuture()) {
            return 'Süresi doldu';
        }

        $hours = (int) floor(now()->diffInHours($expires));

        if ($hours < 1) {
            return 'Son dakikalar';
        }

        return $hours < 24 ? $hours.' saat kaldı' : (int) floor($hours / 24).' gün kaldı';
    }

    public function getUrlAttribute(): string
    {
        return route('join', ['tur' => $this->tour_departure_id, 'ref' => $this->code]);
    }

    /** Süresi dolmamış linkler (tur ve personel denetimi ayrıca isActive ile). */
    public function scopeUnexpired(Builder $query): Builder
    {
        return $query->where('created_at', '>', now()->subDays(self::days()));
    }

    /** Personelin bu tur için hâlâ geçerli linki; yoksa yenisi. */
    public static function forStaff(User $user, TourDeparture $departure): self
    {
        $existing = static::query()
            ->where('user_id', $user->getKey())
            ->where('tour_departure_id', $departure->getKey())
            ->unexpired()
            ->latest('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        return static::query()->create([
            'code' => static::generateCode($user),
            'user_id' => $user->getKey(),
            'tour_departure_id' => $departure->getKey(),
        ]);
    }

    /** "ahmet12345678": personelin adı + 8 rakam (tahmin edilmesi zor, okunması kolay). */
    public static function generateCode(User $user): string
    {
        $name = Str::limit(Str::slug(Str::before(trim((string) $user->name), ' '), ''), 20, '') ?: 'link';

        do {
            $code = $name.random_int(10000000, 99999999);
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }
}
