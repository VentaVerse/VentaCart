@props(['name', 'label', 'hint' => null, 'items' => [], 'selected' => []])
{{-- A searchable multi-pick over a long list, drawn with the UI kit's field, input and
     checkbox: search box, scrollable checklist, live selected count. Selected ids post as
     name[]. --}}
@php
    $plSelected = collect($selected)->map(fn ($v) => is_numeric($v) ? (int) $v : $v)->values()->all();
@endphp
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
