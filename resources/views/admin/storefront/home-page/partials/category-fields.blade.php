{{-- A category row's categories, in the order they show. With none picked the row shows the
     store's top-level categories, so a new store's row fills itself. --}}
@php
    $byId = collect($categoryOptions)->keyBy('id');
    $picked = old('category_ids', $section->setting('category_ids', []));
    $picked = collect(is_array($picked) ? $picked : [])->map(fn ($id) => (int) $id)->filter(fn ($id) => $byId->has($id))->unique()->values();
    $picksError = $errors->first('category_ids') ?: ($errors->first('category_ids.*') ?: null);
@endphp
<div class="field">
    <span class="label"><label for="f-category-add">Categories</label></span>
    <ol class="hpicks" data-repeat="categories" data-repeat-max="{{ \App\Models\HomeSection::PICKS_MAX }}">
        @foreach ($picked as $id)
            @include('admin.storefront.home-page.partials.picked', [
                'field' => 'category_ids[]',
                'id' => $id,
                'name' => $byId[$id]['name'],
                'note' => $byId[$id]['is_active'] ? '' : '(off)',
            ])
        @endforeach
    </ol>
    <p class="hnote" data-repeat-empty="categories" @if ($picked->isNotEmpty()) hidden @endif>None picked: the row shows the store's top-level categories.</p>
    <div class="hadd">
        <select class="select" id="f-category-add" data-pick-add="categories">
            <option value="">Choose a category to add</option>
            @foreach ($categoryOptions as $option)
                <option value="{{ $option['id'] }}">{{ $option['name'] }}{{ $option['is_active'] ? '' : ' (off)' }}</option>
            @endforeach
        </select>
        <x-ui.button icon="plus" data-pick-add-button="categories">Add</x-ui.button>
    </div>
    @if ($picksError)<p class="field__error"><x-ui.icon name="alert" />{{ $picksError }}</p>@endif
    <template data-repeat-template="categories">
        @include('admin.storefront.home-page.partials.picked', ['field' => 'category_ids[]', 'id' => '', 'name' => '', 'note' => ''])
    </template>
</div>
