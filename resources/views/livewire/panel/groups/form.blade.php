<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ $editing ? route('panel.groups') : ($fromRequest ? route('panel.requests') : route('panel.home')) }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text">
            <h1 class="p-head__title">{{ $editing ? 'Grubu düzenle' : ($fromRequest ? 'Gruba dönüştür' : 'Yolcu ekle') }}</h1>
            <span class="p-head__sub">{{ $editing ? $name : ($fromRequest ? 'Talep: '.$fromRequest->name : 'Kaydedince bir grup olur') }}</span>
        </div>
        @if ($canDelete)
            <button type="button" class="p-iconbtn" aria-label="Grubu sil" style="color:#c0392b"
                    wire:click="delete" wire:confirm="Bu grup ve içindeki tüm yolcular silinsin mi? Bu işlem geri alınamaz."><x-panel.icon name="trash" /></button>
        @endif
    </header>

    <form wire:submit="save" novalidate>
        {{-- 1 · Tur --}}
        <section class="p-section p-section--flush" style="padding-top:10px">
            <h2 class="p-eyebrow" style="margin:0 20px">1 · Tur</h2>
            @if ($tours->isEmpty())
                <div style="padding:0 16px"><div class="p-empty"><x-panel.icon name="calendar" :size="28" /><strong>Kayda açık tur yok</strong><p>Yeni tur açılınca buradan yolcu eklenebilir.</p></div></div>
            @else
                <div class="p-scroller" role="radiogroup" aria-label="Tur seç">
                    @foreach ($tours as $t)
                        @php $left = $t->seats_left; @endphp
                        <button type="button" role="radio" aria-checked="{{ $tourId === $t->id ? 'true' : 'false' }}"
                                @class(['p-pick', 'is-active' => $tourId === $t->id, 'is-full' => $t->is_full && $tourId !== $t->id])
                                wire:click="pickTour({{ $t->id }})" wire:key="tour-{{ $t->id }}">
                            <span class="p-pick__name">{{ $t->title }}</span>
                            <span class="p-pick__date">{{ $t->starts_at->translatedFormat('j M D') }}</span>
                            <span class="p-pick__left">{{ $left === null ? 'Araç atanmadı' : ($left === 0 ? 'Doldu' : $left.' boş') }}</span>
                        </button>
                    @endforeach
                </div>
            @endif
            @error('tour_departure_id')<span class="p-error" style="margin:0 20px">{{ $message }}</span>@enderror
            <div class="p-note" style="margin:0 16px">
                <x-panel.icon name="info" :size="18" />
                <span>Bu gruptaki herkes aynı araçta oturur.@if ($tour && $tour->is_full) <strong>Tur dolu görünüyor;</strong> kaydedersen kapasite aşılır, yöneticiye bildirim gider.@endif</span>
            </div>
        </section>

        {{-- 2 · Yolcular --}}
        <section class="p-section" style="padding-top:26px;gap:10px">
            <h2 class="p-eyebrow" style="margin-bottom:2px">2 · Yolcular</h2>

            @foreach ($passengers as $i => $p)
                <div class="p-card" wire:key="passenger-{{ $p['id'] ?? 'new' }}-{{ $i }}">
                    <div class="p-row-between" style="min-height:36px">
                        <span style="display:flex;align-items:center;gap:10px;font-weight:800;font-size:15px;min-width:0">
                            <span class="p-num p-num--sm {{ $i === 0 ? 'p-num--sun' : 'p-num--soft' }}">{{ $i + 1 }}</span>
                            <span class="p-ellipsis">{{ trim(($p['first_name'] ?? '').' '.($p['last_name'] ?? '')) ?: ($i === 0 ? 'İlk yolcu (iletişim kişisi)' : 'Yolcu '.($i + 1)) }}</span>
                        </span>
                        @if (count($passengers) > 1)
                            <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="removePassenger({{ $i }})" aria-label="Yolcuyu çıkar"><x-panel.icon name="trash" :size="16" /></button>
                        @endif
                    </div>

                    <div class="p-grid2 p-grid2--tight">
                        <label class="p-field"><span>Ad</span>
                            <input class="p-input @error('passengers.'.$i.'.first_name') is-invalid @enderror" type="text" placeholder="Ad" wire:model.blur="passengers.{{ $i }}.first_name" autocomplete="off" autocapitalize="words" maxlength="60">
                        </label>
                        <label class="p-field"><span>Soyad</span>
                            <input class="p-input @error('passengers.'.$i.'.last_name') is-invalid @enderror" type="text" placeholder="Soyad" wire:model.blur="passengers.{{ $i }}.last_name" autocomplete="off" autocapitalize="words" maxlength="60">
                        </label>
                    </div>

                    <label class="p-field"><span>Telefon</span>
                        <input class="p-input @error('passengers.'.$i.'.phone') is-invalid @enderror" type="tel" placeholder="05xx xxx xx xx" wire:model="passengers.{{ $i }}.phone" inputmode="tel" autocomplete="off" maxlength="30">
                    </label>

                    @if ($p['is_foreign'] ?? false)
                        <label class="p-field"><span>Pasaport no</span>
                            <input class="p-input @error('passengers.'.$i.'.passport_no') is-invalid @enderror" type="text" placeholder="Pasaport numarası" wire:model="passengers.{{ $i }}.passport_no" autocomplete="off" maxlength="30">
                            @error('passengers.'.$i.'.passport_no')<span class="p-error">{{ $message }}</span>@enderror
                        </label>
                    @else
                        <label class="p-field"><span>TC kimlik no</span>
                            <input class="p-input @error('passengers.'.$i.'.tc_no') is-invalid @enderror" type="text" inputmode="numeric" placeholder="11 hane" maxlength="11" wire:model.blur="passengers.{{ $i }}.tc_no" autocomplete="off">
                            @error('passengers.'.$i.'.tc_no')<span class="p-error">{{ $message }}</span>@enderror
                        </label>
                    @endif

                    {{-- Listeden seçilir ya da elle yazılır (otel adı, adres…): öneriler turun buluşma noktaları. --}}
                    <label class="p-field"><span>Nereden binecek</span>
                        <input class="p-input @error('passengers.'.$i.'.pickup_point') is-invalid @enderror" type="text" list="pickup-options" placeholder="{{ $pickupPoints !== [] ? 'Seç ya da yaz (otel, adres…)' : 'Otel adı, adres, durak…' }}" wire:model.blur="passengers.{{ $i }}.pickup_point" autocomplete="off" maxlength="150">
                        @error('passengers.'.$i.'.pickup_point')<span class="p-error">{{ $message }}</span>@enderror
                    </label>

                    <div class="p-grid2 p-grid2--tight" style="align-items:end">
                        <div class="p-field"><span>Cinsiyet</span>
                            <div class="p-seg" role="radiogroup" aria-label="Cinsiyet" @error('passengers.'.$i.'.gender') style="box-shadow:0 0 0 1.5px #e0452b" @enderror>
                                <button type="button" role="radio" aria-checked="{{ ($p['gender'] ?? null) === 'female' ? 'true' : 'false' }}" @class(['is-on' => ($p['gender'] ?? null) === 'female']) wire:click="setGender({{ $i }}, 'female')">Kadın</button>
                                <button type="button" role="radio" aria-checked="{{ ($p['gender'] ?? null) === 'male' ? 'true' : 'false' }}" @class(['is-on' => ($p['gender'] ?? null) === 'male']) wire:click="setGender({{ $i }}, 'male')">Erkek</button>
                            </div>
                        </div>
                        <label class="p-field"><span>Doğum tarihi</span>
                            <input class="p-input @error('passengers.'.$i.'.birth_date') is-invalid @enderror" type="text" inputmode="numeric" placeholder="GG.AA.YYYY" x-mask="99.99.9999" wire:model.blur="passengers.{{ $i }}.birth_date" autocomplete="off" maxlength="10">
                        </label>
                    </div>
                    @error('passengers.'.$i.'.birth_date')<span class="p-error">{{ $message }}</span>@enderror
                    @if (blank($p['birth_date'] ?? null) && filled($p['age'] ?? null))
                        <span class="p-help">Eski kayıt: {{ $p['age'] }} yaş. Doğum tarihini yazarsan yaş ondan hesaplanır.</span>
                    @endif

                    <div x-data="{ more: {{ filled($p['notes'] ?? null) || ($p['is_foreign'] ?? false) ? 'true' : 'false' }} }">
                        <button type="button" class="p-link" x-show="!more" x-on:click="more = true">+ Not / yabancı uyruklu</button>
                        <div x-show="more" x-cloak class="p-form">
                            <label class="p-field"><span>Not <small>isteğe bağlı</small></span>
                                <input class="p-input" type="text" placeholder="Koltuk tercihi, sağlık durumu…" wire:model="passengers.{{ $i }}.notes" maxlength="255">
                            </label>
                            <label class="p-checkline"><input type="checkbox" wire:model.live="passengers.{{ $i }}.is_foreign">Yabancı uyruklu (pasaportla)</label>
                        </div>
                    </div>
                </div>
            @endforeach
            <datalist id="pickup-options">
                @foreach ($pickupPoints as $point)
                    <option value="{{ $point }}"></option>
                @endforeach
            </datalist>

            @if ($errors->has('passengers.*') || $errors->has('passengers'))
                <div class="p-note p-note--danger"><x-panel.icon name="alert" :size="18" /><div>
                    @foreach (collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'passengers'))->flatten()->unique()->take(4) as $message)
                        <div>{{ $message }}</div>
                    @endforeach
                </div></div>
            @endif

            <button type="button" class="p-btn p-btn--dashed p-btn--block" wire:click="addPassenger"><x-panel.icon name="plus" :size="18" />Yolcu ekle</button>
        </section>

        {{-- 3 · Ödeme ve not --}}
        <section class="p-section" style="padding-top:26px;gap:10px">
            <h2 class="p-eyebrow" style="margin-bottom:2px">3 · Ödeme ve not</h2>
            <div class="p-card">
                <div class="p-seg p-seg--sm" role="radiogroup" aria-label="Kayıt durumu">
                    <button type="button" @class(['is-on' => $status === 'confirmed']) wire:click="$set('status', 'confirmed')">Kesin kayıt</button>
                    <button type="button" @class(['is-on' => $status === 'pending']) wire:click="$set('status', 'pending')">Opsiyon</button>
                    @if ($editing)
                        <button type="button" @class(['is-on' => $status === 'cancelled']) wire:click="$set('status', 'cancelled')">İptal</button>
                    @endif
                </div>
                @if ($status === 'pending')
                    <span class="p-help">Opsiyon da koltuk tutar; TC ve cinsiyet sonradan tamamlanabilir.</span>
                @elseif ($status === 'cancelled')
                    <span class="p-help p-danger">İptal edilen grup koltuk tutmaz ve araçtan çıkar.</span>
                @endif

                <div class="p-kv"><span>Toplam tutar</span>
                    <strong>{{ $total !== null ? money_label($total) : '—' }}
                        <button type="button" class="p-link" style="margin-left:6px" wire:click="$toggle('customTotal')">{{ $customTotal ? 'otomatik' : 'değiştir' }}</button>
                    </strong>
                </div>
                @if ($customTotal)
                    <label class="p-field"><span>Toplam tutar (elle)</span>
                        <span class="p-input-suffix"><input class="p-input @error('total_price') is-invalid @enderror" type="text" inputmode="decimal" placeholder="0" wire:model.live.debounce.400ms="totalPrice"><span>₺</span></span>
                    </label>
                @elseif ($tour && $tour->price_label)
                    <span class="p-help">{{ count($passengers) }} × {{ $tour->price_label }}</span>
                @endif

                <label class="p-field"><span>Alınan ödeme @if ($remaining !== null && $remaining > 0)<small>{{ money_label($remaining) }} kalır</small>@endif</span>
                    <span class="p-input-suffix"><input class="p-input @error('paid_amount') is-invalid @enderror" type="text" inputmode="decimal" placeholder="0" wire:model.live.debounce.400ms="paidAmount"><span>₺</span></span>
                </label>
                <label class="p-field"><span>Not</span>
                    <input class="p-input" type="text" placeholder="Örn. ödemenin yarısı dekontla geldi" wire:model="notes" maxlength="2000">
                </label>
                @if ($editing)
                    <label class="p-field"><span>Grup adı</span>
                        <input class="p-input" type="text" wire:model="name" maxlength="100">
                    </label>
                @endif
            </div>
        </section>

        <div class="p-sticky">
            <div class="p-sticky__inner">
                <div class="p-sticky__info">
                    <span class="p-sticky__label">{{ $tour?->title ?? 'Tur seçilmedi' }}</span>
                    <span class="p-sticky__value">{{ count($passengers) }} yolcu{{ $total !== null ? ' · '.money_label($total) : '' }}</span>
                </div>
                <button class="p-btn" type="submit" wire:loading.attr="disabled" wire:target="save" @disabled($tours->isEmpty())>
                    <x-panel.icon name="check" :size="18" />
                    <span wire:loading.remove wire:target="save">{{ $editing ? 'Kaydet' : 'Grubu kaydet' }}</span>
                    <span wire:loading wire:target="save">Kaydediliyor…</span>
                </button>
            </div>
        </div>
    </form>
</div>
