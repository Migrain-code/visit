<?php

namespace App\Livewire\Panel\Tours;

use App\Enums\DepartureStatus;
use App\Livewire\Panel\PanelPage;
use App\Models\TourDeparture;
use App\Models\User;
use App\Services\Media\WebpConverter;
use App\Support\Maps\MapLocation;
use App\Support\Notifications\Notify;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;

/** Yeni tur / turu düzenle. Araçlar ayrı ekranda (Araçlar) girilir. */
class Form extends PanelPage
{
    use WithFileUploads;

    #[Locked]
    public ?int $tourId = null;

    public string $title = '';

    public string $date = '';

    public string $time = '08:00';

    public string $endsOn = '';

    public string $price = '';

    /** Kayıt linkiyle gelen, ödemesi tamamlanan yolcu başına getirene yazılan komisyon. */
    public string $referralCommission = '';

    public string $quota = '';

    /** @var array<int, array{name: string, time: string, map: string, link: string}> Buluşma noktaları, sırasıyla. */
    public array $meetingPoints = [];

    public string $status = 'open';

    public bool $isPublic = true;

    public string $badge = '';

    public $photo = null;

    /** Kapak görseli. Yalnız sunucudaki eylemler değiştirir (istemci yol yazamaz). */
    #[Locked]
    public ?string $image = null;

    /** @var array<int, string> Galeri görselleri (kapak hariç), sırasıyla. */
    #[Locked]
    public array $gallery = [];

    /** Galeriye eklenmek üzere seçilen dosyalar (seçilince hemen işlenir). */
    public $galleryUploads = [];

    public string $imageAlt = '';

    public string $shortDescription = '';

    public string $description = '';

    /** @var array<int, array{time: string, title: string, text: string}> */
    public array $program = [];

    public string $included = '';

    public string $excluded = '';

    public string $requirements = '';

    public string $guideId = '';

    public string $notes = '';

    public function mount(?TourDeparture $tour = null): void
    {
        if ($tour?->exists) {
            $this->authorize('update', $tour);
            $this->tourId = $tour->id;
            $this->title = (string) $tour->title;
            $this->date = (string) $tour->starts_at?->format('Y-m-d');
            $this->time = (string) ($tour->starts_at?->format('H:i') ?? '08:00');
            $this->endsOn = $tour->ends_on && ! $tour->ends_on->isSameDay($tour->starts_at) ? $tour->ends_on->format('Y-m-d') : '';
            $this->price = $tour->price !== null ? rtrim(rtrim((string) $tour->price, '0'), '.') : '';
            $this->referralCommission = $tour->referral_commission !== null ? rtrim(rtrim((string) $tour->referral_commission, '0'), '.') : '';
            $this->quota = (string) ($tour->quota ?? '');
            $this->meetingPoints = collect($tour->meeting_point_list)->map(fn (array $p) => [
                'name' => $p['name'], 'time' => (string) $p['time'], 'map' => (string) $p['map'], 'link' => (string) $p['link'],
            ])->all();
            $this->status = $tour->status->value;
            $this->isPublic = (bool) $tour->is_public;
            $this->badge = (string) $tour->badge;
            $this->image = $tour->image;
            $this->gallery = array_values(array_filter((array) $tour->gallery, fn ($p) => is_string($p) && $p !== ''));
            $this->imageAlt = (string) $tour->image_alt;
            $this->shortDescription = (string) $tour->short_description;
            $this->description = self::htmlToText((string) $tour->description);
            $this->program = collect($tour->program_items)->map(fn ($row) => [
                'time' => (string) ($row['time'] ?? ''), 'title' => $row['title'], 'text' => (string) ($row['text'] ?? ''),
            ])->all();
            $this->included = implode("\n", (array) $tour->included);
            $this->excluded = implode("\n", (array) $tour->excluded);
            $this->requirements = (string) $tour->requirements;
            $this->guideId = (string) ($tour->guide_id ?? '');
            $this->notes = (string) $tour->notes;
        } else {
            $this->authorize('create', TourDeparture::class);
            $this->meetingPoints = [self::blankPoint((string) setting('default_meeting_point', ''))];
        }

        if ($this->program === []) {
            $this->program = [['time' => '', 'title' => '', 'text' => '']];
        }

        if ($this->meetingPoints === []) {
            $this->meetingPoints = [self::blankPoint()];
        }
    }

    public function addProgramRow(): void
    {
        $this->program[] = ['time' => '', 'title' => '', 'text' => ''];
    }

    public function removeProgramRow(int $index): void
    {
        unset($this->program[$index]);
        $this->program = array_values($this->program) ?: [['time' => '', 'title' => '', 'text' => '']];
    }

