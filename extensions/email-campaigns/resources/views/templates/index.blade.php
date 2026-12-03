{{-- The saved campaign templates: reusable starting points, each with its name and subject, its
     row menu (Edit, Delete behind the kit's confirm), and the pager. --}}
@php
    $total = $templates->total();
@endphp
<x-admin.page title="Campaign templates" :line="match ($total) { 0 => null, 1 => '1 template.', default => number_format($total).' templates.' }"
    :trail="[['Email campaigns', route('admin.email-campaigns.index')]]" :styles="['resources/css/pages/marketing.css']">
    @if ($total > 0)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.email-campaigns.templates.create')">New template</x-ui.button>
        </x-slot:actions>
    @endif

    @if ($total === 0)
        <section class="sheet" aria-label="Campaign templates">
            <x-ui.empty icon="file" title="No templates yet" line="Save a campaign as a template, or write one here, to start the next campaign from it.">
                <x-ui.button variant="primary" icon="plus" :href="route('admin.email-campaigns.templates.create')">New template</x-ui.button>
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Campaign templates" phone="cards" class="table-marketing">
            <x-slot:head>
                <tr>
                    <th>Name</th>
                    <th>Subject</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($templates as $template)
                @php
                    $tid = (int) $template->id;
                    $edit = route('admin.email-campaigns.templates.edit', $template);
                @endphp
                <tr data-template="{{ $tid }}">
                    <td class="is-wide" data-label="Name"><a class="rowlink" href="{{ $edit }}">{{ $template->name }}</a></td>
                    <td class="is-wide" data-label="Subject">@if (filled($template->subject)){{ $template->subject }}@else<span class="mk-quiet">No subject</span>@endif</td>
                    <td class="col-menu" data-label="">
                        <x-ui.row-menu :label="'Actions for '.$template->name" :id="'campaign-template-menu-'.$tid">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.email-campaigns.templates.destroy', $template) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$template->name.'?'"
                                    data-confirm-text="This permanently removes the saved template. This cannot be undone."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$templates" :default="20" param="per" />
    @endif
</x-admin.page>
