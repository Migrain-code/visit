<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ route(auth()->user()->usesAdminPanel() ? 'panel.more' : 'panel.home') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text"><h1 class="p-head__title">Katılım talepleri</h1><span class="p-head__sub">Siteden gelen formlar</span></div>
    </header>

    <section class="p-section" style="padding-top:4px">
        <div class="p-seg" role="tablist" aria-label="Talep durumu">
            @foreach ($tabs as $key => $label)
                <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class(['is-on' => $tab === $key]) wire:click="$set('tab', '{{ $key }}')">{{ $label }}@if ($key !== 'kayit' && $counts[$key] > 0) · {{ $counts[$key] }}@endif</button>
            @endforeach
        </div>
        @if ($mineCount > 0 || $cancelledCount > 0)
            <div class="p-row-between p-small" style="padding:0 4px">
                @if ($mineCount > 0)<button type="button" @class(['p-link', 'p-strong' => $tab === 'bana']) wire:click="$set('tab', 'bana')">Bana atanan · {{ $mineCount }}</button>@else<span></span>@endif
                @if ($cancelledCount > 0)<button type="button" @class(['p-link', 'p-strong' => $tab === 'iptal']) wire:click="$set('tab', 'iptal')" style="color:#5b6678">Olumsuz · {{ $cancelledCount }}</button>@endif
            </div>
        @endif
    </section>

    <section class="p-section" style="padding-top:12px">
        <div class="p-stack p-deskgrid">
            @forelse ($requests as $r)
                @php
                    $tour = $r->departure;
                    $left = $tour?->seats_left;
                    $over = $tour && $left !== null && $r->people_count > $left;
                    $phone = phone_digits($r->phone);
                    $wa = $phone !== '' ? 'https://wa.me/'.ltrim($phone, '+').'?text='.rawurlencode('Merhaba '.\Illuminate\Support\Str::of($r->name)->before(' ').', '.site_name().'\'dan yazıyorum'.($tour ? ', '.$tour->title.' turu için' : '').'.') : null;
                    $state = match ($r->status) {
                        'new' => ['Yeni', 'p-tag--info'],
                        'contacted' => ['Arandı', 'p-tag--warn'],
                        'reserved' => ['Kayıt oldu', 'p-tag--ok'],
                        default => ['Olumsuz', 'p-tag--danger'],
                    };
                    $canConvert = $canCreateGroup && ! $r->group && $r->status !== 'cancelled' && auth()->user()->can('convert', $r);
                @endphp
                <article class="p-card" wire:key="req-{{ $r->id }}" style="gap:14px">
                    <div class="p-row-between" style="align-items:flex-start">
                        <div style="display:flex;flex-direction:column;gap:3px;min-width:0">
                            <span style="font-size:16px;font-weight:800" class="p-ellipsis">{{ $r->name }}</span>
                            <span class="p-muted" style="font-size:13px">{{ $r->phone }} · {{ $r->created_at->diffForHumans() }}</span>
                        </div>
                        <div style="display:flex;gap:6px;align-items:center">
                            <span class="p-tag {{ $state[1] }}">{{ $state[0] }}</span>
                            <div x-data="{ open: false }" style="position:relative">
                                <button type="button" class="p-iconbtn p-iconbtn--sm" x-on:click="open = !open" x-on:click.outside="open = false" aria-label="Diğer işlemler" :aria-expanded="open"><x-panel.icon name="dots" :size="16" /></button>
                                <div class="p-menu" x-show="open" x-cloak x-transition.opacity>
                                    @if ($r->status === 'new')<button type="button" wire:click="markContacted({{ $r->id }})" x-on:click="open = false"><x-panel.icon name="phone" :size="16" />Arandı olarak işaretle</button>@endif
                                    @if ($canAssign)<button type="button" wire:click="openAssign({{ $r->id }})" x-on:click="open = false"><x-panel.icon name="user" :size="16" />{{ $r->assigned_to ? 'Personeli değiştir' : 'Personele ata' }}</button>@endif
                                    <button type="button" wire:click="openNote({{ $r->id }})" x-on:click="open = false"><x-panel.icon name="edit" :size="16" />Not ekle</button>
                                    @if (in_array($r->status, ['new', 'contacted'], true))
                                        <button type="button" class="is-danger" wire:click="markCancelled({{ $r->id }})" wire:confirm="Bu talep olumsuz olarak kapatılsın mı?" x-on:click="open = false"><x-panel.icon name="x" :size="16" />Olumsuz, kapat</button>
                                    @elseif ($r->status === 'cancelled')
                                        <button type="button" wire:click="reopen({{ $r->id }})" x-on:click="open = false"><x-panel.icon name="refresh" :size="16" />Yeniden aç</button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-tags">
                        <span class="p-tag">{{ $tour ? $tour->title.' · '.$tour->starts_at->translatedFormat('j M') : 'Genel bilgi' }}</span>
                        @if ($over)
                            <span class="p-tag p-tag--warn">{{ $r->people_count }} kişi · {{ $left > 0 ? $left.' yer var' : 'yer yok' }}</span>
                        @else
                            <span class="p-tag">{{ $r->people_count ?: 1 }} kişi</span>
                        @endif
                        @if ($r->pickup_point)<span class="p-tag">{{ $r->pickup_point }}</span>@endif
                        @if ($r->referred_by)<span class="p-tag p-tag--info" title="Personelin kayıt linkinden geldi"><x-panel.icon name="link" :size="12" />Linkten · {{ $r->referrer?->name ?? 'silinmiş personel' }}</span>@endif
                        @if ($r->assignee && (int) $r->assigned_to !== (int) $r->referred_by)<span class="p-tag p-tag--info"><x-panel.icon name="user" :size="12" />{{ $r->assignee->name }}</span>@endif
                    </div>

                    @php
                        $people = $r->people;
                        // Katılım formunda istenen ek bilgiler (TC maskeli; tamamı "Gruba dönüştür"de yolcu kartına gelir).
                        $details = fn (array $p) => collect([
                            ! empty($p['is_foreign']) ? (filled($p['passport_no'] ?? null) ? 'Pasaport '.$p['passport_no'] : 'Yabancı uyruklu') : (filled($p['tc_no'] ?? null) ? 'TC '.mb_substr($p['tc_no'], 0, 3).'******'.mb_substr($p['tc_no'], -2) : null),
                            filled($p['birth_date'] ?? null) ? \App\Support\BirthDate::format($p['birth_date']) : null,
                            filled($p['gender'] ?? null) ? \App\Enums\Gender::tryFrom($p['gender'])?->label() : null,
                        ])->filter()->implode(' · ');
                        $hasDetails = collect($people)->contains(fn ($p) => $details($p) !== '');
                    @endphp
                    @if (count($people) > 1 || $hasDetails)
                        <div class="p-companions">
                            @foreach ($people as $i => $person)
                                <span><span class="p-num p-num--sm {{ $i === 0 ? 'p-num--sun' : 'p-num--soft' }}">{{ $i + 1 }}</span><span class="p-companions__who"><span class="p-ellipsis">{{ $person['name'] }}</span>@if ($line = $details($person))<small>{{ $line }}</small>@endif</span>@if ($i > 0 && $person['phone'])<a class="p-link" href="tel:{{ phone_digits($person['phone']) }}" style="margin-left:auto">{{ $person['phone'] }}</a>@endif</span>
                            @endforeach
                        </div>
                    @endif

                    @if ($r->message)
                        <p class="p-quote">“{{ $r->message }}”</p>
                    @endif
                    @if ($r->admin_notes || $r->assignment_note)
                        <p class="p-help" style="margin:0"><strong>Not:</strong> {{ $r->admin_notes ?: $r->assignment_note }}</p>
                    @endif

                    <div class="p-reqactions">
                        <a class="p-btn p-btn--ghost p-btn--md" href="tel:{{ $phone }}"><x-panel.icon name="phone" :size="16" />Ara</a>
                        @if ($wa)
                            <a class="p-btn p-btn--ok p-btn--md" href="{{ $wa }}" target="_blank" rel="noopener"><x-panel.icon name="whatsapp" :size="16" />Yaz</a>
                        @else
                            <span class="p-btn p-btn--ghost p-btn--md" aria-disabled="true" style="opacity:.5">Yaz</span>
                        @endif
                        @if ($canConvert)
                            <a class="p-btn p-btn--md" href="{{ route('panel.groups.create', array_filter(['tur' => $tour?->id, 'talep' => $r->id])) }}"><x-panel.icon name="check" :size="16" />Gruba dönüştür</a>
                        @elseif ($r->group)
                            @can('update', $r->group)
                                <a class="p-btn p-btn--okfill p-btn--md" href="{{ route('panel.groups.edit', $r->group) }}"><x-panel.icon name="users" :size="16" />Grubu aç</a>
                            @else
                                <span class="p-btn p-btn--okfill p-btn--md"><x-panel.icon name="check" :size="16" />Kayıt oldu</span>
                            @endcan
                        @else
                            <span></span>
                        @endif
                    </div>
                </article>
            @empty
                <div class="p-empty" style="grid-column:1/-1"><x-panel.icon name="inbox" :size="28" /><strong>Bu listede talep yok</strong><p>Siteden yeni form gelince burada görünür ve sana bildirim gelir.</p></div>
            @endforelse
        </div>
    </section>

    @if ($assignOpen)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="as-title" x-data x-on:keydown.escape.window="$wire.set('assignOpen', false)">
            <div class="p-sheet__backdrop" wire:click="$set('assignOpen', false)"></div>
            <form class="p-sheet__panel" wire:submit="saveAssign">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="as-title">Talebi personele ata</h2><p class="p-sheet__sub">Atanan kişiye bildirim gider; talep "Arandı"ya geçer.</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="$set('assignOpen', false)" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                <div class="p-list" style="padding:0 14px;max-height:46vh;overflow:auto">
                    @foreach ($staff as $member)
                        <label class="p-list__row" style="padding:10px 0;cursor:pointer" wire:key="as-{{ $member->id }}">
                            <input type="radio" value="{{ $member->id }}" wire:model="assignTo" style="width:20px;height:20px;accent-color:#0d2544">
                            <span style="flex:1;min-width:0;display:flex;flex-direction:column"><span class="p-row__title">{{ $member->name }}</span><span class="p-row__meta">{{ $member->open_requests }} açık talep</span></span>
                        </label>
                    @endforeach
                </div>
                @error('assignTo')<span class="p-error">{{ $message }}</span>@enderror
                <label class="p-field"><span>Not <small>isteğe bağlı</small></span>
                    <input class="p-input" type="text" wire:model="assignNote" maxlength="500" placeholder="Akşam ara, 2 kişi daha soracak">
                </label>
                <div class="p-sheet__actions">
                    <button type="button" class="p-btn p-btn--ghost" wire:click="$set('assignOpen', false)">Vazgeç</button>
                    <button type="submit" class="p-btn"><x-panel.icon name="check" :size="18" />Ata</button>
                </div>
            </form>
        </div>
    @endif

    @if ($noteOpen)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="nt-title" x-data x-on:keydown.escape.window="$wire.set('noteOpen', false)">
            <div class="p-sheet__backdrop" wire:click="$set('noteOpen', false)"></div>
            <form class="p-sheet__panel" wire:submit="saveNote">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="nt-title">Talep notu</h2><p class="p-sheet__sub">Yalnız ekip görür.</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="$set('noteOpen', false)" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                <textarea class="p-input" rows="4" wire:model="adminNote" maxlength="2000" placeholder="Aradım, cuma dönüş yapacak."></textarea>
                @error('adminNote')<span class="p-error">{{ $message }}</span>@enderror
                <div class="p-sheet__actions">
                    <button type="button" class="p-btn p-btn--ghost" wire:click="$set('noteOpen', false)">Vazgeç</button>
                    <button type="submit" class="p-btn"><x-panel.icon name="check" :size="18" />Kaydet</button>
                </div>
            </form>
        </div>
    @endif
</div>
