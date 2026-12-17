<div>
    <header class="p-top">
        <div class="p-top__text"><span class="p-top__sub">Tur kalkış tarihine göre</span><h1 class="p-top__title">Kasa</h1></div>
        @if ($canLedger)
            <button type="button" class="p-btn p-btn--sm p-btn--white" wire:click="openLedger" style="height:44px;border-radius:14px"><x-panel.icon name="plus" :size="16" />Hareket</button>
        @endif
    </header>

    <div class="p-cols">
        <div>
            <section class="p-section" style="padding-top:6px">
                <div class="p-seg" role="tablist" aria-label="Dönem">
                    @foreach ($periods as $key => $p)
                        <button type="button" role="tab" aria-selected="{{ $period === $key ? 'true' : 'false' }}" @class(['is-on' => $period === $key]) wire:click="$set('period', '{{ $key }}')">{{ $p['label'] }}</button>
                    @endforeach
                </div>

                <div class="p-card p-card--navy">
                    <div style="display:flex;flex-direction:column;gap:6px">
                        <span style="font-size:13px;color:rgba(255,255,255,.72);font-weight:600">Kasada kalan · {{ $tours->count() }} tur</span>
                        <span style="font-size:36px;font-weight:800;letter-spacing:-.02em;line-height:1;{{ $net < 0 ? 'color:#ff9d8a' : '' }}">{{ money_label($net) }}</span>
                    </div>
                    @php $sum = max(1, $income + $expense); @endphp
                    <div class="p-split" aria-hidden="true"><span style="width: {{ round($income / $sum * 100) }}%"></span><span></span></div>
                    <div class="p-grid2 p-grid2--tight">
                        <div class="p-glass"><span>Gelir</span><strong style="color:#8fe0b3">{{ money_label($income) }}</strong></div>
                        <div class="p-glass"><span>Gider</span><strong style="color:#ffb4a6">{{ money_label($expense) }}</strong></div>
                    </div>
                </div>

                <div class="p-card" style="gap:12px">
                    @foreach ($breakdown as [$label, $amount, $color])
                        <div class="p-row-between" style="font-size:14px">
                            <span style="display:flex;align-items:center;gap:10px;font-weight:600"><span style="width:10px;height:10px;border-radius:3px;background:{{ $color }}"></span>{{ $label }}</span>
                            <strong>{{ money_label($amount) }}</strong>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="p-section">
                <h2 class="p-eyebrow">Turlara göre</h2>
                @if ($tours->isEmpty())
                    <div class="p-empty"><x-panel.icon name="wallet" :size="28" /><strong>Bu dönemde tur yok</strong></div>
                @else
                    <div class="p-tablewrap">
                        <table class="p-table">
                            <thead><tr><th scope="col">Tur</th><th scope="col">Gelir</th><th scope="col">Gider</th><th scope="col">Kalan</th></tr></thead>
                            <tbody>
                                @foreach ($tours as $t)
                                    <tr wire:key="t-{{ $t->id }}">
                                        <th scope="row"><a href="{{ route('panel.tours.show', ['tour' => $t, 'sekme' => 'kasa']) }}">{{ $t->title }}</a><br><span>{{ $t->starts_at->translatedFormat('j M') }} · {{ $t->seats_taken }} yolcu</span></th>
                                        <td>{{ number_format($t->total_income, 0, ',', '.') }}</td>
                                        <td>{{ number_format($t->total_expense, 0, ',', '.') }}</td>
                                        <td @class(['is-neg' => $t->net < 0, 'is-pos' => $t->net > 0])>{{ number_format($t->net, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><th scope="row">Toplam</th><td>{{ number_format($income, 0, ',', '.') }}</td><td>{{ number_format($expense, 0, ',', '.') }}</td><td @class(['is-neg' => $net < 0])>{{ number_format($net, 0, ',', '.') }}</td></tr></tfoot>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <div>
            <section class="p-section">
                <div class="p-sechead"><h2 class="p-eyebrow">Ekstra hareketler</h2>@if ($canLedger)<button type="button" class="p-link" wire:click="openLedger">+ Ekle</button>@endif</div>
                @if ($entries->isEmpty())
                    <div class="p-empty"><x-panel.icon name="list" :size="26" /><strong>Ekstra hareket yok</strong><p>Yakıt, giriş ücreti, sponsor desteği gibi kalemleri buradan ekle.</p></div>
                @else
                    <div class="p-list">
                        @foreach ($entries as $e)
                            @php $in = $e->type === 'income'; @endphp
                            <div class="p-list__row" wire:key="e-{{ $e->id }}">
                                <span class="p-num p-num--sm" style="background:{{ $in ? '#e6f5ec' : '#fdecea' }};color:{{ $in ? '#137a43' : '#c0392b' }}">{{ $in ? '+' : '−' }}</span>
                                <span style="flex:1;min-width:0;display:flex;flex-direction:column;gap:2px"><span class="p-row__title">{{ $e->title }}</span><span class="p-row__meta">{{ $e->departure?->title }} · {{ $e->departure?->starts_at?->translatedFormat('j M') }}</span></span>
                                <strong class="p-nowrap" style="font-size:14px">{{ money_label($e->amount) }}</strong>
                                @if ($canLedger)
                                    <button type="button" class="p-iconbtn p-iconbtn--sm" style="border:0;background:transparent;color:#98a1ae" wire:click="deleteLedger({{ $e->id }})" wire:confirm="Bu hareket silinsin mi?" aria-label="Sil"><x-panel.icon name="trash" :size="16" /></button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
                @if (auth()->user()->viewsReports())
                    <a class="p-row" href="{{ route('panel.commissions') }}"><span class="p-num p-num--sm p-num--sun"><x-panel.icon name="percent" :size="16" /></span><span class="p-row__main"><span class="p-row__title">Komisyon raporu</span><span class="p-row__meta">Personele ve tura göre</span></span><x-panel.icon name="chev" :size="18" /></a>
                @endif
            </section>
        </div>
    </div>

    @if ($showLedger)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="led-title" x-data x-on:keydown.escape.window="$wire.set('showLedger', false)">
            <div class="p-sheet__backdrop" wire:click="$set('showLedger', false)"></div>
            <form class="p-sheet__panel" wire:submit="saveLedger">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="led-title">Kasa hareketi</h2><p class="p-sheet__sub">Yakıt, giriş ücreti, sponsor desteği…</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="$set('showLedger', false)" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                <div class="p-seg">
                    <button type="button" @class(['is-on' => $ledgerType === 'expense']) wire:click="$set('ledgerType', 'expense')">Gider</button>
                    <button type="button" @class(['is-on' => $ledgerType === 'income']) wire:click="$set('ledgerType', 'income')">Gelir</button>
                </div>
                <label class="p-field"><span>Tur</span>
                    <select class="p-input @error('ledgerTour') is-invalid @enderror" wire:model="ledgerTour">
                        <option value="">Seç</option>
                        @foreach ($ledgerTours as $lt)<option value="{{ $lt->id }}">{{ $lt->title }} · {{ $lt->starts_at->translatedFormat('j M') }}</option>@endforeach
                    </select>
                    @error('ledgerTour')<span class="p-error">{{ $message }}</span>@enderror
                </label>
                <label class="p-field"><span>Açıklama</span>
                    <input class="p-input @error('ledgerTitle') is-invalid @enderror" type="text" wire:model="ledgerTitle" maxlength="150" placeholder="{{ $ledgerType === 'income' ? 'Sponsor desteği' : 'Mola ikramı' }}">
                    @error('ledgerTitle')<span class="p-error">{{ $message }}</span>@enderror
                </label>
                <div class="p-grid2 p-grid2--tight">
                    <label class="p-field"><span>Tutar</span>
                        <span class="p-input-suffix"><input class="p-input @error('ledgerAmount') is-invalid @enderror" type="text" inputmode="decimal" wire:model="ledgerAmount" placeholder="0"><span>₺</span></span>
                    </label>
                    <label class="p-field"><span>Tarih</span><input class="p-input" type="date" wire:model="ledgerDate"></label>
                </div>
                @error('ledgerAmount')<span class="p-error">{{ $message }}</span>@enderror
                <div class="p-sheet__actions">
                    <button type="button" class="p-btn p-btn--ghost" wire:click="$set('showLedger', false)">Vazgeç</button>
                    <button type="submit" class="p-btn"><x-panel.icon name="check" :size="18" />Kaydet</button>
                </div>
            </form>
        </div>
    @endif
</div>
