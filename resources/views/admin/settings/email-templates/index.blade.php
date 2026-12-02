{{-- The email templates, in the settings pane: each template with its slug under its name, who
     receives it, and its on switch. The switches save together from the header or the save bar;
     a template that is off falls back to the built-in wording. Each name opens the template. --}}
@php
    $formId = 'templates-form';
@endphp
<x-admin.settings-shell active="email-templates" line="The content of every email the store sends. A switched-off template falls back to the built-in wording.">
    @if ($templates->isNotEmpty())
        <x-slot:actions>
            <x-ui.save-actions :form="$formId" />
        </x-slot:actions>
        <x-slot:savebar>
            <x-ui.savebar :form="$formId" />
        </x-slot:savebar>
    @endif

    @if ($templates->isEmpty())
        <section class="sheet" aria-label="Email templates">
            <x-ui.empty icon="inbox" title="No email templates found" line="Run the seeder to create the default set." />
        </section>
    @else
        <x-ui.form :id="$formId" mode="supplied" method="PUT" :action="route('admin.email-templates.update-all')">
            <x-ui.table caption="Email templates" :rows="false" class="table-templates">
                <x-slot:head>
                    <tr>
                        <th>Name</th>
                        <th class="hide-phone">Sent to</th>
                        <th class="col-status">On</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($templates as $template)
                    @php
                        $id = (int) $template->getKey();
                        $edit = route('admin.email-templates.edit', $template);
                    @endphp
                    <tr data-template="{{ $template->slug }}" @class(['is-off' => ! $template->is_active])>
                        <td class="who">
                            <a class="rowlink" href="{{ $edit }}">{{ $template->name }}</a>
                            <span class="who__sub"><span class="mono">{{ $template->slug }}</span></span>
                        </td>
                        <td class="hide-phone"><x-ui.badge :state="$template->type === 'customer' ? 'good' : 'neutral'">{{ $template->type === 'customer' ? 'Customer' : 'Admin' }}</x-ui.badge></td>
                        <td class="col-status">
                            <label class="switch">
                                <input type="hidden" name="rows[{{ $id }}][is_active]" value="0">
                                <input type="checkbox" role="switch" name="rows[{{ $id }}][is_active]" value="1" @checked($template->is_active) aria-label="{{ $template->name }} active">
                                <span class="switch__track" aria-hidden="true"></span>
                            </label>
                        </td>
                        <td class="col-menu">
                            <x-ui.row-menu :label="'Actions for '.$template->name" :id="'template-menu-'.$id">
                                <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            </x-ui.row-menu>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.form>
    @endif
</x-admin.settings-shell>
