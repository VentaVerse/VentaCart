{{-- The recovered carts: a cart counts as recovered when its customer ordered one of its products
     after a reminder. Each with the customer, the cart's items, the reminders sent, the order
     and how long after the last reminder it came. --}}
<x-abandoned-carts::space title="Recovered carts" active="recovered" line="Carts whose customer ordered one of their products after a reminder.">
    <div class="set-wide">
        @if (count($recoveredCarts) === 0)
            <section class="sheet" aria-label="Recovered carts">
                <x-ui.empty icon="check-circle" title="No recovered carts yet" line="A cart counts once its customer orders one of its products after a reminder." />
            </section>
        @else
            <x-ui.table caption="Recovered carts" phone="cards" class="table-marketing">
                <x-slot:head>
                    <tr>
                        <th>Customer</th>
                        <th>Items in the cart</th>
                        <th>Reminders</th>
                        <th>Order</th>
                        <th>Came back after</th>
                    </tr>
                </x-slot:head>
                @foreach ($recoveredCarts as $recovered)
                    <tr>
                        <td class="is-wide" data-label="Customer">
                            {{ $recovered['customer']->full_name }}
                            <span class="rowsub mk-wrap">{{ $recovered['customer']->email }}</span>
                        </td>
                        <td class="is-wide" data-label="Items in the cart">{{ \Illuminate\Support\Str::limit($recovered['cart_items'], 80) }}</td>
                        <td data-label="Reminders">
                            <span class="mono">{{ $recovered['send_count'] }}</span> sent
                            <span class="rowsub">Last {{ $recovered['last_sent_at']->diffForHumans() }}</span>
                        </td>
                        <td data-label="Order"><a class="link mono" href="{{ route('admin.orders.show', $recovered['order']) }}">#{{ $recovered['order']->id }}</a></td>
                        <td data-label="Came back after">{{ $recovered['recovery_time'] }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </div>
</x-abandoned-carts::space>
