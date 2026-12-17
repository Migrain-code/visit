<?php

namespace App\Notifications;

use App\Models\TourDeparture;
use App\Support\Notifications\NotificationType;

/** Bir turda (ya da turun bir aracında) rehber yazıldı → o kişi. */
class GuideAssigned extends PanelNotification
{
    public int $tourId;

    public string $tour;

    public string $date;

    public ?string $vehicle;

    public function __construct(TourDeparture $departure, ?string $vehicle = null)
    {
        parent::__construct();
        $this->tourId = (int) $departure->getKey();
        $this->tour = (string) $departure->title;
        $this->date = (string) $departure->starts_at?->translatedFormat('j F l, H:i');
        $this->vehicle = $vehicle;
    }

    public function type(): NotificationType
    {
        return NotificationType::GuideAssigned;
    }

    protected function title(): string
    {
        return 'Rehber olarak yazıldın';
    }

    protected function body(): string
    {
        return $this->tour.' · '.$this->date.($this->vehicle ? ' · '.$this->vehicle : '');
    }

    protected function url(): string
    {
        return route('panel.tours.rollcall', $this->tourId);
    }
}
