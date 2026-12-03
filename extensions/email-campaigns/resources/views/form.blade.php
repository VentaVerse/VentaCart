{{-- The campaign composer, for a new campaign ($campaign null) and for one on file. The main column
     holds the message: on a new campaign a template to start from, then the subject and the body
     with its placeholders. The side column holds the audience and its two live figures (how many
     it holds, and how many will get the email once those who opted out are left out). Save draft
     and Send now (behind the kit's confirm) sit in the header, and the save bar saves a draft;
     Save as template and a test send to your own address sit in the overflow menu. Both post
     without leaving the page, so nothing typed is lost. A sent campaign is a record: read only,
     with no actions. --}}
@php
    $creating = $campaign === null;
    $formId = 'campaign-form';
    $list = route('admin.email-campaigns.index');
    $locked = ! $creating && $campaign->status === 'sent';
    $initialAudienceType = old('audience_type', $campaign->audience_type ?? 'all');
    $initialGroupId = old('group_id', $campaign->audience_params['group_id'] ?? null);
    $initialCustomerIds = old('customer_ids', $campaign->audience_params['customer_ids'] ?? []);
    $title = $creating ? 'New campaign' : $campaign->subject;
    $failed = $errors->any();
    $states = ['sent' => 'Sent', 'queued' => 'Queued for sending', 'failed' => 'Failed', 'draft' => 'Draft'];
    $line = $creating ? null : ($states[$campaign->status] ?? ucfirst($campaign->status))
        .($campaign->sent_at ? ' '.$campaign->sent_at->format('Y-m-d H:i').', to '.number_format((int) $campaign->recipients_total).' recipients' : '').'.';
    $customerItems = $customers->map(fn ($c) => ['id' => $c->id, 'name' => trim($c->first_name.' '.$c->last_name).' ('.$c->email.')'])->all();
@endphp
<x-admin.page :title="$title" :line="$line" :trail="[['Email campaigns', $list]]"
    :styles="['resources/css/pages/marketing.css', 'resources/css/pages/settings.css', 'extensions/email-campaigns/resources/css/email-campaigns.css']">
    @unless ($locked)
        <x-slot:actions>
            <x-ui.row-menu label="More for this campaign" id="campaign-more">
                <x-ui.menu-item icon="file" data-open="save-as-template">Save as template</x-ui.menu-item>
                <x-ui.menu-item icon="inbox" data-send-test>Send a test to me</x-ui.menu-item>
            </x-ui.row-menu>
            <x-ui.button type="submit" :form="$formId" name="action" value="draft">Save draft</x-ui.button>
            <x-ui.button type="submit" variant="primary" icon="megaphone" :form="$formId" name="action" value="send"
                data-confirm="Send this campaign now?"
                data-confirm-text="Everyone in the audience who has not opted out of email gets it right away. This cannot be undone."
                data-confirm-label="Send now">Send now</x-ui.button>
        </x-slot:actions>
        <x-slot:savebar>
            <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" save-label="Save draft" />
        </x-slot:savebar>
    @endunless
    @if ($failed || $locked)
        <x-slot:banners>
            @if ($locked)
                <x-ui.banner state="info"><strong>Already sent.</strong> This campaign is kept as a record. It cannot be changed or sent again; duplicate it from the list to send it again.</x-ui.banner>
            @endif
            @if ($failed)
                <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
            @endif
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" autocomplete="off"
          action="{{ $creating ? route('admin.email-campaigns.store') : route('admin.email-campaigns.update', $campaign) }}"
          @unless ($locked) data-save-mode="page" @endunless @if ($failed) data-start-dirty @endif
          x-data="campaignComposer(@js(['audienceType' => $initialAudienceType, 'groupId' => $initialGroupId, 'countsUrl' => route('admin.email-campaigns.recipient-count')]))"
          x-init="fetchCounts()">
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless
        <input type="hidden" name="action" value="draft">

        <fieldset class="ec-lock" @disabled($locked)>
            <div class="pform pform--record pform--main-first">
                <div class="pform__main">
                    @if ($creating && $templates->isNotEmpty())
                        <x-ui.settings-sheet title="Start from a template">
                            <div class="field">
                                <span class="label"><label for="ec-from-template">Template</label></span>
                                <select class="select" id="ec-from-template" data-from-template>
                                    <option value="">A blank campaign</option>
                                    @foreach ($templates as $t)
                                        <option value="{{ route('admin.email-campaigns.create', ['from_template' => $t->id]) }}" @selected($prefill && $prefill->id === $t->id)>{{ $t->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </x-ui.settings-sheet>
                    @endif

                    <x-ui.settings-sheet title="Message" @class(['mk-gap' => $creating && $templates->isNotEmpty()])>
                        <x-ui.input name="subject" id="ec-subject" label="Subject" required maxlength="255" :value="$campaign->subject ?? $prefill->subject ?? ''" />
                        @include('email-campaigns::partials.body-editor', ['formId' => $formId, 'value' => old('body', $campaign->body ?? $prefill->body ?? ''), 'locked' => $locked])
                    </x-ui.settings-sheet>
                </div>

                <aside class="pform__side" aria-label="Audience">
                    <section class="sheet card" aria-labelledby="ec-audience-title">
                        <div class="sheet__head"><h2 class="sheet__title" id="ec-audience-title">Audience</h2></div>
                        <div class="stack">
                            <div class="field">
                                <span class="label"><label for="ec-audience">Send to</label><span class="req" aria-hidden="true">*</span></span>
                                <select class="select" id="ec-audience" name="audience_type" required x-model="audienceType" @change="fetchCounts()">
                                    @foreach ($audiences as $type => $label)
                                        <option value="{{ $type }}" @selected($type === $initialAudienceType)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('audience_type')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                            </div>
                            <div x-show="audienceType === 'group'" @if ($initialAudienceType !== 'group') style="display: none" @endif>
                                <div class="field">
                                    <span class="label"><label for="ec-group">Customer group</label></span>
                                    <select class="select" id="ec-group" name="group_id" x-model.number="groupId" @change="fetchCounts()">
                                        <option value="">Choose a group</option>
                                        @foreach ($groups as $group)
                                            <option value="{{ $group->id }}" @selected((int) $initialGroupId === (int) $group->id)>{{ $group->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('group_id')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <div x-show="audienceType === 'selected'" @if ($initialAudienceType !== 'selected') style="display: none" @endif @change="fetchCounts()">
                                <x-admin.picklist kit name="customer_ids" label="Customers" :items="$customerItems" :selected="$initialCustomerIds" />
                            </div>
                        </div>
                        <div class="ec-figures" aria-live="polite">
                            <div class="ec-figure"><span class="ec-figure__label">In the audience</span><span class="ec-figure__value mono" x-text="loading ? '…' : audienceTotal">0</span></div>
                            <div class="ec-figure"><span class="ec-figure__label">Will receive it</span><span class="ec-figure__value mono" x-text="loading ? '…' : willReceive">0</span></div>
                        </div>
                        <p class="ec-gap" x-show="! loading && willReceive < audienceTotal" x-cloak>
                            <span x-text="audienceTotal - willReceive"></span> opted out of email and will be left out.
                        </p>
                    </section>
                </aside>
            </div>
        </fieldset>
    </form>

    @unless ($locked)
        <x-ui.modal id="save-as-template" title="Save as template">
            <p class="note">Keeps the subject and body as a starting point for later campaigns. The audience is not part of a template.</p>
            <x-ui.field for="ec-template-name" label="Template name" required>
                <input class="input" type="text" id="ec-template-name" maxlength="128" required data-autofocus>
            </x-ui.field>
            <x-slot:foot>
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button variant="primary" data-save-template>Save template</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>
    @endunless

    @push('scripts')
        <script>
            function campaignComposer(config) {
                return {
                    audienceType: config.audienceType,
                    groupId: config.groupId,
                    countsUrl: config.countsUrl,
                    audienceTotal: 0,
                    willReceive: 0,
                    loading: false,
                    async fetchCounts() {
                        this.loading = true;
                        var params = new URLSearchParams();
                        params.set('audience_type', this.audienceType);
                        if (this.audienceType === 'group' && this.groupId) params.set('group_id', this.groupId);
                        if (this.audienceType === 'selected') {
                            document.querySelectorAll('input[name="customer_ids[]"]:checked').forEach(function (el) { params.append('customer_ids[]', el.value); });
                        }
                        try {
                            var response = await fetch(this.countsUrl + '?' + params.toString(), { headers: { Accept: 'application/json' } });
                            var data = await response.json();
                            this.audienceTotal = data.audience_total;
                            this.willReceive = data.will_receive;
                        } finally {
                            this.loading = false;
                        }
                    },
                };
            }

            (function () {
                function fields() {
                    if (window.tinymce) tinymce.triggerSave();
                    return {
                        subject: document.getElementById('ec-subject').value,
                        body: document.getElementById('ec-body').value,
                    };
                }

                // Choosing a template opens the composer filled from it.
                var from = document.querySelector('[data-from-template]');
                if (from) from.addEventListener('change', function () { if (from.value) window.location = from.value; });

                // The test send and Save as template post as JSON and never leave the page, so an
                // unsaved campaign is never lost; the server's answer shows as a toast.
                document.addEventListener('click', async function (ev) {
                    if (ev.target.closest('[data-send-test]')) {
                        window.vPost(@js(route('admin.email-campaigns.test')), fields());
                        return;
                    }
                    if (ev.target.closest('[data-save-template]')) {
                        var name = document.getElementById('ec-template-name');
                        if (! name.value) { name.reportValidity(); return; }
                        var result = await window.vPost(@js(route('admin.email-campaigns.templates.store')), Object.assign({ name: name.value }, fields()));
                        if (result.ok) {
                            name.value = '';
                            document.querySelector('#save-as-template [data-close]').click();
                        }
                    }
                });
            })();
        </script>
    @endpush
</x-admin.page>
