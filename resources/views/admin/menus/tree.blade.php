{{-- The chosen menu's items as a tree, then Add an item. The arrangement (order and nesting) is the
     page's save scope: the rows are drawn by vMenuTree (resources/js/admin/menu-tree.js) from the
     tree, and its payload rides one hidden field, which starts with the saved arrangement so the
     form stays unchanged until a row moves. Each row's Delete submits the one item delete form
     below, at that item's address, behind the kit's confirm; it never sits inside another form's
     fields. Adding an item is its own record, saved by its own button. --}}
@php
    $payload = [];
    $walk = function (array $nodes, ?int $parent) use (&$walk, &$payload) {
        foreach ($nodes as $node) {
            $payload[] = ['id' => (int) $node['id'], 'parent_id' => $parent];
            $walk($node['children'], (int) $node['id']);
        }
    };
    $walk($tree, null);
    $startPayload = json_encode(['items' => $payload], JSON_UNESCAPED_SLASHES);
    $editUrl = route('admin.menus.items.edit', ['item' => '__ID__']);
    $deleteUrl = route('admin.menus.items.destroy', ['item' => '__ID__']);
@endphp
<form id="menu-arrange-form" method="POST" action="{{ route('admin.menus.arrange', $menu) }}" data-save-mode="page" novalidate>
    @csrf
    <section class="sheet mtree-sheet" aria-labelledby="menu-tree-title" x-data="vMenuTree(@js($tree))">
        <input type="hidden" name="payload" value="{{ $startPayload }}" :value="payload()">
        <div class="sheet__head">
            <h2 class="sheet__title" id="menu-tree-title">{{ $menu->name }}</h2>
        </div>
        <p class="sheet__lead">Themes find this menu by its key, <span class="mono">{{ $menu->key }}</span>. Renaming the menu keeps the key.</p>
        <p class="sr-only" role="status" aria-live="polite" x-text="announcement"></p>

        <ol class="mtree" aria-label="{{ $menu->name }} items" x-show="items.length" @if (! count($tree)) x-cloak @endif>
            <template x-for="row in flat()" :key="row.id">
                <li class="mtree__row" :class="{ 'is-off': !row.enabled, 'is-child': row.depth > 0 }"
                    :style="'--depth:' + row.depth" :data-item="row.id"
                    :aria-label="name(row) + (row.parentName ? ', under ' + row.parentName : '') + (row.enabled ? '' : ', hidden')">
                    <div class="mtree__body">
                        <span class="mtree__name">
                            <a class="rowlink" :href="@js($editUrl).replace('__ID__', row.id)" x-text="name(row)"></a>
                            <i class="mtree__accent" x-show="row.accent" :style="'background:' + row.accent" aria-hidden="true"></i>
                            <span class="badge badge--neutral" x-show="!row.enabled">Hidden</span>
                            <span class="badge badge--neutral" x-show="row.mega">Mega menu</span>
                        </span>
                        <span class="mtree__meta">
                            <span x-text="row.kind"></span><template x-if="row.where && row.where !== row.label"><span> &middot; <span :class="row.type === 'custom' ? 'mono' : ''" x-text="row.where"></span></span></template>
                        </span>
                    </div>
                    <div class="mtree__acts">
                        <span class="mtree__moves">
                            <button type="button" class="btn btn--ghost btn--row btn--icon" data-act="up" @click="act(row.id, 'up')" :disabled="!can(row.id, 'up')" :aria-label="'Move ' + name(row) + ' up'" title="Move up"><x-ui.icon name="arrow-up" /></button>
                            <button type="button" class="btn btn--ghost btn--row btn--icon" data-act="down" @click="act(row.id, 'down')" :disabled="!can(row.id, 'down')" :aria-label="'Move ' + name(row) + ' down'" title="Move down"><x-ui.icon name="arrow-down" /></button>
                            <button type="button" class="btn btn--ghost btn--row btn--icon" data-act="in" @click="act(row.id, 'in')" :disabled="!can(row.id, 'in')" :aria-label="'Put ' + name(row) + ' under the item above'" title="Put under the item above"><x-ui.icon name="chevron-right" /></button>
                            <button type="button" class="btn btn--ghost btn--row btn--icon" data-act="out" @click="act(row.id, 'out')" :disabled="!can(row.id, 'out')" :aria-label="'Move ' + name(row) + ' to the top level'" title="Move to the top level"><x-ui.icon name="chevron-left" /></button>
                        </span>
                        <a class="btn btn--ghost btn--row btn--icon" :href="@js($editUrl).replace('__ID__', row.id)" :aria-label="'Edit ' + name(row)" title="Edit"><x-ui.icon name="pencil" /></a>
                        <button type="submit" form="menu-item-delete" class="btn btn--ghost btn--row btn--icon mtree__delete"
                            :formaction="@js($deleteUrl).replace('__ID__', row.id)"
                            :aria-label="'Delete ' + name(row)" title="Delete"
                            :data-confirm="'Delete ' + name(row) + '?'"
                            data-confirm-text="Items under it move up a level."
                            data-confirm-label="Delete"><x-ui.icon name="trash" /></button>
                    </div>
                </li>
            </template>
        </ol>

        <div x-show="!items.length" @if (count($tree)) x-cloak @endif>
            <x-ui.empty icon="list" title="No items in this menu yet"
                :line="'Add the first one with Add an item. '.($menu->key === \App\Models\NavMenu::MAIN ? 'It shows in the store header.' : 'It shows wherever the theme is set to show this menu.')" />
        </div>
    </section>
</form>

<form id="menu-item-delete" method="POST" action="{{ route('admin.menus', ['menu' => $menu->key]) }}" hidden>
    @csrf
    @method('DELETE')
</form>

{{-- Adding an item: its own record, saved by its own button. --}}
<section class="sheet mtree-add" aria-labelledby="menu-add-item-title">
    <div class="sheet__head"><h2 class="sheet__title" id="menu-add-item-title">Add an item</h2></div>
    <form id="menu-item-add-form" method="POST" action="{{ route('admin.menus.items.store', $menu) }}" x-data="vMenuItemFields(@js(old('type', 'category')))" novalidate>
        @csrf
        @include('admin.menus.fields', ['item' => null, 'categories' => $categories, 'pages' => $pages, 'system' => $system, 'types' => $types])
        <div class="form-acts mtree-add__acts">
            <x-ui.button type="submit" icon="plus">Add item</x-ui.button>
        </div>
    </form>
</section>
