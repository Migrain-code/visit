<?php

namespace App\Notifications;

use App\Models\JobApplication;
use App\Support\Notifications\NotificationType;

/** Ekibe katıl formundan başvuru geldi → talepleri yöneten personel. */
class JobApplied extends PanelNotification
{
    public ?string $position;

    public string $name;

    public function __construct(JobApplication $application)
    {
        parent::__construct();
        $this->position = $application->position;
        $this->name = (string) $application->name;
    }

    public function type(): NotificationType
    {
        return NotificationType::ApplicationReceived;
    }

    protected function title(): string
    {
        return 'Yeni iş başvurusu';
    }

    protected function body(): string
    {
        return $this->position ? 'Görev: '.$this->position.'.' : 'Ekibe katılmak isteyen biri başvurdu.';
    }

    protected function detail(): ?string
    {
        return $this->name;
    }

    protected function url(): string
    {
        return route('panel.applications');
    }
}
