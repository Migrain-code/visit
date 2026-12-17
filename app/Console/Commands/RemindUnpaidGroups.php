<?php

namespace App\Console\Commands;

use App\Enums\DepartureStatus;
use App\Enums\Permission;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\User;
use App\Notifications\GroupsUnpaid;
use App\Support\AutomationLog;
use App\Support\Notifications\Notify;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Kalkışı yaklaşan turlarda ödemesi tamamlanmamış grupları bildirir.
 *
 * Her sabah 10:00'da, önümüzdeki 3 gün içinde kalkan turlar için çalışır; aynı tur için
 * günde bir kez. Grupları yöneten personel turun tamamını, grubu giren kayıt personeli
 * yalnız kendi girdiklerini görür. Toplam tutarı girilmemiş gruplar sayılmaz.
 */
class RemindUnpaidGroups extends Command
{
    public const DAYS = 3;

    protected $signature = 'groups:remind-unpaid';

    protected $description = 'Kalkışı yaklaşan turlarda ödemesi eksik grupları bildirir';

    public function handle(): int
    {
        $departures = TourDeparture::query()
            ->whereBetween('starts_at', [now(), now()->addDays(self::DAYS)->endOfDay()])
            ->whereNotIn('status', [DepartureStatus::Cancelled->value, DepartureStatus::Completed->value])
            ->orderBy('starts_at')
            ->get();

        $managers = Notify::withPermission(Permission::GroupsManage);
        $tours = 0;

        foreach ($departures as $departure) {
            $groups = self::unpaidGroups($departure);

            if ($groups->isEmpty() || ! Cache::add('notify:unpaid:'.$departure->getKey().':'.now()->toDateString(), true, now()->addDays(2))) {
                continue;
            }

            $tours++;
            Notify::send($managers, self::notification($departure, $groups));

            $groups->whereNotNull('created_by')->groupBy('created_by')
                ->each(function (Collection $own, $creatorId) use ($departure, $managers) {
                    $creator = User::query()->active()->find($creatorId);

                    if ($creator && $creator->registersGroups() && ! $managers->contains(fn (User $m) => $m->is($creator))) {
                        Notify::send(collect([$creator]), self::notification($departure, $own, own: true));
                    }
                });
        }

        AutomationLog::summary('groups.remind-unpaid', ['departures' => $departures->count(), 'notified' => $tours], changed: $tours > 0);
        $this->info("{$departures->count()} tur, {$tours} tur için ödeme hatırlatması.");

        return self::SUCCESS;
    }

    /** @return Collection<int, TourGroup> */
    public static function unpaidGroups(TourDeparture $departure): Collection
    {
        return $departure->groups()
            ->seatHolding()
            ->whereNotNull('total_price')
            ->whereRaw('total_price - coalesce(paid_amount, 0) > 0.009')
            ->orderBy('id')
            ->get();
    }

    /** @param  Collection<int, TourGroup>  $groups */
    private static function notification(TourDeparture $departure, Collection $groups, bool $own = false): GroupsUnpaid
    {
        return new GroupsUnpaid(
            $departure,
            $groups->count(),
            (float) $groups->sum(fn (TourGroup $g) => (float) $g->balance),
            $groups->take(8)->map(fn (TourGroup $g) => $g->name.' · '.money_label($g->balance).' kaldı')->all(),
            $own,
        );
    }
}
