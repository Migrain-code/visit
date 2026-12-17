<?php

namespace App\Http\Requests;

use App\Models\ReferralLink;
use App\Models\TourDeparture;
use App\Rules\Recaptcha;
use App\Services\Security\Recaptcha as RecaptchaVerifier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Telefon numarası biçimi (başvuran ve arkadaşları için aynı). */
    public const PHONE_REGEX = '/^[0-9+\s()\-]{10,20}$/';

    /** Katılım formunda başvuranın yanında en çok kaç arkadaş eklenebilir. */
    public const MAX_COMPANIONS = 20;

    /** Formun taşıdığı kayıt linki (false = henüz aranmadı). */
    private ReferralLink|false|null $referralLink = false;

    /** Formdaki koda karşılık gelen link (geçerli olmasa da): hata mesajı nedene göre seçilir. */
    private ?ReferralLink $foundLink = null;

    /**
     * Katılım formu kişi sayısını ayrıca sormaz: başvuran + adı yazılan arkadaşlar.
     * Boş bırakılan arkadaş kartları yok sayılır.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('companions') && $this->input('form') !== 'join') {
            return;
        }

        $companions = collect((array) $this->input('companions'))
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => [
                'name' => trim((string) ($row['name'] ?? '')),
                'phone' => trim((string) ($row['phone'] ?? '')) ?: null,
            ])
            ->filter(fn (array $row) => $row['name'] !== '' || $row['phone'] !== null)
            ->values()
            ->all();

        $this->merge([
            'companions' => $companions,
            'people_count' => 1 + count($companions),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30', 'regex:'.self::PHONE_REGEX],
            'email' => ['nullable', 'email', 'max:150'],
            'tour_departure_id' => ['nullable', 'integer', 'exists:tour_departures,id'],
            'people_count' => ['required', 'integer', 'min:1', 'max:60'],
            'companions' => ['nullable', 'array', 'max:'.self::MAX_COMPANIONS],
            'companions.*.name' => ['required', 'string', 'max:100'],
            'companions.*.phone' => ['nullable', 'string', 'max:30', 'regex:'.self::PHONE_REGEX],
            'pickup_point' => ['nullable', 'string', 'max:150'],
            'form' => ['nullable', 'in:join,contact'],
            'ref' => ['nullable', 'string', 'max:40'],
            'message' => ['nullable', 'string', 'max:2000'],
            'kvkk' => ['accepted'],
            'website' => ['nullable', 'max:0'], // honeypot: gerçek kullanıcılar boş bırakır
            // reCAPTCHA anahtarları girilmemişse kural listesi boş kalır ve form
            // aynen çalışmaya devam eder.
            RecaptchaVerifier::FIELD => app(RecaptchaVerifier::class)->enabled()
                ? ['required', new Recaptcha]
                : ['nullable'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Lütfen geçerli bir telefon numarası girin.',
            'kvkk.accepted' => 'Devam etmek için kişisel verilerin işlenmesini onaylamanız gerekir.',
            'people_count.required' => 'Kaç kişi katılacağınızı yazın.',
            'people_count.min' => 'Kişi sayısı en az 1 olmalıdır.',
            'people_count.max' => '60 kişiden büyük gruplar için lütfen bizi arayın.',
            'companions.max' => 'Tek formda en çok '.self::MAX_COMPANIONS.' arkadaş eklenebilir; daha kalabalık gruplar için bizi arayın.',
            'companions.*.name.required' => 'Telefonunu yazdığın arkadaşının adını da yaz.',
            'companions.*.name.max' => 'Arkadaş adı en çok 100 karakter olabilir.',
            'companions.*.phone.regex' => 'Arkadaşının telefon numarası geçerli değil.',
            'website.max' => 'Form doğrulanamadı.',
            RecaptchaVerifier::FIELD.'.required' => 'Güvenlik doğrulaması tamamlanamadı. Sayfayı yenileyip tekrar deneyin.',
        ];
    }

    /** Formun taşıdığı kayıt linki; yoksa ya da artık geçerli değilse null. */
    public function referralLink(): ?ReferralLink
    {
        if (! $this->filled('ref')) {
            return null;
        }

        if ($this->referralLink === false) {
            $this->foundLink = ReferralLink::withTrashed()->with(['departure', 'user'])->where('code', (string) $this->input('ref'))->first();
            $this->referralLink = $this->foundLink?->isActive() ? $this->foundLink : null;
        }

        return $this->referralLink;
    }

    /** Geçersiz davet linkiyle gönderilen formda gösterilen açıklama. */
    public static function linkEndedMessage(?string $reason): string
    {
        $what = match ($reason) {
            'full' => 'Davet bağlantısının kontenjanı doldu.',
            'removed' => 'Davet bağlantısı artık kullanılmıyor.',
            default => 'Davet bağlantısının süresi doldu.',
        };

        return $what.' Bilgilerin duruyor; formu yeniden gönderirsen kaydın normal şekilde alınır.';
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // Süresi ya da kontenjanı dolan link: bilgiler kaybolmadan normal katılım formuna dönülür.
            if ($this->filled('ref') && ! $this->referralLink()) {
                $validator->errors()->add('ref', self::linkEndedMessage($this->foundLink?->endReason()));
                $this->redirect = route('join', array_filter(['tur' => $this->integer('tour_departure_id') ?: null]));

                return;
            }

            // Tur seçildiyse gerçekten satışta olmalı.
            if ($departureId = $this->integer('tour_departure_id')) {
                if (! TourDeparture::query()->bookable()->whereKey($departureId)->exists()) {
                    $validator->errors()->add('tour_departure_id', 'Seçilen tur artık kayda açık değil. Lütfen başka bir tur seçin.');
                }
            }
        });
    }
}
