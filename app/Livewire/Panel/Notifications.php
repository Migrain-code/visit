<?php

namespace App\Livewire\Panel;

use App\Support\Notifications\NotificationType;

/** Bildirimler listesi: dokununca okundu olur ve ilgili ekran açılır. */
class Notifications extends PanelPage
{
    public int $limit = 30;

    public function open(string $id)
    {
        $notification = $this->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return $this->redirect(self::safePath($notification->data['url'] ?? null), navigate: false);
    }

    public function markAllRead(): void
    {
        $this->user()->unreadNotifications()->update(['read_at' => now()]);
        $this->toast('Hepsi okundu.');
    }

    public function clearRead(): void
    {
        $this->user()->readNotifications()->delete();
        $this->toast('Okunanlar silindi.', 'info');
    }

    public function more(): void
    {
        $this->limit = min(300, $this->limit + 30);
    }

    /** Yalnız bu sitenin panel adresine gider (açık yönlendirme olmasın). */
    public static function safePath(?string $url): string
    {
        $path = (string) parse_url((string) $url, PHP_URL_PATH);
        $query = (string) parse_url((string) $url, PHP_URL_QUERY);

        $inPanel = $path === '/panel' || str_starts_with($path, '/panel/');

        if (! $inPanel || str_contains($path, '..') || str_contains($path, '//') || str_contains($path, '\\')) {
            return route('panel.notifications');
        }

        return url($path).($query !== '' ? '?'.$query : '');
    }

    public function render()
    {
        $user = $this->user();
        $items = $user->notifications()->latest()->limit($this->limit)->get();

        return $this->page('livewire.panel.notifications', [
            'items' => $items,
            'total' => $user->notifications()->count(),
            'unread' => $user->unreadNotifications()->count(),
            'iconFor' => fn (?string $type) => NotificationType::tryFrom((string) $type)?->icon() ?? 'bell',
        ], 'Bildirimler');
    }
}
