{{-- Content > Menus: the store's menus, which the theme draws. A switch of real links picks the
     menu the page edits, so it works with JavaScript off. The menu's items are a tree arranged with
     each row's move buttons; the arrangement (order and nesting) is the page's one save, from the
     header or the save bar. Each item opens its own page to edit, and Add an item is its own form
     under the tree. Add a menu, Rename and Delete menu each have their own small form: Add a menu
     and Rename in kit modals, Delete menu behind the kit's confirm. --}}
@php
    $addErrors = $errors->getBag('addMenu');
    $renameErrors = $errors->getBag('renameMenu');
    $mayDelete = ! $menu->isRequired() && auth()->user()?->can('menus.delete');
@endphp
<x-admin.page title="Menus" line="The store's menus. The theme draws the main menu in the header, and the others where it is set to show them."
    :styles="['resources/css/pages/content.css']">
    <x-slot:actions>
        @can('menus.create')
            <x-ui.button icon="plus" data-open="menu-add">Add a menu</x-ui.button>
        @endcan
        <x-ui.row-menu :label="'More actions for '.$menu->name" id="menu-more">
            <x-ui.menu-item icon="eye" :href="url('/')" target="_blank" rel="noopener">View store</x-ui.menu-item>
            @can('menus.edit')
                <x-ui.menu-item icon="pencil" data-open="menu-rename">Rename</x-ui.menu-item>
            @endcan
            @if ($mayDelete)
                <hr class="menu__sep">
                <form method="POST" action="{{ route('admin.menus.destroy', $menu) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$menu->name.'?'"
                        data-confirm-text="Its items are deleted with it, and wherever the theme shows this menu, nothing shows. This cannot be undone."
                        data-confirm-label="Delete menu">Delete menu</x-ui.menu-item>
                </form>
            @endif
        </x-ui.row-menu>
        <x-ui.save-actions form="menu-arrange-form" />
    </x-slot:actions>
    <x-slot:savebar><x-ui.savebar form="menu-arrange-form" /></x-slot:savebar>
    @if (is_string(session('error')) && session('error') !== '')
        <x-slot:banners>
            <x-ui.banner state="bad" data-refusal><strong>{{ session('error') }}</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <nav class="seg menu-switch" aria-label="Menus">
        @foreach ($menus as $choice)
            <a class="seg__opt" href="{{ \App\Http\Controllers\Admin\Content\MenuController::urlFor($choice) }}" @if ($choice->is($menu)) aria-current="page" @endif>{{ $choice->name }}</a>
        @endforeach
    </nav>

    @include('admin.menus.tree')

    @can('menus.create')
        <x-ui.modal id="menu-add" title="Add a menu" :open="$addErrors->any()">
            <form method="POST" id="menu-add-form" action="{{ route('admin.menus.store') }}">
                @csrf
                @include('admin.menus.name-field', ['fieldId' => 'f-menu-add-name', 'value' => $addErrors->any() ? old('name') : '', 'error' => $addErrors->first('name') ?: null, 'placeholder' => 'Mobile menu', 'help' => null])
            </form>
            <x-slot:foot>
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button variant="primary" type="submit" form="menu-add-form">Add menu</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>
    @endcan

    @can('menus.edit')
        <x-ui.modal id="menu-rename" :title="'Rename '.$menu->name" :open="$renameErrors->any()">
            <form method="POST" id="menu-rename-form" action="{{ route('admin.menus.update', $menu) }}">
                @csrf
                @method('PUT')
                @include('admin.menus.name-field', ['fieldId' => 'f-menu-rename-name', 'value' => $renameErrors->any() ? old('name') : $menu->name, 'error' => $renameErrors->first('name') ?: null, 'placeholder' => null, 'help' => 'Themes that show this menu keep showing it.'])
            </form>
            <x-slot:foot>
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button variant="primary" type="submit" form="menu-rename-form">Rename</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>
    @endcan
</x-admin.page>
