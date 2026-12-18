<?php

namespace App\Http\Requests;

use App\Enums\Gender;
use App\Models\ReferralLink;
use App\Models\TourDeparture;
use App\Rules\Recaptcha;
use App\Rules\TcKimlikNo;
use App\Services\Security\Recaptcha as RecaptchaVerifier;
use App\Support\BirthDate;
use App\Support\Site\JoinFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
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
     * Boş bırakılan arkadaş kartları yok sayılır. Kişi başına ek bilgiler (TC/pasaport,
     * doğum tarihi, cinsiyet) ayarlara göre sorulur; burada biçimleri temizlenir.
     */
    protected function prepareForValidation(): void
    {
        // Listede olmayan biniş yeri (otel, adres) elle yazılabilir; yazılan seçimin önüne geçer.
        if (filled($other = trim((string) $this->input('pickup_other')))) {
            $this->merge(['pickup_point' => $other]);
        }

        if (! $this->has('companions') && $this->input('form') !== 'join') {
            return;
        }

        $companions = collect((array) $this->input('companions'))
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => [
                'name' => trim((string) ($row['name'] ?? '')),
                'phone' => trim((string) ($row['phone'] ?? '')) ?: null,
            ] + self::personDetails($row))
            ->filter(fn (array $row) => $row['name'] !== '' || $row['phone'] !== null
                || $row['tc_no'] !== null || $row['passport_no'] !== null || $row['birth_date'] !== null || $row['gender'] !== null)
            ->values()
            ->all();

        $this->merge([
            'companions' => $companions,
            'people_count' => 1 + count($companions),
        ] + self::personDetails($this->all()));
    }

    /**
     * Bir kişinin formdaki ek bilgileri, boşlar null.
     *
     * @param  array<string, mixed>  $row
     * @return array{is_foreign: bool, tc_no: ?string, passport_no: ?string, birth_date: ?string, gender: ?string}
     */
    private static function personDetails(array $row): array
    {
        $foreign = filter_var($row['is_foreign'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return [
            'is_foreign' => $foreign,
            'tc_no' => $foreign ? null : (preg_replace('/\D/', '', (string) ($row['tc_no'] ?? '')) ?: null),
            'passport_no' => $foreign ? (trim((string) ($row['passport_no'] ?? '')) ?: null) : null,
            'birth_date' => trim((string) ($row['birth_date'] ?? '')) ?: null,
            'gender' => trim((string) ($row['gender'] ?? '')) ?: null,
        ];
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
            'companions.*.phone' => [JoinFields::presence('companion_phone'), 'string', 'max:30', 'regex:'.self::PHONE_REGEX],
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
        ] + ($this->input('form') === 'join' ? $this->personRules() : []);
    }

    /**
     * Katılım formunda kişi başına ek bilgiler: Site ayarları → Katılım formu'nda ne seçildiyse.
     * Yabancı uyruklu kişiden TC yerine pasaport istenir; aynı TC formda iki kişiye yazılamaz.
     *
     * @return array<string, mixed>
     */
    private function personRules(): array
    {
        $people = ['' => $this->all()];
        foreach (array_values((array) $this->input('companions')) as $i => $row) {
            $people["companions.$i."] = is_array($row) ? $row : [];
        }

        // Aynı TC'yi ilk yazan kişi geçer; hata yalnız onu tekrar eden kişide görünür.
        $firstWithTc = [];
        foreach ($people as $prefix => $row) {
            $tc = empty($row['is_foreign']) ? (string) ($row['tc_no'] ?? '') : '';
            if ($tc !== '' && ! isset($firstWithTc[$tc])) {
                $firstWithTc[$tc] = $prefix;
            }
        }

        $rules = [];

        foreach ($people as $prefix => $row) {
            $rules[$prefix.'is_foreign'] = ['boolean'];

            if (JoinFields::asks('identity')) {
                if (! empty($row['is_foreign'])) {
                    $rules[$prefix.'passport_no'] = [JoinFields::presence('identity'), 'string', 'max:30'];
                } else {
                    $rules[$prefix.'tc_no'] = [JoinFields::presence('identity'), 'string', new TcKimlikNo,
                        function (string $attribute, mixed $value, \Closure $fail) use ($firstWithTc, $prefix) {
                            if (($firstWithTc[(string) $value] ?? $prefix) !== $prefix) {
                                $fail('Aynı T.C. kimlik numarası formda birden çok kişiye yazılmış.');
                            }
                        }];
                }
            }

            if (JoinFields::asks('birth_date')) {
                $rules[$prefix.'birth_date'] = [JoinFields::presence('birth_date'), 'string', 'max:20', BirthDate::rule()];
            }

            if (JoinFields::asks('gender')) {
                $rules[$prefix.'gender'] = [JoinFields::presence('gender'), Rule::in(array_map(fn (Gender $g) => $g->value, Gender::cases()))];
            }
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'tc_no' => 'T.C. kimlik numaran',
            'passport_no' => 'pasaport numaran',
            'birth_date' => 'doğum tarihin',
            'gender' => 'cinsiyetin',
            'companions.*.tc_no' => 'arkadaşının T.C. kimlik numarası',
            'companions.*.passport_no' => 'arkadaşının pasaport numarası',
            'companions.*.birth_date' => 'arkadaşının doğum tarihi',
            'companions.*.gender' => 'arkadaşının cinsiyeti',
            'companions.*.phone' => 'arkadaşının telefonu',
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
            'companions.*.phone.required' => 'Arkadaşının telefon numarasını da yaz.',
            'tc_no.required' => 'T.C. kimlik numaranı yaz (yabancı uyrukluysan kutuyu işaretleyip pasaport numaranı yaz).',
            'companions.*.tc_no.required' => 'Arkadaşının T.C. kimlik numarasını yaz (yabancı uyrukluysa pasaport numarasını).',
            'passport_no.required' => 'Pasaport numaranı yaz.',
            'companions.*.passport_no.required' => 'Arkadaşının pasaport numarasını yaz.',
            'birth_date.required' => 'Doğum tarihini yaz.',
            'companions.*.birth_date.required' => 'Arkadaşının doğum tarihini yaz.',
            'gender.required' => 'Cinsiyetini seç.',
            'companions.*.gender.required' => 'Arkadaşının cinsiyetini seç.',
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
