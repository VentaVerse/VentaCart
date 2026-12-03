{{-- The SEO engine's settings: its connections (the AI service's key and model, and Google Search
     Console's site address and credentials), the rules a scheduled run follows, and whether
     suggestions are applied without review. One form, saved from the header or the save bar; a
     saved key is never sent back to the page, and a blank key field keeps it. The connection
     tests and the credentials upload are forms of their own, outside the settings form, since
     forms do not nest. The extension's own actions sit in the header. --}}
@php
    $formId = 'seo-engine-form';
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('seo');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
    $on = fn (string $key, string $default) => ($seoSettings[$key] ?? $default) === '1';
    $models = [
        'claude-opus-4-6' => 'Opus 4.6: most capable',
        'claude-sonnet-4-6' => 'Sonnet 4.6: recommended',
        'claude-sonnet-4-5-20250514' => 'Sonnet 4.5: balanced',
        'claude-haiku-4-5-20251001' => 'Haiku 4.5: fast and low cost',
    ];
    $model = filled($seoSettings['claude_model'] ?? null) ? $seoSettings['claude_model'] : 'claude-sonnet-4-6';
@endphp
<x-seo::space title="Engine settings" active="settings">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <form id="test-claude-form" method="POST" action="{{ route('admin.extensions.seo.test-claude') }}" hidden>@csrf</form>
    <form id="test-gsc-form" method="POST" action="{{ route('admin.extensions.seo.test-gsc') }}" hidden>@csrf</form>
    <form id="upload-gsc-form" method="POST" action="{{ route('admin.extensions.seo.upload-gsc') }}" enctype="multipart/form-data" hidden>
        @csrf
        <input type="file" name="gsc_credentials" accept=".json,application/json" aria-label="Search Console credentials file" onchange="this.form.submit()">
    </form>

    <form id="{{ $formId }}" method="POST" action="{{ route('admin.extensions.seo.save-settings') }}" autocomplete="off" data-save-mode="page">
        @csrf
        <x-ui.settings-sheet title="AI service" line="Writes the suggested titles and descriptions.">
            <x-slot:tools><x-ui.badge :state="$maskedApiKey ? 'good' : 'bad'">{{ $maskedApiKey ? 'Connected' : 'Not set up' }}</x-ui.badge></x-slot:tools>
            <x-ui.input name="claude_api_key" type="password" label="API key" mono autocomplete="new-password"
                :placeholder="$maskedApiKey ? 'Leave blank to keep the current key' : 'Paste the key'"
                :help="$maskedApiKey ? 'The current key ends in '.\Illuminate\Support\Str::afterLast($maskedApiKey, '...').'. Blank keeps it.' : null" />
            <x-ui.select name="claude_model" label="Model" :options="$models" :value="$model" />
            <div class="set-sheet__row">
                <span class="note">Uses the key as saved, not as typed.</span>
                <x-ui.button type="submit" size="row" form="test-claude-form">Test connection</x-ui.button>
            </div>
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Google Search Console" line="Optional. Brings in the queries and pages people find the store with.">
            <x-slot:tools><x-ui.badge :state="$gscCredentialsExist ? 'good' : 'neutral'">{{ $gscCredentialsExist ? 'Connected' : 'Optional' }}</x-ui.badge></x-slot:tools>
            <x-ui.input name="gsc_site_url" label="Site address" mono placeholder="https://www.example.com/" :value="$seoSettings['gsc_site_url'] ?? ''" />
            <div class="set-sheet__row">
                <span class="note">{{ $gscCredentialsExist ? 'Service account credentials are saved.' : 'No service account credentials yet.' }}</span>
                <span class="mk-rowacts">
                    <x-ui.button size="row" onclick="document.querySelector('#upload-gsc-form input[type=file]').click()">{{ $gscCredentialsExist ? 'Replace credentials' : 'Upload credentials' }}</x-ui.button>
                    <x-ui.button type="submit" size="row" form="test-gsc-form">Test connection</x-ui.button>
                </span>
            </div>
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Leave an item alone when" line="Scheduled runs only. Optimize pressed by hand ignores these rules.">
            <x-ui.switch name="rule_skip_pending" label="A suggestion for it is already waiting for review" :checked="$on('rule_skip_pending', '1')" />
            <x-ui.switch name="rule_skip_recently_accepted" label="It was optimized within the refresh cycle" :checked="$on('rule_skip_recently_accepted', '1')" />
            <x-ui.switch name="rule_skip_complete" label="Its meta fields are already filled, by hand or by the engine" :checked="$on('rule_skip_complete', '0')" />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Always optimize when" line="These win over the rules above.">
            <x-ui.switch name="rule_process_empty" label="Its meta fields are empty" :checked="$on('rule_process_empty', '1')" />
            <x-ui.switch name="rule_process_rejected" label="Its last suggestion was rejected" :checked="$on('rule_process_rejected', '1')" />
            <x-ui.input name="rule_refresh_days" label="Refresh cycle in days" type="number" min="0" max="365" step="1" mono
                :value="(string) ($seoSettings['rule_refresh_days'] ?? '90')" help="0 never optimizes an accepted item again. 90 is every quarter." />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Scheduled runs include">
            @foreach (['products' => 'Products', 'categories' => 'Categories', 'brands' => 'Brands', 'blog_posts' => 'Blog posts', 'pages' => 'Pages'] as $key => $label)
                <x-ui.switch :name="'rule_scope_'.$key" :label="$label" :checked="$on('rule_scope_'.$key, '1')" />
            @endforeach
            <x-ui.input name="rule_batch_limit" label="Items per kind per run" type="number" min="0" step="1" mono
                :value="(string) ($seoSettings['rule_batch_limit'] ?? '0')" help="0 is no limit." />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Review" line="With this on, each suggestion is written to the live item as soon as it is made, with no review.">
            <x-ui.switch name="auto_accept" label="Apply suggestions without review" :checked="$on('auto_accept', '0')" />
        </x-ui.settings-sheet>
    </form>

    <x-ui.settings-sheet title="Scheduling" line="Suggestions are made by the store's scheduler. A server crontab that still runs seo:generate itself makes every suggestion twice; remove that line.">
        <div class="set-sheet__row">
            <span class="note">The run times are set under Scheduled tasks.</span>
            <x-ui.button size="row" :href="route('admin.scheduled-tasks.index')">Scheduled tasks</x-ui.button>
        </div>
    </x-ui.settings-sheet>
</x-seo::space>
