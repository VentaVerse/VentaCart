{{-- The Links tab: the product's categories, each by its full path, and its tags, as chips with
     a search to add one; the products related to it; then the customer groups that may see it. Each
     chosen category posts as category_ids[], each tag as tag_ids[] and each product as related_ids[]. --}}
@php
    $categoryErrors = collect($errors->getMessages())->filter(fn ($m, $key) => $key === 'category_ids' || str_starts_with((string) $key, 'category_ids.'))->flatten()->unique()->all();
    $tagErrors = collect($errors->getMessages())->filter(fn ($m, $key) => $key === 'tag_ids' || str_starts_with((string) $key, 'tag_ids.'))->flatten()->unique()->all();
    $relatedErrors = collect($errors->getMessages())->filter(fn ($m, $key) => $key === 'related_ids' || str_starts_with((string) $key, 'related_ids.'))->flatten()->unique()->all();
    $groupErrors = collect($errors->getMessages())->filter(fn ($m, $key) => $key === 'customer_group_ids' || str_starts_with((string) $key, 'customer_group_ids.'))->flatten()->unique()->all();
    $visibleTo = array_map('intval', (array) old('customer_group_ids', $product?->customerGroups->pluck('id')->all() ?? []));
@endphp
<section class="sheet" aria-labelledby="product-categories-title" x-data="chipPicker('categories', 'selectedCategoryIds')">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-categories-title">Categories</h2>
        <span class="sheet__meta mono" x-text="selected.length">{{ count($selectedCategoryIds) }}</span>
    </div>
    @foreach ($categoryErrors as $message)
        <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
    @endforeach
    <template x-for="id in selected" :key="id">
        <input type="hidden" name="category_ids[]" :value="id">
    </template>
    <ul class="cchips" aria-label="Chosen categories">
        <template x-for="item in chosen" :key="item.id">
            <li class="cchip">
                <span class="cchip__path" x-text="item.name"></span>
                <button type="button" class="vchip__x" :aria-label="'Remove ' + item.name" @click="remove(item.id); touch()"><x-ui.icon name="x" /></button>
            </li>
        </template>
    </ul>
    <p class="note" :hidden="selected.length > 0" @if ($selectedCategoryIds !== []) hidden @endif>In no category.</p>
    <div class="field csearch" @click.outside="open = false">
        <span class="label"><label for="f-category-search">Add a category</label></span>
        <input class="input" id="f-category-search" type="text" autocomplete="off" placeholder="Search by name or path"
            x-model="search" @focus="open = true" @input="open = true" @keydown.escape="open = false"
            role="combobox" aria-controls="category-options" aria-autocomplete="list" :aria-expanded="open && filtered.length > 0 ? 'true' : 'false'">
        <ul class="menu csearch__list" id="category-options" role="listbox" aria-label="Categories" x-show="open && filtered.length > 0" x-cloak>
            <template x-for="item in filtered" :key="item.id">
                <li role="option"><button type="button" class="menu__item" @mousedown.prevent="add(item); touch()" @keydown.enter.prevent="add(item); touch()" x-text="item.name"></button></li>
            </template>
        </ul>
        <p class="note note--under" x-show="search !== '' && filtered.length === 0" x-cloak>No category matches.</p>
    </div>
</section>

