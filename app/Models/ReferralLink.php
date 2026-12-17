<?php

namespace App\Models;

use App\Enums\DepartureStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Personelin bir tur için oluşturduğu kayıt linki: /katil?tur=9&ref=ahmet12345678
 *
 * Linkten gelen katılım talebi linki oluşturana atanır; talep gruba dönüşünce grup da
 * "getiren" olarak onu taşır, ödemesi tamamlanınca turun link komisyonu ona yazılır
 * (App\Services\Referrals\ReferralCommission).
 *
 * Süre tabloda tutulmaz: oluşturulduğu andan itibaren ayarlardaki `referral_link_hours`
 * saat geçerlidir (süper yönetici değiştirince bütün linklere uygulanır) ve tur kalkınca ya
 * da kayda kapanınca biter. Personel başına tur başına aynı anda tek geçerli link olur.
 *
 * Kontenjan (`quota`): personel linki açarken "en çok kaç talep gelsin" der; o kadar talep
 * gelince link kapanır (boş = sınırsız, eski linkler). Sayılan şey talep, kişi değil.
 *
 * Silme yumuşaktır (`deleted_at`): link listeden kalkar ve kayıt almaz; linkten gelen
 * talepler, gruplar ve komisyon olduğu gibi kalır (komisyon `referred_by`'dan hesaplanır).
 */
class ReferralLink extends Model
{
    use SoftDeletes;

    /** Ayar girilmediyse link kaç saat geçerli (1 hafta). */
    public const DEFAULT_HOURS = 168;

    public const MAX_HOURS = 8760;

    /** Yeni linkte önerilen ve en çok verilebilen talep kontenjanı. */
    public const DEFAULT_QUOTA = 10;

    public const MAX_QUOTA = 500;

    /** Linkin bitme nedenleri (endReason) ve kartta/sitede görünen adları. */
    public const END_LABELS = [
        'closed' => 'Tur kayda kapandı',
        'expired' => 'Süresi doldu',
        'full' => 'Kontenjan doldu',
        'staff' => 'Hesap kapalı',
        'removed' => 'Silindi',
    ];

    protected $fillable = ['code', 'user_id', 'tour_departure_id', 'quota'];

    protected function casts(): array
    {
        return ['clicks' => 'integer', 'quota' => 'integer'];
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

    /** Ayarlardaki geçerlilik süresi (saat). */
    public static function hours(): int
    {
        $hours = (int) setting('referral_link_hours', self::DEFAULT_HOURS);

        return $hours > 0 ? min($hours, self::MAX_HOURS) : self::DEFAULT_HOURS;
    }

    /** "7 gün", "36 saat": tam güne denk geliyorsa gün, değilse saat. */
    public static function durationLabel(?int $hours = null): string
    {
        $hours ??= self::hours();

        return $hours % 24 === 0 ? intdiv($hours, 24).' gün' : $hours.' saat';
    }

    /** Linkin biteceği an: süre dolunca ya da tur kalkınca (hangisi önceyse). */
    public function getExpiresAtAttribute(): Carbon
    {
        $end = $this->created_at->copy()->addHours(self::hours());
        $start = $this->departure?->starts_at;

        return $start && $start->lt($end) ? $start->copy() : $end;
    }

    /** Link hâlâ kayıt toplayabilir mi? Süre, tur (kayda açık mı), kontenjan ve personel (hesabı açık mı). */
    public function isActive(): bool
    {
        return $this->endReason() === null;
    }

    /** Link neden bitti? removed | closed | expired | full | staff; hâlâ geçerliyse null. */
    public function endReason(): ?string
    {
        $tour = $this->departure;

        return match (true) {
            $this->trashed() => 'removed',
            $tour === null || ! $tour->is_public || $tour->status !== DepartureStatus::Open || ! $tour->starts_at?->isFuture() => 'closed',
            ! $this->expires_at->isFuture() => 'expired',
            $this->isFull() => 'full',
            ! $this->user?->is_active => 'staff',
            default => null,
        };
    }

    public function getEndLabelAttribute(): string
    {
        return self::END_LABELS[$this->endReason()] ?? 'Geçerli';
    }

    /** Bu linkten gelen talep sayısı (listede withCount ile hazır gelir). */
    public function requestTotal(): int
    {
        return (int) ($this->getAttribute('requests_count') ?? $this->requests()->count());
    }

    public function isFull(): bool
    {
        return $this->quota !== null && $this->requestTotal() >= $this->quota;
    }

    /** Kontenjandan kalan talep hakkı; sınırsızsa null. */
    public function remainingSlots(): ?int
    {
        return $this->quota === null ? null : max(0, $this->quota - $this->requestTotal());
    }

    /** "2 gün 5 saat kaldı", "5 saat kaldı", "40 dk kaldı" */
    public function getRemainingLabelAttribute(): string
    {
        $expires = $this->expires_at;

        if (! $expires->isFuture()) {
            return 'Süresi doldu';
        }

        // Yukarı yuvarlanır: yeni açılan 50 saatlik link "2 gün 2 saat" der, "2 gün 1 saat" değil.
        $minutes = (int) ceil(now()->diffInMinutes($expires));

        if ($minutes < 60) {
            return max(1, $minutes).' dk kaldı';
        }

        $hours = intdiv($minutes, 60);

        if ($hours < 24) {
            return $hours.' saat kaldı';
        }

        $rest = $hours % 24;

        return intdiv($hours, 24).' gün'.($rest > 0 ? ' '.$rest.' saat' : '').' kaldı';
    }

    public function getUrlAttribute(): string
    {
        return route('join', ['tur' => $this->tour_departure_id, 'ref' => $this->code]);
    }

    /** Süresi dolmamış linkler (tur ve personel denetimi ayrıca isActive ile). */
    public function scopeUnexpired(Builder $query): Builder
    {
        return $query->where('created_at', '>', now()->subHours(self::hours()));
    }

    /** Personelin bu tur için hâlâ geçerli (süresi ve kontenjanı dolmamış) linki. */
    public static function currentFor(User $user, TourDeparture $departure): ?self
    {
        $existing = static::query()
            ->where('user_id', $user->getKey())
            ->where('tour_departure_id', $departure->getKey())
            ->unexpired()
            ->latest('id')
            ->first();

        return $existing && ! $existing->isFull() ? $existing : null;
    }

    /** Personelin bu tur için geçerli linki; yoksa (ya da kontenjanı dolduysa) verilen kontenjanla yenisi. */
    public static function forStaff(User $user, TourDeparture $departure, ?int $quota = self::DEFAULT_QUOTA): self
    {
        return static::currentFor($user, $departure) ?? static::query()->create([
            'code' => static::generateCode($user),
            'user_id' => $user->getKey(),
            'tour_departure_id' => $departure->getKey(),
            'quota' => $quota,
        ]);
    }

    /** "ahmet12345678": personelin adı + 8 rakam (tahmin edilmesi zor, okunması kolay). */
    public static function generateCode(User $user): string
    {
        $name = Str::limit(Str::slug(Str::before(trim((string) $user->name), ' '), ''), 20, '') ?: 'link';

        do {
            $code = $name.random_int(10000000, 99999999);
        } while (static::withTrashed()->where('code', $code)->exists()); // silinenin kodu da benzersiz sütunda durur

        return $code;
    }
}
