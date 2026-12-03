@props(['name', 'label', 'hint' => null, 'items' => [], 'selected' => [], 'kit' => false])
{{-- A searchable multi-pick over a long list: search box, scrollable
     checklist, live selected count. Selected ids post as name[].
     kit: drawn with the UI kit's field, input and checkbox, for a kit page;
     otherwise in the admin's earlier styles. --}}
@php
    $plSelected = collect($selected)->map(fn ($v) => is_numeric($v) ? (int) $v : $v)->values()->all();
@endphp
@if ($kit)
<div class="field pick" x-data="{ q: '', count: @js(count($plSelected)) }">
    <span class="label">{{ $label }}@if ($hint) <button type="button" class="help" data-tip="{{ $hint }}" aria-label="About {{ $label }}: {{ $hint }}">?</button>@endif</span>
    <div class="pick__box">
        <div class="pick__top">
            <input type="search" class="input input--row" x-model="q" placeholder="Search" aria-label="Search {{ $label }}">
            <span class="pick__count mono" x-text="count + ' selected'">{{ count($plSelected) }} selected</span>
        </div>
        <div class="pick__list">
            @foreach ($items as $item)
                <label class="checkline pick__item" x-show="!q || @js(mb_strtolower($item['name'])).includes(q.toLowerCase())">
                    <input type="checkbox" class="check" name="{{ $name }}[]" value="{{ $item['id'] }}"
                           @checked(in_array(is_numeric($item['id']) ? (int) $item['id'] : $item['id'], $plSelected, true))
                           @change="count += $event.target.checked ? 1 : -1">
                    <span>{{ $item['name'] }}</span>
                </label>
            @endforeach
            @if (count($items) === 0)
                <p class="note pick__item">Nothing to pick from.</p>
            @endif
        </div>
    </div>
</div>
@else
<div x-data="{ q: '', count: @js(count($plSelected)) }">
    <x-admin.field :name="$name" :label="$label" :hint="$hint">
        <div class="v-picklist">
            <div class="v-picklist__top">
                <input type="search" class="v-control" x-model="q" placeholder="Search…" aria-label="Search {{ $label }}">
                <span class="v-picklist__count" x-text="count + ' selected'">{{ count($plSelected) }} selected</span>
            </div>
            <div class="v-picklist__scroll">
                @foreach ($items as $item)
                    <label class="v-check v-picklist__item"
                           x-show="!q || @js(strtolower($item['name'])).includes(q.toLowerCase())">
                        <input type="checkbox" name="{{ $name }}[]" value="{{ $item['id'] }}"
                               @checked(in_array(is_numeric($item['id']) ? (int) $item['id'] : $item['id'], $plSelected, true))
                               @change="count += $event.target.checked ? 1 : -1">
                        {{ $item['name'] }}
                    </label>
                @endforeach
                @if (count($items) === 0)
                    <p class="v-cell-quiet v-picklist__item">Nothing to pick from.</p>
                @endif
            </div>
        </div>
    </x-admin.field>
</div>
@endif
