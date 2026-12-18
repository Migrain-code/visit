<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReservationRequest;
use App\Mail\ReservationRequestReceived;
use App\Models\ReferralLink;
use App\Models\ReservationRequest;
use App\Models\TourDeparture;
use App\Services\Security\Recaptcha;
use App\Support\BirthDate;
use App\Support\Notifications\Notify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

/**
 * İletişim sayfası, katılım formu ve ikisinin ortak gönderimi. Form bir ÖN TALEPTİR:
 * koltuk ayırmaz, panele "İletişim Talepleri" olarak düşer; personel arayıp kaydı açar.
 * Katılım formunda başvuran arkadaşlarını da ekler (companions); panelde "Gruba
 * dönüştür" bu listeyle yolcu satırlarını doldurur.
 */
class ContactController extends Controller
{
    public function index(Request $request): View
    {
        // Tur kartındaki "Katıl" bağlantısı turu ön seçer.
        $selected = TourDeparture::query()->bookable()->whereKey((int) $request->query('tur'))->first();

        return view('contact', [
            'selectedTour' => $selected,
            'metaTitle' => 'İletişim',
            'metaDescription' => 'Turlarımız hakkında bilgi almak ve katılmak için bize telefon, WhatsApp, Instagram ya da form üzerinden ulaşın.',
            'canonical' => route('contact'),
        ]);
    }

    /**
     * Katılım formu (tur sayfasındaki "Katılmak istiyorum"). Tur seçilmediyse liste gösterilir.
     *
     * `?ref=` personelin kayıt linkidir: turu linkin turu belirler, form linki taşır ve talep
     * linkin sahibine atanır. Süresi ya da kontenjanı dolan (ya da bilinmeyen) linkte form
     * açılmaz; ziyaretçi oradan normal katılım formuna geçebilir.
     */
    public function join(Request $request): View|Response
    {
        $tours = app('site.tours');
        $link = null;

        if ($request->filled('ref')) {
            $link = ReferralLink::withTrashed()->with(['departure', 'user'])->where('code', (string) $request->query('ref'))->first();
            $tour = $link ? $tours->firstWhere('id', $link->tour_departure_id) : null;

            if (! $link || ! $tour || ! $link->isActive()) {
                return $this->expired($link?->departure ?? $tours->firstWhere('id', (int) $request->query('tur')), $link?->endReason());
            }

            $this->countClick($request, $link);
        }

        $selected = $link
            ? $tours->firstWhere('id', $link->tour_departure_id)
            : ($request->filled('tur') ? $tours->firstWhere('id', (int) $request->query('tur')) : null);

        return view('join', [
            'referral' => $link,
            'selectedTour' => $selected,
            'tours' => $tours->take(10)->values(),
            'pickupPoints' => $selected?->pickup_options ?? pickup_points(),
            'metaTitle' => $selected ? 'Katılım formu · '.$selected->title : 'Katılım formu',
            'metaDescription' => 'Turuna kaydol; arkadaşlarını aynı formda ekle, aynı araçta yolculuk edin.',
            'canonical' => route('join'),
            'robots' => $selected ? 'noindex, follow' : 'index, follow',
            'bodyClass' => 'page-join',
        ]);
    }

    /** Süresi ya da kontenjanı dolan, bulunamayan kayıt linki: kısa açıklama + normal katılım formu. */
    protected function expired(?TourDeparture $tour, ?string $reason = null): Response
    {
        $bookable = $tour && TourDeparture::query()->bookable()->whereKey($tour->getKey())->exists();
        [$title, $meta] = match ($reason) {
            'full' => ['Bağlantının kontenjanı doldu', 'Bu kayıt bağlantısının kontenjanı doldu.'],
            'removed' => ['Bağlantı artık kullanılmıyor', 'Bu kayıt bağlantısı artık kullanılmıyor.'],
            default => ['Bağlantının süresi doldu', 'Bu kayıt bağlantısının süresi doldu.'],
        };

        return response()->view('referral-expired', [
            'tour' => $bookable ? $tour : null,
            'reason' => $reason,
            'metaTitle' => $title,
            'metaDescription' => $meta.' Katılım formundan kaydını yine de gönderebilirsin.',
            'canonical' => route('join'),
            'robots' => 'noindex, follow',
        ]);
    }

    /** Aynı tarayıcı linki tekrar açınca sayılmaz. */
    protected function countClick(Request $request, ReferralLink $link): void
    {
        $key = 'referral_seen.'.$link->getKey();

        if (! $request->session()->has($key)) {
            $request->session()->put($key, true);
            ReferralLink::query()->whereKey($link->getKey())->increment('clicks');
        }
    }

