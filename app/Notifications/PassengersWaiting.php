<?php

namespace App\Notifications;

use App\Models\TourDeparture;
use App\Support\Notifications\NotificationType;

/** Kalkış yaklaşırken bölünmeden yerleşemeyen yolcular var → araç atayan personel. */
class PassengersWaiting extends PanelNotification
{
    public int $tourId;

    public string $tour;

    public int $waiting;

    public string $when;

    public function __construct(TourDeparture $departure, int $waiting)
    {
        parent::__construct();
        $this->tourId = (int) $departure->getKey();
        $this->tour = (string) $departure->title;
        $this->waiting = $waiting;
        $this->when = (string) $departure->starts_at?->locale('tr')->diffForHumans(['parts' => 1]);
    }

    public function type(): NotificationType
    {
        return NotificationType::PassengersWaiting;
    }

    protected function title(): string
    {
        return 'Araç bekleyen yolcu var';
    }

    protected function body(): string
    {
        return $this->tour.' · '.$this->waiting.' yolcu araca sığmadı. Kalkış '.$this->when.'. Araç eklenmeli.';
    }

    protected function url(): string
    {
        return route('panel.tours.vehicles', $this->tourId);
    }
}
