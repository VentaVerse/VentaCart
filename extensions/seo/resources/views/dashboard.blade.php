{{-- The SEO overview: four figures (how much active content carries a meta title, the suggestions
     waiting, the live redirects and this month's 404s), the generation task's state, the newest
     suggestions, and Search Console's top queries when it is connected. --}}
@php
    $totalEntities = collect($healthScores)->sum('total');
    $totalWithMeta = collect($healthScores)->sum('withMeta');
    $overallScore = $totalEntities > 0 ? round(($totalWithMeta / $totalEntities) * 100, 1) : 0;

    $entityLabels = [
        'product' => 'Product',
        'category' => 'Category',
        'brand' => 'Brand',
        'blog_post' => 'Blog post',
        'page' => 'Page',
    ];
    $suggestionStates = ['pending' => 'warn', 'accepted' => 'good', 'rejected' => 'bad'];
    $runStates = ['success' => 'good', 'failed' => 'bad', 'running' => 'info'];
@endphp
<x-seo::space title="SEO" active="dashboard">
    <div class="set-wide">
        <div class="stats">
            <x-ui.stat-tile label="Meta coverage" :value="$overallScore.'%'"
                :note="number_format($totalWithMeta).' of '.number_format($totalEntities).' carry a meta title'" />
            <x-ui.stat-tile label="Waiting for review" :value="number_format($pendingCount)" :href="route('admin.extensions.seo.review')" />
            <x-ui.stat-tile label="Live redirects" :value="number_format($redirectsLive)" :href="route('admin.extensions.seo.redirects.index')" />
            <x-ui.stat-tile label="404s this month" :value="number_format($notFoundThisMonth)" :href="route('admin.extensions.seo.not-found.index')" />
        </div>

        <section class="sheet" aria-labelledby="seo-task-title">
            <div class="sheet__head">
                <h2 class="sheet__title" id="seo-task-title">Scheduled generation</h2>
                <div class="sheet__tools"><x-ui.button variant="ghost" size="row" :href="route('admin.scheduled-tasks.index')">Scheduled tasks</x-ui.button></div>
            </div>
            @if ($seoTask)
                <div class="kvs">
                    <div class="kv"><span>Status</span><span><x-ui.badge :state="$seoTask->enabled ? 'good' : 'neutral'">{{ $seoTask->enabled ? 'On' : 'Off' }}</x-ui.badge></span></div>
                    <div class="kv"><span>Runs</span><span>{{ $seoTask->schedule_description }}</span></div>
                    <div class="kv"><span>Last run</span>
                        <span>
                            @if ($seoTask->last_run_at)
                                {{ $seoTask->last_run_at->diffForHumans() }}
                                <x-ui.badge :state="$runStates[$seoTask->last_run_status] ?? 'neutral'">{{ ucfirst($seoTask->last_run_status ?? 'unknown') }}</x-ui.badge>
                            @else
                                <span class="mk-quiet">Never run</span>
                            @endif
                        </span>
                    </div>
                </div>
            @else
                <p class="note">The generation task is not set up yet. It appears under Scheduled tasks once the extension's task row exists.</p>
            @endif
        </section>

        <x-ui.table caption="Newest suggestions" phone="cards" class="table-marketing mk-gap">
            <x-slot:head>
                <tr>
                    <th>Suggestion for</th>
                    <th>Kind</th>
                    <th class="col-status">Status</th>
                    <th class="col-date">Made</th>
                </tr>
            </x-slot:head>
            @forelse ($recentSuggestions as $suggestion)
                <tr>
                    <td class="is-wide" data-label="Suggestion for">{{ \Illuminate\Support\Str::limit($suggestion->entity?->name ?? $suggestion->entity?->title ?? 'Deleted', 60) }}</td>
                    <td data-label="Kind">{{ $entityLabels[$suggestion->entity_type] ?? \Illuminate\Support\Str::headline((string) $suggestion->entity_type) }}</td>
                    <td class="col-status" data-label="Status"><x-ui.badge :state="$suggestionStates[$suggestion->status] ?? 'neutral'">{{ ucfirst($suggestion->status) }}</x-ui.badge></td>
                    <td class="col-date" data-label="Made"><span class="mono">{{ $suggestion->generated_at?->format('Y-m-d') ?? 'Not yet' }}</span></td>
                </tr>
            @empty
                <tr><td colspan="4" data-label="">
                    <x-ui.empty icon="inbox" title="No suggestions yet" line="Optimize a product from its list, or wait for the next scheduled run." />
                </td></tr>
            @endforelse
        </x-ui.table>
        @if ($recentSuggestions->isNotEmpty())
            <p class="mk-after"><a class="link" href="{{ route('admin.extensions.seo.review') }}">Open the review queue</a></p>
        @endif

        @if (! empty($topQueries))
            <x-ui.table caption="Search Console, last 28 days" phone="cards" class="table-marketing mk-gap">
                <x-slot:head>
                    <tr><th>Query</th><th class="num">Impressions</th><th class="num">Click rate</th></tr>
                </x-slot:head>
                @foreach ($topQueries as $query)
                    <tr>
                        <td class="is-wide" data-label="Query">{{ \Illuminate\Support\Str::limit($query['query'] ?? '', 60) }}</td>
                        <td class="num" data-label="Impressions"><span class="mono">{{ number_format($query['impressions'] ?? 0) }}</span></td>
                        <td class="num" data-label="Click rate"><span class="mono">{{ number_format(($query['ctr'] ?? 0) * 100, 1) }}%</span></td>
                    </tr>
                @endforeach
            </x-ui.table>
        @else
            <section class="sheet mk-gap" aria-label="Search Console">
                <x-ui.empty icon="search" title="Search Console is not connected" line="Connect it to see the queries people find the store with.">
                    <x-ui.button :href="route('admin.extensions.seo.settings')">Engine settings</x-ui.button>
                </x-ui.empty>
            </section>
        @endif
    </div>
</x-seo::space>
