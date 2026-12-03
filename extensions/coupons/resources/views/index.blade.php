{{-- The coupon list: a search by code or name with the type and status filters, then each coupon
     with its name, type, discount, uses, status and the dates it runs, its row menu, and the
     pager. Settings (where the coupon line sits among the order totals) is beside New coupon.
     Delete asks first through the kit's confirm. With no coupons at all, the empty state holds
     the page's one primary and there is nothing to search. On a phone each coupon is a card. --}}
@php
    $list = route('admin.coupons.index');
    $total = $coupons->total();
    $firstUse = $total === 0 && ! $filtered;
    $line = $filtered ? null : match ($total) { 0 => null, 1 => '1 coupon.', default => number_format($total).' coupons.' };
    $typeLabels = ['percent' => 'Percent', 'fixed' => 'Fixed amount', 'free_shipping' => 'Free shipping'];
@endphp
<x-admin.page title="Coupons" :line="$line" :styles="['resources/css/pages/marketing.css']">
    <x-slot:actions>
        <x-ui.button icon="settings" :href="route('admin.coupons.settings')">Settings</x-ui.button>
        @unless ($firstUse)
            <x-ui.button variant="primary" icon="plus" :href="route('admin.coupons.create')">New coupon</x-ui.button>
        @endunless
    </x-slot:actions>

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Coupons">
                <x-ui.page-size-kept :default="25" param="per" />
                <label class="lsearch">
                    <span class="sr-only">Search coupons</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ $search }}" placeholder="Code or name" maxlength="200">
                </label>
                <label class="lfilter">
                    <span class="sr-only">Type</span>
                    <select class="select" name="type" data-list-filter="type">
                        <option value="">Any type</option>
                        @foreach ($typeLabels as $value => $label)
                            <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="lfilter">
                    <span class="sr-only">Status</span>
                    <select class="select" name="status" data-list-filter="status">
                        <option value="">Any status</option>
                        <option value="active" @selected($status === 'active')>Active</option>
                        <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                        <option value="expired" @selected($status === 'expired')>Expired</option>
                    </select>
                </label>
                <x-ui.button type="submit">Filter</x-ui.button>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filters</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($total === 0)
        <section class="sheet" aria-label="Coupons">
            @if ($filtered)
                <x-ui.empty icon="search" title="No coupons match" line="Try another code, type or status.">
                    <x-ui.button :href="$list">Clear filters</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="receipt" title="No coupons yet" line="Discount codes customers apply at checkout live here.">
                    <x-ui.button variant="primary" icon="plus" :href="route('admin.coupons.create')">New coupon</x-ui.button>
                </x-ui.empty>
            @endif
        </section>
    @else
        <x-ui.table caption="Coupons" phone="cards" class="table-marketing table-coupons">
            <x-slot:head>
                <tr>
                    <th>Code</th>
                    <th>Type</th>
                    <th class="num">Discount</th>
                    <th class="num">Uses</th>
                    <th class="col-status">Status</th>
                    <th>Runs</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($coupons as $coupon)
                @php
                    $id = (int) $coupon->id;
                    $edit = route('admin.coupons.edit', $coupon);
                    $discount = match ($coupon->type) {
                        'percent' => rtrim(rtrim(number_format((float) $coupon->discount_value, 2), '0'), '.').'%',
                        'fixed' => number_format((float) $coupon->discount_value, 2),
                        default => null,
                    };
                    [$state, $word] = $coupon->is_expired ? ['neutral', 'Expired'] : ($coupon->is_active ? ['good', 'Active'] : ['warn', 'Inactive']);
                @endphp
                <tr data-coupon="{{ $id }}" @class(['is-off' => ! $coupon->is_active || $coupon->is_expired])>
                    <td class="is-wide" data-label="Code">
                        <a class="rowlink mono" href="{{ $edit }}">{{ $coupon->code }}</a>
                        <span class="rowsub">{{ $coupon->name }}</span>
                    </td>
                    <td data-label="Type">{{ $typeLabels[$coupon->type] ?? $coupon->type }}</td>
                    <td class="num" data-label="Discount">
                        @if ($discount !== null)<span class="mono">{{ $discount }}</span>@else<span class="mk-quiet">None</span>@endif
                    </td>
                    <td class="num" data-label="Uses"><span class="mono">{{ number_format((int) $coupon->times_used) }}@if ($coupon->usage_limit) / {{ number_format((int) $coupon->usage_limit) }}@endif</span></td>
                    <td class="col-status" data-label="Status"><x-ui.badge :state="$state">{{ $word }}</x-ui.badge></td>
                    <td data-label="Runs">
                        @if ($coupon->date_start || $coupon->date_end)
                            <span class="mk-dates">{{ $coupon->date_start?->format('M j, Y') ?? 'Any time' }} to {{ $coupon->date_end?->format('M j, Y') ?? 'no end' }}</span>
                        @else
                            <span class="mk-quiet">Always</span>
                        @endif
                    </td>
                    <td class="col-menu" data-label="">
                        <x-ui.row-menu :label="'Actions for '.$coupon->code" :id="'coupon-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.coupons.destroy', $coupon) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$coupon->code.'?'"
                                    data-confirm-text="This permanently removes the coupon and its usage history. This cannot be undone."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$coupons" :default="25" param="per" />
    @endif
</x-admin.page>
