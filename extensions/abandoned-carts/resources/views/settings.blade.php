{{-- Abandoned carts' settings: whether reminder emails go out and whether carts with nothing in
     stock are skipped, saved from the header, and where the sending is scheduled.
     The extension's own actions sit in the header. --}}
@php
    $formId = 'abandoned-cart-settings-form';
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('abandoned-carts');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
@endphp
<x-abandoned-carts::space title="Abandoned cart settings" active="settings">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>

    <form id="{{ $formId }}" method="POST" action="{{ route('admin.abandoned-carts.settings.update') }}" autocomplete="off" data-save-mode="page">
        @csrf
        <x-ui.settings-sheet title="Reminder emails">
            <x-ui.switch name="enabled" label="Send reminder emails" :checked="$enabled" />
            <x-ui.switch name="skip_out_of_stock" label="Skip carts whose every item is out of stock" :checked="$skipOutOfStock" />
        </x-ui.settings-sheet>
    </form>

    <x-ui.settings-sheet title="Scheduling">
        <div class="set-sheet__row">
            <x-ui.button size="row" :href="route('admin.scheduled-tasks.index')">Scheduled tasks</x-ui.button>
        </div>
    </x-ui.settings-sheet>
</x-abandoned-carts::space>
