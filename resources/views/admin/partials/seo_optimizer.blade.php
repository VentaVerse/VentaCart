{{-- AI SEO optimizer block, v dress, shared by the catalog forms.
     Usage: @include('admin.partials.seo_optimizer', ['entityType' => 'brand', 'entityId' => $brand?->id])
     Renders nothing while the SEO extension is disabled (its route is
     the switch), and only offers the button for a saved record. A page
     drawn with the admin UI kit passes 'kit' => true for the kit's parts. --}}
@php
    $kit = (bool) ($kit ?? false);
    $seoClass = $kit
        ? ['wrap' => 'seo-opt', 'button' => 'btn btn--secondary btn--row', 'apply' => 'btn btn--primary btn--row', 'dismiss' => 'btn btn--ghost btn--row', 'error' => 'field__error', 'well' => 'seo-opt__well', 'item' => 'seo-opt__item', 'label' => 'label', 'grid' => 'grid grid--2', 'quiet' => 'note', 'act' => 'note', 'acts' => 'seo-opt__acts']
        : ['wrap' => 'v-gap', 'button' => 'v-btn v-btn--secondary v-btn--sm', 'apply' => 'v-btn v-btn--primary v-btn--sm', 'dismiss' => 'v-btn v-btn--ghost v-btn--sm', 'error' => 'v-field__error v-gap-sm', 'well' => 'v-well v-gap', 'item' => 'v-gap-sm', 'label' => 'v-field__label', 'grid' => 'v-grid v-grid--2', 'quiet' => 'v-cell-quiet v-block', 'act' => 'v-tone-act v-block', 'acts' => 'v-gap v-actrow'];
@endphp
@if (Route::has('admin.extensions.seo.optimize') && ($entityId ?? null))
    <div class="{{ $seoClass['wrap'] }}" x-data="{
        loading: false,
        suggestion: null,
        error: null,
        async optimize() {
            this.loading = true;
            this.error = null;
            this.suggestion = null;
            try {
                const res = await fetch('{{ route("admin.extensions.seo.optimize") }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body: JSON.stringify({ entity_type: '{{ $entityType }}', entity_id: {{ (int) $entityId }} })
                });
                const data = await res.json();
                if (data.ok) {
                    this.suggestion = data.suggestion;
                } else {
                    this.error = data.message || 'Failed to generate suggestion.';
                }
            } catch (e) {
                this.error = 'Request failed. Check the Claude API key under Extensions, SEO, Settings.';
            }
            this.loading = false;
        },
        apply() {
            if (!this.suggestion) return;
            const s = this.suggestion;
            const mt = document.querySelector('[name=meta_title]');
            const md = document.querySelector('[name=meta_description]');
            if (mt && s.suggested_meta_title) mt.value = s.suggested_meta_title;
            if (md && s.suggested_meta_description) md.value = s.suggested_meta_description;
            this.suggestion = null;
            // The form's save bar and leave guard read input events.
            (mt || md)?.form?.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }">
        <button type="button" class="{{ $seoClass['button'] }}" @click="optimize()" :disabled="loading">
            <span x-text="loading ? 'Optimizing…' : 'Optimize with AI'"></span>
        </button>

        <p x-show="error" x-cloak class="{{ $seoClass['error'] }}" x-text="error"></p>

        <div x-show="suggestion" x-cloak class="{{ $seoClass['well'] }}">
            <template x-for="field in ['meta_title', 'meta_description', 'og_title', 'og_description']" :key="field">
                <div class="{{ $seoClass['item'] }}">
                    <span class="{{ $seoClass['label'] }}" x-text="field.replace(/_/g, ' ')"></span>
                    <div class="{{ $seoClass['grid'] }}">
                        <div>
                            <span class="{{ $seoClass['quiet'] }}">Current</span>
                            <span x-text="suggestion?.['current_' + field] || '(empty)'"></span>
                        </div>
                        <div>
                            <span class="{{ $seoClass['act'] }}">Suggested</span>
                            <span x-text="suggestion?.['suggested_' + field] || '(empty)'"></span>
                        </div>
                    </div>
                </div>
            </template>
            <div class="{{ $seoClass['acts'] }}">
                <button type="button" class="{{ $seoClass['apply'] }}" @click="apply()">Apply to form</button>
                <button type="button" class="{{ $seoClass['dismiss'] }}" @click="suggestion = null">Dismiss</button>
            </div>
        </div>
    </div>
@endif
