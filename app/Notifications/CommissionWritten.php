<?php

namespace App\Notifications;

use App\Models\TourCommission;
use App\Support\Notifications\NotificationType;

/** Bir tur için personele komisyon yazıldı ya da değişti → o personel. */
class CommissionWritten extends PanelNotification
{
    public string $tour;

    public string $amount;

    public function __construct(TourCommission $commission)
    {
        parent::__construct();
        $this->tour = (string) $commission->departure?->title;
        $this->amount = money_label((float) $commission->amount);
    }

    public function type(): NotificationType
    {
        return NotificationType::CommissionWritten;
    }

    protected function title(): string
    {
        return 'Kazancına ekleme var';
    }

    protected function body(): string
    {
        return $this->tour.' turu için adına komisyon yazıldı. Kazancım\'dan bakabilirsin.';
    }

    protected function detail(): ?string
    {
        return $this->amount;
    }

    protected function url(): string
    {
        return route('panel.earnings');
    }
}
