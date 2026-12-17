<?php

namespace App\Livewire\Panel;

use App\Support\Notifications\NotificationType;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/** Hesabım: profil, parola, bildirim türleri, abone cihazlar. */
class Account extends PanelPage
{
    public string $name = '';

    public string $phone = '';

    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    /** @var array<string, bool> */
    public array $prefs = [];

    public function mount(): void
    {
        $user = $this->user();
        $this->name = (string) $user->name;
        $this->phone = (string) $user->phone;

        foreach (NotificationType::preferable($user) as $type) {
            $this->prefs[$type->value] = $user->wantsPush($type->value);
        }
    }

    public function saveProfile(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
        ], [], ['name' => 'ad soyad', 'phone' => 'telefon']);

        $this->user()->update(['name' => trim($data['name']), 'phone' => trim((string) $data['phone']) ?: null]);
        $this->toast('Bilgilerin kaydedildi.');
    }

    public function savePassword(): void
    {
        $this->validate([
            'currentPassword' => ['required', 'current_password'],
            'newPassword' => ['required', 'string', 'min:8', 'max:100', 'different:currentPassword', 'same:newPasswordConfirmation'],
        ], [
            'currentPassword.current_password' => 'Mevcut parola yanlış.',
            'newPassword.same' => 'Yeni parolalar aynı değil.',
            'newPassword.different' => 'Yeni parola eskisiyle aynı olamaz.',
        ], ['currentPassword' => 'mevcut parola', 'newPassword' => 'yeni parola']);

        $user = $this->user();
        $user->forceFill(['password' => $this->newPassword])->save();

        $this->reset(['currentPassword', 'newPassword', 'newPasswordConfirmation']);
        $this->toast('Parolan değişti.');
    }

    public function togglePref(string $type): void
    {
        $allowed = array_map(fn (NotificationType $t) => $t->value, NotificationType::preferable($this->user()));
        validator(['type' => $type], ['type' => [Rule::in($allowed)]])->validate();

        $this->prefs[$type] = ! ($this->prefs[$type] ?? true);
        $preferences = (array) $this->user()->notification_preferences;
        $preferences[$type] = $this->prefs[$type];
        $this->user()->forceFill(['notification_preferences' => $preferences])->save();
    }

    public function removeDevice(int $id): void
    {
        $this->user()->pushSubscriptions()->whereKey($id)->delete();
        $this->toast('Cihazın bildirimleri kapatıldı.', 'info');
    }

    public function render()
    {
        $user = $this->user();

        return $this->page('livewire.panel.account', [
            'types' => NotificationType::preferable($user),
            'devices' => $user->pushSubscriptions()->latest('id')->get(),
            'roleLabel' => \App\Support\Panel\StaffRoles::labelFor($user),
        ], 'Hesabım');
    }
}
