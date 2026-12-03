{{-- The blog categories list: each category with its slug, its posts and its place in the order,
     and a row menu with Edit and Delete behind the kit's confirm. The categories are few, so the
     list is one page. On a phone each category is a card. --}}
@php
    $total = $categories->count();
    $line = match ($total) { 0 => null, 1 => '1 category.', default => $total.' categories.' };
@endphp
<x-admin.page title="Blog categories" :line="$line" :trail="[['Blog posts', route('admin.blog.index')]]" :styles="['resources/css/pages/content.css']">
    @if ($total > 0)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.blog-categories.create')">New category</x-ui.button>
        </x-slot:actions>
    @endif

    @if ($total === 0)
        <section class="sheet" aria-label="Blog categories">
            <x-ui.empty icon="folder" title="No blog categories yet" line="A category groups posts on the store's blog.">
                <x-ui.button variant="primary" icon="plus" :href="route('admin.blog-categories.create')">New category</x-ui.button>
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Blog categories" phone="cards" class="table-content table-blog-categories">
            <x-slot:head>
                <tr>
                    <th>Category</th>
                    <th>Slug</th>
                    <th class="num col-order">Posts</th>
                    <th class="num col-order">Order</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($categories as $category)
                @php
                    $id = (int) $category->id;
                    $edit = route('admin.blog-categories.edit', $category);
                @endphp
                <tr data-blog-category="{{ $id }}">
                    <td class="is-wide" data-label="Category"><a class="rowlink" href="{{ $edit }}">{{ $category->name }}</a></td>
                    <td class="is-wide" data-label="Slug"><span class="mono content-url">{{ $category->slug }}</span></td>
                    <td class="num" data-label="Posts"><span class="mono" data-posts>{{ number_format((int) $category->posts_count) }}</span></td>
                    <td class="num" data-label="Order"><span class="mono">{{ $category->sort_order }}</span></td>
                    <td class="col-menu" data-label="">
                        <x-ui.row-menu :label="'Actions for '.$category->name" :id="'blog-category-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.blog-categories.destroy', $category) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$category->name.'?'"
                                    data-confirm-text="This cannot be undone."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-admin.page>