    private static function blankPoint(string $name = ''): array
    {
        return ['name' => $name, 'time' => '', 'map' => '', 'link' => ''];
    }

    public function addMeetingPoint(): void
    {
        if (count($this->meetingPoints) < TourDeparture::MEETING_POINTS_MAX) {
            $this->meetingPoints[] = self::blankPoint();
        }
    }

    public function removeMeetingPoint(int $index): void
    {
        unset($this->meetingPoints[$index]);
        $this->meetingPoints = array_values($this->meetingPoints) ?: [self::blankPoint()];
        $this->resetValidation('meetingPoints.*');
    }

    /** Noktayı bir üste taşır (aracın uğrama sırası). */
    public function moveMeetingPointUp(int $index): void
    {
        if ($index > 0 && isset($this->meetingPoints[$index], $this->meetingPoints[$index - 1])) {
            [$this->meetingPoints[$index - 1], $this->meetingPoints[$index]] = [$this->meetingPoints[$index], $this->meetingPoints[$index - 1]];
            $this->resetValidation('meetingPoints.*');
        }
    }

    public function removeImage(): void
    {
        $this->photo = null;
        $this->image = null;
    }

    /** Seçilen dosyalar WebP'ye çevrilip galerinin sonuna eklenir. */
    public function updatedGalleryUploads(): void
    {
        $room = TourDeparture::GALLERY_MAX - count($this->gallery);
        $files = array_values(array_filter((array) $this->galleryUploads));

        $this->validate([
            'galleryUploads' => ['array', 'max:'.max(0, $room)],
            'galleryUploads.*' => ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:8192'],
        ], [
            'galleryUploads.max' => $room > 0
                ? 'En fazla '.$room.' görsel daha ekleyebilirsin (toplam '.TourDeparture::GALLERY_MAX.').'
                : 'Galeri dolu: en fazla '.TourDeparture::GALLERY_MAX.' görsel.',
        ], ['galleryUploads.*' => 'görsel']);

        $converter = app(WebpConverter::class);

        foreach ($files as $file) {
            $this->gallery[] = $converter->store($file, 'public', 'tours/gallery', 'public');
        }

        $this->galleryUploads = [];
    }

    public function removeGalleryImage(int $index): void
    {
        unset($this->gallery[$index]);
        $this->gallery = array_values($this->gallery);
    }

    public function moveGalleryImage(int $index, int $direction): void
    {
        $target = $index + ($direction < 0 ? -1 : 1);

        if (! isset($this->gallery[$index], $this->gallery[$target])) {
            return;
        }

        [$this->gallery[$index], $this->gallery[$target]] = [$this->gallery[$target], $this->gallery[$index]];
    }

    /** Galerideki görsel kapak olur; eski kapak onun yerine galeriye geçer. */
    public function makeCover(int $index): void
    {
        if (! isset($this->gallery[$index])) {
            return;
        }

        $previous = $this->image;
        $this->image = $this->gallery[$index];
        $this->photo = null;

        if (filled($previous)) {
            $this->gallery[$index] = $previous;
        } else {
            unset($this->gallery[$index]);
            $this->gallery = array_values($this->gallery);
        }
    }

    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'endsOn' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'referralCommission' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'quota' => ['nullable', 'integer', 'min:1', 'max:999'],
            'meetingPoints' => ['array', 'max:'.TourDeparture::MEETING_POINTS_MAX],
            'meetingPoints.*.name' => ['nullable', 'required_with:meetingPoints.*.time,meetingPoints.*.map,meetingPoints.*.link', 'string', 'max:150'],
            'meetingPoints.*.time' => ['nullable', 'date_format:H:i'],
            'meetingPoints.*.map' => ['nullable', 'string', 'max:4000', function (string $attribute, $value, \Closure $fail) {
                if (filled($value) && ! MapLocation::embedSrc($value) && ! MapLocation::coordinates($value)) {
                    $fail('Google Haritalar → Paylaş → "Haritayı yerleştir" kodunu (iframe) ya da koordinatı (41.02, 40.52) yapıştır.');
                }
            }],
            'meetingPoints.*.link' => ['nullable', 'string', 'max:500', function (string $attribute, $value, \Closure $fail) {
                if (filled($value) && ! MapLocation::link($value)) {
                    $fail('Google Haritalar\'dan "Bağlantıyı kopyala" ile aldığın adresi yapıştır (https://maps.app.goo.gl/…).');
                }
            }],
            'status' => ['required', Rule::enum(DepartureStatus::class)],
            'badge' => ['nullable', 'string', 'max:40'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:8192'],
            'imageAlt' => ['nullable', 'string', 'max:150'],
            'shortDescription' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:8000'],
            'program' => ['array', 'max:20'],
            'program.*.time' => ['nullable', 'string', 'max:20'],
            'program.*.title' => ['nullable', 'string', 'max:120'],
            'program.*.text' => ['nullable', 'string', 'max:400'],
            'included' => ['nullable', 'string', 'max:2000'],
            'excluded' => ['nullable', 'string', 'max:2000'],
            'requirements' => ['nullable', 'string', 'max:150'],
            'guideId' => ['nullable', Rule::exists('users', 'id')->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'title' => 'tur adı', 'date' => 'kalkış günü', 'time' => 'kalkış saati', 'endsOn' => 'dönüş günü',
            'price' => 'fiyat', 'referralCommission' => 'link komisyonu', 'quota' => 'kontenjan', 'meetingPoints.*.time' => 'alınış saati', 'photo' => 'görsel',
            'shortDescription' => 'kısa açıklama', 'description' => 'açıklama', 'guideId' => 'rehber',
        ];
    }

