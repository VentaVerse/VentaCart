{{-- Slugs: the address of each active product, category, brand, blog post or page, one kind at a
     time, with a search by name. Edit opens the slug in place; Save sends it at once and the row
     shows the new address. Changing a slug changes a live address, so old links break unless a
     redirect is added; Redirects is in the header. --}}
@php
    $slugTypes = ['products' => 'Products', 'categories' => 'Categories', 'brands' => 'Brands', 'blog' => 'Blog', 'pages' => 'Pages'];
    $filter = array_key_exists($filter, $slugTypes) ? $filter : 'products';
    $search = is_string($search) ? $search : '';
    $prefix = match ($entityType) {
        'product' => '/product/',
        'category' => '/category/',
        'brand' => '/brand/',
        'blog_post' => '/blog/',
        default => '/',
    };
    $list = route('admin.extensions.seo.slugs', ['type' => $filter]);
@endphp
<x-seo::space title="Slugs" active="slugs" line="Changing a slug changes a live address: old links break unless a redirect sends them on.">
    <x-slot:actions>
        <x-ui.button :href="route('admin.extensions.seo.redirects.index')">Redirects</x-ui.button>
    </x-slot:actions>

    <div class="set-wide" x-data="{
        editing: null,
        newSlug: '',
        saving: false,
        error: null,
        edit(id, currentSlug) {
            this.editing = id;
            this.newSlug = currentSlug;
            this.error = null;
            this.$nextTick(() => this.$refs['slug_' + id]?.focus());
        },
        cancel() {
            this.editing = null;
            this.error = null;
        },
        async save(entityType, entityId) {
            this.saving = true;
            this.error = null;
            try {
                const res = await fetch(@js(route('admin.extensions.seo.update-slug')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' },
                    body: JSON.stringify({ entity_type: entityType, entity_id: entityId, slug: this.newSlug })
                });
                const data = await res.json();
                if (data.ok) {
                    document.getElementById('slug-display-' + entityId).textContent = this.newSlug;
                    document.getElementById('slug-preview-' + entityId).textContent = this.newSlug;
                    document.dispatchEvent(new CustomEvent('ui:toast', { detail: { state: 'good', text: 'Slug updated.' } }));
                    this.editing = null;
                } else {
                    this.error = data.error || data.message || 'The slug was not saved.';
                }
            } catch (e) {
                this.error = 'The request failed. Nothing was changed.';
            }
            this.saving = false;
        }
    }">
        <div class="ltools">
            <nav class="seg" aria-label="Kind">
                @foreach ($slugTypes as $key => $label)
                    <a class="seg__opt" href="{{ route('admin.extensions.seo.slugs', ['type' => $key]) }}" @if ($filter === $key) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <form class="ltools__search" method="GET" action="{{ route('admin.extensions.seo.slugs') }}" role="search" aria-label="Slugs">
                <input type="hidden" name="type" value="{{ $filter }}">
                <label class="lsearch">
                    <span class="sr-only">Search by name</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ $search }}" placeholder="Name" maxlength="200">
                </label>
            </form>
            @if ($search !== '')
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>

        @if ($entities->total() === 0)
            <section class="sheet" aria-label="Slugs">
                <x-ui.empty icon="search" :title="$search !== '' ? 'Nothing matches' : 'Nothing here yet'"
                    :line="$search !== '' ? 'Try another name.' : 'There is no active '.strtolower($slugTypes[$filter]).' content.'" />
            </section>
        @else
            <x-ui.table :caption="$slugTypes[$filter].' slugs'" phone="cards" class="table-marketing table-slugs">
                <x-slot:head>
                    <tr>
                        <th>Name</th>
                        <th>Slug</th>
                        <th class="hide-phone">Address</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($entities as $entity)
                    @php $id = (int) $entity->id; @endphp
                    <tr data-slug-row="{{ $id }}">
                        <td class="is-wide" data-label="Name">{{ $entity->display_name }}</td>
                        <td class="is-wide" data-label="Slug">
                            <span x-show="editing !== {{ $id }}" class="mono mk-wrap" id="slug-display-{{ $id }}">{{ $entity->slug ?: '(none)' }}</span>
                            <div x-show="editing === {{ $id }}" x-cloak class="mk-inline">
                                <input class="input input--row mono" type="text" x-model="newSlug" x-ref="slug_{{ $id }}" aria-label="Slug for {{ $entity->display_name }}"
                                    pattern="[a-z0-9][a-z0-9-]*" maxlength="255"
                                    @keydown.enter.prevent="save(@js($entityType), {{ $id }})" @keydown.escape="cancel()">
                                <x-ui.button size="row" variant="primary" x-on:click="save({{ \Illuminate\Support\Js::from($entityType) }}, {{ $id }})" x-bind:disabled="saving">Save</x-ui.button>
                                <x-ui.button size="row" variant="ghost" x-on:click="cancel()">Cancel</x-ui.button>
                            </div>
                            <p class="field__error" x-show="editing === {{ $id }} && error" x-cloak><x-ui.icon name="alert" /><span x-text="error"></span></p>
                        </td>
                        <td class="hide-phone" data-label="Address"><span class="mono mk-quiet mk-wrap">{{ $prefix }}<span id="slug-preview-{{ $id }}">{{ $entity->slug }}</span></span></td>
                        <td class="col-menu" data-label="">
                            <x-ui.button size="row" variant="ghost" icon="pencil" x-show="editing !== {{ $id }}"
                                x-on:click="edit({{ $id }}, {{ \Illuminate\Support\Js::from((string) $entity->slug) }})">Edit</x-ui.button>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pager :paginator="$entities" :default="30" param="per" :choices="[50, 100]" />
        @endif
    </div>
</x-seo::space>
