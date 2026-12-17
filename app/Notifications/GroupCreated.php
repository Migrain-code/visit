<?php

namespace App\Notifications;

use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Support\Notifications\NotificationType;

/** Bir personel tura grup kaydı girdi → grupları yöneten personel. */
class GroupCreated extends PanelNotification
{
    public int $groupId;

    public string $tour;

    public int $passengers;

    public int $taken;

    public ?int $limit;

    public string $group;

    public string $by;

    public bool $fromRequest;

    public function __construct(TourGroup $group, TourDeparture $departure, ?string $by)
    {
        parent::__construct();
        $this->groupId = (int) $group->getKey();
        $this->tour = (string) $departure->title;
        $this->passengers = (int) $group->passenger_count;
        $this->taken = (int) $departure->seats_taken;
        $this->limit = $departure->sale_limit !== null ? (int) $departure->sale_limit : null;
        $this->group = (string) $group->name;
        $this->by = (string) $by;
        $this->fromRequest = filled($group->reservation_request_id);
    }

    public function type(): NotificationType
    {
        return NotificationType::GroupCreated;
    }

    protected function title(): string
    {
        return 'Yeni grup kaydı';
    }

    protected function body(): string
    {
        return $this->tour.' · '.$this->passengers.' yolcu eklendi. '
            .($this->limit ? 'Tur '.$this->taken.'/'.$this->limit.' dolu.' : 'Turda '.$this->taken.' yolcu.');
    }

    /** Grup adı bir kişinin adı olabilir: yalnız panelde. */
    protected function detail(): ?string
    {
        return $this->group.' · '.$this->passengers.' yolcu'
            .($this->by !== '' ? ' · '.$this->by.' girdi' : '')
            .($this->fromRequest ? ' · talepten' : '')
            ."\n".$this->tour.' · '.($this->limit ? $this->taken.'/'.$this->limit.' dolu' : $this->taken.' yolcu');
    }

    protected function url(): string
    {
        return route('panel.groups.edit', $this->groupId);
    }
}
