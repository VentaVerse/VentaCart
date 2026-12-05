{{-- The review queue: Pending, Approved and Rejected as one segmented choice with each count, a
     search by product, customer or title, then each review with its product, customer, rating,
     title and date, and the pager. A pending review has Approve on its row; Reject and Delete sit
     in the row menu, Delete behind the kit's confirm. Settings is in the header. On a phone each
     review is a card. --}}
@php
    $tabs = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'];
    $tab = array_key_exists($tab, $tabs) ? $tab : 'pending';
    $search = is_string($search) ? $search : '';
    $total = $reviews->total();
    $list = route('admin.reviews.index', ['tab' => $tab]);
    $pending = (int) ($counts['pending'] ?? 0);
    $line = match ($pending) { 0 => 'Nothing waiting.', 1 => '1 review waiting.', default => number_format($pending).' reviews waiting.' };
@endphp
<x-admin.page title="Reviews" :line="$line" :styles="['resources/css/pages/marketing.css']">
    <x-slot:actions>
        <x-ui.button icon="settings" :href="route('admin.reviews.settings')">Settings</x-ui.button>
    </x-slot:actions>

    <div class="ltools">
        <nav class="seg" aria-label="Review status">
            @foreach ($tabs as $key => $label)
                <a class="seg__opt" href="{{ route('admin.reviews.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="true" @endif data-tab="{{ $key }}">
                    @php $count = (int) ($counts[$key] ?? 0); @endphp
                    {{-- Reviews waiting for approval need the merchant. --}}
                    {{ $label }}<span @class(['seg__count', 'is-zero' => $count === 0, 'seg__count--warn' => $count > 0 && $key === 'pending'])>{{ number_format($count) }}</span>
                </a>
            @endforeach
        </nav>
        <form class="ltools__search" method="GET" action="{{ route('admin.reviews.index') }}" role="search" aria-label="Reviews">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="lsearch">
                <span class="sr-only">Search reviews</span>
                <x-ui.icon name="search" />
                <input class="input" type="search" name="search" value="{{ $search }}" placeholder="Product, customer or title" maxlength="200">
            </label>
        </form>
        @if ($search !== '')
            <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
        @endif
    </div>

    @if ($total === 0)
        <section class="sheet" aria-label="Reviews">
            @if ($search !== '')
                <x-ui.empty icon="search" title="No reviews match" line="Try another product, customer or title.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="inbox" :title="'No '.strtolower($tabs[$tab]).' reviews'"
                    :line="$tab === 'pending' ? 'New reviews wait here until they are approved or rejected.' : null" />
            @endif
        </section>
    @else
        <x-ui.table caption="Reviews" phone="cards" class="table-marketing table-reviews">
            <x-slot:head>
                <tr>
                    <th>Product</th>
                    <th>Customer</th>
                    <th>Rating</th>
                    <th>Title</th>
                    <th class="col-date">Date</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($reviews as $review)
                @php
                    $id = (int) $review->id;
                    $show = route('admin.reviews.show', $review);
                    $product = $review->product->name ?? 'Deleted product';
                @endphp
                <tr data-review="{{ $id }}">
                    <td class="is-wide" data-label="Product">
                        <a class="rowlink" href="{{ $show }}">{{ $product }}</a>
                        @if ($review->is_verified_purchase)<span class="rowsub">Verified purchase</span>@endif
                    </td>
                    <td data-label="Customer">
                        {{ $review->name }}
                        @if ($review->email)<span class="rowsub mk-wrap">{{ $review->email }}</span>@endif
                    </td>
                    <td data-label="Rating">@include('reviews::partials.stars', ['rating' => (int) $review->rating])</td>
                    <td data-label="Title">
                        @if (filled($review->title)){{ \Illuminate\Support\Str::limit($review->title, 40) }}@else<span class="mk-quiet">No title</span>@endif
                    </td>
                    <td class="col-date" data-label="Date"><span class="mono">{{ $review->created_at->format('Y-m-d') }}</span></td>
                    <td class="col-menu" data-label="">
                        <div class="mk-rowacts">
                            @if ($review->status === 'pending')
                                <form method="POST" action="{{ route('admin.reviews.approve', $review) }}">
                                    @csrf
                                    <x-ui.button type="submit" size="row" data-approve>Approve</x-ui.button>
                                </form>
                            @endif
                            <x-ui.row-menu :label="'Actions for the review of '.$product" :id="'review-menu-'.$id">
                                <x-ui.menu-item icon="eye" :href="$show">View</x-ui.menu-item>
                                @if ($review->status === 'pending')
                                    <form method="POST" action="{{ route('admin.reviews.reject', $review) }}">
                                        @csrf
                                        <x-ui.menu-item icon="x" type="submit">Reject</x-ui.menu-item>
                                    </form>
                                @endif
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('admin.reviews.destroy', $review) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        data-confirm="Delete this review?"
                                        data-confirm-text="This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$reviews" :default="20" param="per" />
    @endif
</x-admin.page>
