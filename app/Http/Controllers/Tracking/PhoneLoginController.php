<?php

namespace App\Http\Controllers\Tracking;

use App\Http\Controllers\Controller;
use App\Services\Tracking\PhoneLogin;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\View\View;

/**
 * Telefona gelen kodla giriş (yolcu ve şoför ortak akışı).
 *
 * 1) Numara yazılır → kayıtlıysa SMS kodu gider (kayıtlı değilse de yanıt aynıdır).
 * 2) Kod girilir → tarayıcıya şifreli, uzun ömürlü bir çerez yazılır (yolcu 30, şoför 7 gün).
 * Panel hesabı açılmaz; çerez yalnız o numaranın yolculuğunu/aracını gösterir.
 */
abstract class PhoneLoginController extends Controller
{
    /** Kodun amacı ve çerez adı ("trip" / "driver"). */
    abstract protected function purpose(): string;

    abstract protected function cookieName(): string;

    abstract protected function cookieMinutes(): int;

    /** Rota adlarının öneki: "trip" → trip.index, trip.code, trip.verify… */
    abstract protected function routePrefix(): string;

    /** Bu numara bu girişe kayıtlı mı? */
    abstract protected function known(string $phone): bool;

    /** Giriş ekranının metinleri. */
    abstract protected function copy(): array;

    public function __construct(protected readonly PhoneLogin $login) {}

    protected function phone(Request $request): ?string
    {
        return Phone::normalize($request->cookie($this->cookieName()));
    }

    protected function loginView(Request $request): View
    {
        return view('tracking.login', [
            'copy' => $this->copy(),
            'prefix' => $this->routePrefix(),
            'ready' => $this->login->ready(),
            'metaTitle' => $this->copy()['title'],
            'robots' => 'noindex, nofollow',
            'bodyClass' => 'page-join',
        ]);
    }

    public function sendCode(Request $request): RedirectResponse
    {
        $request->validate(['phone' => ['required', 'string', 'max:30']], ['phone.required' => 'Telefon numaranı yaz.']);

        $phone = Phone::normalize($request->input('phone'));

        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => 'Cep telefonu numaranı 05XX XXX XX XX biçiminde yaz.']);
        }

        if (! $this->login->ready()) {
            return back()->withInput()->withErrors(['phone' => 'Kodla giriş şu an kapalı. Lütfen bizi arayın.']);
        }

        $result = $this->login->request($this->purpose(), $phone, $this->known($phone));

        if (in_array($result['status'], ['sent', 'wait'], true)) {
            $request->session()->put($this->sessionKey(), $phone);
        }

        return match ($result['status']) {
            'limit' => back()->withInput()->withErrors(['phone' => 'Bugün bu numara için çok fazla kod istendi. Yarın yeniden dene.']),
            'failed' => back()->withInput()->withErrors(['phone' => 'SMS gönderilemedi. Biraz sonra yeniden dene.']),
            default => redirect()->route($this->routePrefix().'.verify')
                ->with('otp_status', $result['status'] === 'wait'
                    ? 'Kod az önce gönderildi. Yeni kod için '.$result['wait'].' sn bekle.'
                    : 'Numara kayıtlıysa kodu SMS ile gönderdik.')
                ->with('otp_dev_code', $result['code']),
        };
    }

    public function verifyForm(Request $request): View|RedirectResponse
    {
        $phone = $this->pendingPhone($request);

        if (! $phone) {
            return redirect()->route($this->routePrefix().'.index');
        }

        return view('tracking.verify', [
            'copy' => $this->copy(),
            'prefix' => $this->routePrefix(),
            'masked' => Phone::masked($phone),
            'phone' => $phone,
            'wait' => $this->login->secondsUntilResend($this->purpose(), $phone),
            'devCode' => session('otp_dev_code'),
            'metaTitle' => 'Kodu gir',
            'robots' => 'noindex, nofollow',
            'bodyClass' => 'page-join',
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $phone = $this->pendingPhone($request);

        if (! $phone) {
            return redirect()->route($this->routePrefix().'.index');
        }

        $request->validate(['code' => ['required', 'string', 'max:12']], ['code.required' => 'SMS ile gelen 6 haneli kodu yaz.']);

        if (! $this->login->verify($this->purpose(), $phone, (string) $request->input('code'))) {
            return redirect()->route($this->routePrefix().'.verify')
                ->withErrors(['code' => 'Kod hatalı ya da süresi doldu. Yeniden dene ya da yeni kod iste.']);
        }

        $request->session()->forget($this->sessionKey());
        $request->session()->regenerate();

        Cookie::queue(Cookie::make($this->cookieName(), $phone, $this->cookieMinutes(), '/', null, $request->isSecure(), true, false, 'lax'));

        return redirect()->route($this->routePrefix().'.index');
    }

    public function logout(Request $request): RedirectResponse
    {
        Cookie::queue(Cookie::forget($this->cookieName()));

        return redirect()->route($this->routePrefix().'.index');
    }

    /** Kod ekranında beklenen numara (kod istenirken oturuma yazılır). */
    private function pendingPhone(Request $request): ?string
    {
        return Phone::normalize($request->session()->get($this->sessionKey()));
    }

    private function sessionKey(): string
    {
        return 'otp_phone_'.$this->purpose();
    }
}
