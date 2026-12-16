{{-- A brand logos row's brands, in the order they show. With none picked the row shows every
     active brand that has a logo, in the brands' own order. The logos are the brands' own, from
     Catalog > Brands. --}}
@php
    $byId = collect($brandOptions)->keyBy('id');
    $picked = old('brand_ids', $section->setting('brand_ids', []));
    $picked = collect(is_array($picked) ? $picked : [])->map(fn ($id) => (int) $id)->filter(fn ($id) => $byId->has($id))->unique()->values();
    $picksError = $errors->first('brand_ids') ?: ($errors->first('brand_ids.*') ?: null);
@endphp
<div class="field">
    <span class="label"><label for="f-brand-add">Brands</label></span>
    <ol class="hpicks" data-repeat="brands" data-repeat-max="{{ \App\Models\HomeSection::PICKS_MAX }}">
        @foreach ($picked as $id)
            @include('admin.storefront.home-page.partials.picked', [
                'field' => 'brand_ids[]',
                'id' => $id,
                'name' => $byId[$id]['name'],
                'note' => $byId[$id]['note'] !== '' ? '('.$byId[$id]['note'].')' : '',
            ])
        @endforeach
    </ol>
    <p class="hnote" data-repeat-empty="brands" @if ($picked->isNotEmpty()) hidden @endif>None picked: the row shows every active brand with a logo.</p>
    <div class="hadd">
        <select class="select" id="f-brand-add" data-pick-add="brands">
            <option value="">Choose a brand to add</option>
            @foreach ($brandOptions as $option)
                <option value="{{ $option['id'] }}" data-note="{{ $option['note'] !== '' ? '('.$option['note'].')' : '' }}">{{ $option['name'] }}{{ $option['note'] !== '' ? ' ('.$option['note'].')' : '' }}</option>
            @endforeach
        </select>
        <x-ui.button icon="plus" data-pick-add-button="brands">Add</x-ui.button>
    </div>
    @if ($picksError)<p class="field__error"><x-ui.icon name="alert" />{{ $picksError }}</p>@endif
    <template data-repeat-template="brands">
        @include('admin.storefront.home-page.partials.picked', ['field' => 'brand_ids[]', 'id' => '', 'name' => '', 'note' => ''])
    </template>
</div>
