<?php

namespace App\Support\Site;

/**
 * Sitedeki katılım formunda kişi başına (başvuran + arkadaşları) istenen ek bilgiler.
 * Panelde yolcu kaydında istenen bilgilerin aynısıdır; hangisinin sorulacağı ve zorunlu olup
 * olmadığı Site ayarları → Katılım formu'ndan seçilir. Ad soyad ve başvuranın telefonu her
 * zaman zorunludur. Talep "Gruba dönüştür" ile yolcu kartlarına bu bilgilerle gelir.
 */
final class JoinFields
{
    public const OFF = 'off';

    public const OPTIONAL = 'optional';

    public const REQUIRED = 'required';

    /** Ayardaki seçenekler (Site ayarları). */
    public const MODES = [
        self::REQUIRED => 'Zorunlu',
        self::OPTIONAL => 'İsteğe bağlı',
        self::OFF => 'Sorma',
    ];

    /** @var array<string, array{label: string, default: string}> */
    public const FIELDS = [
        'identity' => ['label' => 'T.C. kimlik no (yabancı uyrukluysa pasaport no)', 'default' => self::REQUIRED],
        'birth_date' => ['label' => 'Doğum tarihi', 'default' => self::REQUIRED],
        'gender' => ['label' => 'Cinsiyet', 'default' => self::REQUIRED],
        'companion_phone' => ['label' => 'Arkadaşlarının telefonu', 'default' => self::OPTIONAL],
    ];

    public static function settingKey(string $field): string
    {
        return 'join_field_'.$field;
    }

    public static function mode(string $field): string
    {
        $default = self::FIELDS[$field]['default'] ?? self::OFF;
        $value = (string) setting(self::settingKey($field), $default);

        return array_key_exists($value, self::MODES) ? $value : $default;
    }

    public static function asks(string $field): bool
    {
        return self::mode($field) !== self::OFF;
    }

    public static function requires(string $field): bool
    {
        return self::mode($field) === self::REQUIRED;
    }

    /** Doğrulama kuralının başı: "required" ya da "nullable". */
    public static function presence(string $field): string
    {
        return self::requires($field) ? 'required' : 'nullable';
    }
}
