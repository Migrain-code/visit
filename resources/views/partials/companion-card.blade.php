{{-- Katılım formunda bir arkadaş kartı. Şablon olarak da kullanılır (__INDEX__ / __NUMBER__). --}}
@php
    $nameKey = is_int($index) ? "companions.{$index}.name" : null;
    $phoneKey = is_int($index) ? "companions.{$index}.phone" : null;
@endphp
<div class="person-card" data-person>
    <div class="person-head">
        <span class="person-name"><span class="person-no" data-person-no>{{ $number }}</span>Arkadaşın</span>
        <button type="button" class="person-remove" data-remove-person aria-label="Yolcuyu çıkar">@include('partials.icon', ['name' => 'close', 'size' => 16, 'stroke' => 2.2])</button>
    </div>
    <label class="field">
        <span class="field-label">Ad soyad</span>
        <input class="input @if ($nameKey && $errors->has($nameKey)) is-invalid @endif" type="text" name="companions[{{ $index }}][name]" value="{{ $companion['name'] ?? '' }}" placeholder="Ad soyad" maxlength="100" autocomplete="off">
        @if ($nameKey && $errors->has($nameKey))<span class="field-error">{{ $errors->first($nameKey) }}</span>@endif
    </label>
    @if (\App\Support\Site\JoinFields::asks('companion_phone'))
        <label class="field">
            <span class="field-label">Telefon @unless (\App\Support\Site\JoinFields::requires('companion_phone'))<span class="field-optional">(isteğe bağlı)</span>@endunless</span>
            <input class="input @if ($phoneKey && $errors->has($phoneKey)) is-invalid @endif" type="tel" name="companions[{{ $index }}][phone]" value="{{ $companion['phone'] ?? '' }}" placeholder="05xx xxx xx xx" maxlength="30" autocomplete="off" inputmode="tel">
            @if ($phoneKey && $errors->has($phoneKey))<span class="field-error">{{ $errors->first($phoneKey) }}</span>@endif
        </label>
    @endif
    @include('partials.person-details', ['name' => 'companions['.$index.']', 'key' => is_int($index) ? "companions.{$index}." : null, 'values' => $companion, 'self' => false])
</div>
