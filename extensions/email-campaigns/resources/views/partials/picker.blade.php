{{-- A search-as-you-type picker over every customer or product: matches come from the server as
     the admin types, a choice joins the list below, and each listed one posts as {{ $field }}[].
     Expects $pickerId, $field, $label, $placeholder, $url, $items ([id, name, note]) and $empty. --}}
@php $pickError = $errors->first($field) ?: ($errors->first($field.'.*') ?: null); @endphp
<div class="field" data-picker="{{ $pickerId }}" data-picker-field="{{ $field }}[]" data-search-url="{{ $url }}">
    <span class="label"><label for="ec-{{ $pickerId }}-search">{{ $label }}</label></span>
    <div class="ec-picker">
        <label class="lsearch">
            <x-ui.icon name="search" />
            <input class="input" type="search" id="ec-{{ $pickerId }}-search" placeholder="{{ $placeholder }}" maxlength="100" autocomplete="off" data-picker-search>
        </label>
        <ul class="ec-results" data-picker-results hidden></ul>
        <p class="ec-note" data-picker-status aria-live="polite"></p>
    </div>
    <ul class="ec-picks" data-picker-list>
        @foreach ($items as $item)
            <li class="ec-pick" data-pick-id="{{ $item['id'] }}">
                <input type="hidden" name="{{ $field }}[]" value="{{ $item['id'] }}">
                <span class="ec-pick__name">{{ $item['name'] }}</span>
                <span class="ec-pick__note">{{ $item['note'] }}</span>
                <x-ui.button variant="ghost" size="row" icon="x" label="Remove" data-pick-remove />
            </li>
        @endforeach
    </ul>
    <p class="ec-note" data-picker-empty @if ($items !== []) hidden @endif>{{ $empty }}</p>
    @if ($pickError)<p class="field__error"><x-ui.icon name="alert" />{{ $pickError }}</p>@endif
    <template data-picker-template>
        <li class="ec-pick" data-pick-id="">
            <input type="hidden" name="{{ $field }}[]" value="">
            <span class="ec-pick__name"></span>
            <span class="ec-pick__note"></span>
            <x-ui.button variant="ghost" size="row" icon="x" label="Remove" data-pick-remove />
        </li>
    </template>
</div>

@once
    @push('scripts')
        <script>
            (function () {
                document.querySelectorAll('[data-picker]').forEach(function (box) {
                    var search = box.querySelector('[data-picker-search]');
                    var results = box.querySelector('[data-picker-results]');
                    var status = box.querySelector('[data-picker-status]');
                    var list = box.querySelector('[data-picker-list]');
                    var empty = box.querySelector('[data-picker-empty]');
                    var template = box.querySelector('[data-picker-template]');
                    var form = box.closest('form');
                    var timer = null;
                    var asked = 0;

                    function changed() {
                        empty.hidden = list.children.length > 0;
                        form.dispatchEvent(new CustomEvent('picker:changed'));
                    }

                    function add(item) {
                        if (list.querySelector('[data-pick-id="' + item.id + '"]')) {
                            status.textContent = item.name + ' is already on the list.';
                            return;
                        }
                        var row = template.content.firstElementChild.cloneNode(true);
                        row.setAttribute('data-pick-id', item.id);
                        row.querySelector('input').value = item.id;
                        row.querySelector('.ec-pick__name').textContent = item.name;
                        row.querySelector('.ec-pick__note').textContent = item.note || '';
                        list.appendChild(row);
                        status.textContent = item.name + ' added.';
                        changed();
                    }

                    function show(items) {
                        results.replaceChildren();
                        items.forEach(function (item) {
                            var li = document.createElement('li');
                            var choose = document.createElement('button');
                            choose.type = 'button';
                            choose.className = 'ec-result';
                            var name = document.createElement('span');
                            name.className = 'ec-result__name';
                            name.textContent = item.name;
                            var note = document.createElement('span');
                            note.className = 'ec-result__note';
                            note.textContent = item.note || '';
                            choose.append(name, note);
                            choose.addEventListener('click', function () { add(item); });
                            li.appendChild(choose);
                            results.appendChild(li);
                        });
                        results.hidden = items.length === 0;
                    }

                    async function find(term) {
                        var ticket = ++asked;
                        try {
                            var url = new URL(box.dataset.searchUrl, window.location.origin);
                            url.searchParams.set('q', term);
                            var res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                            if (ticket !== asked) return;
                            if (!res.ok) throw new Error(String(res.status));
                            var answer = await res.json();
                            var items = Array.isArray(answer.data) ? answer.data : [];
                            show(items);
                            status.textContent = items.length ? '' : 'Nothing matches.';
                        } catch (e) {
                            if (ticket !== asked) return;
                            show([]);
                            status.textContent = 'The search did not answer. Try again.';
                        }
                    }

                    search.addEventListener('input', function (ev) {
                        ev.stopPropagation();
                        clearTimeout(timer);
                        var term = search.value.trim();
                        if (term === '') { asked++; show([]); status.textContent = ''; return; }
                        timer = setTimeout(function () { find(term); }, 250);
                    });
                    search.addEventListener('keydown', function (ev) {
                        if (ev.key !== 'Enter') return;
                        ev.preventDefault();
                        clearTimeout(timer);
                        if (search.value.trim() !== '') find(search.value.trim());
                    });
                    list.addEventListener('click', function (ev) {
                        var remove = ev.target.closest('[data-pick-remove]');
                        if (!remove) return;
                        remove.closest('[data-pick-id]').remove();
                        changed();
                    });
                });
            })();
        </script>
    @endpush
@endonce
