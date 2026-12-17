<?php

namespace App\Console\Commands;

use App\Enums\DepartureStatus;
use App\Enums\Permission;
use App\Models\JobApplication;
use App\Models\ReservationRequest;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Notifications\DailySummary;
use App\Support\AutomationLog;
use App\Support\Notifications\Notify;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Raporları gören yöneticilere sabah özeti: dün ne oldu, ne bekliyor, bu hafta hangi
 * turlar var. Söylenecek bir şey yoksa (dün hareket yok, bekleyen iş yok, yaklaşan tur
 * yok) gönderilmez. Günde bir kez.
 */
class SendDailySummary extends Command
{
    protected $signature = 'reports:daily-summary {--force : Bugün gönderilmiş olsa da yeniden gönder}';

    protected $description = 'Yöneticilere günlük özet bildirimi gönderir';

    public function handle(): int
    {
        $stats = self::collect();

        if (self::isQuiet($stats)) {
            AutomationLog::summary('reports.daily-summary', reasons: ['quiet_day']);
            $this->info('Özetlenecek bir şey yok, gönderilmedi.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! Cache::add('notify:daily:'.now()->toDateString(), true, now()->addDays(2))) {
            $this->info('Bugünün özeti zaten gönderildi.');

            return self::SUCCESS;
        }

        $users = Notify::withPermission(Permission::ReportsView);
        Notify::send($users, new DailySummary($stats));

        AutomationLog::summary('reports.daily-summary', ['sent' => $users->count()], changed: $users->isNotEmpty());
        $this->info($users->count().' yöneticiye günlük özet gönderildi.');

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    public static function collect(): array
    {
        $yesterday = [now()->subDay()->startOfDay(), now()->subDay()->endOfDay()];

        $newGroups = TourGroup::query()->seatHolding()->whereBetween('created_at', $yesterday);

        $week = TourDeparture::query()
            ->withSeatStats()
            ->whereBetween('starts_at', [now()->startOfDay(), now()->addDays(7)->endOfDay()])
            ->whereNotIn('status', [DepartureStatus::Cancelled->value, DepartureStatus::Completed->value])
            ->orderBy('starts_at')
            ->get();

        $unpaid = TourGroup::query()
            ->seatHolding()
            ->whereIn('tour_departure_id', $week->pluck('id'))
            ->whereNotNull('total_price')
            ->whereRaw('total_price - coalesce(paid_amount, 0) > 0.009')
            ->get(['id', 'total_price', 'paid_amount']);

        $withLimit = $week->filter(fn (TourDeparture $t) => $t->sale_limit !== null);
        $today = $week->filter(fn (TourDeparture $t) => $t->starts_at->isToday());

        return [
            'requests' => ReservationRequest::query()->whereBetween('created_at', $yesterday)->count(),
            'applications' => JobApplication::query()->whereBetween('created_at', $yesterday)->count(),
            'groups' => (clone $newGroups)->count(),
            'passengers' => (int) (clone $newGroups)->sum('passenger_count'),
            'waiting_requests' => ReservationRequest::query()->where('status', ReservationRequest::STATUS_NEW)->count(),
            'week_tours' => $week->count(),
            'week_empty' => $withLimit->isEmpty() ? null : (int) $withLimit->sum('seats_left'),
            'week_waiting' => (int) $week->sum('unassigned_passengers'),
            'unpaid_groups' => $unpaid->count(),
            'unpaid_amount' => (float) $unpaid->sum(fn (TourGroup $g) => (float) $g->balance),
            'today' => $today->take(4)->map(fn (TourDeparture $t) => $t->title.' '.$t->starts_at->format('H:i'))->values()->all(),
            'week' => $week->reject(fn (TourDeparture $t) => $t->starts_at->isToday())->take(5)
                ->map(fn (TourDeparture $t) => $t->title.' '.$t->starts_at->translatedFormat('j M')
                    .match (true) {
                        $t->sale_limit === null => ' ('.$t->seats_taken.' yolcu)',
                        $t->seats_left === 0 => ' (dolu)',
                        default => ' ('.$t->seats_left.' boş)',
                    })->values()->all(),
        ];
    }

    /** @param  array<string, mixed>  $stats */
    public static function isQuiet(array $stats): bool
    {
        return $stats['requests'] + $stats['applications'] + $stats['groups'] + $stats['waiting_requests'] + $stats['week_tours'] === 0;
    }
}
