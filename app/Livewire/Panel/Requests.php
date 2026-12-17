<?php

namespace App\Livewire\Panel;

use App\Models\ReservationRequest;
use App\Models\TourGroup;
use App\Models\User;
use App\Support\Notifications\Notify;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Katılım talepleri: siteden gelen formlar. Ara · Yaz · Gruba dönüştür.
 * Talepleri yöneten hepsini görür; yalnız atanan personel kendi taleplerini.
 */
class Requests extends PanelPage
{
    #[Url(as: 'durum', history: false)]
    public string $tab = 'yeni';

    public bool $assignOpen = false;

    public ?int $assignId = null;

    public string $assignTo = '';

    public string $assignNote = '';

    public bool $noteOpen = false;

    public ?int $noteId = null;

    public string $adminNote = '';

    public function mount(): void
    {
        $user = $this->user();
        abort_unless($user->managesRequests() || $user->assignedRequests()->exists(), 403);

        if (! $user->managesRequests()) {
            $this->tab = in_array($this->tab, ['bana', 'kayit'], true) ? $this->tab : 'bana';
        }
    }

    private function base(): Builder
    {
        $query = ReservationRequest::query();

        if (! $this->user()->managesRequests()) {
            $query->where('assigned_to', $this->user()->getKey());
        }

        return $query;
    }

    private function forTab(string $tab): Builder
    {
        return match ($tab) {
            'arandi' => $this->base()->where('status', ReservationRequest::STATUS_CONTACTED),
            'kayit' => $this->base()->where('status', ReservationRequest::STATUS_RESERVED),
            'iptal' => $this->base()->where('status', ReservationRequest::STATUS_CANCELLED),
            'bana' => $this->base()->where('assigned_to', $this->user()->getKey())
                ->whereIn('status', [ReservationRequest::STATUS_NEW, ReservationRequest::STATUS_CONTACTED]),
            default => $this->base()->where('status', ReservationRequest::STATUS_NEW),
        };
    }

    private function findRequest(int $id): ReservationRequest
    {
        return $this->base()->findOrFail($id);
    }

    public function markContacted(int $id): void
    {
        $request = $this->findRequest($id);
        $this->authorizeUpdate($request);
        $request->update(['status' => ReservationRequest::STATUS_CONTACTED]);
        $this->toast($request->name.' "Arandı" listesine geçti.');
    }

    public function markCancelled(int $id): void
    {
        $request = $this->findRequest($id);
        $this->authorizeUpdate($request);
        $request->update(['status' => ReservationRequest::STATUS_CANCELLED]);
        $this->toast('Talep kapatıldı.', 'info');
    }

    public function reopen(int $id): void
    {
        $request = $this->findRequest($id);
        $this->authorizeUpdate($request);
        $request->update(['status' => ReservationRequest::STATUS_NEW]);
        $this->toast('Talep yeniden açıldı.');
    }

    /** Talebi yöneten ya da talep kendisine atanmış olan durumunu değiştirebilir. */
    private function authorizeUpdate(ReservationRequest $request): void
    {
        abort_unless(
            $this->user()->can('update', $request) || (int) $request->assigned_to === (int) $this->user()->getKey(),
            403
        );
    }

    public function openAssign(int $id): void
    {
        $request = $this->findRequest($id);
        $this->authorize('assign', $request);
        $this->assignId = $request->id;
        $this->assignTo = (string) ($request->assigned_to ?? '');
        $this->assignNote = (string) $request->assignment_note;
        $this->resetValidation();
        $this->assignOpen = true;
    }

    public function saveAssign(): void
    {
        $request = $this->findRequest((int) $this->assignId);
        $this->authorize('assign', $request);

        $this->validate([
            'assignTo' => ['required', 'exists:users,id'],
            'assignNote' => ['nullable', 'string', 'max:500'],
        ], [], ['assignTo' => 'personel', 'assignNote' => 'not']);

        $staff = User::query()->active()->findOrFail((int) $this->assignTo);
        $changed = (int) $request->assigned_to !== (int) $staff->id;
        $request->assignTo($staff, $this->user(), trim($this->assignNote) ?: null);

        if ($changed) {
            Notify::requestAssigned($request->fresh(), $this->user());
        }

        $this->assignOpen = false;
        $this->toast($request->name.' → '.$staff->name);
    }

    public function openNote(int $id): void
    {
        $request = $this->findRequest($id);
        $this->authorizeUpdate($request);
        $this->noteId = $request->id;
        $this->adminNote = (string) $request->admin_notes;
        $this->noteOpen = true;
    }

    public function saveNote(): void
    {
        $request = $this->findRequest((int) $this->noteId);
        $this->authorizeUpdate($request);
        $this->validate(['adminNote' => ['nullable', 'string', 'max:2000']], [], ['adminNote' => 'not']);
        $request->update(['admin_notes' => trim($this->adminNote) ?: null]);
        $this->noteOpen = false;
        $this->toast('Not kaydedildi.');
    }

    public function render()
    {
        $user = $this->user();
        $tabs = $user->managesRequests()
            ? ['yeni' => 'Yeni', 'arandi' => 'Arandı', 'kayit' => 'Kayıt oldu']
            : ['bana' => 'Bana atanan', 'kayit' => 'Kayıt oldu'];

        $counts = collect(array_keys($tabs))->mapWithKeys(fn ($key) => [$key => $this->forTab($key)->count()]);

        $requests = $this->forTab(array_key_exists($this->tab, $tabs) || $this->tab === 'iptal' || $this->tab === 'bana' ? $this->tab : array_key_first($tabs))
            ->with(['departure' => fn ($q) => $q->withSeatStats(), 'assignee:id,name', 'referrer:id,name', 'group:id,reservation_request_id,name,tour_departure_id,created_by'])
            ->latest()
            ->limit(60)
            ->get();

        return $this->page('livewire.panel.requests', [
            'tabs' => $tabs,
            'counts' => $counts,
            'requests' => $requests,
            'cancelledCount' => $user->managesRequests() ? $this->forTab('iptal')->count() : 0,
            'mineCount' => $user->managesRequests() ? $this->forTab('bana')->count() : 0,
            'canCreateGroup' => $user->can('create', TourGroup::class),
            'canAssign' => $user->assignsRequests(),
            'staff' => $this->assignOpen ? User::query()->active()->ordered()->withCount(['assignedRequests as open_requests' => fn ($q) => $q->whereIn('status', [ReservationRequest::STATUS_NEW, ReservationRequest::STATUS_CONTACTED])])->get(['id', 'name']) : collect(),
        ], 'Talepler');
    }
}
