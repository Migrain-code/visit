@extends('layouts.app')

@php
    $variants = app(\App\Services\Media\ImageVariants::class);
    $selectedId = old('tour_departure_id', $selectedTour?->id);
    $companions = collect(old('companions', []))->filter(fn ($row) => is_array($row))->values();
    $pickup = old('pickup_point');
    $price = $selectedTour?->price !== null ? (float) $selectedTour->price : null;
    $backUrl = $selectedTour ? $selectedTour->public_url : route('home').'#turlar';
@endphp

@section('content')
    <div class="page-bar wrap">
        <a class="icon-btn" href="{{ $backUrl }}" data-back aria-label="Geri">@include('partials.icon', ['name' => 'arrow-left', 'stroke' => 2])</a>
        <span class="page-bar-title">Katılım formu</span>
    </div>

    <div class="wrap narrow join-page">
        <h1 class="page-title only-desktop">Katılım formu</h1>

        @if ($errors->any())
            <div class="alert-card" role="alert">
                @include('partials.icon', ['name' => 'info'])
                <div>
                    <strong>Formda eksik ya da hatalı alanlar var.</strong>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('contact.store') }}" class="join-form" id="joinForm" data-contact-form data-recaptcha data-join-form data-price="{{ $price ?? '' }}" novalidate>
            @csrf
            <input type="hidden" name="form" value="join">
            <input type="hidden" name="page_url" value="{{ url()->full() }}">
            @if ($referral ?? null)
                <input type="hidden" name="ref" value="{{ $referral->code }}">
            @endif
            <div class="d-none" aria-hidden="true"><label>Web sitesi<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

            {{-- ===== Tur ===== --}}
            @if ($selectedTour)
                <input type="hidden" name="tour_departure_id" value="{{ $selectedTour->id }}">
                <section class="picked-tour">
                    <img src="{{ $variants->url($selectedTour->image, 160, 160) ?? $selectedTour->image_url }}" alt="" width="64" height="64" decoding="async">
                    <span class="picked-text">
                        <strong>{{ $selectedTour->title }}</strong>
                        <small>{{ \App\Support\Site\TourCopy::when($selectedTour) }}</small>
                    </span>
                    @unless ($referral ?? null)
                        <a class="btn btn-glass btn-sm" href="{{ route('join') }}">Değiştir</a>
                    @endunless
                </section>
                @if ($referral ?? null)
                    <p class="form-note">Davet eden: <strong>{{ \Illuminate\Support\Str::before(trim((string) $referral->user?->name), ' ') }}</strong></p>
                @endif
                @if ($selectedTour->is_full)
                    <p class="form-note is-warn">Bu turun kontenjanı doldu. Formu gönderirsen bekleme listesine yazılırsın; yer açılınca seni ararız.</p>
                @endif
            @else
                <section class="form-section">
                    <h2 class="form-title">Hangi tura katılıyorsun?</h2>
                    @if ($tours->isEmpty())
                        <p class="form-note">Şu an kayıt alan tur yok. Yine de yazarsan yeni tur açılınca haber veririz.</p>
                    @else
                        <div class="tour-pick">
                            @foreach ($tours as $tour)
                                <label class="tour-option">
                                    <input type="radio" name="tour_departure_id" value="{{ $tour->id }}" data-price="{{ $tour->price ?? '' }}" @checked((string) $selectedId === (string) $tour->id)>
                                    <span class="tour-option-card">
                                        <img src="{{ $variants->url($tour->image, 160, 160) ?? $tour->image_url }}" alt="" width="56" height="56" loading="lazy" decoding="async">
                                        <span class="tour-option-text">
                                            <strong>{{ $tour->title }}</strong>
                                            <small>{{ \App\Support\Site\TourCopy::when($tour) }} · {{ \App\Support\Site\TourCopy::seats($tour)['label'] }}</small>
                                        </span>
                                        @if ($tour->price_label)
                                            <span class="tour-option-price">{{ $tour->price_label }}</span>
                                        @endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                    @error('tour_departure_id')<p class="field-error">{{ $message }}</p>@enderror
                </section>
            @endif

            {{-- ===== Kişiler ===== --}}
            <section class="form-section">
                <h2 class="form-title is-lg">Kimler geliyor?</h2>
                <p class="form-lead">Arkadaşlarını buraya ekle; tek grup olarak aynı araca yerleşirsiniz.</p>
            </section>

            <div class="people" data-people>
                <div class="person-card">
                    <div class="person-head">
                        <span class="person-name"><span class="person-no is-sun">1</span>Sen</span>
                        <span class="person-role">İletişim kişisi</span>
                    </div>
                    <label class="field">
                        <span class="field-label">Ad soyad</span>
                        <input class="input @error('name') is-invalid @enderror" type="text" name="name" value="{{ old('name') }}" required maxlength="100" autocomplete="name">
                        @error('name')<span class="field-error">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">
                        <span class="field-label">Telefon</span>
                        <input class="input @error('phone') is-invalid @enderror" type="tel" name="phone" value="{{ old('phone') }}" placeholder="05xx xxx xx xx" required maxlength="30" autocomplete="tel" inputmode="tel">
                        @error('phone')<span class="field-error">{{ $message }}</span>@enderror
                    </label>
                    @include('partials.person-details', ['name' => '', 'key' => '', 'values' => old() ?: [], 'self' => true])
                </div>

                @foreach ($companions as $i => $companion)
                    @include('partials.companion-card', ['index' => $i, 'number' => $loop->iteration + 1, 'companion' => $companion])
                @endforeach
            </div>

            <template data-companion-template>
                @include('partials.companion-card', ['index' => '__INDEX__', 'number' => '__NUMBER__', 'companion' => []])
            </template>

            <button type="button" class="add-person" data-add-person data-max="{{ \App\Http\Requests\StoreReservationRequest::MAX_COMPANIONS }}">
                @include('partials.icon', ['name' => 'plus', 'size' => 18, 'stroke' => 2.2])Arkadaş ekle
            </button>
            <p class="form-note" data-people-limit hidden>Tek formda en çok {{ \App\Http\Requests\StoreReservationRequest::MAX_COMPANIONS }} arkadaş eklenebilir. Daha kalabalık gruplar için bizi ara.</p>
            @error('companions')<p class="field-error">{{ $message }}</p>@enderror

            {{-- ===== Biniş ===== --}}
            @php $pickupOther = old('pickup_other', $pickup !== null && ! in_array($pickup, $pickupPoints, true) ? $pickup : ''); @endphp
            <section class="form-section">
                <h2 class="form-title">Nereden bineceksiniz?</h2>
                @if ($pickupPoints !== [])
                    <div class="choice-chips">
                        @foreach ($pickupPoints as $point)
                            <label class="choice">
                                <input type="radio" name="pickup_point" value="{{ $point }}" @checked($pickup === $point && $pickupOther === '')>
                                <span>@include('partials.icon', ['name' => 'check', 'size' => 16, 'stroke' => 2.6])<span>{{ $point }}</span></span>
                            </label>
                        @endforeach
                    </div>
                @endif
                <label class="field pickup-other">
                    <span class="field-label">{{ $pickupPoints !== [] ? 'Listede yoksa yaz' : 'Biniş yeri' }} <span class="field-optional">(otel adı, adres, durak)</span></span>
                    <input class="input @error('pickup_point') is-invalid @enderror" type="text" name="pickup_other" value="{{ $pickupOther }}" maxlength="150" autocomplete="off" placeholder="Örn. Otel Kaçkar, Rize merkez">
                </label>
                @error('pickup_point')<p class="field-error">{{ $message }}</p>@enderror
            </section>

            {{-- ===== Not ===== --}}
            <section class="form-section">
                <label class="field">
                    <span class="field-label">Eklemek istediğin bir şey var mı?</span>
                    <textarea class="input @error('message') is-invalid @enderror" name="message" rows="3" maxlength="2000" placeholder="Örn. pasaportum yok, kimlikle geçebilir miyim?">{{ old('message') }}</textarea>
                    @error('message')<span class="field-error">{{ $message }}</span>@enderror
                </label>
            </section>

            {{-- ===== KVKK ===== --}}
            @include('partials.kvkk', ['purpose' => 'tur kaydı için'])

            <div class="form-section">
                @include('partials.recaptcha')
            </div>

            {{-- ===== Özet + gönder ===== --}}
            <div class="sticky-bar join-bar">
                <div class="sticky-bar-inner">
                    <div class="sticky-sum">
                        <small data-people-count>{{ 1 + $companions->count() }} kişi</small>
                        <strong data-total>{{ $price !== null ? money_label($price * (1 + $companions->count())) : 'Kayıt' }}</strong>
                    </div>
                    <button type="submit" class="btn btn-sun btn-lg">Kaydı gönder @include('partials.icon', ['name' => 'arrow-right', 'size' => 18, 'stroke' => 2.2])</button>
                </div>
            </div>
        </form>
    </div>
@endsection
