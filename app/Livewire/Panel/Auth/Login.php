<?php

namespace App\Livewire\Panel\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** Ekip girişi (/giris). Beş hatalı denemeden sonra bir dakika bekletir. */
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = true;

    public function login()
    {
        $this->validate([
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:190'],
        ], [], ['email' => 'e-posta', 'password' => 'parola']);

        $key = 'panel-login:'.Str::lower($this->email).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Çok fazla deneme. '.RateLimiter::availableIn($key).' saniye sonra yeniden dene.',
            ]);
        }

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['email' => 'E-posta ya da parola hatalı.']);
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $user->is_active) {
            Auth::logout();

            throw ValidationException::withMessages(['email' => 'Hesabın kapalı. Bir yöneticiyle görüş.']);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        return redirect()->intended(route('panel.home'));
    }

    public function render()
    {
        return view('livewire.panel.auth.login')
            ->layout('layouts.panel', ['hideTabs' => true])
            ->title('Ekip girişi · '.site_name());
    }
}
