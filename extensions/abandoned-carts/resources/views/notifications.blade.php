{{-- The reminders sent: each cart's reminder emails, newest first, with the customer, the cart, the
     template, how many times it was sent and when last, filtered by template, and the pager. --}}
@php
    $list = route('admin.abandoned-carts.notifications');
    $template = (string) request('template', '');
    $filtered = $template !== '';
@endphp
<x-abandoned-carts::space title="Notifications" active="notifications">
    <div class="set-wide">
        <div class="ltools">
            <form class="ltools__search" method="GET" action="{{ $list }}" aria-label="Notifications">
                <x-ui.page-size-kept :default="25" param="per" />
                <label class="lfilter">
                    <span class="sr-only">Template</span>
                    <select class="select" name="template" data-list-filter="template">
                        <option value="">Any template</option>
                        @foreach ($templates as $one)
                            <option value="{{ $one->id }}" @selected($template === (string) $one->id)>{{ $one->name }}</option>
                        @endforeach
                    </select>
                </label>
                <x-ui.button type="submit">Filter</x-ui.button>
            </form>
            @if ($filtered)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filter</x-ui.button>
            @endif
        </div>

        @if ($notifications->total() === 0)
            <section class="sheet" aria-label="Notifications">
                @if ($filtered)
                    <x-ui.empty icon="search" title="None sent with this template" line="Try another template.">
                        <x-ui.button :href="$list">Clear filter</x-ui.button>
                    </x-ui.empty>
                @else
                    <x-ui.empty icon="inbox" title="No reminders sent yet" line="Reminders appear here once the rules start sending them." />
                @endif
            </section>
        @else
            <x-ui.table caption="Notifications" phone="cards" class="table-marketing">
                <x-slot:head>
                    <tr>
                        <th>Customer</th>
                        <th>Cart</th>
                        <th>Template</th>
                        <th class="num">Sends</th>
                        <th class="col-date">Last sent</th>
                    </tr>
                </x-slot:head>
                @foreach ($notifications as $notification)
                    <tr>
                        <td class="is-wide" data-label="Customer">
                            @if ($notification->customer)
                                {{ $notification->customer->full_name }}
                                <span class="rowsub mk-wrap">{{ $notification->customer->email }}</span>
                            @else
                                <span class="mk-quiet">Unknown</span>
                            @endif
                        </td>
                        <td data-label="Cart">
                            @if ($notification->cart)
                                <a class="link" href="{{ route('admin.abandoned-carts.show', $notification->cart_id) }}">Cart <span class="mono">{{ $notification->cart_id }}</span></a>
                                <span class="rowsub">{{ $notification->cart->items->count() === 1 ? '1 item' : $notification->cart->items->count().' items' }}</span>
                            @else
                                <span class="mk-quiet">Deleted</span>
                            @endif
                        </td>
                        <td data-label="Template">@if ($notification->emailTemplate){{ $notification->emailTemplate->name }}@else<span class="mk-quiet">Deleted</span>@endif</td>
                        <td class="num" data-label="Sends"><span class="mono">{{ $notification->send_count }}</span></td>
                        <td class="col-date" data-label="Last sent">@if ($notification->last_sent_at)<span title="{{ $notification->last_sent_at->format('Y-m-d H:i') }}">{{ $notification->last_sent_at->diffForHumans() }}</span>@else<span class="mk-quiet">Not yet</span>@endif</td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pager :paginator="$notifications" :default="25" param="per" />
        @endif
    </div>
</x-abandoned-carts::space>
