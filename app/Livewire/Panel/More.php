<?php

namespace App\Livewire\Panel;

use App\Models\JobApplication;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Support\Panel\StaffRoles;

/** "Daha fazla": kısayollar, ekip özeti, uygulama/bildirim kartları, çıkış. */
class More extends PanelPage
{
    public function render()
    {
        $user = $this->user();
        $shortcuts = [];

        if ($user->managesRequests()) {
            $shortcuts[] = ['Talepler', 'msg', route('panel.requests'), ReservationRequest::query()->where('status', ReservationRequest::STATUS_NEW)->count(), 'info'];
            $shortcuts[] = ['İş başvuruları', 'clipboard', route('panel.applications'), JobApplication::query()->where('status', JobApplication::STATUS_NEW)->count(), null];
        }

        if ($user->seesPassengers() || $user->registersGroups()) {
            $shortcuts[] = [$user->seesPassengers() ? 'Gruplar' : 'Gruplarım', 'users', route('panel.groups'), 0, null];
        }

        if ($user->seesVehicles()) {
            $shortcuts[] = ['Araç filosu', 'bus', route('panel.fleet'), 0, null];
        }

        if ($user->viewsReports()) {
            $shortcuts[] = ['Komisyonlar', 'percent', route('panel.commissions'), 0, null];
        }

        $shortcuts[] = ['Kazancım', 'cash', route('panel.earnings'), 0, null];
        $shortcuts[] = [$user->isSuperAdmin() ? 'Kayıt linkleri' : 'Linklerim', 'link', route('panel.links'), 0, null];

        if ($user->managesSettings()) {
            $shortcuts[] = ['Site ayarları', 'sliders', route('panel.settings'), 0, null];
        }

        $shortcuts[] = ['Bildirimler', 'bell', route('panel.notifications'), $user->unreadNotifications()->count(), 'danger'];

        return $this->page('livewire.panel.more', [
            'shortcuts' => $shortcuts,
            'team' => $user->managesUsers() ? User::query()->active()->orderByDesc('is_super_admin')->ordered()->limit(5)->get() : collect(),
            'teamCount' => $user->managesUsers() ? User::query()->active()->count() : 0,
            'roleLabel' => fn (User $u) => StaffRoles::labelFor($u),
        ], 'Daha fazla');
    }
}
