<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationType;
use Illuminate\Support\Carbon;

/** Siteden gelen talepler 24 saattir "Yeni" listesinde bekliyor → talepleri yöneten personel (tek özet). */
class RequestOverdue extends PanelNotification
{
    public int $count;

    /** Tur adları (kişisel veri değil; kilit ekranında görünebilir). */
    public array $tours;

    public string $oldest;

    /** Yalnız panelde görünen satırlar: "Ad Soyad · Tur". */
    public array $lines;

    /**
     * @param  array<int, string>  $tours
     * @param  array<int, string>  $lines
     */
    public function __construct(int $count, array $tours, Carbon $oldest, array $lines)
    {
        parent::__construct();
        $this->count = $count;
        $this->tours = array_values(array_unique($tours));
        $this->oldest = (string) $oldest->locale('tr')->diffForHumans(['parts' => 1]);
        $this->lines = array_values($lines);
    }

    public function type(): NotificationType
    {
        return NotificationType::RequestOverdue;
    }

    protected function title(): string
    {
        return $this->count === 1 ? 'Talep 24 saattir aranmadı' : $this->count.' talep 24 saattir aranmadı';
    }

    protected function body(): string
    {
        $tours = implode(', ', array_slice($this->tours, 0, 2)).(count($this->tours) > 2 ? '…' : '');

        return ($this->count === 1 ? $tours.' · '.$this->oldest.' geldi.' : $tours.' · en eskisi '.$this->oldest.' geldi.')
            .' Hâlâ "Yeni" listesinde.';
    }

    protected function detail(): ?string
    {
        $more = $this->count - count($this->lines);

        return implode("\n", $this->lines).($more > 0 ? "\n+".$more.' talep daha' : '');
    }

    protected function url(): string
    {
        return route('panel.requests');
    }
}
