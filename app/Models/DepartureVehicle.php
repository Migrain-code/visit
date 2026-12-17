<?php

namespace App\Models;

use App\Enums\GroupStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Bir tura atanmış araç.
 *
 * Koltuk sayısı ve şoför bilgisi filodan KOPYALANIR; filodaki kayıt sonradan değişse
 * de geçmiş turun yolcu listesi bozulmaz. Araç ücreti ve rehber tura özeldir.
 * "Araç Geçmişi" sayfası bu tablodan okunur.
 */
class DepartureVehicle extends Model
{
    protected $fillable = [
        'tour_departure_id', 'vehicle_id', 'name', 'plate', 'seat_count', 'reserved_seats',
        'driver_name', 'driver_phone', 'cost', 'guide_id', 'notes', 'sort_order',
    ];

    protected $attributes = [
        'reserved_seats' => 0,
    ];

    protected function casts(): array
    {
        return [
            'seat_count' => 'integer',
            'reserved_seats' => 'integer',
            'cost' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $vehicle) {
            // Yalnız filodan araç seçildiyse boş alanlar filodan doldurulur.
            if ($vehicle->vehicle_id && ($source = Vehicle::find($vehicle->vehicle_id))) {
                $vehicle->name = $vehicle->name ?: $source->name;
                $vehicle->seat_count = $vehicle->seat_count ?: $source->seat_count;
                $vehicle->plate = $vehicle->plate ?: $source->plate;
                $vehicle->driver_name = $vehicle->driver_name ?: $source->driver_name;
                $vehicle->driver_phone = $vehicle->driver_phone ?: $source->driver_phone;
            }

            if (blank($vehicle->sort_order)) {
                $vehicle->sort_order = (int) static::query()
                    ->where('tour_departure_id', $vehicle->tour_departure_id)
                    ->max('sort_order') + 1;
            }
        });

        // Koltuk azaltıldıysa ve araç taşıyorsa içindeki gruplar boşa çıkarılır.
        // Taşmış bir araç listesiyle yola çıkmaktansa yeniden dağıtmak güvenlidir.
        static::updated(function (self $vehicle) {
            if ($vehicle->wasChanged(['seat_count', 'reserved_seats']) && $vehicle->occupied_seats > $vehicle->usable_seats) {
                $vehicle->releaseGroups();
            }
        });

        static::deleting(fn (self $vehicle) => $vehicle->releaseGroups());
    }

    public function departure(): BelongsTo
    {
        return $this->belongsTo(TourDeparture::class, 'tour_departure_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** Canlı konum kayıtları (şoför ya da rehber paylaşınca). */
    public function positions(): HasMany
    {
        return $this->hasMany(VehiclePosition::class);
    }

    public function latestPosition(): HasOne
    {
        return $this->hasOne(VehiclePosition::class)->latestOfMany('recorded_at');
    }

    public function guide(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guide_id');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(TourGroup::class)->orderBy('id');
    }

    /** Araç geçmişi listesi için yolcu sayısını tek sorguda getirir. */
    public function scopeWithOccupancy(Builder $query): Builder
    {
        return $query->addSelect([
            'occupied_sum' => TourGroup::query()
                ->selectRaw('coalesce(sum(passenger_count), 0)')
                ->whereColumn('departure_vehicle_id', 'departure_vehicles.id')
                ->where('status', '!=', GroupStatus::Cancelled->value),
        ]);
    }

    /** Yolcuya açık koltuk: rehber/görevli için ayrılanlar düşülür. */
    public function getUsableSeatsAttribute(): int
    {
        return max(0, (int) $this->seat_count - (int) $this->reserved_seats);
    }

    /** Araçtaki yolcu sayısı. */
    public function getOccupiedSeatsAttribute(): int
    {
        if (array_key_exists('occupied_sum', $this->attributes)) {
            return (int) $this->attributes['occupied_sum'];
        }

        if ($this->relationLoaded('groups')) {
            return (int) $this->groups
                ->filter(fn (TourGroup $g) => $g->status !== GroupStatus::Cancelled)
                ->sum('passenger_count');
        }

        return (int) $this->groups()->where('status', '!=', GroupStatus::Cancelled->value)->sum('passenger_count');
    }

    public function getFreeSeatsAttribute(): int
    {
        return max(0, $this->usable_seats - $this->occupied_seats);
    }

    /** "otobüs" / "midibüs" / "minibüs" / "araç" — "2. otobüs" gibi kısa adlar için. */
    public function getKindAttribute(): string
    {
        $name = mb_strtolower((string) $this->name, 'UTF-8');

        foreach (['otobüs', 'midibüs', 'minibüs', 'minivan', 'van'] as $kind) {
            if (str_contains($name, $kind)) {
                return $kind;
            }
        }

        return 'araç';
    }

    /** Tur içindeki sırası (1'den başlar); araç listesi verilmezse sorgulanır. */
    public function position(?iterable $siblings = null): int
    {
        $ids = collect($siblings ?? static::query()
            ->where('tour_departure_id', $this->tour_departure_id)
            ->orderBy('sort_order')->orderBy('id')
            ->pluck('id'))
            ->map(fn ($v) => is_object($v) ? $v->getKey() : $v)
            ->values();

        $index = $ids->search($this->getKey());

        return $index === false ? 1 : $index + 1;
    }

    /** "2. otobüs" */
    public function shortLabel(?iterable $siblings = null): string
    {
        return $this->position($siblings).'. '.$this->kind;
    }

    public function getLabelAttribute(): string
    {
        return collect([$this->name, $this->seat_count.' koltuk', $this->plate])->filter()->implode(' · ');
    }

    /** Araçtaki tüm grupları boşa çıkarır (sabitlemeyi de kaldırır). */
    public function releaseGroups(): int
    {
        return TourGroup::query()
            ->where('departure_vehicle_id', $this->getKey())
            ->update(['departure_vehicle_id' => null, 'is_pinned' => false]);
    }
}
