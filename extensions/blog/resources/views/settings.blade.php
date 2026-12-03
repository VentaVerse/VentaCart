{{-- The blog's settings: how the store's blog pages list their posts. One kit form in settings
     sheets, saved from the header or the save bar. The header carries the extension's own actions,
     the same main button and row menu as the Extensions list. --}}
@php
    $formId = 'blog-settings-form';
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('blog');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
@endphp
<x-admin.page title="Blog settings" line="How the store's blog pages list their posts." :trail="[['Blog posts', route('admin.blog.index')]]"
    :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>
    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <div class="pay-page">
        <x-ui.form :id="$formId" :action="route('admin.blog.settings.update')" autocomplete="off">
            <x-ui.settings-sheet title="Blog pages" line="The list of posts on the blog's own pages.">
                <x-ui.input name="posts_per_page" type="number" label="Posts per page" mono min="4" max="48"
                    :value="$settings['posts_per_page'] ?? '12'" help="From 4 to 48." />
                <x-ui.select name="default_view" label="Default view" :options="['grid' => 'Grid', 'list' => 'List']"
                    :value="$settings['default_view'] ?? 'grid'" />
                <x-ui.input name="excerpt_length" type="number" label="Excerpt length" mono min="50" max="500"
                    :value="$settings['excerpt_length'] ?? '150'" help="In characters, from 50 to 500." />
            </x-ui.settings-sheet>

            <x-ui.settings-sheet title="Shown with posts">
                <x-ui.switch name="show_view_count" label="Show view counts" :checked="($settings['show_view_count'] ?? '0') === '1'" />
                <x-ui.switch name="show_related_articles" label="Show related articles on product pages" :checked="($settings['show_related_articles'] ?? '0') === '1'" />
            </x-ui.settings-sheet>
        </x-ui.form>
    </div>
</x-admin.page>
