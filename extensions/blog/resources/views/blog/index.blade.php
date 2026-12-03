{{-- The blog posts list, the Blog extension's home: search by title, the category and status
     filters, then each post with its picture, slug, category, status, views and publishing date,
     its row menu, and the pager. The header carries the extension's own actions (the same main
     button and row menu as the Extensions list), Categories, Settings and New post. Delete asks
     first through the kit's confirm. On a phone each post is a card. --}}
@php
    $list = route('admin.blog.index');
    $total = $posts->total();
    $firstUse = $total === 0 && ! $filtered;
    $line = $filtered ? null : match ($total) { 0 => null, 1 => '1 post.', default => number_format($total).' posts.' };
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('blog');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
    $categoryNames = $categories->pluck('name', 'id')->all();
@endphp
<x-admin.page title="Blog posts" :line="$line" :trail="[['Extensions', route('admin.extensions.index')]]" :styles="['resources/css/pages/content.css']">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        <x-ui.button :href="route('admin.blog-categories.index')">Categories</x-ui.button>
        <x-ui.button icon="settings" :href="route('admin.blog.settings')">Settings</x-ui.button>
        @unless ($firstUse)
            <x-ui.button variant="primary" icon="plus" :href="route('admin.blog.create')">New post</x-ui.button>
        @endunless
    </x-slot:actions>

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Blog posts">
                <x-ui.page-size-kept :default="20" param="per" />
                <label class="lsearch">
                    <span class="sr-only">Search posts</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ $search }}" placeholder="Post title" maxlength="200">
                </label>
                <label class="lfilter">
                    <span class="sr-only">Category</span>
                    <select class="select" name="category_id" data-list-filter="category">
                        <option value="">Every category</option>
                        @foreach ($categoryNames as $id => $name)
                            <option value="{{ $id }}" @selected($category === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="lfilter">
                    <span class="sr-only">Status</span>
                    <select class="select" name="status" data-list-filter="status">
                        <option value="">Any status</option>
                        <option value="published" @selected($status === 'published')>Published</option>
                        <option value="draft" @selected($status === 'draft')>Draft</option>
                    </select>
                </label>
                <x-ui.button type="submit">Filter</x-ui.button>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filters</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($total === 0)
        <section class="sheet" aria-label="Blog posts">
            @if ($filtered)
                <x-ui.empty icon="search" title="No posts match" line="Try another title or fewer filters.">
                    <x-ui.button :href="$list">Clear filters</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="file" title="No blog posts yet" line="Posts publish to the store's blog.">
                    <x-ui.button variant="primary" icon="plus" :href="route('admin.blog.create')">New post</x-ui.button>
                </x-ui.empty>
            @endif
        </section>
    @else
        <x-ui.table caption="Blog posts" phone="cards" class="table-content table-posts">
            <x-slot:head>
                <tr>
                    <th>Post</th>
                    <th>Category</th>
                    <th class="col-status">Status</th>
                    <th class="num col-order">Views</th>
                    <th class="col-date">Published</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($posts as $post)
                @php
                    $id = (int) $post->id;
                    $edit = route('admin.blog.edit', $post);
                @endphp
                <tr data-post="{{ $id }}">
                    <td class="is-wide" data-label="Post">
                        <div class="pname">
                            @if ($post->featured_image)
                                <img class="thumb" src="{{ storage_url($post->featured_image) }}" alt="" loading="lazy" decoding="async" width="36" height="36">
                            @else
                                <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                            @endif
                            <span class="pname__text">
                                <a class="pname__name rowlink" href="{{ $edit }}">{{ $post->title }}</a>
                                <span class="pname__sub"><span class="mono">{{ $post->slug }}</span></span>
                            </span>
                        </div>
                    </td>
                    <td data-label="Category">{{ $post->category?->name ?? 'None' }}</td>
                    <td class="col-status" data-label="Status"><x-ui.badge :state="$post->is_published ? 'good' : 'warn'">{{ $post->is_published ? 'Published' : 'Draft' }}</x-ui.badge></td>
                    <td class="num" data-label="Views"><span class="mono">{{ number_format((int) $post->view_count) }}</span></td>
                    <td data-label="Published"><span class="mono">{{ $post->published_at?->format('Y-m-d') ?? 'Not yet' }}</span></td>
                    <td class="col-menu" data-label="">
                        <x-ui.row-menu :label="'Actions for '.$post->title" :id="'post-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.blog.destroy', $post) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$post->title.'?'"
                                    data-confirm-text="This cannot be undone."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$posts" :default="20" param="per" />
    @endif
</x-admin.page>
