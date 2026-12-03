{{-- The reminder templates: every email template whose slug starts abandoned_cart_. Each with its
     name and slug, subject and status, and its row menu: Edit, Switch on or off, Send a test to
     your own address, and Delete behind the kit's confirm (refused while a rule uses it). --}}
@php
    $total = $templates->count();
@endphp
<x-abandoned-carts::space title="Templates" active="templates" :line="match ($total) { 0 => 'The reminder emails.', 1 => '1 reminder email.', default => $total.' reminder emails.' }">
    <x-slot:actions>
        <x-ui.button variant="primary" icon="plus" :href="route('admin.abandoned-carts.templates.create')">New template</x-ui.button>
    </x-slot:actions>

    <div class="set-wide">
        @if ($total === 0)
            <section class="sheet" aria-label="Templates">
                <x-ui.empty icon="file" title="No templates yet" line="A template is the email a rule sends to a quiet cart." />
            </section>
        @else
            <x-ui.table caption="Templates" phone="cards" class="table-marketing table-templates">
                <x-slot:head>
                    <tr>
                        <th>Name</th>
                        <th>Subject</th>
                        <th class="col-status">Status</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($templates as $template)
                    @php
                        $tid = (int) $template->id;
                        $edit = route('admin.abandoned-carts.templates.edit', $template);
                    @endphp
                    <tr data-template="{{ $tid }}" @class(['is-off' => ! $template->is_active])>
                        <td class="is-wide" data-label="Name">
                            <a class="rowlink" href="{{ $edit }}">{{ $template->name }}</a>
                            <span class="rowsub mono mk-wrap">{{ $template->slug }}</span>
                        </td>
                        <td class="is-wide" data-label="Subject">{{ $template->subject }}</td>
                        <td class="col-status" data-label="Status"><x-ui.badge :state="$template->is_active ? 'good' : 'neutral'">{{ $template->is_active ? 'Active' : 'Off' }}</x-ui.badge></td>
                        <td class="col-menu" data-label="">
                            <x-ui.row-menu :label="'Actions for '.$template->name" :id="'template-menu-'.$tid">
                                <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                                <form method="POST" action="{{ route('admin.abandoned-carts.templates.toggle', $template) }}">
                                    @csrf
                                    <x-ui.menu-item :icon="$template->is_active ? 'x' : 'check'" type="submit" data-toggle-template>{{ $template->is_active ? 'Switch off' : 'Switch on' }}</x-ui.menu-item>
                                </form>
                                <x-ui.menu-item icon="inbox" x-data x-on:click="vPost({{ \Illuminate\Support\Js::from(route('admin.abandoned-carts.templates.test', $template)) }})" data-send-test>Send a test to me</x-ui.menu-item>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('admin.abandoned-carts.templates.destroy', $template) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete '.$template->name.'?'"
                                        data-confirm-text="This cannot be undone. A template a rule still uses is kept."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </div>
</x-abandoned-carts::space>
