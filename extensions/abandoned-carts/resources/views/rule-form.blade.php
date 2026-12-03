{{-- One rule, for adding one ($rule null) and for one on file: a record in the pane, under a link
     back to the rules. Save sits in the header and the save bar (Cancel on create, Discard on
     edit), Delete in the overflow menu behind the kit's confirm. Only active reminder templates
     are offered; a rule whose template has since been switched off still shows it. --}}
@php
    $creating = $rule === null;
    $formId = 'rule-form';
    $list = route('admin.abandoned-carts.rules');
    $heading = $creating ? 'New rule' : 'Rule: '.($rule->emailTemplate->name ?? 'deleted template');
    $saveLabel = $creating ? 'Create rule' : 'Save';
    $failed = $errors->any();
    $templateOptions = $templates->mapWithKeys(fn ($t) => [(string) $t->id => $t->name])->all();
    $currentTemplate = $rule?->email_template_id;
    $stale = null;
    if ($currentTemplate && ! array_key_exists((string) $currentTemplate, $templateOptions)) {
        $stale = ($rule->emailTemplate->name ?? 'A deleted template').' (switched off)';
    }
    $groupOptions = $customerGroups->mapWithKeys(fn ($g) => [(string) $g->id => $g->name])->all();
@endphp
<x-abandoned-carts::space :title="$heading" active="rules" :heading="$heading" :back="['Rules', $list]">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu label="More actions for this rule" id="rule-more">
                <form method="POST" action="{{ route('admin.abandoned-carts.rules.destroy', $rule) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        data-confirm="Delete this rule?"
                        data-confirm-text="Carts stop getting this reminder. Reminders already sent stay in the log."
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

    <form id="{{ $formId }}" method="POST" novalidate autocomplete="off"
          action="{{ $creating ? route('admin.abandoned-carts.rules.store') : route('admin.abandoned-carts.rules.update', $rule) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <x-ui.settings-sheet title="Who gets what">
            <x-ui.select name="email_template_id" label="Email template" required placeholder="Choose a template"
                :options="$templateOptions" :value="$currentTemplate" :stale="$stale" />
            <x-ui.select name="customer_group_id" label="Customer group" placeholder="All groups"
                :options="$groupOptions" :value="$rule?->customer_group_id" />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="When">
            <x-ui.input name="min_cart_age_hours" label="Hours before the first send" type="number" min="1" max="8760" step="1" required mono
                :value="(string) ($rule?->min_cart_age_hours ?? 1)" help="How long a cart must sit before this reminder goes out." />
            <x-ui.input name="max_sends" label="Sends per cart" type="number" min="1" max="100" step="1" required mono
                :value="(string) ($rule?->max_sends ?? 1)" help="The most times one cart gets this reminder." />
            <x-ui.input name="priority" label="Priority" type="number" min="0" max="999" step="1" required mono
                :value="(string) ($rule?->priority ?? 0)" help="Higher is checked first." />
            <x-ui.switch name="is_active" label="Active" :checked="(bool) ($rule?->is_active ?? true)" />
        </x-ui.settings-sheet>
    </form>
</x-abandoned-carts::space>
