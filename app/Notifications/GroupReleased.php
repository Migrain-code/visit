<?php

namespace App\Notifications;

use App\Models\TourGroup;
use App\Support\Notifications\NotificationType;

/** Grup büyüdü ve bulunduğu araca sığmadığı için araçtan çıktı → araç atayan personel. */
class GroupReleased extends PanelNotification
{
    public int $tourId;

    public string $tour;

    public string $group;

    public int $size;

    public function __construct(TourGroup $group)
    {
        parent::__construct();
        $this->tourId = (int) $group->tour_departure_id;
        $this->tour = (string) $group->departure?->title;
        $this->group = (string) $group->name;
        $this->size = (int) $group->passenger_count;
    }

    public function type(): NotificationType
    {
        return NotificationType::GroupReleased;
    }

    protected function title(): string
    {
        return 'Bir grup araçtan çıktı';
    }

    protected function body(): string
    {
        return $this->tour.' · '.$this->group.' ('.$this->size.' kişi) aracına artık sığmıyor. Yeniden yerleştirilmeli.';
    }

    protected function url(): string
    {
        return route('panel.tours.vehicles', $this->tourId);
    }
}
