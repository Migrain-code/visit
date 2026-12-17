<?php

namespace App\Support\Notifications;

use App\Enums\Permission;
use App\Models\DepartureVehicle;
use App\Models\JobApplication;
use App\Models\ReservationRequest;
use App\Models\TourCommission;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\User;
use App\Notifications\CommissionWritten;
use App\Notifications\GroupCreated;
use App\Notifications\GroupReleased;
use App\Notifications\GroupsPlaced;
use App\Notifications\GuideAssigned;
use App\Notifications\JobApplied;
use App\Notifications\PanelNotification;
use App\Notifications\PassengersWaiting;
use App\Notifications\RequestAssigned;
use App\Notifications\ReservationRequested;
use App\Notifications\TourFilled;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Bildirimlerin TEK giriş noktası: kime ne gideceği burada belirlenir.
 *
 * Kural: işlemi yapan kişiye kendi yaptığı iş bildirilmez (except). Bildirim
 * gönderilemezse (kuyruk tablosu yok vb.) asıl iş yarıda kalmaz; hata günlüğe yazılır.
 */
final class Notify
{
    /** VAPID anahtarları tanımlı mı? Değilse yalnız panel listesine yazılır. */
    public static function pushConfigured(): bool
    {
        return filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key'));
    }

    public static function reservationRequested(ReservationRequest $request): void
    {
        // Linkle geldiyse linkin sahibine ayrıca "linkinden kayıt geldi" gider; iki kez gitmesin.
        $referrer = $request->referred_by ? $request->referrer()->first() : null;

        self::send(self::withPermission(Permission::RequestsManage, $referrer), new ReservationRequested($request));

        if ($referrer) {
            self::requestAssigned($request);
        }
    }

    public static function jobApplied(JobApplication $application): void
    {
        self::send(self::withPermission(Permission::RequestsManage), new JobApplied($application));
    }

    public static function requestAssigned(ReservationRequest $request, ?User $by = null): void
    {
        $assignee = $request->assignee()->first();

        if ($assignee && $assignee->is_active && ! $assignee->is($by)) {
            self::send(collect([$assignee]), new RequestAssigned($request));
        }
    }

    /** Tura ya da araca yeni rehber yazıldı. */
    public static function guideAssigned(TourDeparture $departure, int|string|null $guideId, ?DepartureVehicle $vehicle = null, ?User $by = null): void
    {
        $guide = $guideId ? User::query()->active()->find($guideId) : null;

        if ($guide && ! $guide->is($by)) {
            self::send(collect([$guide]), new GuideAssigned($departure, $vehicle?->name));
        }
    }

    public static function passengersWaiting(TourDeparture $departure, int $waiting): void
    {
        // Saat başı çalışan görev aynı tur için yarım günde bir kez haber verir.
        if (! Cache::add('notify:waiting:'.$departure->getKey(), true, now()->addHours(12))) {
            return;
        }

        self::send(self::withPermission(Permission::AllocationManage), new PassengersWaiting($departure, $waiting));
    }

    public static function groupReleased(TourGroup $group, ?User $by = null): void
    {
        self::send(self::withPermission(Permission::AllocationManage, $by), new GroupReleased($group));
    }

    /**
     * Dağıtımdan sonra: aracı yeni belli olan grupları, grubu giren personele tek özetle bildirir.
     *
     * @param  array<int, int|null>  $before  grup kimliği => önceki araç kimliği
     */
    public static function groupsPlaced(TourDeparture $departure, array $before, ?User $by = null): void
    {
        $vehicles = $departure->vehicles()->get()->keyBy('id');
        $order = $vehicles->keys()->flip();

        $departure->groups()
            ->whereNotNull('departure_vehicle_id')
            ->whereNotNull('created_by')
            ->get()
            ->filter(fn (TourGroup $g) => array_key_exists($g->getKey(), $before) && (int) $before[$g->getKey()] !== (int) $g->departure_vehicle_id)
            ->groupBy('created_by')
            ->each(function (Collection $groups, $creatorId) use ($departure, $vehicles, $order, $by) {
                $creator = User::query()->active()->find($creatorId);

                // Bütün grupları zaten gören (yönetici) personele değil, kendi grubunu takip edene.
                if (! $creator || $creator->is($by) || $creator->seesPassengers()) {
                    return;
                }

                $lines = $groups->map(fn (TourGroup $g) => $g->name.' → '.(($order[$g->departure_vehicle_id] ?? 0) + 1).'. araç'
                    .(($v = $vehicles[$g->departure_vehicle_id] ?? null)?->plate ? ' ('.$v->plate.')' : ''))->all();

                self::send(collect([$creator]), new GroupsPlaced($departure, $lines));
            });
    }

    /** Yeni grup kaydı → grupları yöneten personel (kaydı giren hariç). */
    public static function groupCreated(TourGroup $group, ?User $by = null): void
    {
        $group = $group->fresh();
        $departure = $group ? TourDeparture::query()->withSeatStats()->find($group->tour_departure_id) : null;

        if (! $group || ! $departure || ! $group->status->holdsSeats()) {
            return;
        }

        $creator = $by ?? $group->creator()->first();

        self::send(self::withPermission(Permission::GroupsManage, $by), new GroupCreated($group, $departure, $creator?->name));
    }

    /** Grup kaydından sonra: tur yeni dolduysa ya da kontenjan aşıldıysa. */
    public static function seatChange(TourDeparture $departure, ?int $leftBefore, ?User $by = null): void
    {
        $departure = TourDeparture::query()->withSeatStats()->find($departure->getKey());

        if (! $departure || $departure->sale_limit === null) {
            return;
        }

        $overflow = $departure->seats_taken > $departure->sale_limit;
        $justFilled = $departure->seats_left === 0 && ($leftBefore === null || $leftBefore > 0);

        if ($overflow || $justFilled) {
            self::send(self::withPermission(Permission::ToursManage, $by), new TourFilled($departure));
        }
    }

    public static function commissionWritten(TourCommission $commission, ?User $by = null): void
    {
        $user = $commission->user()->first();

        if ($user && $user->is_active && ! $user->is($by)) {
            self::send(collect([$user]), new CommissionWritten($commission));
        }
    }

    /**
     * Yetkisi olan aktif personel. Ekip küçük olduğu için yetki listesi PHP'de süzülür
     * (json sorgusu MySQL ve SQLite'ta farklı yazılırdı).
     *
     * @return Collection<int, User>
     */
    public static function withPermission(Permission $permission, ?User $except = null): Collection
    {
        return User::query()->active()->get()
            ->filter(fn (User $u) => $u->hasPermission($permission))
            ->reject(fn (User $u) => $except && $u->is($except))
            ->values();
    }

    /** @param  Collection<int, User>  $users */
    public static function send(Collection $users, PanelNotification $notification): void
    {
        if ($users->isEmpty()) {
            return;
        }

        try {
            Notification::send($users, $notification);
        } catch (Throwable $e) {
            Log::warning('Bildirim gönderilemedi: '.$e->getMessage(), ['type' => $notification->type()->value]);
        }
    }
}
