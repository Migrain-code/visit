<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ route('panel.tours.show', $tour) }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text"><h1 class="p-head__title">Araçlar</h1><span class="p-head__sub">{{ $tour->title }} · {{ $tour->starts_at->translatedFormat('j F D') }}</span></div>
        <a class="p-iconbtn" href="{{ route('panel.tours.map', $tour) }}" aria-label="Canlı harita" title="Canlı harita"><x-panel.icon name="map" /></a>
        @if ($canOperate)
            <button type="button" class="p-btn p-btn--sm" style="height:44px;border-radius:14px" wire:click="newVehicle"><x-panel.icon name="plus" :size="16" />Araç</button>
        @endif
    </header>

    <div class="p-cols">
        <div>
            <section class="p-section" style="padding-top:6px">
                <div class="p-card" style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));padding:0;gap:0;border-radius:20px">
                    <div style="padding:14px;display:flex;flex-direction:column;gap:2px;border-right:1px solid #edf0f3"><span style="font-size:22px;font-weight:800">{{ $tour->capacity }}</span><span class="p-small p-muted" style="font-weight:600">koltuk</span></div>
                    <div style="padding:14px;display:flex;flex-direction:column;gap:2px;border-right:1px solid #edf0f3"><span style="font-size:22px;font-weight:800">{{ $tour->seats_taken }}</span><span class="p-small p-muted" style="font-weight:600">yolcu</span></div>
                    <div style="padding:14px;display:flex;flex-direction:column;gap:2px"><span style="font-size:22px;font-weight:800;color:{{ $waiting->sum('passenger_count') > 0 ? '#b4570a' : '#137a43' }}">{{ $waiting->sum('passenger_count') }}</span><span class="p-small p-muted" style="font-weight:600">bekliyor</span></div>
                </div>
            </section>

            @if ($waiting->isNotEmpty())
                <section class="p-section" style="padding-top:16px">
                    <div class="p-card" style="background:#fff7e6;border-color:#f2d9a6;gap:12px">
                        <div class="p-row-between"><span style="font-size:15px;font-weight:800">Araca yerleşmeyenler</span><span class="p-small" style="color:#8a4b00;font-weight:700">{{ $waiting->count() }} grup · {{ $waiting->sum('passenger_count') }} kişi</span></div>
                        <div class="p-stack">
                            @foreach ($waiting as $group)
                                <button type="button" class="p-row" style="padding:10px 12px;border-radius:14px;border:0;gap:10px" @if ($canOperate) wire:click="openMove({{ $group->id }})" @else disabled @endif wire:key="w-{{ $group->id }}">
                                    <span class="p-num" style="width:34px;height:34px;border-radius:10px;background:#fff1d6;color:#8a4b00;font-size:13px">{{ $group->passenger_count }}</span>
                                    <span class="p-row__title" style="flex:1;font-size:14px">{{ $group->name }} · {{ \Illuminate\Support\Str::limit($group->contact_name, 16) }}</span>
                                    @if ($canOperate)<span class="p-small p-muted p-nowrap">Taşı →</span>@endif
                                </button>
                            @endforeach
                        </div>
                        @if ($canOperate)
                            <button type="button" class="p-btn p-btn--md p-btn--block" wire:click="autoPlace" wire:loading.attr="disabled" wire:target="autoPlace" @disabled($vehicles->isEmpty())>
                                <x-panel.icon name="auto" :size="18" /><span wire:loading.remove wire:target="autoPlace">Otomatik yerleştir</span><span wire:loading wire:target="autoPlace">Yerleştiriliyor…</span>
                            </button>
                        @endif
                        <span class="p-small" style="color:#6b5a33;line-height:1.45">Gruplar bölünmez. Önce kalabalık gruplar, en az araçla yerleşir. Elle taşıdıkların yerinde kalır.@if ($vehicles->isEmpty()) <strong>Önce araç ekle.</strong>@endif</span>
                    </div>
                </section>
            @elseif ($tour->seats_taken > 0)
                <section class="p-section" style="padding-top:16px">
                    <div class="p-note p-note--ok" style="align-items:center;border-radius:18px;padding:14px 16px">
                        <x-panel.icon name="check" :size="20" />
                        <span style="font-size:14px;font-weight:700">Herkes bir araca yerleşti</span>
                        @if ($canOperate && $undo !== [])
                            <button type="button" class="p-btn p-btn--sm" style="height:36px;background:#fff;color:#137a43;font-size:12px;flex:0 0 auto" wire:click="undoPlace">Geri al</button>
                        @elseif ($canOperate)
                            <button type="button" class="p-btn p-btn--sm" style="height:36px;background:#fff;color:#137a43;font-size:12px;flex:0 0 auto" wire:click="redistribute" wire:confirm="Sabitlenmemiş bütün gruplar araçtan çıkarılıp yeniden dağıtılsın mı? Elle taşıdıkların yerinde kalır.">Baştan dağıt</button>
                        @endif
                    </div>
                </section>
            @endif
        </div>

        <div>
            <section class="p-section" style="padding-top:20px">
                @forelse ($vehicles as $vehicle)
                    @php
                        $over = $vehicle->occupied_seats > $vehicle->usable_seats;
                        $pct = $vehicle->usable_seats > 0 ? min(100, round($vehicle->occupied_seats * 100 / $vehicle->usable_seats)) : 0;
                    @endphp
                    <div class="p-card" style="gap:14px" wire:key="v-{{ $vehicle->id }}">
                        <div style="display:flex;align-items:center;gap:12px">
                            <span class="p-vehicle__no" style="width:44px;height:44px;border-radius:13px;font-size:15px">{{ $loop->iteration }}</span>
                            <div class="p-row__main"><span style="font-size:15px;font-weight:800" class="p-ellipsis">{{ collect([$vehicle->plate, $vehicle->name])->filter()->implode(' · ') }}</span><span class="p-row__meta">{{ $vehicle->seat_count }} koltuk{{ $vehicle->reserved_seats ? ' ('.$vehicle->reserved_seats.' görevli)' : '' }}{{ $vehicle->guide ? ' · Rehber '.\Illuminate\Support\Str::before($vehicle->guide->name.' ', ' ') : '' }}</span></div>
                            <span style="font-size:15px;font-weight:800" class="{{ $over ? 'p-danger' : '' }}">{{ $vehicle->occupied_seats }}/{{ $vehicle->usable_seats }}</span>
                        </div>
                        <div class="p-bar p-bar--lg {{ $over ? 'p-bar--danger' : ($pct >= 100 ? 'p-bar--ok' : '') }}"><span style="width: {{ $pct }}%"></span></div>
                        @if ($vehicle->groups->isNotEmpty())
                            <div class="p-vehicle__groups">
                                @foreach ($vehicle->groups as $group)
                                    <button type="button" class="p-tag" style="padding:7px 10px;border-radius:10px;border:0;{{ $group->is_pinned ? 'background:#0d2544;color:#fff' : 'background:#f4f5f7;color:#0d2544' }}" @if ($canOperate) wire:click="openMove({{ $group->id }})" @else disabled @endif>
                                        {{ $group->name }}{{ $group->is_pinned ? ' · sabit' : '' }}<span style="padding:1px 6px;border-radius:6px;background:{{ $group->is_pinned ? 'rgba(255,255,255,.18)' : 'rgba(13,37,68,.08)' }};font-size:11px">{{ $group->passenger_count }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <span class="p-small p-muted">Bu araçta henüz grup yok.</span>
                        @endif
                        <div class="p-row-between p-small p-muted" style="padding-top:12px;border-top:1px solid #edf0f3">
                            <span class="p-ellipsis">{{ $vehicle->driver_name ? 'Şoför '.$vehicle->driver_name : 'Şoför yazılmadı' }}@if ($vehicle->driver_phone) · <a href="tel:{{ preg_replace('/[^0-9+]/', '', $vehicle->driver_phone) }}">{{ $vehicle->driver_phone }}</a>@endif</span>
                            <span style="display:flex;align-items:center;gap:10px">
                                @if ($seesCost && $vehicle->cost !== null)<strong style="color:#0d2544">{{ money_label($vehicle->cost) }}</strong>@endif
                                @if ($canOperate)<button type="button" class="p-link" wire:click="editVehicle({{ $vehicle->id }})">Düzenle</button>@endif
                            </span>
                        </div>
                    </div>
                @empty
                    <div class="p-empty"><x-panel.icon name="bus" :size="28" /><strong>Bu tura araç eklenmedi</strong><p>Filodan araç seç; koltuk, plaka ve şoför kendiliğinden dolar.</p>
                        @if ($canOperate)<button type="button" class="p-btn p-btn--sm" wire:click="newVehicle"><x-panel.icon name="plus" :size="16" />Araç ekle</button>@endif
                    </div>
                @endforelse
            </section>
        </div>
    </div>

    {{-- Taşı penceresi --}}
    @if ($moveGroup)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="move-title" x-data x-on:keydown.escape.window="$wire.closeMove()">
            <div class="p-sheet__backdrop" wire:click="closeMove"></div>
            <div class="p-sheet__panel">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="move-title">{{ $moveGroup->name }} · {{ $moveGroup->passenger_count }} kişi</h2><p class="p-sheet__sub">Seçtiğin araca sabitlenir; "Otomatik yerleştir" onu yerinden oynatmaz.</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="closeMove" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                <div class="p-stack">
                    @foreach ($vehicles as $vehicle)
                        @php
                            $here = (int) $moveGroup->departure_vehicle_id === (int) $vehicle->id;
                            $free = $vehicle->usable_seats - $vehicle->occupied_seats + ($here ? $moveGroup->passenger_count : 0);
                            $fits = $free >= $moveGroup->passenger_count;
                        @endphp
                        <button type="button" class="p-row" @disabled(! $fits || $here) wire:click="moveTo({{ $vehicle->id }})" style="{{ $here ? 'border-color:#0d2544' : '' }}">
                            <span class="p-vehicle__no">{{ $loop->iteration }}</span>
                            <span class="p-row__main"><span class="p-row__title">{{ $vehicle->plate ?: $vehicle->name }}</span><span class="p-row__meta">{{ $free }} boş koltuk{{ $fits ? '' : ' · sığmıyor' }}</span></span>
                            @if ($here)<span class="p-tag p-tag--navy">Burada</span>@elseif ($fits)<x-panel.icon name="move" :size="18" />@endif
                        </button>
                    @endforeach
                </div>
                @if ($moveGroup->departure_vehicle_id)
                    <button type="button" class="p-btn p-btn--danger" wire:click="moveTo(null)">Araçtan çıkar (bekleyenlere al)</button>
                @endif
            </div>
        </div>
    @endif

    {{-- Araç ekle / düzenle --}}
    @if ($showVehicleForm)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="veh-title" x-data x-on:keydown.escape.window="$wire.set('showVehicleForm', false)">
            <div class="p-sheet__backdrop" wire:click="$set('showVehicleForm', false)"></div>
            <form class="p-sheet__panel" wire:submit="saveVehicle">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="veh-title">{{ $editingVehicleId ? 'Aracı düzenle' : 'Araç ekle' }}</h2><p class="p-sheet__sub">Filodan seçersen bilgiler dolar; bu tura özel değiştirebilirsin.</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="$set('showVehicleForm', false)" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                <label class="p-field"><span>Filodan seç</span>
                    <select class="p-input" wire:model.live="vehicle.vehicle_id">
                        <option value="">Elle gir</option>
                        @foreach ($fleet as $f)<option value="{{ $f->id }}">{{ $f->label }}</option>@endforeach
                    </select>
                </label>
                <div class="p-grid2 p-grid2--tight">
                    <label class="p-field"><span>Araç adı</span><input class="p-input @error('name') is-invalid @enderror" type="text" wire:model="vehicle.name" placeholder="46 koltuklu otobüs">@error('name')<span class="p-error">{{ $message }}</span>@enderror</label>
                    <label class="p-field"><span>Plaka</span><input class="p-input" type="text" wire:model="vehicle.plate" placeholder="53 AB 123" autocapitalize="characters"></label>
                </div>
                <div class="p-grid2 p-grid2--tight">
                    <label class="p-field"><span>Koltuk</span><input class="p-input @error('seat_count') is-invalid @enderror" type="number" min="1" max="100" inputmode="numeric" wire:model="vehicle.seat_count">@error('seat_count')<span class="p-error">{{ $message }}</span>@enderror</label>
                    <label class="p-field"><span>Görevli koltuğu <small>rehber vb.</small></span><input class="p-input @error('reserved_seats') is-invalid @enderror" type="number" min="0" inputmode="numeric" wire:model="vehicle.reserved_seats">@error('reserved_seats')<span class="p-error">{{ $message }}</span>@enderror</label>
                </div>
                <div class="p-grid2 p-grid2--tight">
                    <label class="p-field"><span>Şoför</span><input class="p-input" type="text" wire:model="vehicle.driver_name"></label>
                    <label class="p-field"><span>Şoför telefonu</span><input class="p-input" type="tel" inputmode="tel" wire:model="vehicle.driver_phone"></label>
                </div>
                <div class="p-grid2 p-grid2--tight">
                    <label class="p-field"><span>Araç ücreti</span><span class="p-input-suffix"><input class="p-input @error('cost') is-invalid @enderror" type="number" min="0" step="0.01" inputmode="decimal" wire:model="vehicle.cost"><span>₺</span></span>@error('cost')<span class="p-error">{{ $message }}</span>@enderror</label>
                    <label class="p-field"><span>Araç rehberi</span>
                        <select class="p-input" wire:model="vehicle.guide_id"><option value="">Yok</option>@foreach ($staff as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
                    </label>
                </div>
                <label class="p-field"><span>Not</span><input class="p-input" type="text" wire:model="vehicle.notes" maxlength="500"></label>
                @if ($editingVehicleId)
                    <span class="p-help">Koltuğu azaltırsan ve araç taşarsa içindeki gruplar bekleyenlere döner (gruplar bölünmez).</span>
                @endif
                <div class="p-sheet__actions">
                    @if ($editingVehicleId)
                        <button type="button" class="p-btn p-btn--danger" style="flex:0 0 auto" wire:click="deleteVehicle({{ $editingVehicleId }})" wire:confirm="Araç turdan çıkarılsın mı? İçindeki gruplar bekleyenlere döner." aria-label="Aracı kaldır"><x-panel.icon name="trash" :size="18" /></button>
                    @endif
                    <button type="button" class="p-btn p-btn--ghost" wire:click="$set('showVehicleForm', false)">Vazgeç</button>
                    <button type="submit" class="p-btn"><x-panel.icon name="check" :size="18" />Kaydet</button>
                </div>
            </form>
        </div>
    @endif
</div>