    protected function messages(): array
    {
        return [
            'endsOn.after_or_equal' => 'Dönüş günü kalkış gününden önce olamaz.',
            'meetingPoints.*.name.required_with' => 'Noktanın adını yaz (ör. Rize Merkez · Belediye önü).',
        ];
    }

    public function save()
    {
        $tour = $this->tourId ? TourDeparture::query()->findOrFail($this->tourId) : new TourDeparture;
        $this->authorize($tour->exists ? 'update' : 'create', $tour->exists ? $tour : TourDeparture::class);

        $data = $this->validate();
        $previousGuide = $tour->guide_id;
        $previousGallery = array_merge((array) $tour->gallery, [(string) $tour->image]);

        if ($this->photo) {
            $this->image = app(WebpConverter::class)->store($this->photo, 'public', 'tours', 'public');
            $this->photo = null;
        }

        // Buluşma noktaları: adı boş satırlar atılır; harita kodu yalnız Google adresi (ya da koordinat) olarak saklanır.
        $points = collect($data['meetingPoints'])
            ->map(fn (array $p) => [
                'name' => trim((string) ($p['name'] ?? '')),
                'time' => $this->nullable($p['time'] ?? ''),
                'map' => self::normalizeMap($p['map'] ?? null),
                'link' => MapLocation::link($p['link'] ?? null),
            ])
            ->filter(fn (array $p) => $p['name'] !== '')
            ->values()->all();

        $tour->fill([
            'title' => $data['title'],
            'starts_at' => Carbon::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['time']),
            'ends_on' => filled($data['endsOn']) ? $data['endsOn'] : null,
            'price' => filled($data['price']) ? $data['price'] : null,
            'quota' => filled($data['quota']) ? (int) $data['quota'] : null,
            'meeting_point' => $points[0]['name'] ?? null,
            'meeting_points' => $points ?: null,
            'status' => $data['status'],
            'is_public' => $this->isPublic,
            'badge' => $this->nullable($data['badge']),
            'image' => $this->image,
            'gallery' => array_values(array_diff($this->gallery, [$this->image])) ?: null,
            'image_alt' => $this->nullable($data['imageAlt']),
            'short_description' => $this->nullable($data['shortDescription']),
            'description' => self::textToHtml((string) $data['description']),
            'program' => collect($data['program'])
                ->map(fn ($row) => ['time' => $this->nullable($row['time'] ?? ''), 'title' => trim((string) ($row['title'] ?? '')), 'text' => $this->nullable($row['text'] ?? '')])
                ->filter(fn ($row) => $row['title'] !== '')
                ->values()->all() ?: null,
            'included' => self::lines($data['included']) ?: null,
            'excluded' => self::lines($data['excluded']) ?: null,
            'requirements' => $this->nullable($data['requirements']),
            'guide_id' => filled($data['guideId']) ? (int) $data['guideId'] : null,
            'notes' => $this->nullable($data['notes']),
        ]);

        // Link komisyonunu yalnız komisyon yazabilen değiştirir.
        if ($this->user()->managesCommissions()) {
            $tour->referral_commission = filled($data['referralCommission']) ? $data['referralCommission'] : null;
        }

        $creating = ! $tour->exists;

        if ($creating) {
            $tour->sort_order = (int) TourDeparture::query()->max('sort_order') + 1;
        }

        $tour->save();
        $this->deleteRemovedGalleryFiles($previousGallery, $tour);

        if ($tour->guide_id && $tour->guide_id !== $previousGuide) {
            Notify::guideAssigned($tour, $tour->guide_id, null, $this->user());
        }

        if ($creating) {
            $this->flash('Tur açıldı. Şimdi araç ekle.');

            return $this->redirectRoute('panel.tours.vehicles', $tour, navigate: false);
        }

