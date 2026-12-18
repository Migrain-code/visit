{{--
    Katılım formunda bir kişinin ek bilgileri (Site ayarları → Katılım formu'nda ne seçildiyse):
    T.C. kimlik no (yabancıysa pasaport), doğum tarihi, cinsiyet.
    $name: alan adı öneki ('' = başvuran, 'companions[3]' = arkadaş), $key: hata anahtarı öneki
    ('' ya da 'companions.3.'; şablonda null), $values: eski girdiler, $self: başvuran mı.
--}}
@use('App\Support\Site\JoinFields')
@php
    $field = fn (string $f) => $name === '' ? $f : $name.'['.$f.']';
    $error = fn (string $f) => $key !== null && $errors->has($key.$f) ? $errors->first($key.$f) : null;
    $optional = fn (string $f) => JoinFields::requires($f) ? '' : ' <span class="field-optional">(isteğe bağlı)</span>';
    $foreign = filter_var($values['is_foreign'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $gender = $values['gender'] ?? null;
@endphp

@if (JoinFields::asks('identity'))
    <div class="person-identity" data-identity>
        <label class="field" data-identity-tc @if ($foreign) hidden @endif>
            <span class="field-label">T.C. kimlik no{!! $optional('identity') !!}</span>
            <input class="input @if ($error('tc_no')) is-invalid @endif" type="text" name="{{ $field('tc_no') }}" value="{{ $values['tc_no'] ?? '' }}" placeholder="11 hane" maxlength="11" inputmode="numeric" autocomplete="off">
            @if ($message = $error('tc_no'))<span class="field-error">{{ $message }}</span>@endif
        </label>
        <label class="field" data-identity-passport @unless ($foreign) hidden @endunless>
            <span class="field-label">Pasaport no{!! $optional('identity') !!}</span>
            <input class="input @if ($error('passport_no')) is-invalid @endif" type="text" name="{{ $field('passport_no') }}" value="{{ $values['passport_no'] ?? '' }}" placeholder="Pasaport numarası" maxlength="30" autocomplete="off">
            @if ($message = $error('passport_no'))<span class="field-error">{{ $message }}</span>@endif
        </label>
        <label class="check person-foreign">
            <input type="checkbox" name="{{ $field('is_foreign') }}" value="1" data-foreign-toggle @checked($foreign)>
            <span>{{ $self ? 'Yabancı uyrukluyum (pasaportla)' : 'Yabancı uyruklu (pasaportla)' }}</span>
        </label>
    </div>
@endif

@if (JoinFields::asks('birth_date') || JoinFields::asks('gender'))
    <div class="person-pair">
        @if (JoinFields::asks('birth_date'))
            <label class="field">
                <span class="field-label">Doğum tarihi{!! $optional('birth_date') !!}</span>
                <input class="input @if ($error('birth_date')) is-invalid @endif" type="text" name="{{ $field('birth_date') }}" value="{{ $values['birth_date'] ?? '' }}" placeholder="GG.AA.YYYY" maxlength="10" inputmode="numeric" autocomplete="{{ $self ? 'bday' : 'off' }}" data-date-mask>
                @if ($message = $error('birth_date'))<span class="field-error">{{ $message }}</span>@endif
            </label>
        @endif
        @if (JoinFields::asks('gender'))
            <fieldset class="field person-gender">
                <legend class="field-label">Cinsiyet{!! $optional('gender') !!}</legend>
                <div class="choice-chips">
                    @foreach (\App\Enums\Gender::options() as $value => $label)
                        <label class="choice">
                            <input type="radio" name="{{ $field('gender') }}" value="{{ $value }}" @checked($gender === $value)>
                            <span>@include('partials.icon', ['name' => 'check', 'size' => 16, 'stroke' => 2.6])<span>{{ $label }}</span></span>
                        </label>
                    @endforeach
                </div>
                @if ($message = $error('gender'))<span class="field-error">{{ $message }}</span>@endif
            </fieldset>
        @endif
    </div>
@endif
