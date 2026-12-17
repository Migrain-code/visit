<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ route('panel.more') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text"><h1 class="p-head__title">Araç filosu</h1><span class="p-head__sub">{{ $vehicles->where('is_active', true)->count() }} araç · {{ $totalSeats }} koltuk</span></div>
        @if ($canManage)
            <button type="button" class="p-btn p-btn--sm" wire:click="create" style="height:44px;border-radius:14px"><x-panel.icon name="plus" :size="16" />Araç</button>
        @endif
    </header>

    <section class="p-section" style="padding-top:4px">
        <div class="p-note"><x-panel.icon name="info" :size="18" /><span>Filo kalıcı listedir. Tura araç eklerken buradan seçince ad, koltuk, plaka ve şoför kendiliğinden dolar.</span></div>
        @if ($vehicles->isEmpty())
            <div class="p-empty"><x-panel.icon name="bus" :size="28" /><strong>Filoda araç yok</strong>@if ($canManage)<button type="button" class="p-btn p-btn--sm" wire:click="create"><x-panel.icon name="plus" :size="16" />Araç ekle</button>@endif</div>
        @else
            <div class="p-stack p-deskgrid">
                @foreach ($vehicles as $v)
                    @php($tripCount = (int) ($tripCounts[$v->id] ?? 0))
                    <button type="button" class="p-row" wire:click="{{ $canManage ? 'edit' : 'history' }}({{ $v->id }})" wire:key="v-{{ $v->id }}" style="{{ $v->is_active ? '' : 'opacity:.6' }}">
                        <span class="p-vehicle__no" style="font-size:13px">{{ $v->seat_count }}</span>
                        <span class="p-row__main">
                            <span class="p-row__title">{{ $v->name }}@if ($v->plate) <span class="p-muted" style="font-weight:600">· {{ $v->plate }}</span>@endif</span>
                            <span class="p-row__meta">{{ $v->driver_name ? 'Şoför: '.$v->driver_name : 'Şoför yazılmadı' }}@if ($v->driver_phone) · {{ $v->driver_phone }}@endif · {{ $tripCount ? $tripCount.' tur' : 'henüz tur yok' }}@if (! $v->is_active) · pasif @endif</span>
                        </span>
                        <x-panel.icon :name="$canManage ? 'edit' : 'chev'" :size="16" class="p-muted" />
                    </button>
                @endforeach
            </div>
        @endif
        @if ($inactiveCount > 0)
            <button type="button" class="p-link" style="align-self:flex-start;padding:0 4px" wire:click="$toggle('showInactive')">{{ $showInactive ? 'Pasif araçları gizle' : 'Pasif araçları göster ('.$inactiveCount.')' }}</button>
        @endif
    </section>

    @if ($showForm)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="fl-title" x-data x-on:keydown.escape.window="$wire.set('showForm', false)">
            <div class="p-sheet__backdrop" wire:click="$set('showForm', false)"></div>
            <form class="p-sheet__panel" wire:submit="save">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="fl-title">{{ $editId ? 'Aracı düzenle' : 'Yeni araç' }}</h2><p class="p-sheet__sub">Koltuk sayısına görevli koltukları dahil değildir; onu tur ekranında girersin.</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="$set('showForm', false)" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                <div class="p-grid2 p-grid2--tight" style="grid-template-columns:1.6fr 1fr">
                    <label class="p-field"><span>Araç adı</span><input class="p-input @error('name') is-invalid @enderror" type="text" wire:model="name" maxlength="100" placeholder="Otobüs (46)"></label>
                    <label class="p-field"><span>Koltuk</span><input class="p-input @error('seatCount') is-invalid @enderror" type="number" inputmode="numeric" min="1" max="120" wire:model="seatCount" placeholder="46"></label>
                </div>
                @error('name')<span class="p-error">{{ $message }}</span>@enderror
                @error('seatCount')<span class="p-error">{{ $message }}</span>@enderror
                <label class="p-field"><span>Plaka <small>isteğe bağlı</small></span><input class="p-input" type="text" wire:model="plate" maxlength="20" placeholder="53 ABC 123" autocapitalize="characters"></label>
                <div class="p-grid2 p-grid2--tight">
                    <label class="p-field"><span>Şoför</span><input class="p-input" type="text" wire:model="driverName" maxlength="100" autocapitalize="words"></label>
                    <label class="p-field"><span>Şoför telefonu</span><input class="p-input" type="tel" wire:model="driverPhone" maxlength="30" inputmode="tel"></label>
                </div>
                <label class="p-field"><span>Not <small>isteğe bağlı</small></span><input class="p-input" type="text" wire:model="notes" maxlength="500"></label>
                <div class="p-toggle-row" style="padding:0">
                    <span class="p-toggle-row__text"><span class="p-toggle-row__title">Kullanımda</span><span class="p-toggle-row__sub">Pasif araç tura eklenirken listede çıkmaz.</span></span>
                    <label class="p-switch"><input type="checkbox" wire:model="isActive" aria-label="Kullanımda"><span></span></label>
                </div>
                @if ($editId)
                    @php($editTrips = (int) ($tripCounts[$editId] ?? 0))
                    <button type="button" class="p-row" style="padding:12px 14px" wire:click="history({{ $editId }})">
                        <x-panel.icon name="calendar" :size="18" class="p-muted" />
                        <span class="p-row__main"><span class="p-row__title">Araç geçmişi</span><span class="p-row__meta">{{ $editTrips ? $editTrips.' tura gitti' : 'Henüz bir tura atanmadı' }}</span></span>
                        <x-panel.icon name="chev" :size="16" class="p-muted" />
                    </button>
                @endif
                <div class="p-sheet__actions">
                    @if ($editId)
                        <button type="button" class="p-btn p-btn--danger" style="flex:0 0 auto;padding:0 16px" wire:click="delete" wire:confirm="Araç filodan silinsin mi? Geçmiş turlardaki kayıtları korunur." aria-label="Aracı sil"><x-panel.icon name="trash" :size="18" /></button>
                    @endif
                    <button type="button" class="p-btn p-btn--ghost" wire:click="$set('showForm', false)">Vazgeç</button>
                    <button type="submit" class="p-btn"><x-panel.icon name="check" :size="18" />Kaydet</button>
                </div>
            </form>
        </div>
    @endif

    @if ($historyVehicle)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="fh-title" x-data x-on:keydown.escape.window="$wire.closeHistory()">
            <div class="p-sheet__backdrop" wire:click="closeHistory"></div>
            <div class="p-sheet__panel">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div>
                        <h2 class="p-sheet__title" id="fh-title">{{ $historyVehicle->name }}@if ($historyVehicle->plate) · {{ $historyVehicle->plate }}@endif</h2>
                        <p class="p-sheet__sub">Gittiği turlar · {{ $trips->count() }} tur, {{ $trips->sum(fn ($t) => $t->occupied_seats) }} yolcu @if ($seesCost && $trips->whereNotNull('cost')->isNotEmpty()) · {{ money_label($trips->sum('cost')) }}@endif</p>
                    </div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="closeHistory" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                @if ($trips->isEmpty())
                    <div class="p-empty" style="padding:24px 12px"><x-panel.icon name="bus" :size="26" /><strong>Bu araç henüz bir tura atanmadı</strong><span class="p-muted p-small">Tur ekranında "Araç ekle" ile filodan seçince burada görünür.</span></div>
                @else
                    <div class="p-stack" style="gap:8px;max-height:58vh;overflow-y:auto">
                        @foreach ($trips as $trip)
                            <div class="p-row" style="padding:12px 14px;cursor:default" wire:key="trip-{{ $trip->id }}">
                                <span class="p-row__main">
                                    <span class="p-row__title">{{ $trip->departure?->title ?? 'Silinmiş tur' }}</span>
                                    <span class="p-row__meta">{{ $trip->departure?->starts_at?->translatedFormat('j M Y') }}@if ($trip->plate && $trip->plate !== $historyVehicle->plate) · {{ $trip->plate }}@endif @if ($trip->driver_name) · {{ $trip->driver_name }}@endif</span>
                                </span>
                                <span style="display:flex;flex-direction:column;align-items:flex-end;gap:2px;flex:0 0 auto">
                                    <strong class="p-nowrap" style="font-size:14px">{{ $trip->occupied_seats }} / {{ $trip->usable_seats }}</strong>
                                    @if ($seesCost && $trip->cost !== null)<span class="p-small p-muted p-nowrap">{{ money_label($trip->cost) }}</span>@endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
                <div class="p-sheet__actions">
                    @if ($canManage)<button type="button" class="p-btn p-btn--ghost" wire:click="edit({{ $historyVehicle->id }})"><x-panel.icon name="edit" :size="16" />Aracı düzenle</button>@endif
                    <button type="button" class="p-btn" wire:click="closeHistory">Tamam</button>
                </div>
            </div>
        </div>
    @endif
</div>
