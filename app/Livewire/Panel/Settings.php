<?php

namespace App\Livewire\Panel;

use App\Models\Setting;
use App\Services\Instagram\InstagramFeed;
use App\Services\Media\WebpConverter;
use App\Support\Site\JoinFields;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

/** Site ayarları: marka/iletişim, ana sayfa, operasyon, katılım formu, SEO. Ayarlar anahtar-değer olarak tutulur. */
class Settings extends PanelPage
{
    use WithFileUploads;

    #[Url(as: 'bolum', history: false)]
    public string $tab = 'marka';

    /** @var array<string, string|null> */
    public array $data = [];

    public $logoUpload = null;

    public $heroUpload = null;

    /**
     * Bölüm → alanlar. type: text|email|url|textarea|number|image
     *
     * @return array<string, array{label: string, fields: array<string, array<string, mixed>>}>
     */
    public static function schema(): array
    {
        $features = [];
        foreach (range(1, 4) as $i) {
            $features["feature_{$i}_title"] = ['label' => "Madde {$i} başlık", 'max' => 40, 'half' => true];
            $features["feature_{$i}_text"] = ['label' => "Madde {$i} açıklama", 'max' => 60, 'half' => true];
        }

        // Sitedeki katılım formunda kişi başına istenen bilgiler (JoinFields).
        $join = [];
        foreach (JoinFields::FIELDS as $field => $definition) {
            $join[JoinFields::settingKey($field)] = [
                'label' => $definition['label'], 'type' => 'select', 'options' => JoinFields::MODES, 'default' => $definition['default'],
                'help' => $field === 'identity'
                    ? 'Sitedeki katılım formunda başvurandan ve eklediği her arkadaştan istenir; "Gruba dönüştür" deyince yolcu kartlarına dolar. Ad soyad ve başvuranın telefonu her zaman zorunludur.'
                    : null,
            ];
        }

        return [
            'marka' => ['label' => 'Marka', 'fields' => [
                'site_name' => ['label' => 'Site adı', 'max' => 60, 'required' => true, 'placeholder' => 'RTEÜ Geziyor'],
                'site_tagline' => ['label' => 'Slogan', 'max' => 80, 'placeholder' => 'Keşfet · Tanış · Yaşa'],
                'logo' => ['label' => 'Logo', 'type' => 'image', 'help' => 'Boşsa varsayılan logo kullanılır.'],
                'phone' => ['label' => 'Telefon', 'max' => 30, 'type' => 'tel', 'half' => true, 'help' => '"Ara" düğmelerinde kullanılır.'],
                'whatsapp' => ['label' => 'WhatsApp', 'max' => 30, 'type' => 'tel', 'half' => true, 'placeholder' => '905xxxxxxxxx', 'help' => 'Ülke koduyla, boşluksuz.'],
                'email' => ['label' => 'E-posta', 'max' => 150, 'type' => 'email'],
                'notification_email' => ['label' => 'Bildirim e-postası', 'max' => 150, 'type' => 'email', 'help' => 'Yeni talep ve başvurular bu adrese de e-postayla gider.'],
                'instagram_handle' => ['label' => 'Instagram kullanıcı adı', 'max' => 60, 'half' => true, 'placeholder' => 'rteugeziyor'],
                'instagram_url' => ['label' => 'Instagram adresi', 'max' => 255, 'type' => 'url', 'half' => true],
                InstagramFeed::TOKEN => ['label' => 'Instagram erişim anahtarı (gönderiler otomatik gelsin)', 'type' => 'secret', 'max' => 1000, 'super' => true,
                    'help' => 'Ana sayfadaki Instagram bandına hesabın son gönderileri saat başı kendiliğinden gelir. Hesap İşletme ya da İçerik üreticisi hesabı olmalı. Anahtar: developers.facebook.com → Uygulamalarım → uygulamanız → Instagram → "API setup with Instagram business login" → hesabın yanında "Generate token". 60 gün geçerlidir; site haftada bir kendisi yeniler. Boşsa bantta tur görselleri görünür. Yalnız süper yönetici değiştirir.'],
                'address' => ['label' => 'Adres', 'max' => 200],
                'whatsapp_message' => ['label' => 'WhatsApp hazır mesajı', 'type' => 'textarea', 'max' => 500, 'help' => '{tur} yazan yere turun adı gelir.'],
            ]],
            'anasayfa' => ['label' => 'Ana sayfa', 'fields' => [
                'hero_image' => ['label' => 'Üst görsel', 'type' => 'image'],
                'hero_title' => ['label' => 'Başlık', 'max' => 60, 'required' => true, 'half' => true, 'placeholder' => 'Bu Haftanın'],
                'hero_highlight' => ['label' => 'Vurgulu kelime', 'max' => 40, 'half' => true, 'placeholder' => 'Rotaları'],
                'hero_subtitle' => ['label' => 'Alt metin', 'max' => 150],
                'hero_cta_text' => ['label' => 'Düğme yazısı', 'max' => 40, 'half' => true],
                'hero_note' => ['label' => 'Köşe notu', 'max' => 60, 'half' => true],
                'tours_title' => ['label' => 'Tur bölümü başlığı', 'max' => 60, 'placeholder' => 'Haftalık Turlar'],
                'tours_empty_text' => ['label' => 'Tur yokken metin', 'max' => 200],
            ] + $features + [
                'footer_text' => ['label' => 'Alt bilgi metni', 'type' => 'textarea', 'max' => 300, 'placeholder' => 'Rize çıkışlı öğrenci gezileri. Her hafta sonu yeni bir rota.'],
                'footer_short' => ['label' => 'Alt satır (masaüstü)', 'max' => 120],
                'kvkk_text' => ['label' => 'KVKK kısa metni (formların altında)', 'type' => 'textarea', 'max' => 1500, 'help' => 'Boşsa varsayılan aydınlatma metni gösterilir.'],
            ]],
            'operasyon' => ['label' => 'Operasyon', 'fields' => [
                'pickup_points' => ['label' => 'Biniş noktaları', 'type' => 'textarea', 'max' => 1000, 'help' => 'Her satıra bir nokta. Yolcu eklerken ve sitedeki katılım formunda seçilir.'],
                'auto_allocate_hours' => ['label' => 'Otomatik yerleştirme (kalkışa kaç saat kala)', 'type' => 'number', 'min' => 0, 'max' => 720, 'placeholder' => '48', 'help' => 'Araçsız gruplar bu süre kala boş koltuklara kendiliğinden yerleşir. 0 = kapalı.'],
                'referral_link_hours' => ['label' => 'Kayıt linki süresi (saat)', 'type' => 'number', 'min' => 1, 'max' => \App\Models\ReferralLink::MAX_HOURS, 'placeholder' => (string) \App\Models\ReferralLink::DEFAULT_HOURS, 'super' => true, 'help' => 'Personelin oluşturduğu kayıt linki bu kadar saat geçerlidir (tur kalkınca da biter). Örnek: 6 = 6 saat, 24 = 1 gün, 72 = 3 gün, 168 = 1 hafta. Değiştirince bütün linklere uygulanır. Yalnız süper yönetici değiştirir.'],
            ]],
            'katilim' => ['label' => 'Katılım formu', 'fields' => $join],
            'seo' => ['label' => 'SEO', 'fields' => [
                'meta_title' => ['label' => 'Ana sayfa başlığı (Google)', 'max' => 70],
                'meta_description' => ['label' => 'Ana sayfa açıklaması (Google)', 'type' => 'textarea', 'max' => 320],
                'google_analytics_id' => ['label' => 'Google Analytics kimliği', 'max' => 30, 'placeholder' => 'G-XXXXXXXXXX'],
                'google_site_verification' => ['label' => 'Search Console doğrulama kodu', 'max' => 100],
                'map_embed' => ['label' => 'Google Haritalar iframe kodu (iletişim sayfası)', 'type' => 'textarea', 'max' => 2000],
            ]],
        ];
    }

