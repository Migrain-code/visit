<?php

namespace App\Models;

use App\Enums\Permission;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * Personel hesabı.
 *
 * Yetki, kişi başına işaretlenen bir listedir (permissions); süper yönetici her şeyi
 * yapar. Yetkisi olmayan bir hesap panele girer, yalnız rehberi olduğu turları ve
 * kendi kazancını görür.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'is_super_admin', 'permissions', 'notification_preferences',
        'title', 'phone', 'whatsapp', 'photo', 'bio',
        'is_active', 'show_on_site', 'sort_order',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = [
        'is_super_admin' => false,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'permissions' => 'array',
            'notification_preferences' => 'array',
            'is_active' => 'boolean',
            'show_on_site' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Hesabı kapatılan ya da silinen personelin telefonuna artık bildirim gitmez.
        static::updated(function (self $user) {
            if ($user->wasChanged('is_active') && ! $user->is_active) {
                $user->pushSubscriptions()->delete();
            }
        });

        static::deleting(function (self $user) {
            $user->pushSubscriptions()->delete();
            $user->notifications()->delete();
        });
    }

    // ---------- Yetkiler ----------

    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    public function hasPermission(Permission|string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $value = $permission instanceof Permission ? $permission->value : $permission;

        return in_array($value, (array) $this->permissions, true);
    }

    /** @param  array<int, Permission|string>  $permissions */
    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    public function managesTours(): bool
    {
        return $this->hasPermission(Permission::ToursManage);
    }

    public function managesVehicles(): bool
    {
        return $this->hasPermission(Permission::VehiclesManage);
    }

    /** Tura araç atar, grupları araçlara dağıtır, taşır. */
    public function managesOperations(): bool
    {
        return $this->hasPermission(Permission::AllocationManage);
    }

    /** Grup ve yolcu kaydı girebilir mi? */
    public function registersGroups(): bool
    {
        return $this->hasAnyPermission([Permission::GroupsCreate, Permission::GroupsManage]);
    }

    /** Herkesin girdiği grupları düzenleyip silebilir mi? */
    public function managesGroups(): bool
    {
        return $this->hasPermission(Permission::GroupsManage);
    }

    /**
     * BÜTÜN turların yolcu verisini (ad, TC, telefon) görebilir mi?
     * Yalnız yolcu ekleyen personel ve rehber göremez: onlar kendi girdikleri gruplarla
     * rehberi oldukları turları görür (sorgu kapsamları: scopeVisibleTo).
     */
    public function seesPassengers(): bool
    {
        return $this->hasAnyPermission(Permission::passengerAccess());
    }

    /** Araç filosunu görebilir mi? */
    public function seesVehicles(): bool
    {
        return $this->hasAnyPermission([Permission::VehiclesManage, Permission::AllocationManage, Permission::ReportsView]);
    }

    public function managesRequests(): bool
    {
        return $this->hasPermission(Permission::RequestsManage);
    }

    /** Talepleri personele atayabilir mi? */
    public function assignsRequests(): bool
    {
        return $this->managesRequests();
    }

    public function managesCommissions(): bool
    {
        return $this->hasPermission(Permission::CommissionsManage);
    }

    public function viewsReports(): bool
    {
        return $this->hasPermission(Permission::ReportsView);
    }

    public function managesUsers(): bool
    {
        return $this->hasPermission(Permission::UsersManage);
    }

    public function managesSettings(): bool
    {
        return $this->hasPermission(Permission::SettingsManage);
    }

    /** Sınırlı hesap (rehber ya da yalnız yolcu ekleyen): yalnız rehberi olduğu turları görür. */
    public function isGuideOnly(): bool
    {
        return ! $this->isSuperAdmin() && ! $this->seesPassengers();
    }

    /** Tur menüsü: bütün turları gören ya da en az bir turun rehberi olan. */
    public function seesTourList(): bool
    {
        return $this->seesPassengers() || TourDeparture::query()->visibleTo($this)->exists();
    }

    /** Turun rehberi mi (turun kendisinde ya da araçlarından birinde)? */
    public function isGuideOf(TourDeparture $departure): bool
    {
        if ((int) $departure->guide_id === (int) $this->getKey()) {
            return true;
        }

        return $departure->vehicles()->where('guide_id', $this->getKey())->exists();
    }

    /**
     * Yönetici görünümü mü (Pano, Turlar, Kasa, Daha fazla)? Değilse personel görünümü
     * (Ana sayfa, Gruplarım, Turum, Kazancım). Bütün yolcu verisini gören ya da talepleri,
     * personeli, ayarları yöneten hesap yönetici görünümünü kullanır.
     */
    public function usesAdminPanel(): bool
    {
        return $this->seesPassengers() || $this->managesRequests() || $this->managesUsers()
            || $this->managesSettings() || $this->managesVehicles();
    }

    // ---------- Bildirim tercihleri ----------

    /** Bu bildirim türü telefona (push) gelsin mi? Varsayılan: evet. */
    public function wantsPush(string $type): bool
    {
        $preferences = (array) $this->notification_preferences;

        return ($preferences[$type] ?? true) !== false;
    }

    // ---------- İlişkiler ----------

    public function assignedRequests(): HasMany
    {
        return $this->hasMany(ReservationRequest::class, 'assigned_to');
    }

    public function guidedDepartures(): HasMany
    {
        return $this->hasMany(TourDeparture::class, 'guide_id');
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(TourCommission::class);
    }

    // ---------- Kapsamlar ----------

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Web sitesinde gösterilecek personel. */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('show_on_site', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    // ---------- Görünüm yardımcıları ----------

    /** "Süper yönetici" / "3 yetki" / "Yetki yok" */
    public function getRoleLabelAttribute(): string
    {
        if ($this->isSuperAdmin()) {
            return 'Süper yönetici';
        }

        $count = count((array) $this->permissions);

        return $count === 0 ? 'Yetki yok' : $count.' yetki';
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo ? media_url($this->photo) : null;
    }

    /** Baş harfler — fotoğraf yoksa avatar yerine. */
    public function getInitialsAttribute(): string
    {
        return collect(preg_split('/\s+/u', trim((string) $this->name)))
            ->filter()
            ->take(2)
            ->map(fn ($part) => \App\Support\TurkishText::upper(mb_substr($part, 0, 1)))
            ->implode('');
    }

    public function getWhatsappNumberAttribute(): ?string
    {
        $value = $this->whatsapp ?: $this->phone;

        return $value ? ltrim(phone_digits($value), '+') : null;
    }
}
