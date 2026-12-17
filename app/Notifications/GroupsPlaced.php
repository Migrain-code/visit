<?php

namespace App\Notifications;

use App\Models\TourDeparture;
use App\Support\Notifications\NotificationType;

/** Personelin girdiği gruplar araçlara yerleşti → grubu giren personel (tek özet). */
class GroupsPlaced extends PanelNotification
{
    public string $tour;

    /** @var array<int, string> "Grup 3 → 2. araç" */
    public array $lines;

    public function __construct(TourDeparture $departure, array $lines)
    {
        parent::__construct();
        $this->tour = (string) $departure->title;
        $this->lines = array_values($lines);
    }

    public function type(): NotificationType
    {
        return NotificationType::GroupsPlaced;
    }

    protected function title(): string
    {
        return 'Grupların araca yerleşti';
    }

    protected function body(): string
    {
        $count = count($this->lines);

        // Grup adı bir kişinin adı olabilir: kilit ekranında yalnız sayı, döküm panelde.
        return $this->tour.' · '.($count === 1 ? 'grubunun' : $count.' grubun').' aracı belli oldu.';
    }

    protected function detail(): ?string
    {
        return implode(' · ', array_slice($this->lines, 0, 8));
    }

    protected function url(): string
    {
        return route('panel.groups');
    }
}
