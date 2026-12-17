<?php

namespace App\Console\Commands;

use App\Enums\Permission;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Notifications\RequestOverdue;
use App\Support\AutomationLog;
use App\Support\Notifications\Notify;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * 24 saattir "Yeni" listesinde bekleyen (kimsenin aramadığı) talepleri bildirir.
 *
 * Saat başı çalışır (09:00–21:00); her talep için YALNIZ BİR KEZ haber verilir ve aynı
 * saatte gecikmeye düşen talepler tek bildirimde toplanır. 30 günden eski talepler
 * artık takip edilmez.
 */
class RemindOverdueRequests extends Command
{
    public const HOURS = 24;

    protected $signature = 'requests:remind-overdue';

    protected $description = '24 saattir aranmamış katılım taleplerini talepleri yöneten personele bildirir';

    public function handle(): int
    {
        $requests = ReservationRequest::query()
            ->with('departure:id,title')
            ->where('status', ReservationRequest::STATUS_NEW)
            ->where('created_at', '<=', now()->subHours(self::HOURS))
            ->where('created_at', '>=', now()->subDays(30))
            ->orderBy('created_at')
            ->get()
            ->filter(fn (ReservationRequest $r) => Cache::add('notify:overdue:'.$r->getKey(), true, now()->addDays(31)))
            ->values();

        if ($requests->isEmpty()) {
            AutomationLog::summary('requests.remind-overdue', ['requests' => 0], reasons: ['none_overdue']);
            $this->info('Gecikmiş talep yok.');

            return self::SUCCESS;
        }

        $managers = Notify::withPermission(Permission::RequestsManage);
        Notify::send($managers, self::notification($requests));

        // Talebi yönetemeyen ama talep kendisine atanmış personel: yalnız kendi talepleri.
        $requests->whereNotNull('assigned_to')->groupBy('assigned_to')
            ->each(function (Collection $own, $userId) use ($managers) {
                $user = User::query()->active()->find($userId);

                if ($user && ! $managers->contains(fn (User $m) => $m->is($user))) {
                    Notify::send(collect([$user]), self::notification($own));
                }
            });

        AutomationLog::summary('requests.remind-overdue', ['requests' => $requests->count(), 'staff' => $managers->count()], changed: true);
        $this->info($requests->count().' gecikmiş talep bildirildi.');

        return self::SUCCESS;
    }

    /** @param  Collection<int, ReservationRequest>  $requests */
    private static function notification(Collection $requests): RequestOverdue
    {
        $requests = $requests->sortBy('created_at')->values();

        return new RequestOverdue(
            $requests->count(),
            $requests->map(fn (ReservationRequest $r) => $r->departure?->title ?? 'Genel bilgi')->all(),
            $requests->first()->created_at,
            $requests->take(6)->map(fn (ReservationRequest $r) => $r->name.' · '.($r->departure?->title ?? 'Genel bilgi')
                .' · '.max(1, (int) $r->people_count).' kişi')->all(),
        );
    }
}
