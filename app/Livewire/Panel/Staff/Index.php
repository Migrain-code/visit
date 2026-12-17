<?php

namespace App\Livewire\Panel\Staff;

use App\Livewire\Panel\PanelPage;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\Panel\StaffRoles;

/** Ekip listesi. */
class Index extends PanelPage
{
    public bool $showInactive = false;

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function render()
    {
        $users = User::query()
            ->when(! $this->showInactive, fn ($q) => $q->where('is_active', true))
            ->orderByDesc('is_super_admin')->ordered()
            ->get();

        // Yaklaşan turlarda rehberlik: "Ayder rehberi"
        $guiding = [];
        TourDeparture::query()->upcoming()->where('status', '!=', 'cancelled')->orderBy('starts_at')
            ->with('vehicles:id,tour_departure_id,guide_id')->get(['id', 'title', 'guide_id', 'starts_at'])
            ->each(function (TourDeparture $tour) use (&$guiding) {
                foreach (collect([$tour->guide_id])->merge($tour->vehicles->pluck('guide_id'))->filter()->unique() as $id) {
                    $guiding[$id] ??= $tour->title;
                }
            });

        return $this->page('livewire.panel.staff.index', [
            'users' => $users,
            'guiding' => $guiding,
            'inactiveCount' => User::query()->where('is_active', false)->count(),
            'roleLabel' => fn (User $u) => StaffRoles::labelFor($u),
        ], 'Personel');
    }
}
