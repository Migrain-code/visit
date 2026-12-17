<?php

namespace App\Livewire\Panel\Staff;

use App\Enums\Permission;
use App\Livewire\Panel\PanelPage;
use App\Models\User;
use App\Support\Panel\StaffRoles;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

/**
 * Personel ekle / düzenle: hesap bilgileri + "ne yapabilsin?" (hazır rol ya da
 * tek tek yetki). Süper yöneticiyi yalnız süper yönetici düzenler; kimse
 * kendi hesabını kapatamaz ya da kendi süper yöneticiliğini kaldıramaz.
 */
class Form extends PanelPage
{
    #[Locked]
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $title = '';

    public string $password = '';

    public bool $isSuperAdmin = false;

    /** @var array<int, string> */
    public array $permissions = [];

    public function mount(?User $user = null): void
    {
        if ($user?->exists) {
            $this->authorize('viewAny', User::class);
            $this->authorize('update', $user);
            $this->userId = $user->id;
            $this->name = (string) $user->name;
            $this->email = (string) $user->email;
            $this->phone = (string) $user->phone;
            $this->title = (string) $user->title;
            $this->isSuperAdmin = $user->isSuperAdmin();
            $this->permissions = array_values(array_intersect((array) $user->permissions, Permission::values()));
        } else {
            $this->authorize('create', User::class);
            $this->permissions = StaffRoles::presets()['kayit']['permissions'];
        }
    }

    private function target(): ?User
    {
        return $this->userId ? User::query()->findOrFail($this->userId) : null;
    }

    public function pickPreset(string $key): void
    {
        $preset = StaffRoles::presets()[$key] ?? null;

        if ($preset) {
            $this->permissions = $preset['permissions'];
        }
    }

    public function togglePermission(string $value): void
    {
        if (! in_array($value, Permission::values(), true)) {
            return;
        }

        $this->permissions = in_array($value, $this->permissions, true)
            ? array_values(array_diff($this->permissions, [$value]))
            : [...$this->permissions, $value];
    }

    public function save()
    {
        $user = $this->target();
        $this->authorize($user ? 'update' : 'create', $user ?? User::class);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($this->userId)],
            'phone' => ['nullable', 'string', 'max:30'],
            'title' => ['nullable', 'string', 'max:100'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'max:100'],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(Permission::values())],
        ], [], ['name' => 'ad soyad', 'email' => 'e-posta', 'phone' => 'telefon', 'title' => 'görev', 'password' => 'parola']);

        $me = $this->user();
        $user ??= new User(['is_active' => true]);

        $user->fill([
            'name' => trim($data['name']),
            'email' => mb_strtolower(trim($data['email'])),
            'phone' => trim((string) $data['phone']) ?: null,
            'title' => trim((string) $data['title']) ?: null,
            'permissions' => array_values(array_unique($data['permissions'])),
        ]);

        // Süper yöneticilik yalnız süper yönetici tarafından ve kendisi dışındakilere verilir/alınır.
        if ($me->isSuperAdmin() && ! $user->is($me)) {
            $user->is_super_admin = $this->isSuperAdmin;
        }

        if (filled($data['password'])) {
            $user->password = $data['password'];
        }

        $creating = ! $user->exists;
        $user->save();

        $this->flash($creating ? $user->name.' eklendi. Giriş bilgisini kendisine ilet.' : 'Kaydedildi.');

        return $this->redirectRoute('panel.staff', navigate: false);
    }

    public function toggleActive(): void
    {
        $user = $this->target();
        abort_unless($user && ! $user->is($this->user()), 403);
        $this->authorize('update', $user);

        $user->update(['is_active' => ! $user->is_active]);
        $this->toast($user->is_active ? 'Hesap açıldı.' : 'Hesap kapatıldı; panele giremez, bildirimleri durdu.', $user->is_active ? 'ok' : 'info');
    }

    public function render()
    {
        $user = $this->target();
        $preset = StaffRoles::presetFor($this->permissions);

        return $this->page('livewire.panel.staff.form', [
            'target' => $user,
            'isMe' => $user?->is($this->user()) ?? false,
            'presets' => StaffRoles::presets(),
            'sections' => StaffRoles::sections(),
            'current' => $preset,
            'roleName' => $this->isSuperAdmin ? 'Süper yönetici' : ($preset ? StaffRoles::presets()[$preset]['name'] : 'Özel yetkiler'),
            'canSuper' => $this->user()->isSuperAdmin() && ! ($user?->is($this->user()) ?? false),
        ], $user ? $user->name : 'Personel ekle', ['hideTabs' => true]);
    }
}
