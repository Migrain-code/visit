@extends('layouts.app')

@section('content')
    <div class="page-bar wrap">
        <a class="icon-btn" href="{{ route($prefix.'.index') }}" aria-label="Geri">@include('partials.icon', ['name' => 'arrow-left', 'stroke' => 2])</a>
        <span class="page-bar-title">Kodu gir</span>
    </div>

    <div class="wrap narrow otp-page">
        <section class="otp-head">
            <span class="otp-icon">@include('partials.icon', ['name' => 'lock', 'size' => 30, 'stroke' => 2])</span>
            <h1>Kodu gir</h1>
            <p><strong>{{ $masked }}</strong> numarasına gelen 6 haneli kodu yaz.</p>
        </section>

        @if (session('otp_status'))
            <p class="otp-flash" role="status">{{ session('otp_status') }}</p>
        @endif
        @if ($devCode)
            <p class="form-note is-warn">Geliştirme ortamı: SMS gönderilmedi. Kod <strong>{{ $devCode }}</strong></p>
        @endif

        <form method="POST" action="{{ route($prefix.'.check') }}" class="form-card otp-card" novalidate>
            @csrf
            <label class="field">
                <span class="field-label">Kod</span>
                <input class="input otp-input @error('code') is-invalid @enderror" type="text" name="code" required maxlength="6" minlength="6" pattern="[0-9]*" inputmode="numeric" autocomplete="one-time-code" placeholder="••••••" autofocus>
                @error('code')<span class="field-error">{{ $message }}</span>@enderror
            </label>
            <button type="submit" class="btn btn-sun btn-lg btn-block">Giriş yap</button>
        </form>

        <form method="POST" action="{{ route($prefix.'.code') }}" class="otp-resend">
            @csrf
            <input type="hidden" name="phone" value="{{ $phone }}">
            <span>Kod gelmedi mi?</span>
            <button type="submit" class="link-btn" data-resend data-wait="{{ $wait }}" @disabled($wait > 0)>{{ $wait > 0 ? 'Yeni kod ('.$wait.' sn)' : 'Yeni kod gönder' }}</button>
        </form>
        <p class="form-note otp-other"><a href="{{ route($prefix.'.index') }}">Başka numara gir</a></p>
    </div>
@endsection
