<?php

namespace App\Notifications;

use App\Models\ReservationRequest;
use App\Support\Notifications\NotificationType;

/**
 * Talep takip etmesi için bir personele verildi → o personel. Personelin kayıt linkinden
 * gelen talep kendiliğinden linki oluşturana verilir; metni buna göre değişir.
 */
class RequestAssigned extends PanelNotification
{
    public string $tour;

    public int $people;

    public string $name;

    public ?string $note;

    public bool $fromLink = false;

    public function __construct(ReservationRequest $request)
    {
        parent::__construct();
        $this->tour = $request->departure?->title ?? 'Genel bilgi';
        $this->people = max(1, (int) $request->people_count);
        $this->name = (string) $request->name;
        $this->note = $request->assignment_note;
        $this->fromLink = $request->referral_link_id !== null && (int) $request->referred_by === (int) $request->assigned_to;
    }

    public function type(): NotificationType
    {
        return NotificationType::RequestAssigned;
    }

    protected function title(): string
    {
        return $this->fromLink ? 'Linkinden yeni kayıt geldi' : 'Sana bir talep verildi';
    }

    protected function body(): string
    {
        return $this->tour.' · '.$this->people.' kişi. Arayıp kaydı alabilirsin.';
    }

    protected function detail(): ?string
    {
        return trim($this->name.($this->note ? ' · '.$this->note : ''));
    }

    protected function url(): string
    {
        return route('panel.requests', ['durum' => 'bana']);
    }
}
