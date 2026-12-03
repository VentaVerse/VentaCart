{{-- One saved campaign template, for adding one ($template null) and for one on file: its name,
     subject and body with the placeholders, saved from the header or the save bar (Cancel on
     create, Discard on edit). Delete sits in the overflow menu, behind the kit's confirm. --}}
@php
    $creating = $template === null;
    $formId = 'campaign-template-form';
    $list = route('admin.email-campaigns.templates.index');
    $title = $creating ? 'New template' : $template->name;
    $saveLabel = $creating ? 'Create template' : 'Save';
    $failed = $errors->any();
@endphp
<x-admin.page :title="$title" :trail="[['Email campaigns', route('admin.email-campaigns.index')], ['Templates', $list]]"
    :styles="['resources/css/pages/marketing.css', 'resources/css/pages/settings.css', 'extensions/email-campaigns/resources/css/email-campaigns.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$template->name" id="campaign-template-more">
                <form method="POST" action="{{ route('admin.email-campaigns.templates.destroy', $template) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$template->name.'?'"
                        data-confirm-text="This permanently removes the saved template. This cannot be undone."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" autocomplete="off" class="pay-page ec-page"
          action="{{ $creating ? route('admin.email-campaigns.templates.store') : route('admin.email-campaigns.templates.update', $template) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <x-ui.settings-sheet title="Template">
            <x-ui.input name="name" label="Name" required maxlength="128" :value="$template->name ?? ''" help="For you; customers never see it." />
            <x-ui.input name="subject" id="ec-subject" label="Subject" maxlength="255" :value="$template->subject ?? ''" />
            @include('email-campaigns::partials.body-editor', ['formId' => $formId, 'value' => old('body', $template->body ?? '')])
        </x-ui.settings-sheet>
    </form>
</x-admin.page>