    /** @return array<int, string> Gizli ayarlar (form değeri boş gelir, boş kaydetmek değeri silmez). */
    public static function secretKeys(): array
    {
        return collect(self::schema())->flatMap(fn (array $section) => array_keys(array_filter($section['fields'], fn (array $field) => ($field['type'] ?? null) === 'secret')))->values()->all();
    }

    /** Instagram anahtarını kaldırır: bant yeniden tur görsellerini gösterir. */
    public function forgetInstagram(): void
    {
        abort_unless($this->user()->managesSettings() && $this->user()->isSuperAdmin(), 403);

        app(InstagramFeed::class)->forget();
        $this->data[InstagramFeed::TOKEN] = '';
        $this->toast('Instagram anahtarı kaldırıldı.');
    }

    /** Instagram gönderilerini şimdi çeker. */
    public function syncInstagram(): void
    {
        abort_unless($this->user()->managesSettings(), 403);

        $result = app(InstagramFeed::class)->sync();
        $this->toast('Instagram: '.$result['message'], $result['ok'] ? 'ok' : 'warn');
    }

    /** @return array<int, string> Yalnız süper yöneticinin değiştirebildiği ayarlar. */
    public static function superOnlyKeys(): array
    {
        return collect(self::schema())->flatMap(fn (array $section) => array_keys(array_filter($section['fields'], fn (array $field) => $field['super'] ?? false)))->values()->all();
    }

