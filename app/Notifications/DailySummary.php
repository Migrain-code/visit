<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationType;

/**
 * Yöneticiye sabah özeti. Kilit ekranında yalnız sayılar; tur adları, tutarlar ve
 * satır satır döküm panel listesindedir.
 */
class DailySummary extends PanelNotification
{
    /** @param  array<string, mixed>  $stats  App\Console\Commands\SendDailySummary::collect() */
    public function __construct(public array $stats)
    {
        parent::__construct();
    }

    public function type(): NotificationType
    {
        return NotificationType::DailySummary;
    }

    protected function title(): string
    {
        return 'Günlük özet';
    }

    protected function body(): string
    {
        $s = $this->stats;
        $parts = [];

        $parts[] = 'Dün '.$s['requests'].' talep, '.$s['groups'].' grup ('.$s['passengers'].' yolcu).';

        if ($s['waiting_requests'] > 0) {
            $parts[] = $s['waiting_requests'].' talep aranmayı bekliyor.';
        }

        if ($s['week_tours'] > 0) {
            $parts[] = 'Bu hafta '.$s['week_tours'].' tur'.($s['week_empty'] !== null ? ', '.$s['week_empty'].' boş koltuk' : '').'.';
        }

        return implode(' ', $parts);
    }

    protected function detail(): ?string
    {
        $s = $this->stats;
        $lines = [];

        $yesterday = 'Dün: '.$s['requests'].' talep · '.$s['groups'].' grup · '.$s['passengers'].' yolcu';
        $lines[] = $yesterday.($s['applications'] > 0 ? ' · '.$s['applications'].' iş başvurusu' : '');

        $pending = array_filter([
            $s['waiting_requests'] > 0 ? $s['waiting_requests'].' talep aranmadı' : null,
            $s['week_waiting'] > 0 ? $s['week_waiting'].' yolcu araçsız' : null,
            $s['unpaid_groups'] > 0 ? $s['unpaid_groups'].' grubun ödemesi eksik ('.money_label($s['unpaid_amount']).')' : null,
        ]);

        if ($pending !== []) {
            $lines[] = 'Bekleyen: '.implode(' · ', $pending);
        }

        if ($s['today'] !== []) {
            $lines[] = 'Bugün kalkan: '.implode(', ', $s['today']);
        }

        if ($s['week'] !== []) {
            $lines[] = 'Bu hafta: '.implode(', ', $s['week']);
        }

        return implode("\n", $lines);
    }

    protected function url(): string
    {
        return route('panel.home');
    }
}
