{{-- Redirects: a form to add one (filled in when it is opened from a 404's Redirect), then the list
     with a search by source, destination or note. Each redirect shows its source, where it sends
     (or 410 Gone), its code, hits and last hit. Edit opens the row's own form in place; Delete
     sits in the row menu behind the kit's confirm. --}}
@php
    $total = $redirects->total();
    $search = is_string($search) ? $search : '';
    $list = route('admin.extensions.seo.redirects.index');
    $codes = ['301' => '301 Permanent', '302' => '302 Temporary', '410' => '410 Gone'];
    $line = match ($total) { 0 => 'Old addresses sent on to new ones.', 1 => '1 redirect.', default => number_format($total).' redirects.' };
@endphp
<x-seo::space title="Redirects" active="redirects" :line="$search === '' ? $line : null">
    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>That redirect was not saved.</strong> {{ implode(' ', $errors->all()) }}</x-ui.banner>
        </x-slot:banners>
    @endif

    <div class="set-wide">
        <form id="redirect-add" method="POST" action="{{ route('admin.extensions.seo.redirects.store') }}" autocomplete="off" data-save-mode="beside">
            @csrf
            <x-ui.settings-sheet title="Add a redirect" line="301 is for moved content and passes its ranking on. 302 keeps the old address indexed, for a short move. 410 drops the address from search faster than a 404.">
                <div class="set-sheet__pad">
                    <div class="grid grid--2">
                        <x-ui.input name="source_path" label="Source path" required mono maxlength="255" placeholder="/old-page"
                            :value="$prefill['source_path'] ?? ''" help="Starts with /. Matched exactly; a query string on the request is ignored." />
                        <x-ui.input name="destination_path" label="Destination" mono maxlength="255" placeholder="/new-page"
                            :value="$prefill['destination_path'] ?? ''" help="Leave blank only for 410." />
                        <x-ui.select name="status_code" label="Status code" required :options="$codes" value="301" />
                        <x-ui.input name="note" label="Note" maxlength="255" help="Optional, for you." />
                    </div>
                    <div class="mk-switches">
                        <x-ui.switch name="preserve_query" label="Keep the query string" :checked="false" />
                        <x-ui.switch name="is_active" label="Active" :checked="true" />
                    </div>
                    <div class="form-acts mk-acts">
                        <x-ui.button type="submit" variant="primary">Add redirect</x-ui.button>
                    </div>
                </div>
            </x-ui.settings-sheet>
        </form>

        <div class="ltools mk-gap">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Redirects">
                <label class="lsearch">
                    <span class="sr-only">Search redirects</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $search }}" placeholder="Source, destination or note" maxlength="200">
                </label>
            </form>
            @if ($search !== '')
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>

        @if ($total === 0)
            <section class="sheet" aria-label="Redirects">
                @if ($search !== '')
                    <x-ui.empty icon="search" title="No redirects match" line="Try another address or note.">
                        <x-ui.button :href="$list">Clear search</x-ui.button>
                    </x-ui.empty>
                @else
                    <x-ui.empty icon="arrow-up" title="No redirects yet" line="Add the first one above, or start from an address on the 404s page." />
                @endif
            </section>
        @else
            <x-ui.table caption="Redirects" phone="cards" class="table-marketing table-redirects">
                <x-slot:head>
                    <tr>
                        <th>Source and destination</th>
                        <th class="num">Code</th>
                        <th class="num">Hits</th>
                        <th class="col-date">Last hit</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($redirects as $r)
                    @php $rid = (int) $r->id; @endphp
                    <tr data-redirect="{{ $rid }}" x-data="{ editing: false }" @class(['is-off' => ! $r->is_active])>
                        <td class="is-wide" data-label="Redirect">
                            <div x-show="! editing">
                                <span class="mono mk-wrap mk-src">{{ $r->source_path }}</span>
                                <span class="rowsub mono mk-wrap">
                                    @if ((int) $r->status_code === 410)
                                        410 Gone
                                    @else
                                        to {{ $r->destination_path }}@if ($r->preserve_query), keeping the query @endif
                                    @endif
                                </span>
                                @if ($r->note)<span class="rowsub">{{ $r->note }}</span>@endif
                                @unless ($r->is_active)<x-ui.badge state="neutral">Off</x-ui.badge>@endunless
                            </div>
                            <form method="POST" action="{{ route('admin.extensions.seo.redirects.update', $r) }}" x-show="editing" x-cloak class="mk-rowedit" autocomplete="off">
                                @csrf
                                @method('PUT')
                                {{-- Plain controls, not the kit's field parts: those refill from the last
                                     refused post, which belongs to one form, never to every row. --}}
                                <div class="grid grid--2">
                                    <div class="field">
                                        <span class="label"><label for="r{{ $rid }}-source">Source path</label><span class="req" aria-hidden="true">*</span></span>
                                        <input class="input input--row mono" id="r{{ $rid }}-source" type="text" name="source_path" value="{{ $r->source_path }}" required maxlength="255">
                                    </div>
                                    <div class="field">
                                        <span class="label"><label for="r{{ $rid }}-destination">Destination</label></span>
                                        <input class="input input--row mono" id="r{{ $rid }}-destination" type="text" name="destination_path" value="{{ $r->destination_path }}" maxlength="255">
                                    </div>
                                    <div class="field">
                                        <span class="label"><label for="r{{ $rid }}-code">Status code</label></span>
                                        <select class="select select--row" id="r{{ $rid }}-code" name="status_code">
                                            @foreach ($codes as $code => $codeLabel)
                                                <option value="{{ $code }}" @selected((string) $r->status_code === (string) $code)>{{ $codeLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="field">
                                        <span class="label"><label for="r{{ $rid }}-note">Note</label></span>
                                        <input class="input input--row" id="r{{ $rid }}-note" type="text" name="note" value="{{ $r->note }}" maxlength="255">
                                    </div>
                                </div>
                                <div class="mk-switches">
                                    @foreach (['preserve_query' => 'Keep the query string', 'is_active' => 'Active'] as $flag => $flagLabel)
                                        <label class="switch" for="r{{ $rid }}-{{ $flag }}">
                                            <input type="hidden" name="{{ $flag }}" value="0">
                                            <input type="checkbox" role="switch" id="r{{ $rid }}-{{ $flag }}" name="{{ $flag }}" value="1" @checked((bool) $r->{$flag})>
                                            <span class="switch__track" aria-hidden="true"></span>
                                            <span>{{ $flagLabel }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                <div class="form-acts mk-acts">
                                    <x-ui.button size="row" variant="ghost" x-on:click="editing = false">Cancel</x-ui.button>
                                    <x-ui.button type="submit" size="row" variant="primary">Save</x-ui.button>
                                </div>
                            </form>
                        </td>
                        <td class="num" data-label="Code"><span class="mono">{{ $r->status_code }}</span></td>
                        <td class="num" data-label="Hits"><span class="mono">{{ number_format((int) $r->hits) }}</span></td>
                        <td class="col-date" data-label="Last hit">
                            @if ($r->last_hit_at)<span title="{{ $r->last_hit_at->format('Y-m-d H:i') }}">{{ $r->last_hit_at->diffForHumans() }}</span>@else<span class="mk-quiet">Never</span>@endif
                        </td>
                        <td class="col-menu" data-label="">
                            <x-ui.row-menu :label="'Actions for '.$r->source_path" :id="'redirect-menu-'.$rid">
                                <x-ui.menu-item icon="pencil" x-on:click="editing = true">Edit</x-ui.menu-item>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('admin.extensions.seo.redirects.destroy', $r) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete the redirect from '.$r->source_path.'?'"
                                        :data-confirm-text="$r->source_path.' stops redirecting and returns a 404 again. Its '.number_format((int) $r->hits).' recorded hits go with it.'"
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pager :paginator="$redirects" :default="25" param="per" />
        @endif
    </div>
</x-seo::space>
