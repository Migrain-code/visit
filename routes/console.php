<?php

use App\Models\CommandRun;
use App\Models\VehiclePosition;
use App\Support\Console\InProcess;

/*
|--------------------------------------------------------------------------
| Zamanlanmış görevler
|--------------------------------------------------------------------------
| Sunucuda tek bir cron satırı yeterlidir:
|   * * * * * cd /proje/yolu && php artisan schedule:run >> /dev/null 2>&1
|
| Görevler Schedule::command() ile DEĞİL InProcess::command() ile eklenir: hosting
| proc_open'ı kapatıyor ve Schedule::command() ayrı süreç başlatamadığı için hiç
| çalışmıyor. Ayrıntı: App\Support\Console\InProcess.
|
| Hepsi withoutOverlapping: uzun süren bir tur, bir sonrakiyle çakışmasın.
*/

/*
 * Nabız: panel bu damgaya bakarak cron'un ve kuyruk işçisinin çalıştığını gösterir.
 * Terminal erişimi olmayan sunucuda bunu görmenin başka yolu yok.
 */
InProcess::command('system:heartbeat')->everyMinute()->withoutOverlapping();

// Panelden çalıştırılan komutların 30 günden, araç konumlarının 2 günden eski kayıtları silinir.
InProcess::command('model:prune', ['--model' => [CommandRun::class, VehiclePosition::class]])->dailyAt('00:30')->withoutOverlapping();

/*
 * Tur zamanı yaklaşan turlarda araçsız kalan grupları boş koltuklara yerleştirir.
 * Yerleşmiş gruplara dokunmaz; gruplar bölünmez. Saat başı koşar ki son anda gelen
 * kayıtlar da kalkıştan önce bir araca yerleşsin.
 */
InProcess::command('tours:allocate-upcoming')->hourly()->withoutOverlapping();

/*
 * Rehberlere kalkıştan önceki akşam hatırlatma bildirimi.
 */
InProcess::command('tours:remind-guides')->dailyAt('20:00')->withoutOverlapping();

/*
 * 24 saattir aranmamış katılım talepleri (talep başına bir kez). Gece bildirim
 * gitmesin diye yalnız 09:00–21:00 arası; gece gecikmeye düşen talep sabah 09:00'da bildirilir.
 */
InProcess::command('requests:remind-overdue')->hourly()->between('9:00', '21:00')->withoutOverlapping();

// Kalkışa 3 gün kala ödemesi eksik gruplar (tur başına günde bir kez).
InProcess::command('groups:remind-unpaid')->dailyAt('10:00')->withoutOverlapping();

// Yöneticiye sabah özeti: dün ne oldu, ne bekliyor, bu haftanın turları.
InProcess::command('reports:daily-summary')->dailyAt('08:30')->withoutOverlapping();

// Ana sayfadaki Instagram bandı: son gönderiler (anahtar girilmemişse hiçbir şey yapmaz).
InProcess::command('instagram:sync')->hourlyAt(17)->withoutOverlapping();

/*
 * Kuyruk (bildirimler) için yedek işçi: sunucuda ayrı "queue:work" cron satırı
 * kurulmamış olsa da bildirimler dakikada bir gönderilir. Kuyruk boşsa hemen çıkar.
 * Listenin SONUNDA durur: aynı dakikadaki diğer görevleri bekletmesin.
 */
InProcess::command('queue:work', ['--stop-when-empty' => true, '--max-time' => 45, '--tries' => 3])->everyMinute()->withoutOverlapping();
