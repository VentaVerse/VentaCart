{{-- The review queue: every waiting suggestion, filtered by kind (All, then each kind that has one,
     with its count). Each suggestion is a card: a checkbox, its kind and name, Accept and Reject,
     then each field it changes, the current value beside the suggested one. Fields it would leave
     as they are fold away behind a button. Checking suggestions raises the kit's bulk bar, whose
     Accept posts the checked ones. --}}
@php
    $entityTypeLabels = [
        'product' => 'Products',
        'category' => 'Categories',
        'brand' => 'Brands',
        'blog_post' => 'Blog',
        'page' => 'Pages',
    ];
    $kindLabels = ['product' => 'Product', 'category' => 'Category', 'brand' => 'Brand', 'blog_post' => 'Blog post', 'page' => 'Page'];
    $diffFieldDefs = [
        'meta_title' => 'Meta title',
        'meta_description' => 'Meta description',
        'meta_keywords' => 'Keywords',
        'og_title' => 'Social title',
        'og_description' => 'Social description',
        'slug' => 'Slug',
    ];
    $line = match ((int) $totalPending) { 0 => 'Nothing is waiting.', 1 => '1 suggestion waiting.', default => number_format($totalPending).' suggestions waiting.' };
@endphp
<x-seo::space title="Review queue" active="review" :line="$line">
    <div class="set-wide">
        @if ($totalPending > 0)
            <div class="ltools">
                <nav class="seg" aria-label="Kind">
                    <a class="seg__opt" href="{{ route('admin.extensions.seo.review') }}" @if ($filter === 'all') aria-current="true" @endif>All<span @class(['seg__count', 'is-zero' => (int) $totalPending === 0])>{{ number_format($totalPending) }}</span></a>
                    @foreach ($entityTypeLabels as $key => $label)
                        @if (($counts[$key] ?? 0) > 0)
                            <a class="seg__opt" href="{{ route('admin.extensions.seo.review', ['type' => $key]) }}" @if ($filter === $key) aria-current="true" @endif>{{ $label }}<span @class(['seg__count', 'is-zero' => (int) $counts[$key] === 0])>{{ number_format($counts[$key]) }}</span></a>
                        @endif
                    @endforeach
                </nav>
            </div>
        @endif

        @if ($suggestions->isEmpty())
            <section class="sheet" aria-label="Review queue">
                <x-ui.empty icon="check-circle" title="The queue is clear"
                    :line="$seoTask ? 'Next generation: '.$seoTask->schedule_description.'.' : 'No generation is scheduled.'" />
            </section>
        @else
            <form id="seo-bulk-accept" method="POST" action="{{ route('admin.extensions.seo.bulk-accept') }}">@csrf</form>
            <div class="mk-cards" data-bulk-scope>
                <x-ui.bulk-bar>
                    <x-ui.button type="submit" variant="primary" size="row" form="seo-bulk-accept">Accept</x-ui.button>
                </x-ui.bulk-bar>
                @foreach ($suggestions as $suggestion)
                    @php
                        $entity = $suggestion->entity;
                        $entityName = $entity ? ($entity->name ?? $entity->title ?? 'Unknown') : 'Deleted';
                        $kind = $kindLabels[$suggestion->entity_type] ?? \Illuminate\Support\Str::headline((string) $suggestion->entity_type);
                        $changed = [];
                        $same = [];
                        foreach ($diffFieldDefs as $field => $label) {
                            $suggested = $suggestion->{"suggested_{$field}"};
                            if (! filled($suggested)) {
                                continue;
                            }
                            $current = $suggestion->{"current_{$field}"};
                            $row = ['label' => $label, 'current' => $current, 'suggested' => $suggested];
                            if ($suggested !== $current) {
                                $changed[] = $row;
                            } else {
                                $same[] = $row;
                            }
                        }
                        $headId = 'seo-sug-'.$suggestion->id;
                    @endphp
                    <section class="sheet mk-sug" aria-labelledby="{{ $headId }}" data-suggestion="{{ $suggestion->id }}" x-data="{ showSame: false }">
                        <div class="mk-sug__head">
                            <label class="checkline mk-sug__pick">
                                <input type="checkbox" class="check" name="ids[]" value="{{ $suggestion->id }}" form="seo-bulk-accept" data-row-check
                                    aria-label="Select the suggestion for {{ $entityName }}">
                            </label>
                            <div class="mk-sug__who">
                                <h2 class="sheet__title" id="{{ $headId }}">{{ $entityName }}</h2>
                                <p class="rowsub">{{ $kind }}, suggested {{ $suggestion->generated_at?->diffForHumans() ?? 'just now' }}</p>
                            </div>
                            <div class="mk-sug__acts">
                                <form method="POST" action="{{ route('admin.extensions.seo.reject', $suggestion) }}">
                                    @csrf
                                    <x-ui.button type="submit" size="row" variant="ghost">Reject</x-ui.button>
                                </form>
                                <form method="POST" action="{{ route('admin.extensions.seo.accept', $suggestion) }}">
                                    @csrf
                                    <x-ui.button type="submit" size="row">Accept</x-ui.button>
                                </form>
                            </div>
                        </div>

                        @forelse ($changed as $row)
                            <div class="mk-diff">
                                <p class="mk-diff__label">{{ $row['label'] }}</p>
                                <div class="mk-diff__cols">
                                    <div class="mk-diff__from"><span class="mk-diff__tag">Current</span>{{ filled($row['current']) ? $row['current'] : '(empty)' }}</div>
                                    <div class="mk-diff__to"><span class="mk-diff__tag">Suggested</span>{{ $row['suggested'] }}</div>
                                </div>
                            </div>
                        @empty
                            <p class="note">Every suggested value matches the current one.</p>
                        @endforelse

                        @if ($same !== [])
                            <x-ui.button variant="ghost" size="row" class="mk-sug__more" x-on:click="showSame = ! showSame" x-bind:aria-expanded="showSame ? 'true' : 'false'">
                                <span x-show="! showSame">Show {{ count($same) }} unchanged {{ count($same) === 1 ? 'field' : 'fields' }}</span>
                                <span x-show="showSame" x-cloak>Hide unchanged fields</span>
                            </x-ui.button>
                            <div x-show="showSame" x-cloak>
                                @foreach ($same as $row)
                                    <div class="mk-diff">
                                        <p class="mk-diff__label">{{ $row['label'] }}</p>
                                        <p class="mk-diff__same">{{ $row['suggested'] }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </section>
                @endforeach
            </div>
            <x-ui.pager :paginator="$suggestions" :default="30" param="per" :choices="[50, 100]" />
        @endif
    </div>
</x-seo::space>
