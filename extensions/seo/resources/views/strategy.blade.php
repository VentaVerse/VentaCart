{{-- The strategy: what the engine knows about the store when it writes (the store, its market, its
     voice, and the phrases to use and to avoid). Every generated title and description draws on
     it. One form, saved from the header or the save bar. --}}
@php
    $formId = 'seo-strategy-form';
    $areas = [
        ['store_context', 'Store description', 'What the store sells and how. For example: an online music gear store selling guitar pedals, cables and amplifiers, with free shipping and cash on delivery.', 5, false],
        ['target_market', 'Target market', 'Who buys. For example: hobbyist and semi-professional guitar players, aged 18 to 45.', 3, false],
        ['brand_voice', 'Brand voice and tone', 'How the copy should sound. For example: friendly and knowledgeable, in simple English with no jargon.', 3, false],
        ['priority_keywords', 'Priority keywords', 'One phrase per line. Each is worked in where it fits, never forced.', 4, true],
        ['avoid_keywords', 'Keywords to avoid', 'One phrase per line. None of them appear in generated copy.', 3, true],
    ];
@endphp
<x-seo::space title="Strategy" active="strategy">
    <x-slot:actions>
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <form id="{{ $formId }}" method="POST" action="{{ route('admin.extensions.seo.save-strategy') }}" autocomplete="off" data-save-mode="page">
        @csrf
        @foreach ($areas as [$name, $title, $help, $rows, $mono])
            @php $error = $errors->first($name) ?: null; @endphp
            <x-ui.settings-sheet :title="$title" :line="$help">
                <div class="set-sheet__pad">
                    <x-ui.field :for="'f-'.$name" :error="$error" :error-id="'f-'.$name.'-error'">
                        <textarea @class(['input', 'textarea', 'mono' => $mono]) id="f-{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" aria-labelledby="sheet-{{ \Illuminate\Support\Str::slug($title) }}"
                            @if ($error) aria-invalid="true" aria-describedby="f-{{ $name }}-error" @endif>{{ old($name, $seoSettings[$name] ?? '') }}</textarea>
                    </x-ui.field>
                </div>
            </x-ui.settings-sheet>
        @endforeach
    </form>
</x-seo::space>
