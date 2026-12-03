{{-- One menu item's page: a kit record under Menus and its menu. The item's fields by kind, where
     it sits (top level or under another top-level item) and whether it shows. Save sits in the
     header and the save bar; saving returns to the menu. Delete sits in the header's overflow
     menu, behind the kit's confirm. --}}
@php
    $formId = 'menu-item-form';
    $name = $item->label ?: $types[$item->type];
    $menuUrl = \App\Http\Controllers\Admin\Content\MenuController::urlFor($menu);
    $failed = $errors->any();
    $parentOptions = $parents->mapWithKeys(fn ($p) => [$p->id => $p->label ?: $types[$p->type]])->all();
    $stamp = new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e((string) $item->id).'</span></span>');
@endphp
<x-admin.page :title="$name" :stamp="$stamp" :trail="[['Menus', route('admin.menus')], [$menu->name, $menuUrl]]" :styles="['resources/css/pages/content.css']">
    <x-slot:actions>
        <x-ui.row-menu :label="'More actions for '.$name" id="menu-item-more">
            <form method="POST" action="{{ route('admin.menus.items.destroy', $item) }}">
                @csrf
                @method('DELETE')
                <x-ui.menu-item icon="trash" type="submit" danger
                    :data-confirm="'Delete '.$name.'?'"
                    data-confirm-text="Items under it move up a level."
                    data-confirm-label="Delete">Delete</x-ui.menu-item>
            </form>
        </x-ui.row-menu>
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" />
    </x-slot:savebar>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" action="{{ route('admin.menus.items.update', $item) }}" novalidate autocomplete="off"
          data-save-mode="page" @if ($failed) data-start-dirty @endif x-data="vMenuItemFields(@js(old('type', $item->type)))">
        @csrf
        @method('PUT')

        <div class="pform pform--record">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="menu-item-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="menu-item-title">Menu item</h2></div>
                    @include('admin.menus.fields', ['item' => $item, 'categories' => $categories, 'pages' => $pages, 'system' => $system, 'types' => $types])
                </section>

                <section class="sheet" aria-labelledby="menu-item-place-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="menu-item-place-title">Place and status</h2></div>
                    <div class="grid grid--2">
                        {{-- The header menu is two levels deep, so an item that has sub-items of its own
                             stays at the top level. --}}
                        <div>
                            <x-ui.select name="parent_id" id="f-item-parent" label="Under" :options="$parentOptions" :value="$item->parent_id" placeholder="Top level" :disabled="$hasChildren" />
                            @if ($hasChildren)
                                <p class="note note--under">It has sub-items of its own, so it stays at the top level.</p>
                            @endif
                        </div>
                        <div class="mitem__switch">
                            <x-ui.switch name="is_enabled" id="f-item-enabled" label="Shown in the menu" :checked="(bool) $item->is_enabled" />
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </form>
</x-admin.page>
