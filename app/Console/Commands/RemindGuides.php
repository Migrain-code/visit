<?php

namespace App\Console\Commands;

use App\Models\TourDeparture;
use App\Models\User;
use App\Notifications\DepartureReminder;
use App\Support\AutomationLog;
use App\Support\Notifications\Notify;
use Illuminate\Console\Command;

/**
 * Ertesi gün kalkan turların rehberlerine akşam hatırlatması gönderir.
 *
 * Aynı tur için iki kez gönderilmez: komut aynı akşam yeniden çalışsa da (elle ya da
 * zamanlayıcı tekrar denediğinde) önbellekteki işaret ikinci gönderimi engeller.
 */
class RemindGuides extends Command
{
    protected $signature = 'tours:remind-guides';

    protected $description = 'Yarın kalkan turların rehberlerine hatırlatma bildirimi gönderir';

    public function handle(): int
    {
        $tomorrow = now()->addDay();

        $departures = TourDeparture::query()
            ->withSeatStats()
            ->whereBetween('starts_at', [$tomorrow->copy()->startOfDay(), $tomorrow->copy()->endOfDay()])
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->get();

        $sent = 0;

        foreach ($departures as $departure) {
            if (! cache()->add('notify:reminder:'.$departure->getKey().':'.$departure->starts_at->toDateString(), true, now()->addDays(2))) {
                continue;
            }

            $guides = User::query()->active()->whereKey($departure->guideIds())->get();

            if ($guides->isNotEmpty()) {
                Notify::send($guides, new DepartureReminder($departure));
                $sent += $guides->count();
            }
        }

        AutomationLog::summary('tours.remind-guides', ['departures' => $departures->count(), 'sent' => $sent], changed: $sent > 0);
        $this->info("{$departures->count()} tur, {$sent} rehbere hatırlatma.");

        return self::SUCCESS;
    }
}
