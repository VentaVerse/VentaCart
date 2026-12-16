{{-- The home page list of the active theme: its sections in the order the theme draws them, top
     to bottom. Each row moves up or down one place, opens its form, or is deleted behind the kit's
     confirm. Add section in the header picks the type of the new section. On a phone each section
     is a card. --}}
@php
    $count = $sections->count();
    $line = 'What the '.$themeName.' theme shows on the home page, top to bottom.';
    $now = now();
    $when = fn (\Illuminate\Support\Carbon $at) => $at->format($at->year === $now->year ? 'M j, g:i A' : 'M j, Y, g:i A');
@endphp
<x-admin.page title="Home page" :line="$line" :styles="['resources/css/pages/home-page.css']">
    <x-slot:actions>
        <div class="menu-wrap">
            <x-ui.button variant="primary" icon="plus" aria-haspopup="true" aria-expanded="false" aria-controls="home-add-menu" data-menu>Add section</x-ui.button>
            <div class="menu" id="home-add-menu" hidden>
                @foreach (\App\Models\HomeSection::TYPES as $type => $label)
                    <x-ui.menu-item :href="route('admin.home-page.create', ['type' => $type])" :icon="match ($type) { 'slider' => 'image', 'banners' => 'image', 'products' => 'box', 'categories' => 'grid', 'brands' => 'tag', default => 'file' }">{{ $label }}</x-ui.menu-item>
                @endforeach
            </div>
        </div>
    </x-slot:actions>

    @if ($count === 0)
        <section class="sheet" aria-label="Sections">
            <x-ui.empty icon="home" title="No sections yet" line="Add a section to show products, categories, a banner slider or text on the home page." />
        </section>
    @else
        <x-ui.table caption="Home page sections" phone="cards" class="table-home">
            <x-slot:head>
                <tr>
                    <th class="col-move"><span class="sr-only">Order</span></th>
                    <th>Section</th>
                    <th class="col-when">Shows</th>
                    <th class="col-status">Status</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($sections as $section)
                @php
                    $id = (int) $section->id;
                    $edit = route('admin.home-page.edit', $section);
                    $name = $section->heading ?: $section->typeLabel();
                    $detail = match ($section->type) {
                        'slider' => trans_choice('{0} No slides|{1} 1 slide|[2,*] :count slides', count((array) $section->setting('slides', []))),
                        'banners' => trans_choice('{0} No banners|{1} 1 banner|[2,*] :count banners', count((array) $section->setting('banners', []))),
                        'products' => (\App\Models\HomeSection::SOURCES[$section->setting('source')] ?? 'Latest')
                            .($section->setting('source') === 'hand_picked'
                                ? ', '.trans_choice('{0} none picked|{1} 1 product|[2,*] :count products', count((array) $section->setting('product_ids', [])))
                                : ', up to '.(int) $section->setting('limit', \App\Models\HomeSection::LIMIT_DEFAULT)),
                        'categories' => count((array) $section->setting('category_ids', [])) === 0
                            ? 'Top-level categories'
                            : trans_choice('{1} 1 category|[2,*] :count categories', count((array) $section->setting('category_ids', []))),
                        'brands' => count((array) $section->setting('brand_ids', [])) === 0
                            ? 'Every brand with a logo'
                            : trans_choice('{1} 1 brand|[2,*] :count brands', count((array) $section->setting('brand_ids', []))),
                        default => null,
                    };
                    $from = $section->starts_at;
                    $until = $section->ends_at;
                    $shows = match (true) {
                        $from && $until => $when($from).' to '.$when($until),
                        (bool) $from => 'From '.$when($from),
                        (bool) $until => 'Until '.$when($until),
                        default => 'Always',
                    };
                    [$state, $status] = match (true) {
                        ! $section->is_enabled => ['neutral', 'Off'],
                        $until !== null && $until->lte($now) => ['neutral', 'Ended'],
                        $from !== null && $from->gt($now) => ['info', 'Scheduled'],
                        default => ['good', 'On'],
                    };
                @endphp
                <tr data-section="{{ $id }}" @class(['is-off' => $state !== 'good' && $state !== 'info'])>
                    <td class="col-move" data-label="">
                        <span class="hmove">
                            <form method="POST" action="{{ route('admin.home-page.move', $section) }}">
                                @csrf
                                <input type="hidden" name="direction" value="up">
                                <x-ui.button type="submit" variant="ghost" size="row" icon="arrow-up" :label="'Move '.$name.' up'" :disabled="$loop->first" />
                            </form>
                            <form method="POST" action="{{ route('admin.home-page.move', $section) }}">
                                @csrf
                                <input type="hidden" name="direction" value="down">
                                <x-ui.button type="submit" variant="ghost" size="row" icon="arrow-down" :label="'Move '.$name.' down'" :disabled="$loop->last" />
                            </form>
                        </span>
                    </td>
                    <td class="is-wide" data-label="Section">
                        <a class="rowlink" href="{{ $edit }}">{{ $name }}</a>
                        <span class="hsub">{{ $section->typeLabel() }}@if ($detail)<span aria-hidden="true"> &middot; </span>{{ $detail }}@endif</span>
                    </td>
                    <td class="col-when" data-label="Shows">{{ $shows }}</td>
                    <td class="col-status" data-label="Status"><x-ui.badge :state="$state">{{ $status }}</x-ui.badge></td>
                    <td class="col-menu" data-label="">
                        <x-ui.row-menu :label="'Actions for '.$name" :id="'home-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.home-page.destroy', $section) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$name.'?'"
                                    data-confirm-text="The section leaves the home page. This cannot be undone."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-admin.page>
