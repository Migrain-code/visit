<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ route(auth()->user()->usesAdminPanel() ? 'panel.more' : 'panel.home') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text"><h1 class="p-head__title">Bildirimler</h1><span class="p-head__sub">{{ $unread > 0 ? $unread.' okunmamış' : 'Hepsi okundu' }}</span></div>
        @if ($unread > 0)
            <button type="button" class="p-btn p-btn--sm p-btn--white" wire:click="markAllRead" style="height:44px;border-radius:14px"><x-panel.icon name="check" :size="16" />Okundu</button>
        @endif
    </header>

    <section class="p-section" style="padding-top:4px;max-width:760px">
        @forelse ($items as $n)
            @php $d = $n->data; @endphp
            <button type="button" @class(['p-notice', 'is-unread' => ! $n->read_at]) wire:click="open('{{ $n->id }}')" wire:key="n-{{ $n->id }}">
                <span class="p-notice__icon"><x-panel.icon :name="$iconFor($d['type'] ?? null)" :size="18" /></span>
                <span class="p-notice__main">
                    <span class="p-notice__title">{{ $d['title'] ?? 'Bildirim' }}</span>
                    <span class="p-notice__body">{{ $d['detail'] ?? ($d['body'] ?? '') }}</span>
                    <span class="p-notice__meta">{{ $n->created_at->diffForHumans() }}</span>
                </span>
                @if (! $n->read_at)<span class="p-notice__dot" aria-label="Okunmadı"></span>@endif
            </button>
        @empty
            <div class="p-empty"><x-panel.icon name="bell" :size="28" /><strong>Bildirim yok</strong><p>Yeni talep, atama ya da yerleşim olunca burada görünür. Telefona da gelmesi için Hesabım'dan bildirimleri aç.</p></div>
        @endforelse

        @if ($total > $items->count())
            <button type="button" class="p-btn p-btn--ghost p-btn--block p-btn--sm" wire:click="more">Daha eski bildirimler</button>
        @endif
        @if ($total > $unread && $total > 0)
            <button type="button" class="p-link" style="align-self:center;color:#5b6678" wire:click="clearRead" wire:confirm="Okunmuş bildirimler silinsin mi?">Okunanları temizle</button>
        @endif
    </section>
</div>