    public function mount(): void
    {
        abort_unless($this->user()->managesSettings(), 403);

        $stored = Setting::query()->pluck('value', 'key')->all();

        foreach (self::schema() as $section) {
            foreach ($section['fields'] as $key => $field) {
                // Gizli değerler (erişim anahtarı) tarayıcıya hiç gönderilmez; yalnız "kayıtlı" bilgisi gider.
                $this->data[$key] = ($field['type'] ?? 'text') === 'secret'
                    ? ''
                    : (isset($stored[$key]) && $stored[$key] !== '' ? (string) $stored[$key] : (string) ($field['default'] ?? ''));
            }
        }

        if ($this->data['pickup_points'] === '') {
            $this->data['pickup_points'] = implode("\n", pickup_points());
        }

        if (! array_key_exists($this->tab, self::schema())) {
            $this->tab = 'marka';
        }
    }

    protected function rules(): array
    {
        $rules = [];

        foreach (self::schema() as $section) {
            foreach ($section['fields'] as $key => $field) {
                $type = $field['type'] ?? 'text';

                if ($type === 'image') {
                    continue;
                }

                if ($type === 'select') {
                    $rules['data.'.$key] = ['required', Rule::in(array_keys($field['options']))];

                    continue;
                }

                $rule = [($field['required'] ?? false) ? 'required' : 'nullable', 'string', 'max:'.($field['max'] ?? 255)];

                if ($type === 'email') {
                    $rule[] = 'email';
                } elseif ($type === 'url') {
                    $rule[] = 'url:https,http';
                } elseif ($type === 'number') {
                    $rule = ['nullable', 'integer', 'min:'.($field['min'] ?? 0), 'max:'.($field['max'] ?? 9999)];
                }

                $rules['data.'.$key] = $rule;
            }
        }

        return $rules + [
            'logoUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'heroUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ];
    }

    protected function validationAttributes(): array
    {
        $attributes = ['logoUpload' => 'logo', 'heroUpload' => 'üst görsel'];

        foreach (self::schema() as $section) {
            foreach ($section['fields'] as $key => $field) {
                $attributes['data.'.$key] = mb_strtolower($field['label']);
            }
        }

        return $attributes;
    }

    public function removeImage(string $key): void
    {
        if (in_array($key, ['logo', 'hero_image'], true)) {
            $this->data[$key] = '';
        }
    }

    public function save(): void
    {
        abort_unless($this->user()->managesSettings(), 403);

        try {
            $this->validate();
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Hatalı alanın bulunduğu bölüme geç.
            $first = array_key_first($e->errors());

            foreach (self::schema() as $tab => $section) {
                if (array_key_exists(str_replace('data.', '', (string) $first), $section['fields'])) {
                    $this->tab = $tab;
                }
            }

            throw $e;
        }

        $converter = app(WebpConverter::class);

        if ($this->logoUpload) {
            $this->data['logo'] = $converter->store($this->logoUpload, 'public', 'site', 'public');
            $this->logoUpload = null;
        }

        if ($this->heroUpload) {
            $this->data['hero_image'] = $converter->store($this->heroUpload, 'public', 'site', 'public');
            $this->heroUpload = null;
        }

        // Biniş noktaları: boş satırları ve tekrarları temizle.
        $this->data['pickup_points'] = collect(preg_split('/\r\n|\r|\n/', (string) $this->data['pickup_points']))
            ->map(fn ($line) => trim($line))->filter()->unique()->take(30)->implode("\n");

        $locked = $this->user()->isSuperAdmin() ? [] : self::superOnlyKeys();

        $secrets = self::secretKeys();
        $newToken = false;

        foreach ($this->data as $key => $value) {
            if (in_array($key, $locked, true)) {
                continue; // yalnız süper yönetici değiştirir
            }

            if (in_array($key, $secrets, true)) {
                // Boş bırakılan gizli alan kayıtlı değeri korur; kaldırmak için ayrı düğme var.
                if (trim((string) $value) !== '') {
                    Setting::set($key, trim((string) $value));
                    $newToken = $newToken || $key === InstagramFeed::TOKEN;
                }
                $this->data[$key] = '';

                continue;
            }

            Setting::set($key, trim((string) $value) === '' ? null : trim((string) $value));
        }

        Setting::flush();

        if ($newToken) {
            $feed = app(InstagramFeed::class);
            $feed->tokenChanged();
            $result = $feed->sync();
            $this->toast('Site ayarları kaydedildi. Instagram: '.$result['message'], $result['ok'] ? 'ok' : 'warn');

            return;
        }

        $this->toast('Site ayarları kaydedildi.');
    }

    public function render()
    {
        return $this->page('livewire.panel.settings', [
            'schema' => self::schema(),
            'secretsSet' => collect(self::secretKeys())->mapWithKeys(fn (string $key) => [$key => filled(Setting::get($key))])->all(),
            'instagramStatus' => app(InstagramFeed::class)->status(),
            'uploads' => ['logo' => 'logoUpload', 'hero_image' => 'heroUpload'],
        ], 'Site ayarları', ['hideTabs' => true]);
    }
}
