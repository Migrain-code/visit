<?php

namespace App\Notifications;

use App\Models\TourDeparture;
use App\Support\Notifications\NotificationType;

/** Rehberi olduğun tur yarın kalkıyor → rehberler, akşam 20:00. */
class DepartureReminder extends PanelNotification
{
    protected int $ttl = 43200;

    public int $tourId;

    public string $tour;

    public string $time;

    public int $passengers;

    public ?string $meetingPoint;

    public function __construct(TourDeparture $departure)
    {
        parent::__construct();
        $this->tourId = (int) $departure->getKey();
        $this->tour = (string) $departure->title;
        $this->time = (string) $departure->starts_at?->format('H:i');
        $this->passengers = $departure->seats_taken;
        $this->meetingPoint = $departure->meeting_point;
    }

    public function type(): NotificationType
    {
        return NotificationType::DepartureReminder;
    }

    protected function title(): string
    {
        return 'Yarın turun var · '.$this->time;
    }

    protected function body(): string
    {
        return $this->tour.' · '.$this->passengers.' yolcu'.($this->meetingPoint ? ' · Buluşma: '.$this->meetingPoint : '').'. Yoklama listen hazır.';
    }

    protected function url(): string
    {
        return route('panel.tours.rollcall', $this->tourId);
    }
}