    public function store(StoreReservationRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(['kvkk', 'website', 'form', 'ref', Recaptcha::FIELD]);
        $isJoin = $request->input('form') === 'join';

        // Kişi başına ek bilgiler (TC/pasaport, doğum tarihi, cinsiyet): başvuranınki `applicant`,
        // arkadaşlarınki kendi satırlarında saklanır; "Gruba dönüştür" yolcu kartlarına taşır.
        $data['applicant'] = $isJoin ? (self::personDetails($data) ?: null) : null;
        if (isset($data['companions'])) {
            $data['companions'] = collect($data['companions'])
                ->map(fn (array $row) => ['name' => $row['name'], 'phone' => $row['phone'] ?? null] + self::personDetails($row))
                ->all();
        }
        $data = Arr::except($data, self::PERSON_DETAILS);
        $link = $request->referralLink();

        if ($link) {
            // Kayıt linkinin turu değişmez; talep linkin sahibine atanır (durumu "Yeni" kalır).
            $data = [
                'tour_departure_id' => $link->tour_departure_id,
                'referral_link_id' => $link->getKey(),
                'referred_by' => $link->user_id,
                'assigned_to' => $link->user_id,
                'assigned_at' => now(),
            ] + $data;
        }

        $data += [
            'kvkk_accepted' => true,
            'status' => ReservationRequest::STATUS_NEW,
            'source' => $isJoin ? 'join' : 'contact',
            'page_url' => $this->safePageUrl($request->input('page_url')) ?? $this->safePageUrl($request->headers->get('referer')),
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ];

        // Kontenjanlı linkte aynı anda gelen iki form kontenjanı aşmasın: satır kilitlenip yeniden sayılır
        // (bu arada silinen link de kayıt almaz).
        [$reservation, $ended] = $link
            ? DB::transaction(function () use ($link, $data) {
                $locked = ReferralLink::withTrashed()->lockForUpdate()->find($link->getKey());
                $ended = match (true) {
                    $locked === null || $locked->trashed() => 'removed',
                    $locked->isFull() => 'full',
                    default => null,
                };

                return [$ended ? null : ReservationRequest::query()->create($data), $ended];
            })
            : [ReservationRequest::query()->create($data), null];

        if (! $reservation) {
            return redirect()->route('join', ['tur' => $link->tour_departure_id])
                ->withInput($request->except(['ref', 'kvkk', Recaptcha::FIELD]))
                ->withErrors(['ref' => StoreReservationRequest::linkEndedMessage($ended)]);
        }

        $this->notify($reservation);
        Notify::reservationRequested($reservation);

        return redirect()->route('contact.thanks')
            ->with('reservation_sent', true)
            ->with('reservation_kind', $isJoin ? 'join' : 'contact');
    }

    /** Katılım formunda kişi başına istenebilen ek bilgiler. */
    private const PERSON_DETAILS = ['is_foreign', 'tc_no', 'passport_no', 'birth_date', 'gender'];

    /**
     * Doldurulmuş ek bilgiler (boşlar atılır, doğum tarihi "Y-m-d").
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function personDetails(array $row): array
    {
        $details = Arr::only($row, self::PERSON_DETAILS);
        $details['birth_date'] = BirthDate::toDate($details['birth_date'] ?? null);
        $details['is_foreign'] = ! empty($details['is_foreign']) ? true : null;

        return array_filter($details, fn ($value) => $value !== null && $value !== '');
    }

    public function thanks(Request $request): View
    {
        $join = $request->session()->get('reservation_kind') === 'join';

        return view('thanks', [
            'heading' => $join ? 'Kaydın bize ulaştı' : 'Mesajınız bize ulaştı',
            'text' => $join
                ? 'Seni arayıp kaydını kesinleştireceğiz. Kalkıştan önce araç ve rehber bilgin telefonuna gelir.'
                : 'En kısa sürede sizi arayacağız. Acele ediyorsanız WhatsApp\'tan da yazabilirsiniz.',
            'metaTitle' => 'Mesajınız Alındı',
            'metaDescription' => 'Talebiniz bize ulaştı. En kısa sürede sizinle iletişime geçeceğiz.',
            'canonical' => route('contact.thanks'),
            'robots' => 'noindex, follow',
        ]);
    }

    /**
     * page_url yönetim panelinde tıklanabilir bağlantı olarak gösterilir; bu yüzden yalnızca
     * bu siteye ait http(s) adresleri kabul edilir (javascript: vb. şemalar reddedilir).
     */
    protected function safePageUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '' || strlen($url) > 255) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }

        return ($parts['host'] ?? null) === request()->getHost() ? $url : null;
    }

    protected function notify(ReservationRequest $reservation): void
    {
        $email = setting('notification_email');

        if (blank($email)) {
            return;
        }

        try {
            Mail::to($email)->send(new ReservationRequestReceived($reservation));
        } catch (\Throwable $e) {
            Log::warning('İletişim talebi e-postası gönderilemedi: '.$e->getMessage(), ['reservation_id' => $reservation->getKey()]);
        }
    }
}
