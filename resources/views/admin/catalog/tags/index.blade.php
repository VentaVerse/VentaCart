{{-- The tag list: search, then each tag with its slug, the products it is on (and the blog posts,
     while Blog is installed), its row menu, and the pager. Delete asks first through the kit's
     confirm. With no tags at all, the empty state holds the page's one primary and there is
     nothing to search. --}}
@php
    $list = route('admin.tags.index');
    $filtered = $search !== '';
    $total = $tags->total();
    $firstUse = $total === 0 && ! $filtered;
    $line = $filtered ? null : match ($total) { 0 => null, 1 => '1 tag.', default => number_format($total).' tags.' };
    $deleteText = $showBlogPosts
        ? 'This removes the tag from every product and blog post. This cannot be undone.'
        : 'This removes the tag from every product. This cannot be undone.';
@endphp
<x-admin.page title="Tags" :line="$line" :styles="['resources/css/pages/catalog.css']">
    @unless ($firstUse)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.tags.create')">New tag</x-ui.button>
        </x-slot:actions>
    @endunless

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Tags">
                <x-ui.page-size-kept :default="50" param="per" />
                <label class="lsearch">
                    <span class="sr-only">Search tags</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ $search }}" placeholder="Tag name" maxlength="200">
                </label>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($total === 0)
        <section class="sheet" aria-label="Tags">
            @if ($filtered)
                <x-ui.empty icon="search" title="No tags match this search" line="Try another name.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="box" title="No tags yet" :line="$showBlogPosts ? 'A tag groups products and blog posts across the catalog.' : 'A tag groups products across the catalog.'">
                    <x-ui.button variant="primary" icon="plus" :href="route('admin.tags.create')">New tag</x-ui.button>
                </x-ui.empty>
            @endif
        </section>
    @else
        <x-ui.table caption="Tags">
            <x-slot:head>
                <tr>
                    <th>Tag</th>
                    <th class="hide-phone">Slug</th>
                    <th class="num col-count">Products</th>
                    @if ($showBlogPosts)
                        <th class="num col-count hide-phone">Blog posts</th>
                    @endif
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($tags as $tag)
                @php
                    $id = (int) $tag->id;
                    $edit = route('admin.tags.edit', $tag);
                @endphp
                <tr data-tag="{{ $id }}">
                    <td class="tag-name"><a class="rowlink" href="{{ $edit }}">{{ $tag->name }}</a></td>
                    <td class="hide-phone"><span class="mono tag-slug">{{ $tag->slug }}</span></td>
                    <td class="num"><span class="mono" data-products>{{ number_format((int) $tag->products_count) }}</span></td>
                    @if ($showBlogPosts)
                        <td class="num hide-phone"><span class="mono" data-blog-posts>{{ number_format((int) $tag->blog_posts_count) }}</span></td>
                    @endif
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$tag->name" :id="'tag-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.tags.destroy', $tag) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$tag->name.'?'"
                                    :data-confirm-text="$deleteText"
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$tags" :default="50" param="per" />
    @endif
</x-admin.page>
