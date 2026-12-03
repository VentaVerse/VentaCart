{{-- Reviews' settings, where Configure lands: the review request mail (whether it is sent, the
     order status and delay that trigger it, its template and the customer groups it goes to) and
     the coupon sent when a review is approved. One form, saved from the header or the save bar.
     The extension's own actions sit in the header. The empty group marker keeps "no group
     checked" a real answer, so unchecking every group is saved. --}}
@php
    $formId = 'review-settings-form';
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('reviews');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
    $saved = $settings['reviews'] ?? [];
    $checkedGroups = array_map('intval', array_filter((array) (json_decode($saved['review_customer_groups'] ?? '[]', true) ?: []), fn ($v) => $v !== '' && $v !== null));
    $statusOptions = $orderStatuses->mapWithKeys(fn ($s) => [(string) $s->id => $s->name])->all();
    $templateOptions = $reviewEmailTemplates->mapWithKeys(fn ($t) => [(string) $t->id => $t->name.($t->is_active ? '' : ' (off)')])->all();
@endphp
<x-admin.page title="Review settings" line="Asking customers for reviews, and thanking them with a coupon."
    :trail="[['Reviews', route('admin.reviews.index')]]" :styles="['resources/css/pages/settings.css', 'resources/css/pages/marketing.css']">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <div class="pay-page">
        <form id="{{ $formId }}" method="POST" action="{{ route('admin.settings.update') }}" autocomplete="off" data-save-mode="page">
            @csrf
            <input type="hidden" name="group" value="reviews">
            <input type="hidden" name="_redirect" value="{{ route('admin.reviews.settings') }}">

            <x-ui.settings-sheet title="Review requests" line="Mails customers whose orders reached the trigger status, once the delay has passed.">
                <x-ui.switch name="settings[enabled]" label="Send review requests automatically" :checked="($saved['enabled'] ?? '0') === '1'" />
                <x-ui.select name="settings[trigger_status_id]" label="Send when the order reaches" placeholder="Not selected"
                    :options="$statusOptions" :value="$saved['trigger_status_id'] ?? ''" />
                <x-ui.input name="settings[trigger_delay_days]" label="Delay in days" type="number" min="0" max="90" step="1" mono
                    :value="(string) ($saved['trigger_delay_days'] ?? 7)" />
                <x-ui.select name="settings[review_email_template_id]" label="Email template"
                    :options="$templateOptions" :value="$saved['review_email_template_id'] ?? ''" />
            </x-ui.settings-sheet>

            <x-ui.settings-sheet title="Customer groups" line="Requests go only to the checked groups. Leave all unchecked to send to every group.">
                <input type="hidden" name="settings[review_customer_groups][]" value="">
                <div class="set-sheet__pad">
                    @if ($customerGroups->isEmpty())
                        <p class="note">No customer groups yet.</p>
                    @else
                        <div class="mk-checks">
                            @foreach ($customerGroups as $group)
                                <x-ui.checkbox name="settings[review_customer_groups][]" :value="$group->id" :label="$group->name"
                                    :checked="in_array((int) $group->id, $checkedGroups, true)" />
                            @endforeach
                        </div>
                    @endif
                </div>
            </x-ui.settings-sheet>

            <x-ui.settings-sheet title="Coupon reward" line="Approving a review sends a one-off coupon with the review thank-you email.">
                <x-ui.switch name="settings[coupon_enabled]" label="Send a coupon when a review is approved" :checked="($saved['coupon_enabled'] ?? '0') === '1'" />
                <x-ui.select name="settings[coupon_type]" label="Discount type"
                    :options="['percent' => 'Percentage', 'fixed' => 'Fixed amount']" :value="$saved['coupon_type'] ?? 'percent'" />
                <x-ui.input name="settings[coupon_value]" label="Discount value" type="number" min="0" step="0.01" mono
                    :value="(string) ($saved['coupon_value'] ?? 10)" />
                <x-ui.input name="settings[coupon_expiry_days]" label="Expires after (days)" type="number" min="1" max="365" step="1" mono
                    :value="(string) ($saved['coupon_expiry_days'] ?? 30)" />
            </x-ui.settings-sheet>
        </form>
    </div>
</x-admin.page>
