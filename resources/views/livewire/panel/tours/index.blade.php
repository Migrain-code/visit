<div>
    <header class="p-top">
        <div class="p-top__text"><span class="p-top__sub">{{ $tours->count() }} tur</span><h1 class="p-top__title">Turlar</h1></div>
        @can('create', \App\Models\TourDeparture::class)
            <a class="p-btn p-btn--sm" href="{{ route('panel.tours.create') }}" style="height:44px;border-radius:14px"><x-panel.icon name="plus" :size="16" />Yeni tur</a>
        @endcan
    </header>

    <section class="p-section" style="padding-top:10px">
        <div class="p-scroller p-scroller--inset">
            @foreach (['yaklasan' => 'Yaklaşan', 'gecmis' => 'Geçmiş', 'iptal' => 'İptal'] + ($canReorder ? ['sira' => 'Sitedeki sıra'] : []) as $key => $label)
                <button type="button" @class(['p-chip', 'is-active' => $filter === $key]) wire:click="$set('filter', '{{ $key }}')">{{ $label }}</button>
            @endforeach
        </div>
        @if ($filter === 'sira')
            <div class="p-note"><x-panel.icon name="info" :size="18" /><span>Ana sayfada en çok 10 tur bu sırayla görünür. Okla yukarı/aşağı taşı.</span></div>
        @endif
        @if ($canReorder && in_array($filter, ['yaklasan', 'sira'], true) && $tours->isNotEmpty())
            <p class="p-help" style="margin:2px 4px 0;display:flex;align-items:center;gap:6px"><x-panel.icon name="pushpin" :size="14" /><span>Sabitlediğin turlar ana sayfada sağdaki alanda sırayla kayar (en çok {{ \App\Models\TourDeparture::FEATURED_MAX }} tur).</span></p>
        @endif
    </section>

    <section class="p-section" style="padding-top:12px">
        <div class="p-stack p-deskgrid">
            @forelse ($tours as $tour)
                @if ($filter === 'sira')
                    <div class="p-row" style="padding:10px 12px" wire:key="s-{{ $tour->id }}">
                        <span class="p-num p-num--soft">{{ $loop->iteration }}</span>
                        <span class="p-row__main"><span class="p-row__title">{{ $tour->title }}</span><span class="p-row__meta">{{ $tour->starts_at->translatedFormat('j M D') }}@if ($loop->iteration > 10) · ana sayfada görünmez @endif</span></span>
                        <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="move({{ $tour->id }}, -1)" @disabled($loop->first) aria-label="Yukarı"><x-panel.icon name="chev-up" :size="16" /></button>
                        <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="move({{ $tour->id }}, 1)" @disabled($loop->last) aria-label="Aşağı"><x-panel.icon name="chev-down" :size="16" /></button>
                        <button type="button" @class(['p-iconbtn p-iconbtn--sm p-pinbtn', 'is-on' => $tour->is_featured]) wire:click="pin({{ $tour->id }})" aria-pressed="{{ $tour->is_featured ? 'true' : 'false' }}" aria-label="{{ $tour->is_featured ? 'Sabitlemeyi kaldır' : 'Ana sayfada öne çıkar' }}" title="{{ $tour->is_featured ? 'Sabitlemeyi kaldır' : 'Ana sayfada öne çıkar' }}"><x-panel.icon name="pushpin" :size="16" /></button>
                    </div>
                @elseif ($canReorder && $filter === 'yaklasan')
                    <div @class(['p-pinwrap', 'is-pinned' => $tour->is_featured]) wire:key="t-{{ $tour->id }}">
                        @include('livewire.panel.partials.tour-row', ['tour' => $tour])
                        <button type="button" @class(['p-pin', 'is-on' => $tour->is_featured]) wire:click="pin({{ $tour->id }})" aria-pressed="{{ $tour->is_featured ? 'true' : 'false' }}" aria-label="{{ $tour->is_featured ? 'Sabitlemeyi kaldır' : 'Ana sayfada öne çıkar' }}" title="{{ $tour->is_featured ? 'Sabitlemeyi kaldır' : 'Ana sayfada öne çıkar' }}">
                            <x-panel.icon name="pushpin" :size="17" />
                        </button>
                    </div>
                @else
                    <div wire:key="t-{{ $tour->id }}">@include('livewire.panel.partials.tour-row', ['tour' => $tour])</div>
                @endif
            @empty
                <div class="p-empty" style="grid-column:1/-1"><x-panel.icon name="calendar" :size="28" /><strong>Bu listede tur yok</strong>
                    @can('create', \App\Models\TourDeparture::class)<a class="p-btn p-btn--sm" href="{{ route('panel.tours.create') }}"><x-panel.icon name="plus" :size="16" />Yeni tur</a>@endcan
                </div>
            @endforelse
        </div>
    </section>
</div>
