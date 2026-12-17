<?php

namespace App\Support\Panel;

use App\Enums\Permission as P;
use App\Models\User;

/**
 * Personel yetki düzenleyicisindeki hazır roller ve gruplu yetki listesi.
 * Rol veritabanında tutulmaz: hazır rol, kutuları bir kerede işaretler.
 */
final class StaffRoles
{
    /** @return array<string, array{name: string, hint: string, permissions: array<int, string>}> */
    public static function presets(): array
    {
        return [
            'rehber' => ['name' => 'Rehber', 'hint' => 'Yalnız rehberi olduğu tur', 'permissions' => []],
            'kayit' => ['name' => 'Kayıt personeli', 'hint' => 'Yolcu ekler, kendi gruplarını görür', 'permissions' => [P::GroupsCreate->value]],
            'operasyon' => ['name' => 'Operasyon', 'hint' => 'Tur, araç ve gruplar', 'permissions' => [
                P::ToursManage->value, P::VehiclesManage->value, P::AllocationManage->value,
                P::GroupsCreate->value, P::GroupsManage->value, P::RequestsManage->value,
            ]],
            'yonetici' => ['name' => 'Yönetici', 'hint' => 'Her şey, para dahil', 'permissions' => P::values()],
        ];
    }

    /** @return array<string, array<int, array{value: string, label: string, desc: string}>> */
    public static function sections(): array
    {
        $item = fn (P $p, string $label, string $desc) => ['value' => $p->value, 'label' => $label, 'desc' => $desc];

        return [
            'Turlar ve araçlar' => [
                $item(P::ToursManage, 'Tur aç ve düzenle', 'Tarih, fiyat, görsel, sıra'),
                $item(P::VehiclesManage, 'Araç filosu', 'Plaka, koltuk, şoför bilgisi'),
                $item(P::AllocationManage, 'Araç ata ve yerleştir', 'Gruplar araçlara dağıtılır, taşınır'),
            ],
            'Yolcular' => [
                $item(P::GroupsCreate, 'Yolcu ekle', 'Yalnız kendi girdiği grupları görür'),
                $item(P::GroupsManage, 'Tüm grupları yönet', 'Herkesin grubunu düzenler, siler'),
            ],
            'Para' => [
                $item(P::CommissionsManage, 'Komisyon yaz', 'Tur sayfasında personele tutar girer'),
                $item(P::ReportsView, 'Kasa ve raporlar', 'Herkesin kazancını görür'),
            ],
            'Yönetim' => [
                $item(P::RequestsManage, 'Talepler ve başvurular', 'Siteden gelen formlar'),
                $item(P::UsersManage, 'Personel yönetimi', 'Hesap açar, yetki verir'),
                $item(P::SettingsManage, 'Site ayarları', 'Metinler, görseller, iletişim'),
            ],
        ];
    }

    /** İşaretli kutular bir hazır role denk geliyorsa onun anahtarı. */
    public static function presetFor(array $permissions): ?string
    {
        $permissions = array_values(array_unique($permissions));
        sort($permissions);

        foreach (self::presets() as $key => $preset) {
            $expected = $preset['permissions'];
            sort($expected);

            if ($expected === $permissions) {
                return $key;
            }
        }

        return null;
    }

    /** "Süper yönetici" / "Kayıt personeli" / "Özel yetkiler (3)" */
    public static function labelFor(User $user): string
    {
        if ($user->isSuperAdmin()) {
            return 'Süper yönetici';
        }

        $permissions = (array) $user->permissions;
        $key = self::presetFor($permissions);

        return $key ? self::presets()[$key]['name'] : 'Özel yetkiler ('.count($permissions).')';
    }
}
