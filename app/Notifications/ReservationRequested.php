<?php

namespace App\Notifications;

use App\Models\ReservationRequest;
use App\Support\Notifications\NotificationType;

/** Siteden katılım/iletişim talebi geldi → talepleri yöneten personel. */
class ReservationRequested extends PanelNotification
{
    public string $tour;

    public int $people;

    public string $name;

    public function __construct(ReservationRequest $request)
    {
        parent::__construct();
        $this->tour = $request->departure?->title ?? 'Genel bilgi';
        $this->people = max(1, (int) $request->people_count);
        $this->name = (string) $request->name;
    }

    public function type(): NotificationType
    {
        return NotificationType::RequestReceived;
    }

    protected function title(): string
    {
        return 'Yeni katılım talebi';
    }

    protected function body(): string
    {
        return $this->tour.' · '.$this->people.' kişi. Aranmayı bekliyor.';
    }

    protected function detail(): ?string
    {
        return $this->name;
    }

    protected function url(): string
    {
        return route('panel.requests');
    }
}