<section class="sheet" aria-labelledby="product-tags-title" x-data="chipPicker('tags', 'selectedTagIds')">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-tags-title">Tags</h2>
        <span class="sheet__meta mono" x-text="selected.length">{{ count($selectedTagIds) }}</span>
    </div>
    @foreach ($tagErrors as $message)
        <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
    @endforeach
    <template x-for="id in selected" :key="id">
        <input type="hidden" name="tag_ids[]" :value="id">
    </template>
    <ul class="cchips" aria-label="Chosen tags">
        <template x-for="item in chosen" :key="item.id">
            <li class="cchip">
                <span class="cchip__path" x-text="item.name"></span>
                <button type="button" class="vchip__x" :aria-label="'Remove tag ' + item.name" @click="remove(item.id); touch()"><x-ui.icon name="x" /></button>
            </li>
        </template>
    </ul>
    <p class="note" :hidden="selected.length > 0" @if ($selectedTagIds !== []) hidden @endif>No tags.</p>
    <div class="field csearch" @click.outside="open = false">
        <span class="label"><label for="f-tag-search">Add a tag</label></span>
        <input class="input" id="f-tag-search" type="text" autocomplete="off" placeholder="Search tags"
            x-model="search" @focus="open = true" @input="open = true" @keydown.escape="open = false"
            role="combobox" aria-controls="tag-options" aria-autocomplete="list" :aria-expanded="open && filtered.length > 0 ? 'true' : 'false'">
        <ul class="menu csearch__list" id="tag-options" role="listbox" aria-label="Tags" x-show="open && filtered.length > 0" x-cloak>
            <template x-for="item in filtered" :key="item.id">
                <li role="option"><button type="button" class="menu__item" @mousedown.prevent="add(item); touch()" @keydown.enter.prevent="add(item); touch()" x-text="item.name"></button></li>
            </template>
        </ul>
        <p class="note note--under" x-show="search !== '' && filtered.length === 0" x-cloak>No tag matches.</p>
    </div>
</section>

<section class="sheet" aria-labelledby="product-related-title" x-data="relatedPicker()">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-related-title">Related products</h2>
        <span class="sheet__meta mono" x-text="chosen.length">{{ count($related) }}</span>
    </div>
    @foreach ($relatedErrors as $message)
        <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
    @endforeach
    <template x-for="item in chosen" :key="item.id">
        <input type="hidden" name="related_ids[]" :value="item.id">
    </template>
    <ul class="cchips" aria-label="Related products">
        <template x-for="item in chosen" :key="item.id">
            <li class="cchip">
                <span class="cchip__path" x-text="item.name + (item.note ? ' · ' + item.note : '')"></span>
                <button type="button" class="vchip__x" :aria-label="'Remove ' + item.name" @click="remove(item.id); touch()"><x-ui.icon name="x" /></button>
            </li>
        </template>
    </ul>
    <p class="note" :hidden="chosen.length > 0" @if ($related !== []) hidden @endif>No related products.</p>
    <div class="field csearch" @click.outside="open = false">
        <span class="label"><label for="f-related-search">Add a product</label></span>
        <input class="input" id="f-related-search" type="text" autocomplete="off" placeholder="Search by name or SKU"
            x-model="search" @focus="open = true" @input.debounce.250ms="find()" @keydown.escape="open = false" @keydown.enter.prevent="first(); touch()"
            role="combobox" aria-controls="related-options" aria-autocomplete="list" :aria-expanded="open && results.length > 0 ? 'true' : 'false'">
        <ul class="menu csearch__list" id="related-options" role="listbox" aria-label="Products" x-show="open && results.length > 0" x-cloak>
            <template x-for="item in results" :key="item.id">
                <li role="option"><button type="button" class="menu__item" @mousedown.prevent="add(item); touch()" @keydown.enter.prevent="add(item); touch()" x-text="item.name + (item.note ? ' · ' + item.note : '')"></button></li>
            </template>
        </ul>
        <p class="note note--under" x-show="open && status !== ''" x-text="status" role="status" x-cloak></p>
    </div>
</section>

<section class="sheet" aria-labelledby="product-visibility-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-visibility-title">Customer group visibility</h2>
        <span class="help" tabindex="0" role="img" data-tip="Left empty, everyone sees the product. Check a group and only signed-in customers in it can."
            aria-label="About customer group visibility: left empty, everyone sees the product. Check a group and only signed-in customers in it can.">?</span>
    </div>
    @foreach ($groupErrors as $message)
        <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
    @endforeach
    @if ($customerGroups->isEmpty())
        <p class="note">No customer groups yet.</p>
    @else
        <div class="grid grid--3">
            @foreach ($customerGroups as $group)
                <x-ui.checkbox name="customer_group_ids[]" :value="$group->id" :checked="in_array((int) $group->id, $visibleTo, true)"
                    :label="$group->name.($group->is_default ? ' (default)' : '')" />
            @endforeach
        </div>
    @endif
</section>
