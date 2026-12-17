<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ route('panel.more') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text"><h1 class="p-head__title">Ekip</h1><span class="p-head__sub">{{ $users->count() }} kişi · yetkiler kişi başına</span></div>
        @can('create', \App\Models\User::class)
            <a class="p-btn p-btn--sm" href="{{ route('panel.staff.create') }}" style="height:44px;border-radius:14px"><x-panel.icon name="plus" :size="16" />Ekle</a>
        @endcan
    </header>

    <section class="p-section" style="padding-top:4px;max-width:760px">
        <div class="p-list">
            @foreach ($users as $u)
                @php $me = $u->is(auth()->user()); @endphp
                <a class="p-list__row" href="{{ route('panel.staff.edit', $u) }}" wire:key="u-{{ $u->id }}">
                    <span @class(['p-avatar p-avatar--sm', 'p-avatar--soft' => ! $u->isSuperAdmin()])>{{ $u->initials }}</span>
                    <span style="flex:1;min-width:0;display:flex;flex-direction:column;gap:2px">
                        <span class="p-row__title">{{ $u->name }}@if ($me) <span class="p-muted" style="font-weight:600">(sen)</span>@endif</span>
                        <span class="p-row__meta p-ellipsis">{{ $roleLabel($u) }}@isset($guiding[$u->id]) · {{ $guiding[$u->id] }} rehberi @endisset</span>
                    </span>
                    @if (! $u->is_active)<span class="p-tag p-tag--danger">Kapalı</span>@else<x-panel.icon name="chev" :size="18" class="p-muted" />@endif
                </a>
            @endforeach
        </div>
        @if ($inactiveCount > 0)
            <button type="button" class="p-link" style="align-self:flex-start;padding:0 4px" wire:click="$toggle('showInactive')">{{ $showInactive ? 'Kapalı hesapları gizle' : 'Kapalı hesapları göster ('.$inactiveCount.')' }}</button>
        @endif
        <div class="p-note"><x-panel.icon name="info" :size="18" /><span>Hiç yetkisi olmayan kişi <strong>rehberdir</strong>: yalnız rehberi olduğu turu, yoklamasını ve kendi kazancını görür.</span></div>
    </section>
</div>
