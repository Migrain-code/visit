<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Notifications\NotificationType;
use App\Support\Notifications\Notify;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Panel bildirimlerinin ortak kalıbı.
 *
 * - KUYRUKTA gönderilir ve veritabanı işlemi tamamlandıktan SONRA kuyruğa girer
 *   (afterCommit): geri alınan bir kaydın bildirimi gitmez.
 * - Her zaman paneldeki "Bildirimler" listesine yazılır (database).
 * - Push anahtarları tanımlıysa, kişinin abone olduğu bir cihaz varsa ve bu türü
 *   kapatmadıysa telefona da gider.
 * - Kilit ekranı metni (title/body) KİŞİSEL VERİ içermez; ad gibi ayrıntılar yalnız
 *   panel listesinde görünen "detail" alanındadır.
 */
abstract class PanelNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Push servisi cihaza ulaşamazsa mesajı en çok bu kadar saniye saklar. */
    protected int $ttl = 86400;

    public function __construct()
    {
        $this->afterCommit();
    }

    abstract public function type(): NotificationType;

    /** Kilit ekranı başlığı: kişisel veri yok. */
    abstract protected function title(): string;

    /** Kilit ekranı metni: kişisel veri yok. */
    abstract protected function body(): string;

    /** Bildirime dokununca açılan panel adresi. */
    abstract protected function url(): string;

    /** Yalnız panel listesinde görünen ayrıntı (ad vb. olabilir). */
    protected function detail(): ?string
    {
        return null;
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if ($notifiable instanceof User && Notify::pushConfigured() && $notifiable->wantsPush($this->type()->value)
            && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type()->value,
            'title' => $this->title(),
            'body' => $this->body(),
            'detail' => $this->detail(),
            'url' => $this->url(),
        ];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type()->value;
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title())
            ->body($this->body())
            ->icon(asset('images/brand/icon-192.png'))
            ->badge(asset('images/brand/badge-96.png'))
            ->tag($this->type()->value)
            ->lang('tr')
            ->data(['url' => $this->url(), 'id' => $this->id])
            ->options(['TTL' => $this->ttl, 'urgency' => 'normal']);
    }
}
