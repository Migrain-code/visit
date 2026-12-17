<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ $tour ? route('panel.tours.show', $tour) : route('panel.tours') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text">
            <h1 class="p-head__title">{{ $tour ? 'Turu düzenle' : 'Yeni tur' }}</h1>
            <span class="p-head__sub">{{ $tour ? $tour->title : 'Kaydedince araç eklemeye geçersin' }}</span>
        </div>
        @if ($canDelete)
            <button type="button" class="p-iconbtn" aria-label="Turu sil" style="color:#c0392b" wire:click="delete" wire:confirm="Bu tur silinsin mi? Geri alınamaz."><x-panel.icon name="trash" /></button>
        @endif
    </header>

    <form wire:submit="save" novalidate>
        <div class="p-cols">
            <div>
                <section class="p-section" style="padding-top:10px;gap:10px">
                    <h2 class="p-eyebrow">1 · Tur</h2>
                    <div class="p-card">
                        <label class="p-field"><span>Tur adı</span>
                            <input class="p-input @error('title') is-invalid @enderror" type="text" wire:model.blur="title" placeholder="Ayder Yaylası" maxlength="120" autocapitalize="words">
                            @error('title')<span class="p-error">{{ $message }}</span>@enderror
                        </label>
                        <div class="p-grid2 p-grid2--tight">
                            <label class="p-field"><span>Kalkış günü</span>
                                <input class="p-input @error('date') is-invalid @enderror" type="date" wire:model.blur="date">
                            </label>
                            <label class="p-field"><span>Saat</span>
                                <input class="p-input @error('time') is-invalid @enderror" type="time" wire:model.blur="time" step="300">
                            </label>
                        </div>
                        @error('date')<span class="p-error">{{ $message }}</span>@enderror
                        @error('time')<span class="p-error">{{ $message }}</span>@enderror
                        <label class="p-field"><span>Dönüş günü <small>günübirlikse boş</small></span>
                            <input class="p-input @error('endsOn') is-invalid @enderror" type="date" wire:model.blur="endsOn" min="{{ $date }}">
                            @error('endsOn')<span class="p-error">{{ $message }}</span>@enderror
                        </label>
                        <div class="p-grid2 p-grid2--tight">
                            <label class="p-field"><span>Kişi başı fiyat</span>
                                <div class="p-input-suffix"><input class="p-input @error('price') is-invalid @enderror" type="text" inputmode="decimal" wire:model.blur="price" placeholder="1250"><span>₺</span></div>
                            </label>
                            <label class="p-field"><span>Kontenjan <small>isteğe bağlı</small></span>
                                <input class="p-input @error('quota') is-invalid @enderror" type="number" inputmode="numeric" min="1" max="999" wire:model.blur="quota" placeholder="Araç koltuğu kadar">
                            </label>
                        </div>
                        @error('price')<span class="p-error">{{ $message }}</span>@enderror
                        @error('quota')<span class="p-error">{{ $message }}</span>@enderror
                        @if (auth()->user()->managesCommissions())
                            <label class="p-field"><span>Link komisyonu <small>kişi başı, isteğe bağlı</small></span>
                                <div class="p-input-suffix"><input class="p-input @error('referralCommission') is-invalid @enderror" type="text" inputmode="decimal" wire:model.blur="referralCommission" placeholder="Örn. 100"><span>₺</span></div>
                                <span class="p-help">Personelin kayıt linkinden gelen grubun ödemesi tamamlanınca, yolcu başına bu tutar linki paylaşan personele komisyon olarak yazılır.</span>
                                @error('referralCommission')<span class="p-error">{{ $message }}</span>@enderror
                            </label>
                        @endif
                        <label class="p-field"><span>Durum</span>
                            <select class="p-input" wire:model="status">
                                @foreach ($statuses as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <span class="p-help">Yalnız "Kayıt açık" turlara yolcu eklenebilir.</span>
                        </label>
                        <label class="p-field"><span>Tur rehberi <small>isteğe bağlı</small></span>
                            <select class="p-input" wire:model="guideId">
                                <option value="">Seçilmedi</option>
                                @foreach ($guides as $guide)
                                    <option value="{{ $guide->id }}">{{ $guide->name }}</option>
                                @endforeach
                            </select>
                            <span class="p-help">Rehber yalnız kendi turunu ve yoklamasını görür; atanınca bildirim gider.</span>
                        </label>
                    </div>
                </section>

                <section class="p-section" style="padding-top:22px;gap:10px">
                    <h2 class="p-eyebrow">2 · Sitede görünüm</h2>
                    <div class="p-card">
                        <div class="p-toggle-row" style="padding-top:0">
                            <span class="p-toggle-row__text"><span class="p-toggle-row__title">Sitede göster</span><span class="p-toggle-row__sub">Kapalıysa yalnız panelde görünür</span></span>
                            <label class="p-switch"><input type="checkbox" wire:model="isPublic" aria-label="Sitede göster"><span></span></label>
                        </div>
                        <div class="p-field"><span>Kapak görseli <small>kartta ve tur sayfasında ilk görsel</small></span>
                            <label @class(['p-upload p-upload--drop', 'has-image' => $preview])>
                                @if ($preview)
                                    <img src="{{ $preview }}" alt="">
                                @else
                                    <x-panel.icon name="image" :size="26" /><strong>Görsel seç</strong><small>JPG, PNG veya WebP · en fazla 8 MB</small>
                                @endif
                                <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" wire:model="photo" class="sr-only">
                            </label>
                            <div wire:loading wire:target="photo" class="p-help">Yükleniyor…</div>
                            @if ($preview)<button type="button" class="p-link" wire:click="removeImage" style="align-self:flex-start">Görseli kaldır</button>@endif
                            @error('photo')<span class="p-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="p-field"><span>Galeri <small>tur sayfasında kapakla birlikte kayar · {{ count($gallery) }}/{{ $galleryMax }}</small></span>
                            @if ($gallery !== [])
                                <div class="p-gallery">
                                    @foreach ($gallery as $i => $path)
                                        <figure class="p-gallery__item" wire:key="gal-{{ md5($path) }}">
                                            <img src="{{ app(\App\Services\Media\ImageVariants::class)->url($path, 400, 300) ?? media_url($path) }}" alt="" width="400" height="300" decoding="async">
                                            <span class="p-gallery__no">{{ $i + 2 }}</span>
                                            <div class="p-gallery__tools">
                                                <button type="button" wire:click="moveGalleryImage({{ $i }}, -1)" @disabled($loop->first) aria-label="Öne al"><x-panel.icon name="arrow-l" :size="15" /></button>
                                                <button type="button" wire:click="makeCover({{ $i }})" aria-label="Kapak yap" title="Kapak yap"><x-panel.icon name="star" :size="15" /></button>
                                                <button type="button" wire:click="moveGalleryImage({{ $i }}, 1)" @disabled($loop->last) aria-label="Sona al"><x-panel.icon name="arrow-r" :size="15" /></button>
                                                <button type="button" class="is-danger" wire:click="removeGalleryImage({{ $i }})" aria-label="Görseli kaldır"><x-panel.icon name="trash" :size="15" /></button>
                                            </div>
                                        </figure>
                                    @endforeach
                                </div>
                            @endif
                            @if (count($gallery) < $galleryMax)
                                <label class="p-upload p-upload--drop p-upload--slim">
                                    <x-panel.icon name="plus" :size="22" /><strong>Galeriye görsel ekle</strong><small>Birden çok seçebilirsin · her biri en fazla 8 MB</small>
                                    <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" wire:model="galleryUploads" multiple class="sr-only">
                                </label>
                            @endif
                            <div wire:loading wire:target="galleryUploads" class="p-help">Görseller yükleniyor…</div>
                            @error('galleryUploads')<span class="p-error">{{ $message }}</span>@enderror
                            @if ($errors->has('galleryUploads.*'))<span class="p-error">{{ $errors->first('galleryUploads.*') }}</span>@endif
                            @if ($gallery !== [])<span class="p-help">★ kapak yapar, oklar sırayı değiştirir. Değişiklikler "Kaydet" ile yayına girer.</span>@endif
                        </div>
                        <label class="p-field"><span>Görsel açıklaması <small>isteğe bağlı</small></span>
                            <input class="p-input" type="text" wire:model.blur="imageAlt" placeholder="Ayder'de yayla evleri" maxlength="150">
                        </label>
                        <label class="p-field"><span>Rozet</span>
                            <select class="p-input" wire:model="badge">
                                <option value="">Rozet yok</option>
                                @foreach ($badges as $b)<option value="{{ $b }}">{{ $b }}</option>@endforeach
                                @if (filled($badge) && ! in_array($badge, $badges, true))<option value="{{ $badge }}">{{ $badge }}</option>@endif
                            </select>
                        </label>
                        <label class="p-field"><span>Kısa açıklama <small>kartta görünür</small></span>
                            <textarea class="p-input @error('shortDescription') is-invalid @enderror" rows="2" wire:model.blur="shortDescription" maxlength="300" placeholder="Bulutların üstünde yayla havası, şelale ve kahvaltı."></textarea>
                            @error('shortDescription')<span class="p-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="p-field"><span>Detaylı açıklama</span>
                            <textarea class="p-input" rows="5" wire:model.blur="description" maxlength="8000" placeholder="Tur sayfasında görünür. Paragrafları boş satırla ayır; madde için satıra • ya da - ile başla."></textarea>
                        </label>
                    </div>
                </section>
            </div>

            <div>
                <section class="p-section" style="padding-top:22px;gap:10px">
                    <h2 class="p-eyebrow">3 · Buluşma noktaları</h2>
                    <p class="p-help" style="margin:0">Aracın uğradığı her yer bir nokta (ör. Zihni Derin Yerleşkesi, Rize Merkez). Sırası uğrama sırasıdır. Bu noktalar tur sayfasında harita ve "Yol tarifi" ile görünür; katılım formunda ve Yolcu ekle'de "Nereden binecek" seçeneği olur.</p>
                    @foreach ($meetingPoints as $i => $point)
                        <div class="p-card" wire:key="point-{{ $i }}">
                            <div class="p-row-between" style="gap:8px">
                                <span class="p-eyebrow" style="margin:0">{{ $i === 0 ? 'Ana kalkış noktası' : ($i + 1).'. nokta' }}</span>
                                <span style="display:flex;gap:6px">
                                    @if ($i > 0)
                                        <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="moveMeetingPointUp({{ $i }})" aria-label="Yukarı taşı"><x-panel.icon name="chev-up" :size="16" /></button>
                                    @endif
                                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="removeMeetingPoint({{ $i }})" aria-label="Noktayı sil"><x-panel.icon name="x" :size="16" /></button>
                                </span>
                            </div>
                            <div style="display:grid;grid-template-columns:minmax(0,1fr) 128px;gap:8px">
                                <label class="p-field"><span>Yer adı</span>
                                    <input class="p-input @error('meetingPoints.'.$i.'.name') is-invalid @enderror" type="text" wire:model.blur="meetingPoints.{{ $i }}.name" placeholder="{{ $i === 0 ? 'Zihni Derin Yerleşkesi önü' : 'Rize Merkez · Belediye önü' }}" maxlength="150">
                                </label>
                                <label class="p-field"><span>Alınış <small>saat</small></span>
                                    <input class="p-input @error('meetingPoints.'.$i.'.time') is-invalid @enderror" type="time" wire:model.blur="meetingPoints.{{ $i }}.time" step="300">
                                </label>
                            </div>
                            @error('meetingPoints.'.$i.'.name')<span class="p-error">{{ $message }}</span>@enderror
                            @error('meetingPoints.'.$i.'.time')<span class="p-error">{{ $message }}</span>@enderror
                            <label class="p-field"><span>Harita kodu <small>isteğe bağlı</small></span>
                                <textarea class="p-input @error('meetingPoints.'.$i.'.map') is-invalid @enderror" rows="2" wire:model.blur="meetingPoints.{{ $i }}.map" maxlength="4000" placeholder='<iframe src="https://www.google.com/maps/embed?pb=…"></iframe>' autocapitalize="none" spellcheck="false" style="font-size:13px"></textarea>
                                @if ($i === 0)<span class="p-help">Google Haritalar'da yeri aç → Paylaş → "Haritayı yerleştir" → HTML'yi kopyala. Koordinat da olur: 41.0201, 40.5234</span>@endif
                                @error('meetingPoints.'.$i.'.map')<span class="p-error">{{ $message }}</span>@enderror
                            </label>
                            <label class="p-field"><span>Yol tarifi bağlantısı <small>isteğe bağlı</small></span>
                                <input class="p-input @error('meetingPoints.'.$i.'.link') is-invalid @enderror" type="url" wire:model.blur="meetingPoints.{{ $i }}.link" maxlength="500" placeholder="https://maps.app.goo.gl/…" autocapitalize="none" spellcheck="false">
                                @if ($i === 0)<span class="p-help">Google Haritalar → Paylaş → "Bağlantıyı kopyala". Boşsa haritadaki konuma (o da yoksa yer adına) yol tarifi açılır.</span>@endif
                                @error('meetingPoints.'.$i.'.link')<span class="p-error">{{ $message }}</span>@enderror
                            </label>
                            @php $preview = \App\Support\Maps\MapLocation::embedFor($point['map'] ?? null, $point['link'] ?? null); @endphp
                            @if ($preview && ! $errors->has('meetingPoints.'.$i.'.map'))
                                <div class="p-mapframe"><iframe src="{{ $preview }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="{{ $point['name'] ?: 'Harita' }}"></iframe></div>
                            @endif
                        </div>
                    @endforeach
                    @if (count($meetingPoints) < \App\Models\TourDeparture::MEETING_POINTS_MAX)
                        <button type="button" class="p-btn p-btn--dashed p-btn--block p-btn--sm" wire:click="addMeetingPoint"><x-panel.icon name="plus" :size="16" />Buluşma noktası ekle</button>
                    @endif
                </section>

                <section class="p-section" style="padding-top:22px;gap:10px">
                    <h2 class="p-eyebrow">4 · Program</h2>
                    <div class="p-card">
                        @foreach ($program as $i => $row)
                            <div style="display:grid;grid-template-columns:84px 1fr auto;gap:8px;align-items:start" wire:key="program-{{ $i }}">
                                <input class="p-input" type="text" wire:model.blur="program.{{ $i }}.time" placeholder="07:30" maxlength="20" aria-label="Saat">
                                <div class="p-stack" style="gap:6px">
                                    <input class="p-input" type="text" wire:model.blur="program.{{ $i }}.title" placeholder="Kampüsten hareket" maxlength="120" aria-label="Başlık">
                                    <input class="p-input" type="text" wire:model.blur="program.{{ $i }}.text" placeholder="Kısa not (isteğe bağlı)" maxlength="400" aria-label="Açıklama" style="height:42px;font-size:14px">
                                </div>
                                <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="removeProgramRow({{ $i }})" aria-label="Satırı sil" style="margin-top:6px"><x-panel.icon name="x" :size="16" /></button>
                            </div>
                        @endforeach
                        <button type="button" class="p-btn p-btn--dashed p-btn--block p-btn--sm" wire:click="addProgramRow"><x-panel.icon name="plus" :size="16" />Satır ekle</button>
                    </div>
                </section>

                <section class="p-section" style="padding-top:22px;gap:10px">
                    <h2 class="p-eyebrow">5 · Dahil olanlar ve notlar</h2>
                    <div class="p-card">
                        <label class="p-field"><span>Fiyata dahil <small>her satıra bir madde</small></span>
                            <textarea class="p-input" rows="4" wire:model.blur="included" placeholder="Ulaşım&#10;Rehberlik&#10;Kahvaltı"></textarea>
                        </label>
                        <label class="p-field"><span>Dahil değil <small>her satıra bir madde</small></span>
                            <textarea class="p-input" rows="3" wire:model.blur="excluded" placeholder="Öğle yemeği&#10;Müze girişleri"></textarea>
                        </label>
                        <label class="p-field"><span>Getirmen gereken <small>tek satır</small></span>
                            <input class="p-input" type="text" wire:model.blur="requirements" placeholder="Öğrenci kimliği, yağmurluk" maxlength="150">
                        </label>
                        <label class="p-field"><span>Operasyon notu <small>yalnız ekip görür</small></span>
                            <textarea class="p-input" rows="3" wire:model.blur="notes" maxlength="2000"></textarea>
                        </label>
                    </div>
                </section>
            </div>
        </div>

        @if ($errors->any())
            <section class="p-section" style="padding-top:16px">
                <div class="p-note p-note--danger"><x-panel.icon name="alert" :size="18" /><span>Kaydedilemedi: işaretli alanları düzelt.</span></div>
            </section>
        @endif

        <div class="p-sticky">
            <div class="p-sticky__inner">
                <button type="submit" class="p-btn p-btn--sun p-btn--block" wire:loading.attr="disabled" wire:target="save,photo,galleryUploads">
                    <x-panel.icon name="check" :size="18" /><span wire:loading.remove wire:target="save">{{ $tour ? 'Kaydet' : 'Turu aç' }}</span><span wire:loading wire:target="save">Kaydediliyor…</span>
                </button>
            </div>
        </div>
    </form>
</div>
