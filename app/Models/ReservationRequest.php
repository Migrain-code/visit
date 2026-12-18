<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;

/**
 * Web sitesindeki iletişim formundan gelen talep ("İletişim Talepleri").
 *
 * Talep bir ÖN KAYITTIR: koltuk tutmaz. Personel kişiyi arar, yolcu bilgilerini
 * alır ve talebi bir gruba dönüştürür; koltuğu tutan gruptur.
 */
class ReservationRequest extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_CONTACTED = 'contacted';

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_NEW => 'Yeni',
        self::STATUS_CONTACTED => 'İletişime Geçildi',
        self::STATUS_RESERVED => 'Kayda Dönüştü',
        self::STATUS_CANCELLED => 'İptal / Olumsuz',
    ];

    public const STATUS_COLORS = [
        self::STATUS_NEW => 'warning',
        self::STATUS_CONTACTED => 'info',
        self::STATUS_RESERVED => 'success',
        self::STATUS_CANCELLED => 'danger',
    ];

    protected $fillable = [
        'name', 'phone', 'email', 'tour_departure_id',
        'people_count', 'companions', 'applicant', 'pickup_point', 'preferred_date', 'message', 'kvkk_accepted', 'status', 'admin_notes',
        'source', 'page_url', 'ip', 'user_agent',
        'assigned_to', 'assigned_by', 'assigned_at', 'assignment_note',
        'referral_link_id', 'referred_by',
    ];

    protected function casts(): array
    {
        return [
            'people_count' => 'integer',
            'companions' => 'array',
            'applicant' => 'array',
            'preferred_date' => 'date',
            'kvkk_accepted' => 'boolean',
            'assigned_at' => 'datetime',
        ];
    }

    public function departure(): BelongsTo
    {
        return $this->belongsTo(TourDeparture::class, 'tour_departure_id');
    }

    /** Talebi takip eden personel. */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /** Talep bir personelin kayıt linkinden geldiyse o link. */
    public function referralLink(): BelongsTo
    {
        return $this->belongsTo(ReferralLink::class)->withTrashed();
    }

    /** Linkiyle bu kaydı getiren personel. */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    /** Bu talepten açılan grup kaydı. */
    public function group(): HasOne
    {
        return $this->hasOne(TourGroup::class);
    }

    public function scopeUnassigned(Builder $query): Builder
    {
        return $query->whereNull('assigned_to');
    }

    public function assignTo(User $staff, User $by, ?string $note = null): void
    {
        $this->forceFill([
            'assigned_to' => $staff->getKey(),
            'assigned_by' => $by->getKey(),
            'assigned_at' => now(),
            'assignment_note' => $note,
            // Atama yapıldıysa talep artık "yeni" değildir.
            'status' => $this->status === self::STATUS_NEW ? self::STATUS_CONTACTED : $this->status,
        ])->save();
    }

    /**
     * Başvuran + yanında getirdikleri: [['name' => .., 'phone' => .., (varsa) 'tc_no', 'passport_no',
     * 'is_foreign', 'birth_date', 'gender'], ...]. Eski kayıtlarda arkadaş listesi ve ek bilgiler yoktur.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPeopleAttribute(): array
    {
        $details = ['is_foreign', 'tc_no', 'passport_no', 'birth_date', 'gender'];
        $people = [['name' => (string) $this->name, 'phone' => $this->phone] + Arr::only((array) $this->applicant, $details)];

        foreach ((array) $this->companions as $companion) {
            if (filled($companion['name'] ?? null)) {
                $people[] = ['name' => (string) $companion['name'], 'phone' => $companion['phone'] ?? null] + Arr::only($companion, $details);
            }
        }

        return $people;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** "Batum Turu · 12.04.2026" ya da "Genel bilgi" */
    public function getTourLabelAttribute(): string
    {
        return $this->departure?->label ?? 'Genel bilgi';
    }
}
