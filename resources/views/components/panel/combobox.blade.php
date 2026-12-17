@props([
    'model',
    'options' => [],
    'placeholder' => 'Seç',
    'search' => 'Ara…',
    'empty' => 'Eşleşen sonuç yok',
    'invalid' => false,
    'labelledby' => null,
])
{{--
    Aranabilir seçim kutusu (standart <select> yerine). Livewire özelliğine bağlanır:
    <x-panel.combobox model="tourId" :options="[['value' => '9', 'label' => 'Batum', 'hint' => '20 Ara Paz', 'badge' => 'Linkin var']]" />
    Arama Türkçe karakterlere duyarsızdır ("sumela" → "Sümela"); ok tuşları, Enter ve Esc çalışır.
    Liste açılır pencerenin içinde de kesilmesin diye alanın altında akar (üstüne binmez).
--}}
@php($uid = 'cb-'.\Illuminate\Support\Str::slug($model))
<div {{ $attributes->class(['p-combo', 'is-invalid' => $invalid]) }}
     x-data="panelCombo(@js(array_values($options)), $wire.entangle('{{ $model }}'))"
     x-on:click.outside="close()"
     x-on:keydown.escape="if (open) { $event.stopPropagation(); $event.preventDefault(); close(true) }">
    <button type="button" class="p-input p-combo__btn" x-ref="button" x-on:click="toggle()"
            aria-haspopup="listbox" :aria-expanded="open ? 'true' : 'false'" @if ($labelledby) aria-labelledby="{{ $labelledby }}" @endif>
        <span class="p-combo__value">
            <span class="p-combo__label" x-text="selected ? selected.label : @js($placeholder)" :class="{ 'is-placeholder': ! selected }">{{ $placeholder }}</span>
            <span class="p-combo__hint" x-show="selected && selected.hint" x-text="selected ? selected.hint : ''" x-cloak></span>
        </span>
        <x-panel.icon name="chev-down" :size="18" />
    </button>

    <div class="p-combo__panel" x-show="open" x-cloak>
        <span class="p-combo__search">
            <x-panel.icon name="search" :size="17" />
            <input type="text" x-ref="search" x-model="query" placeholder="{{ $search }}" autocomplete="off" spellcheck="false"
                   role="combobox" aria-autocomplete="list" aria-controls="{{ $uid }}" :aria-expanded="open ? 'true' : 'false'"
                   :aria-activedescendant="results[active] ? '{{ $uid }}-' + active : null"
                   x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
                   x-on:keydown.enter.prevent="pickActive()">
        </span>
        <ul class="p-combo__list" id="{{ $uid }}" role="listbox" x-ref="list">
            <template x-for="(option, i) in results" :key="option.value">
                <li role="option" :id="'{{ $uid }}-' + i" :aria-selected="isSelected(option) ? 'true' : 'false'"
                    :class="{ 'is-active': i === active, 'is-on': isSelected(option) }"
                    x-on:click="pick(option)" x-on:mousemove="active = i">
                    <span class="p-combo__opt">
                        <span class="p-combo__label" x-text="option.label"></span>
                        <span class="p-combo__hint" x-show="option.hint" x-text="option.hint"></span>
                    </span>
                    <span class="p-tag p-tag--soft" x-show="option.badge" x-text="option.badge"></span>
                    <span class="p-combo__check" x-show="isSelected(option)"><x-panel.icon name="check" :size="16" /></span>
                </li>
            </template>
            <li class="p-combo__empty" x-show="results.length === 0">{{ $empty }}</li>
        </ul>
    </div>
</div>
