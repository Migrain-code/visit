<?php

namespace App\Support\Panel;

use App\Models\TourDeparture;
use App\Models\User;

/**
 * Panel menüsü: telefondaki alt sekmeler ve masaüstündeki yan menü.
 *
 * İki görünüm vardır:
 * - Yönetici: Pano · Turlar · (+) · Kasa · Daha fazla
 * - Personel/rehber: Ana sayfa · Gruplarım · (+) · Turum · Kazancım (kayıt linkleri Kazancım'dan açılır)
 * Kişinin yetkisi olmayan sekme hiç görünmez; (+) yalnız yolcu ekleyebilenlerde.
 */
final class Navigation
{
    /** @return array<int, array{key: string, label: string, icon: string, route: string, active: array<int, string>, plus?: bool}> */
    public static function tabs(User $user): array
    {
        $tabs = [];

        if ($user->usesAdminPanel()) {
            $tabs[] = self::item('home', 'Pano', 'grid', 'panel.home', ['panel.home']);

            if ($user->seesPassengers()) {
                $tabs[] = self::item('tours', 'Turlar', 'calendar', 'panel.tours', ['panel.tours*']);
            } elseif ($user->managesRequests()) {
                $tabs[] = self::item('requests', 'Talepler', 'msg', 'panel.requests', ['panel.requests']);
            }

            if ($user->registersGroups()) {
                $tabs[] = self::plus();
            }

            if ($user->viewsReports()) {
                $tabs[] = self::item('cash', 'Kasa', 'wallet', 'panel.cash', ['panel.cash', 'panel.commissions']);
            } else {
                $tabs[] = self::item('groups', 'Gruplar', 'users', 'panel.groups', ['panel.groups*']);
            }

            $tabs[] = self::item('more', 'Daha fazla', 'dots', 'panel.more', [
                'panel.more', 'panel.requests', 'panel.applications', 'panel.staff*', 'panel.fleet', 'panel.settings', 'panel.system',
                'panel.notifications', 'panel.account', 'panel.earnings', 'panel.links', 'panel.groups*',
            ]);

            return self::dedupeActive($tabs);
        }

        $tabs[] = self::item('home', 'Ana sayfa', 'home', 'panel.home', ['panel.home']);

        if ($user->registersGroups()) {
            $tabs[] = self::item('groups', 'Gruplarım', 'users', 'panel.groups', ['panel.groups', 'panel.groups.edit']);
            $tabs[] = self::plus();
        }

        $tabs[] = self::item('my-tour', 'Turum', 'bus', 'panel.my-tour', ['panel.my-tour', 'panel.tours.rollcall', 'panel.tours.show']);
        $tabs[] = self::item('earnings', 'Kazancım', 'wallet', 'panel.earnings', ['panel.earnings', 'panel.links']);

        if (! $user->registersGroups()) {
            $tabs[] = self::item('account', 'Hesabım', 'user', 'panel.account', ['panel.account', 'panel.notifications']);
        }

        return self::dedupeActive($tabs);
    }

    /**
     * Masaüstü yan menüsü (gruplu).
     *
     * @return array<string, array<int, array{key: string, label: string, icon: string, route: string, active: array<int, string>, badge?: int}>>
     */
    public static function sidebar(User $user): array
    {
        $ops = [self::item('home', $user->usesAdminPanel() ? 'Pano' : 'Ana sayfa', $user->usesAdminPanel() ? 'grid' : 'home', 'panel.home', ['panel.home'])];

        if ($user->seesPassengers()) {
            $ops[] = self::item('tours', 'Turlar', 'calendar', 'panel.tours', ['panel.tours*']);
        }

        if ($user->registersGroups()) {
            $ops[] = self::item('create', 'Yolcu ekle', 'user-plus', 'panel.groups.create', ['panel.groups.create']);
            $ops[] = self::item('groups', $user->seesPassengers() ? 'Gruplar' : 'Gruplarım', 'users', 'panel.groups', ['panel.groups', 'panel.groups.edit']);
        }

        if (! $user->seesPassengers() && self::guidesAny($user)) {
            $ops[] = self::item('my-tour', 'Turum', 'bus', 'panel.my-tour', ['panel.my-tour', 'panel.tours.rollcall']);
        }

        if ($user->managesRequests()) {
            $ops[] = self::item('requests', 'Talepler', 'msg', 'panel.requests', ['panel.requests']);
            $ops[] = self::item('applications', 'İş başvuruları', 'briefcase', 'panel.applications', ['panel.applications']);
        } elseif (self::hasAssignedRequests($user)) {
            $ops[] = self::item('requests', 'Taleplerim', 'msg', 'panel.requests', ['panel.requests']);
        }

        $money = [];

        if ($user->viewsReports()) {
            $money[] = self::item('cash', 'Kasa', 'wallet', 'panel.cash', ['panel.cash']);
            $money[] = self::item('commissions', 'Komisyonlar', 'percent', 'panel.commissions', ['panel.commissions']);
        }

        $money[] = self::item('earnings', 'Kazancım', 'cash', 'panel.earnings', ['panel.earnings']);
        $money[] = self::item('links', $user->isSuperAdmin() ? 'Kayıt linkleri' : 'Linklerim', 'link', 'panel.links', ['panel.links']);

        $admin = [];

        if ($user->managesUsers()) {
            $admin[] = self::item('staff', 'Personel', 'user', 'panel.staff', ['panel.staff*']);
        }

        if ($user->seesVehicles()) {
            $admin[] = self::item('fleet', 'Araç filosu', 'bus', 'panel.fleet', ['panel.fleet']);
        }

        if ($user->managesSettings()) {
            $admin[] = self::item('settings', 'Site ayarları', 'sliders', 'panel.settings', ['panel.settings']);
            $admin[] = self::item('system', 'Sistem komutları', 'settings', 'panel.system', ['panel.system']);
        }

        return array_filter([
            'Operasyon' => $ops,
            'Para' => $money,
            'Yönetim' => $admin,
        ]);
    }

    /** Talepleri yönetmeyen personele atanmış açık talep var mı? */
    public static function hasAssignedRequests(User $user): bool
    {
        return $user->assignedRequests()
            ->whereIn('status', [\App\Models\ReservationRequest::STATUS_NEW, \App\Models\ReservationRequest::STATUS_CONTACTED])
            ->exists();
    }

    /** Personelin rehberi olduğu bir tur var mı (Turum sekmesi)? */
    public static function guidesAny(User $user): bool
    {
        return TourDeparture::query()
            ->where(fn ($q) => $q->where('guide_id', $user->getKey())
                ->orWhereHas('vehicles', fn ($v) => $v->where('guide_id', $user->getKey())))
            ->exists();
    }

    private static function item(string $key, string $label, string $icon, string $route, array $active): array
    {
        return compact('key', 'label', 'icon', 'route', 'active');
    }

    private static function plus(): array
    {
        return ['key' => 'plus', 'label' => 'Yolcu ekle', 'icon' => 'plus', 'route' => 'panel.groups.create', 'active' => ['panel.groups.create'], 'plus' => true];
    }

    /** Bir rota iki sekmeye uyuyorsa yalnız ilki "etkin" görünür. */
    private static function dedupeActive(array $tabs): array
    {
        $current = request()->route()?->getName();
        $claimed = false;

        foreach ($tabs as &$tab) {
            $tab['is_active'] = ! $claimed && $current !== null && request()->routeIs(...$tab['active']);
            $claimed = $claimed || $tab['is_active'];
        }

        return $tabs;
    }
}
