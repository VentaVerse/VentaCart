{{-- One kind of content's meta (products, categories, brands, blog posts or pages): a search by
     name and the SEO status filter, then each active item with its picture, name (linking to its
     own page), SEO status and meta title. Optimize asks the engine for a suggestion at once; a row
     opens to show the current meta, or the waiting suggestion beside it with Accept and Reject.
     Checking rows raises a bar whose Accept accepts the checked rows' waiting suggestions. The
     Pages kind opens with the home page's meta, which Optimize can rewrite too. --}}
@php
    $headings = ['products' => 'Products', 'categories' => 'Categories', 'brands' => 'Brands', 'blog' => 'Blog', 'pages' => 'Pages'];
    $heading = $headings[$type] ?? ucfirst($type);
    $search = is_string($search) ? $search : '';
    $status = is_string($status) ? $status : '';
    $filtered = $search !== '' || $status !== '';
    $list = route('admin.extensions.seo.entities', ['type' => $type]);
    $fields = ['meta_title' => 'Meta title', 'meta_description' => 'Meta description', 'og_title' => 'Social title', 'og_description' => 'Social description'];
    $states = ['pending' => ['warn', 'Waiting for review'], 'complete' => ['good', 'Complete'], 'partial' => ['warn', 'Partial'], 'missing' => ['bad', 'Missing']];
    $rowStates = [];
    foreach ($entities as $entity) {
        $hasMeta = filled($entity->meta_title) && filled($entity->meta_description);
        $hasPartial = filled($entity->meta_title) || filled($entity->meta_description);
        $rowStates[$entity->id] = $pendingSuggestions->has($entity->id) ? 'pending' : ($hasMeta ? 'complete' : ($hasPartial ? 'partial' : 'missing'));
    }
    $pendingData = $pendingSuggestions->mapWithKeys(fn ($s, $k) => [$k => [
        'id' => $s->id,
        'suggested_meta_title' => $s->suggested_meta_title,
        'suggested_meta_description' => $s->suggested_meta_description,
        'suggested_og_title' => $s->suggested_og_title,
        'suggested_og_description' => $s->suggested_og_description,
        'current_meta_title' => $s->current_meta_title,
        'current_meta_description' => $s->current_meta_description,
        'current_og_title' => $s->current_og_title,
        'current_og_description' => $s->current_og_description,
    ]])->all();
    $metaTitles = [];
    foreach ($entities as $entity) {
        $metaTitles[$entity->id] = (string) ($entity->meta_title ?? '');
    }
@endphp
<x-seo::space :title="$heading" :active="$type" :line="'Meta titles and descriptions for '.strtolower($heading).'.'">
    <div class="set-wide">
        @if ($type === 'pages')
            <section class="sheet" aria-labelledby="seo-home-title" x-data="{
                loading: false,
                suggestion: null,
                error: null,
                async optimize() {
                    this.loading = true; this.error = null; this.suggestion = null;
                    try {
                        const res = await fetch(@js(route('admin.extensions.seo.optimize')), {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' },
                            body: JSON.stringify({ entity_type: 'homepage', entity_id: 0 })
                        });
                        const data = await res.json();
                        if (data.ok) { this.suggestion = data.suggestion; } else { this.error = data.message || data.error || 'No suggestion was made.'; }
                    } catch (e) { this.error = 'The request failed. Nothing was changed.'; }
                    this.loading = false;
                },
                async apply() {
                    if (! this.suggestion) return;
                    await fetch(@js(route('admin.extensions.seo.save-settings')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' },
                        body: JSON.stringify({
                            default_meta_title: this.suggestion.suggested_meta_title,
                            default_meta_description: this.suggestion.suggested_meta_description,
                            _homepage_apply: true
                        })
                    });
                    this.suggestion = null;
                    window.location.reload();
                }
            }">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="seo-home-title">Home page</h2>
                    <div class="sheet__tools">
                        <x-ui.button size="row" x-on:click="optimize()" x-bind:disabled="loading">
                            <span x-text="loading ? 'Optimizing…' : 'Optimize'">Optimize</span>
                        </x-ui.button>
                    </div>
                </div>
                <div class="kvs">
                    <div class="kv"><span>Meta title</span><span class="mk-kv-text">{{ $homepageMeta['default_meta_title'] ?? 'Not set' }}</span></div>
                    <div class="kv"><span>Meta description</span><span class="mk-kv-text">{{ \Illuminate\Support\Str::limit($homepageMeta['default_meta_description'] ?? 'Not set', 120) }}</span></div>
                </div>
                <p class="field__error" x-show="error" x-cloak><x-ui.icon name="alert" /><span x-text="error"></span></p>
                <div x-show="suggestion" x-cloak class="mk-open">
                    @foreach (['meta_title' => 'Meta title', 'meta_description' => 'Meta description'] as $field => $label)
                        <div class="mk-diff">
                            <p class="mk-diff__label">{{ $label }}</p>
                            <div class="mk-diff__cols">
                                <div class="mk-diff__from"><span class="mk-diff__tag">Current</span><span x-text="suggestion?.current_{{ $field }} || '(empty)'"></span></div>
                                <div class="mk-diff__to"><span class="mk-diff__tag">Suggested</span><span x-text="suggestion?.suggested_{{ $field }} || '(no change)'"></span></div>
                            </div>
                        </div>
                    @endforeach
                    <div class="form-acts mk-acts">
                        <x-ui.button size="row" variant="ghost" x-on:click="suggestion = null">Dismiss</x-ui.button>
                        <x-ui.button size="row" variant="primary" x-on:click="apply()">Accept and apply</x-ui.button>
                    </div>
                </div>
            </section>
        @endif

        <div @class(['mk-gap' => $type === 'pages']) x-data="{
            selected: [],
            expanded: null,
            optimizing: null,
            suggestion: null,
            selectAll: false,
            entityIds: @js($entities->pluck('id')->values()->all()),
            pendingSuggestions: @js((object) $pendingData),
            states: @js((object) $rowStates),
            metaTitles: @js((object) $metaTitles),
            toast(state, text) {
                document.dispatchEvent(new CustomEvent('ui:toast', { detail: { state, text } }));
            },
            toggleAll() {
                this.selected = this.selectAll ? [...this.entityIds] : [];
            },
            open(id) {
                this.expanded = this.expanded === id ? null : id;
                this.suggestion = this.pendingSuggestions[id] || null;
            },
            async post(url, body) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' },
                    body: body ? JSON.stringify(body) : undefined
                });
                return res.json();
            },
            async optimize(entityType, entityId) {
                this.optimizing = entityId;
                try {
                    const data = await this.post(@js(route('admin.extensions.seo.optimize')), { entity_type: entityType, entity_id: entityId });
                    if (data.ok) {
                        this.suggestion = data.suggestion;
                        this.pendingSuggestions[entityId] = data.suggestion;
                        this.states[entityId] = 'pending';
                        this.expanded = entityId;
                    } else {
                        this.toast('bad', data.error || 'No suggestion was made.');
                    }
                } catch (e) {
                    this.toast('bad', 'The request failed. Nothing was changed.');
                }
                this.optimizing = null;
            },
            async acceptSuggestion(suggestionId, entityId) {
                try {
                    const data = await this.post(@js(route('admin.extensions.seo.accept', ['suggestion' => '__ID__'])).replace('__ID__', suggestionId));
                    if (data.ok) {
                        const accepted = this.pendingSuggestions[entityId];
                        delete this.pendingSuggestions[entityId];
                        this.expanded = null;
                        this.suggestion = null;
                        this.states[entityId] = 'complete';
                        if (accepted?.suggested_meta_title) this.metaTitles[entityId] = accepted.suggested_meta_title;
                    }
                } catch (e) {
                    this.toast('bad', 'The request failed. Nothing was changed.');
                }
            },
            async rejectSuggestion(suggestionId, entityId) {
                try {
                    const data = await this.post(@js(route('admin.extensions.seo.reject', ['suggestion' => '__ID__'])).replace('__ID__', suggestionId));
                    if (data.ok) {
                        delete this.pendingSuggestions[entityId];
                        this.expanded = null;
                        this.suggestion = null;
                    }
                } catch (e) {
                    this.toast('bad', 'The request failed. Nothing was changed.');
                }
            }
        }">
            <div class="ltools">
                <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="{{ $heading }}">
                    <label class="lsearch">
                        <span class="sr-only">Search by name</span>
                        <x-ui.icon name="search" />
                        <input class="input" type="search" name="search" value="{{ $search }}" placeholder="Name" maxlength="200">
                    </label>
                    <label class="lfilter">
                        <span class="sr-only">SEO status</span>
                        <select class="select" name="seo_status" data-list-filter="seo_status">
                            <option value="">Any status</option>
                            @foreach ($states as $key => [$state, $label])
                                <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <x-ui.button type="submit">Filter</x-ui.button>
                </form>
                @if ($filtered)
                    <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filters</x-ui.button>
                @endif
            </div>

            @if ($entities->total() === 0)
                <section class="sheet" aria-label="{{ $heading }}">
                    @if ($filtered)
                        <x-ui.empty icon="search" title="Nothing matches" line="Try another name or status.">
                            <x-ui.button :href="$list">Clear filters</x-ui.button>
                        </x-ui.empty>
                    @else
                        <x-ui.empty icon="inbox" :title="'No active '.strtolower($heading)" line="Active content shows up here to optimize." />
                    @endif
                </section>
            @else
                <form method="POST" action="{{ route('admin.extensions.seo.bulk-accept') }}" class="bulk mk-bulk" x-show="selected.length > 0" x-cloak
                    role="region" aria-label="Selected rows"
                    @submit.prevent="
                        const form = $el;
                        selected.forEach((id) => {
                            if (pendingSuggestions[id]) {
                                const input = document.createElement('input');
                                input.type = 'hidden';
                                input.name = 'ids[]';
                                input.value = pendingSuggestions[id].id;
                                form.appendChild(input);
                            }
                        });
                        form.submit();
                    ">
                    @csrf
                    <span class="bulk__count" aria-live="polite"><span x-text="selected.length"></span> selected</span>
                    <x-ui.button type="submit" variant="primary" size="row">Accept waiting suggestions</x-ui.button>
                    <x-ui.button variant="ghost" size="row" class="bulk__clear" x-on:click="selected = []; selectAll = false">Clear</x-ui.button>
                </form>

                <x-ui.table :caption="$heading" phone="scroll" class="table-marketing table-seo">
                    <x-slot:head>
                        <tr>
                            <th class="col-check"><input type="checkbox" class="check" x-model="selectAll" @change="toggleAll()" aria-label="Select every row"></th>
                            <th>Name</th>
                            <th class="col-status">SEO status</th>
                            <th>Meta title</th>
                            <th class="col-menu"><span class="sr-only">Actions</span></th>
                        </tr>
                    </x-slot:head>
                    @foreach ($entities as $entity)
                        @php
                            $eid = (int) $entity->id;
                            $entityName = in_array($entityType, ['blog_post', 'page'], true) ? $entity->title : $entity->name;
                            $entityImage = $entityType === 'blog_post' ? $entity->featured_image : $entity->image;
                            [$state, $stateLabel] = $states[$rowStates[$eid]];
                        @endphp
                        <tr data-entity="{{ $eid }}" :class="{ 'is-selected': selected.includes({{ $eid }}) }">
                            <td class="col-check"><input type="checkbox" class="check" value="{{ $eid }}" x-model.number="selected" aria-label="Select {{ \Illuminate\Support\Str::limit($entityName, 50) }}"></td>
                            <td>
                                <span class="mk-name">
                                    @if ($entityImage)
                                        <img class="thumb" src="{{ storage_url($entityImage) }}" alt="" loading="lazy">
                                    @else
                                        <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                                    @endif
                                    <a class="link" href="{{ route($editRoute, $entity) }}">{{ \Illuminate\Support\Str::limit($entityName, 60) }}</a>
                                </span>
                            </td>
                            <td class="col-status">
                                <span class="badge badge--{{ $state }}" :class="{ 'badge--good': states[{{ $eid }}] === 'complete', 'badge--warn': ['pending', 'partial'].includes(states[{{ $eid }}]), 'badge--bad': states[{{ $eid }}] === 'missing' }"
                                    x-text="{ pending: 'Waiting for review', complete: 'Complete', partial: 'Partial', missing: 'Missing' }[states[{{ $eid }}]]">{{ $stateLabel }}</span>
                            </td>
                            <td><span class="mk-clip" x-text="metaTitles[{{ $eid }}] || 'Not set'" @class(['mk-quiet' => ! filled($entity->meta_title)]) :class="{ 'mk-quiet': ! metaTitles[{{ $eid }}] }">{{ filled($entity->meta_title) ? $entity->meta_title : 'Not set' }}</span></td>
                            <td class="col-menu">
                                <div class="mk-rowacts">
                                    <x-ui.button size="row" variant="ghost" x-on:click="open({{ $eid }})" x-bind:aria-expanded="expanded === {{ $eid }} ? 'true' : 'false'" :aria-controls="'seo-open-'.$eid">
                                        <span x-text="expanded === {{ $eid }} ? 'Close' : 'Details'">Details</span>
                                    </x-ui.button>
                                    <x-ui.button size="row" x-on:click="optimize({{ \Illuminate\Support\Js::from($entityType) }}, {{ $eid }})" x-bind:disabled="optimizing === {{ $eid }}">
                                        <span x-text="optimizing === {{ $eid }} ? 'Optimizing…' : 'Optimize'">Optimize</span>
                                    </x-ui.button>
                                </div>
                            </td>
                        </tr>
                        <tr class="mk-openrow" id="seo-open-{{ $eid }}" x-show="expanded === {{ $eid }}" x-cloak>
                            <td colspan="5">
                                <template x-if="suggestion">
                                    <div>
                                        @foreach ($fields as $field => $label)
                                            <div class="mk-diff">
                                                <p class="mk-diff__label">{{ $label }}</p>
                                                <div class="mk-diff__cols">
                                                    <div class="mk-diff__from"><span class="mk-diff__tag">Current</span><span x-text="suggestion.current_{{ $field }} || '(empty)'"></span></div>
                                                    <div class="mk-diff__to"><span class="mk-diff__tag">Suggested</span><span x-text="suggestion.suggested_{{ $field }} || '(no change)'"></span></div>
                                                </div>
                                            </div>
                                        @endforeach
                                        <div class="form-acts mk-acts">
                                            <x-ui.button size="row" variant="danger" x-on:click="rejectSuggestion(suggestion.id, {{ $eid }})">Reject</x-ui.button>
                                            <x-ui.button size="row" variant="primary" x-on:click="acceptSuggestion(suggestion.id, {{ $eid }})">Accept</x-ui.button>
                                        </div>
                                    </div>
                                </template>
                                <template x-if="! suggestion">
                                    <div>
                                        @foreach ($fields as $field => $label)
                                            <div class="mk-diff">
                                                <p class="mk-diff__label">{{ $label }}</p>
                                                <p class="mk-diff__same">{{ filled($entity->getAttribute($field)) ? $entity->getAttribute($field) : '(empty)' }}</p>
                                            </div>
                                        @endforeach
                                    </div>
                                </template>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-ui.pager :paginator="$entities" :default="20" param="per" />
            @endif
        </div>
    </div>
</x-seo::space>
