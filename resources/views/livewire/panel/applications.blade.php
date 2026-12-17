<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ route('panel.more') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text"><h1 class="p-head__title">İş başvuruları</h1><span class="p-head__sub">Siteden gelen başvurular ve özgeçmişler</span></div>
    </header>

    <section class="p-section" style="padding-top:4px">
        <div class="p-seg" role="tablist" aria-label="Başvuru durumu">
            <button type="button" role="tab" @class(['is-on' => $tab !== 'kapali']) wire:click="$set('tab', 'acik')">Açık · {{ $openCount }}</button>
            <button type="button" role="tab" @class(['is-on' => $tab === 'kapali']) wire:click="$set('tab', 'kapali')">Sonuçlanan · {{ $closedCount }}</button>
        </div>
    </section>

    <section class="p-section" style="padding-top:12px">
        <div class="p-stack p-deskgrid">
            @forelse ($applications as $a)
                @php
                    $tone = match ($a->status) { 'new' => 'p-tag--info', 'reviewing', 'interview' => 'p-tag--warn', 'accepted' => 'p-tag--ok', default => 'p-tag--danger' };
                    $phone = phone_digits($a->phone);
                @endphp
                <article class="p-card" wire:key="app-{{ $a->id }}" style="gap:12px">
                    <button type="button" class="p-row-between" wire:click="toggle({{ $a->id }})" style="border:0;background:none;padding:0;font:inherit;color:inherit;text-align:left;align-items:flex-start;cursor:pointer" aria-expanded="{{ $openId === $a->id ? 'true' : 'false' }}">
                        <span style="display:flex;flex-direction:column;gap:3px;min-width:0">
                            <span style="font-size:16px;font-weight:800" class="p-ellipsis">{{ $a->name }}</span>
                            <span class="p-muted" style="font-size:13px">{{ $a->position ?: 'Pozisyon belirtilmedi' }} · {{ $a->created_at->diffForHumans() }}</span>
                        </span>
                        <span class="p-tag {{ $tone }}">{{ $a->status_label }}</span>
                    </button>

                    @if ($openId === $a->id)
                        <div class="p-kv"><span>Telefon</span><a class="p-link" href="tel:{{ $phone }}">{{ $a->phone }}</a></div>
                        @if ($a->email)<div class="p-kv"><span>E-posta</span><a class="p-link p-ellipsis" href="mailto:{{ $a->email }}">{{ $a->email }}</a></div>@endif
                        @if ($a->birth_date)<div class="p-kv"><span>Doğum tarihi</span><strong>{{ $a->birth_date->format('d.m.Y') }}</strong></div>@endif
                        @if ($a->message)<p class="p-quote">{{ $a->message }}</p>@endif

                        <div class="p-field"><span>Durum</span>
                            <div class="p-scroller" style="margin:0 -2px;padding:2px">
                                @foreach ($statuses as $value => $label)
                                    <button type="button" @class(['p-chip', 'is-active' => $a->status === $value]) wire:click="setStatus({{ $a->id }}, '{{ $value }}')">{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>
                        <label class="p-field"><span>Not <small>yalnız ekip görür</small></span>
                            <textarea class="p-input" rows="3" wire:model="note" maxlength="2000" placeholder="Görüşme cuma 14:00"></textarea>
                        </label>
                        <div class="p-btnrow" style="--n:2">
                            <button type="button" class="p-btn p-btn--ghost p-btn--sm" wire:click="saveNote({{ $a->id }})"><x-panel.icon name="check" :size="16" />Notu kaydet</button>
                            @if ($a->cv_url)<a class="p-btn p-btn--sm" href="{{ $a->cv_url }}"><x-panel.icon name="download" :size="16" />Özgeçmiş</a>@endif
                        </div>
                        <div class="p-reqactions" style="grid-template-columns:1fr 1fr">
                            <a class="p-btn p-btn--ghost" href="tel:{{ $phone }}"><x-panel.icon name="phone" :size="16" />Ara</a>
                            @if ($phone !== '')<a class="p-btn p-btn--ok" href="https://wa.me/{{ ltrim($phone, '+') }}" target="_blank" rel="noopener"><x-panel.icon name="whatsapp" :size="16" />Yaz</a>@endif
                        </div>
                        @if ($canDelete)
                            <button type="button" class="p-link" style="color:#c0392b;align-self:flex-start" wire:click="delete({{ $a->id }})" wire:confirm="Başvuru ve özgeçmiş dosyası silinsin mi?">Başvuruyu sil</button>
                        @endif
                    @endif
                </article>
            @empty
                <div class="p-empty" style="grid-column:1/-1"><x-panel.icon name="briefcase" :size="28" /><strong>Başvuru yok</strong><p>Sitedeki "Ekibe katıl" formundan gelenler burada görünür.</p></div>
            @endforelse
        </div>
    </section>
</div>
