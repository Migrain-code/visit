<?php

namespace App\Livewire\Panel;

use App\Models\JobApplication;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;

/** İş başvuruları: durum, not, özgeçmiş indirme. */
class Applications extends PanelPage
{
    #[Url(as: 'durum', history: false)]
    public string $tab = 'acik';

    #[Url(as: 'acik', history: false)]
    public ?int $openId = null;

    public string $note = '';

    public function mount(): void
    {
        $this->authorize('viewAny', JobApplication::class);
    }

    public function toggle(int $id): void
    {
        $this->openId = $this->openId === $id ? null : $id;
        $this->note = $this->openId ? (string) JobApplication::query()->find($id)?->admin_notes : '';
    }

    public function setStatus(int $id, string $status): void
    {
        $application = JobApplication::query()->findOrFail($id);
        $this->authorize('update', $application);
        validator(['status' => $status], ['status' => [Rule::in(array_keys(JobApplication::STATUSES))]])->validate();
        $application->update(['status' => $status]);
        $this->toast($application->name.': '.$application->status_label);
    }

    public function saveNote(int $id): void
    {
        $application = JobApplication::query()->findOrFail($id);
        $this->authorize('update', $application);
        $this->validate(['note' => ['nullable', 'string', 'max:2000']], [], ['note' => 'not']);
        $application->update(['admin_notes' => trim($this->note) ?: null]);
        $this->toast('Not kaydedildi.');
    }

    public function delete(int $id): void
    {
        $application = JobApplication::query()->findOrFail($id);
        $this->authorize('delete', $application);

        if ($application->cv_path) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($application->cv_path);
        }

        $application->delete();
        $this->openId = null;
        $this->toast('Başvuru silindi.', 'info');
    }

    public function render()
    {
        $open = [JobApplication::STATUS_NEW, JobApplication::STATUS_REVIEWING, JobApplication::STATUS_INTERVIEW];
        $query = JobApplication::query();
        $applications = ($this->tab === 'kapali'
            ? $query->whereNotIn('status', $open)
            : $query->whereIn('status', $open))->latest()->limit(80)->get();

        return $this->page('livewire.panel.applications', [
            'applications' => $applications,
            'openCount' => JobApplication::query()->whereIn('status', $open)->count(),
            'closedCount' => JobApplication::query()->whereNotIn('status', $open)->count(),
            'statuses' => JobApplication::STATUSES,
            'canDelete' => $this->user()->can('deleteAny', JobApplication::class),
        ], 'İş başvuruları');
    }
}
