@extends('layouts.app')

@section('content')
    <div class="page-bar wrap">
        <a class="icon-btn" href="{{ route('home') }}" data-back aria-label="Geri">@include('partials.icon', ['name' => 'arrow-left', 'stroke' => 2])</a>
        <span class="page-bar-title">{{ $copy['title'] }}</span>
    </div>

    <div class="wrap narrow otp-page">
        <section class="otp-head">
            <span class="otp-icon">@include('partials.icon', ['name' => $copy['icon'], 'size' => 30, 'stroke' => 2])</span>
            <h1>{{ $copy['heading'] }}</h1>
            <p>{{ $copy['lead'] }}</p>
        </section>

        <form method="POST" action="{{ route($prefix.'.code') }}" class="form-card otp-card" novalidate>
            @csrf
            <label class="field">
                <span class="field-label">Telefon numaran</span>
                <input class="input @error('phone') is-invalid @enderror" type="tel" name="phone" value="{{ old('phone') }}" placeholder="05xx xxx xx xx" required maxlength="30" autocomplete="tel" inputmode="tel" autofocus @disabled(! $ready)>
                @error('phone')<span class="field-error">{{ $message }}</span>@enderror
            </label>
            <button type="submit" class="btn btn-sun btn-lg btn-block" @disabled(! $ready)>Kod gönder @include('partials.icon', ['name' => 'arrow-right', 'size' => 18, 'stroke' => 2.2])</button>
            @if ($ready)
                <p class="form-note">@include('partials.icon', ['name' => 'lock', 'size' => 14, 'stroke' => 2]) Numaran yalnız giriş için kullanılır. Kod 5 dakika geçerlidir.</p>
            @else
                <p class="form-note is-warn">Kodla giriş şu an kapalı. Yolculuğunla ilgili bilgi için bizi arayabilirsin.</p>
            @endif
        </form>
    </div>
@endsection