        $this->flash('Tur kaydedildi.');

        return $this->redirectRoute('panel.tours.show', $tour, navigate: false);
    }

    /** Yapıştırılan harita kodundan saklanacak değer: Google yerleştirme adresi ya da "enlem,boylam". */
    private static function normalizeMap(?string $value): ?string
    {
        if ($src = MapLocation::embedSrc($value)) {
            return $src;
        }

        $coords = MapLocation::coordinates($value);

        return $coords ? sprintf('%.6f,%.6f', $coords[0], $coords[1]) : null;
    }

    public function delete()
    {
        $tour = TourDeparture::query()->findOrFail($this->tourId);
        $this->authorize('delete', $tour);
        $tour->delete();
        $this->flash('Tur silindi.');

        return $this->redirectRoute('panel.tours', navigate: false);
    }

    /**
     * Galeriden çıkarılan ve artık hiçbir yerde kullanılmayan yüklemeler diskten silinir.
     * Yalnız bu ekranın yüklediği klasöre (tours/gallery) dokunulur; kapaklar ve tohum görselleri kalır.
     *
     * @param  array<int, string>  $previous
     */
    private function deleteRemovedGalleryFiles(array $previous, TourDeparture $tour): void
    {
        $kept = array_merge([(string) $tour->image], (array) $tour->gallery);

        foreach (array_diff($previous, $kept) as $path) {
            if (is_string($path) && str_starts_with($path, 'tours/gallery/') && ! str_contains($path, '..')) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    private function nullable(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** @return array<int, string> */
    private static function lines(?string $text): array
    {
        return collect(preg_split('/\r\n|\r|\n/', (string) $text))
            ->map(fn ($line) => trim(ltrim(trim($line), '-•*')))
            ->filter()
            ->take(20)
            ->values()
            ->all();
    }

    /** Eski zengin metin (HTML) düz metne: paragraflar boş satır, maddeler "• ". */
    public static function htmlToText(string $html): string
    {
        if ($html === '' || $html === strip_tags($html)) {
            return trim(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $text = preg_replace(['~<li[^>]*>~i', '~</(p|li|h[1-6]|div)>~i', '~<br\s*/?>~i'], ['• ', "\n", "\n"], $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+\n/', "\n", $text));

        return trim((string) $text);
    }

    /**
     * Düz metni güvenli HTML'e çevirir (her şey kaçışlanır): boş satır paragraf ayırır,
     * "• " ya da "- " ile başlayan satırlar madde listesi olur.
     */
    public static function textToHtml(string $text): ?string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        if ($text === '') {
            return null;
        }

        return collect(preg_split("/\n{2,}/", $text))
            ->map(function (string $block): string {
                $html = '';
                $lines = [];
                $items = [];

                $flush = function () use (&$html, &$lines, &$items): void {
                    if ($lines !== []) {
                        $html .= '<p>'.implode('<br>', array_map(fn ($l) => e($l), $lines)).'</p>';
                    }

                    if ($items !== []) {
                        $html .= '<ul>'.implode('', array_map(fn ($i) => '<li>'.e($i).'</li>', $items)).'</ul>';
                    }

                    $lines = $items = [];
                };

                foreach (explode("\n", $block) as $line) {
                    $line = trim($line);

                    if ($line === '') {
                        continue;
                    }

                    if (preg_match('/^[•\-*]\s+(.+)$/u', $line, $m)) {
                        if ($lines !== []) {
                            $flush();
                        }
                        $items[] = trim($m[1]);
                    } else {
                        if ($items !== []) {
                            $flush();
                        }
                        $lines[] = $line;
                    }
                }

                $flush();

                return $html;
            })
            ->implode('');
    }

    public function render()
    {
        $tour = $this->tourId ? TourDeparture::query()->find($this->tourId) : null;

        return $this->page('livewire.panel.tours.form', [
            'tour' => $tour,
            'badges' => TourDeparture::BADGES,
            'statuses' => DepartureStatus::options(),
            'guides' => User::query()->active()->ordered()->get(['id', 'name']),
            'canDelete' => $tour && $this->user()->can('delete', $tour),
            'galleryMax' => TourDeparture::GALLERY_MAX,
            'preview' => $this->photo && method_exists($this->photo, 'temporaryUrl') && $this->photoPreviewable() ? $this->photo->temporaryUrl() : ($this->image ? media_url($this->image) : null),
        ], $tour ? 'Turu düzenle' : 'Yeni tur', ['hideTabs' => true]);
    }

    private function photoPreviewable(): bool
    {
        try {
            return in_array(Str::lower($this->photo->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
        } catch (\Throwable) {
            return false;
        }
    }
}
