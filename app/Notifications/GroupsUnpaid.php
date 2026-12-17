<?php

namespace App\Notifications;

use App\Models\TourDeparture;
use App\Support\Notifications\NotificationType;

/**
 * Kalkışı yaklaşan turda ödemesi tamamlanmamış gruplar var.
 * Grupları yöneten personele turun tamamı, grubu giren personele yalnız kendi grupları.
 */
class GroupsUnpaid extends PanelNotification
{
    public int $tourId;

    public string $tour;

    public string $when;

    public int $count;

    public float $remaining;

    /** @var array<int, string> "Grup 3 · 1.200 ₺ kaldı" (yalnız panelde) */
    public array $lines;

    public bool $own;

    /** @param  array<int, string>  $lines */
    public function __construct(TourDeparture $departure, int $count, float $remaining, array $lines, bool $own = false)
    {
        parent::__construct();
        $this->tourId = (int) $departure->getKey();
        $this->tour = (string) $departure->title;
        $days = (int) now()->startOfDay()->diffInDays($departure->starts_at->copy()->startOfDay(), false);
        $this->when = match (true) { $days <= 0 => 'bugün', $days === 1 => 'yarın', default => $days.' gün sonra' };
        $this->count = $count;
        $this->remaining = $remaining;
        $this->lines = array_values($lines);
        $this->own = $own;
    }

    public function type(): NotificationType
    {
        return NotificationType::GroupsUnpaid;
    }

    protected function title(): string
    {
        return 'Ödemesi eksik grup var';
    }

    protected function body(): string
    {
        return $this->tour.' · '.($this->own ? 'girdiğin ' : '').$this->count.' grubun ödemesi tamamlanmadı. Kalkış '.$this->when.'.';
    }

    /** Tutar ve grup adları yalnız panelde. */
    protected function detail(): ?string
    {
        $more = $this->count - count($this->lines);

        return 'Toplam '.money_label($this->remaining).' kaldı · kalkış '.$this->when
            ."\n".implode("\n", $this->lines)
            .($more > 0 ? "\n+".$more.' grup daha' : '');
    }

    protected function url(): string
    {
        return route('panel.groups', ['tur' => $this->tourId]);
    }
}
