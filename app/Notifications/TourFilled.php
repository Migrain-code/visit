<?php

namespace App\Notifications;

use App\Models\TourDeparture;
use App\Support\Notifications\NotificationType;

/** Turun boş koltuğu bitti ya da kontenjan aşıldı → tur yöneten personel. */
class TourFilled extends PanelNotification
{
    public int $tourId;

    public string $tour;

    public int $taken;

    public int $limit;

    public function __construct(TourDeparture $departure)
    {
        parent::__construct();
        $this->tourId = (int) $departure->getKey();
        $this->tour = (string) $departure->title;
        $this->taken = $departure->seats_taken;
        $this->limit = (int) $departure->sale_limit;
    }

    public function type(): NotificationType
    {
        return NotificationType::TourFilled;
    }

    protected function title(): string
    {
        return $this->taken > $this->limit ? 'Kontenjan aşıldı' : 'Tur doldu';
    }

    protected function body(): string
    {
        return $this->taken > $this->limit
            ? $this->tour.' · '.$this->taken.' yolcu, kapasite '.$this->limit.'. Araç eklenmeli ya da kontenjan artırılmalı.'
            : $this->tour.' · '.$this->taken.'/'.$this->limit.' koltuk doldu. Sitede "Doldu" görünüyor.';
    }

    protected function url(): string
    {
        return route('panel.tours.show', $this->tourId);
    }
}
