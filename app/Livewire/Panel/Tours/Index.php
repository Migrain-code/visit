<?php

namespace App\Livewire\Panel\Tours;

use App\Enums\DepartureStatus;
use App\Livewire\Panel\PanelPage;
use App\Models\TourDeparture;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/** Turlar: yaklaşan / geçmiş / iptal; "Sitedeki sıra" ile ana sayfa sırası. */
class Index extends PanelPage
{
    #[Url(as: 'liste', history: false)]
    public string $filter = 'yaklasan';

    public function mount(): void
    {
        abort_unless($this->user()->seesPassengers(), 403);
    }

    public function move(int $id, int $direction): void
    {
        $this->authorize('reorder', TourDeparture::class);

        $tours = TourDeparture::query()->bookable()->ordered()->get(['id', 'sort_order'])->values();
        $index = $tours->search(fn ($t) => $t->id === $id);
        $target = $index === false ? false : $index + ($direction < 0 ? -1 : 1);

        if ($index === false || $target < 0 || $target >= $tours->count()) {
            return;
        }

        $ids = $tours->pluck('id')->all();
        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

        DB::transaction(function () use ($ids) {
            foreach ($ids as $position => $tourId) {
                TourDeparture::query()->whereKey($tourId)->update(['sort_order' => $position + 1]);
            }
        });
    }

    /**
     * Ana sayfadaki "öne çıkan tur" (hero kartı). Tek tur sabitlenir; başka tur sabitlenince
     * öncekinin işareti kalkar, aynı tura yeniden basınca kaldırılır.
     */
    public function pin(int $id): void
    {
        $this->authorize('reorder', TourDeparture::class);

        $tour = TourDeparture::query()->findOrFail($id);

        if (! $tour->toggleFeatured()) {
            $this->toast('Sabitleme kaldırıldı. Ana sayfada sıradaki tur görünür.');

            return;
        }

        $visible = TourDeparture::query()->bookable()->whereKey($tour->getKey())->exists();

        $this->toast($visible
            ? $tour->title.' sabitlendi: ana sayfada öne çıkan tur.'
            : $tour->title.' sabitlendi; sitede görünür olunca ana sayfada öne çıkar.', $visible ? 'ok' : 'warn');
    }

    public function render()
    {
        $query = TourDeparture::query()->withSeatStats()->withCount('vehicles');

        $tours = match ($this->filter) {
            'gecmis' => $query->where('starts_at', '<', now()->startOfDay())->where('status', '!=', DepartureStatus::Cancelled->value)->orderByDesc('starts_at')->limit(40)->get(),
            'iptal' => $query->where('status', DepartureStatus::Cancelled->value)->orderByDesc('starts_at')->limit(40)->get(),
            'sira' => $query->bookable()->ordered()->get(),
            default => $query->upcoming()->where('status', '!=', DepartureStatus::Cancelled->value)->orderByDesc('is_featured')->orderBy('starts_at')->get(),
        };

        return $this->page('livewire.panel.tours.index', [
            'tours' => $tours,
            'canReorder' => $this->user()->can('reorder', TourDeparture::class),
        ], 'Turlar');
    }
}
