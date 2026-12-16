<x-store-layout :title="$category->meta_title ?: $category->name" :meta-description="$category->meta_description">
    @php
        $vCrumbs = collect($breadcrumbs)->map(fn ($c) => [$c->name, route('category.show', $c->slug)])->all();
        $vCategoryLinks = $subcategories->map(fn ($s) => ['name' => $s->name, 'url' => route('category.show', $s->slug)])->all();
        $vIntro = trim(strip_tags((string) $category->description)) !== '' ? $category->description : null;
    @endphp

    @include('partials.crumbs', ['vCrumbs' => $vCrumbs])

    <section class="cat-hero">
        <div class="wrap">
            <h1>{{ $category->name }}</h1>
            @if ($vIntro)
                <div class="cat-sub">{!! $vIntro !!}</div>
            @endif
            @if ($subcategories->isNotEmpty())
                <ul class="subcats" aria-label="Subcategories">
                    @foreach ($subcategories as $vSub)
                        <li><a href="{{ route('category.show', $vSub->slug) }}">{{ $vSub->name }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    @include('partials.listing', ['vCategoryLinks' => $vCategoryLinks])
</x-store-layout>
