<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationType;

/** "Deneme bildirimi gönder" düğmesi: cihazın bildirim alabildiğini gösterir. */
class TestNotification extends PanelNotification
{
    protected int $ttl = 600;

    public function type(): NotificationType
    {
        return NotificationType::Test;
    }

    /** Deneme, tür tercihinden bağımsız olarak telefona da gider. */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (\App\Support\Notifications\Notify::pushConfigured() && method_exists($notifiable, 'pushSubscriptions') && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = \NotificationChannels\WebPush\WebPushChannel::class;
        }

        return $channels;
    }

    protected function title(): string
    {
        return 'Bildirimler açık';
    }

    protected function body(): string
    {
        return 'Bu cihaza panel bildirimleri gelecek.';
    }

    protected function url(): string
    {
        return route('panel.notifications');
    }
}
