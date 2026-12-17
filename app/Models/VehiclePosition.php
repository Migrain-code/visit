<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aracın bir andaki konumu (şoförün ya da rehberin telefonundan). Kişisel veri sayılır:
 * 2 günden eski kayıtlar her gece silinir (routes/console.php → model:prune).
 */
class VehiclePosition extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $fillable = ['departure_vehicle_id', 'lat', 'lng', 'accuracy', 'speed', 'heading', 'source', 'recorded_at'];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'accuracy' => 'integer',
            'speed' => 'float',
            'heading' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(DepartureVehicle::class, 'departure_vehicle_id');
    }

    public function prunable(): Builder
    {
        return static::query()->where('recorded_at', '<', now()->subDays(2));
    }

    /** Kaç saniye önce alındı. */
    public function getAgeAttribute(): int
    {
        return max(0, (int) $this->recorded_at->diffInSeconds(now()));
    }
}
