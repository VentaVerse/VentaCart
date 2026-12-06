{{-- One order. The main column runs Order (total, payment method, shipping), Customer,
     Addresses, Products (the totals, the fees taken from it and the customer's messages), then
     Shipping and Tracking; the side holds the status change and the history. A tablet and a
     phone keep that same order. A banner says when the order
     was marked for review. Edit, the status change and deleting a history entry show only to an
     admin who may edit orders, and Delete only to one who may delete them. Lines record what one
     unit cost the store from the release that added unit costs; older lines do not, so no cost or
     margin is shown yet. --}}
@php
    $id = (int) $order->id;
    $list = route('admin.orders.index');
    $mayEdit = \Illuminate\Support\Facades\Gate::allows('orders.edit');
    $mayDelete = \Illuminate\Support\Facades\Gate::allows('orders.delete');
    $stamp = $order->created_at === null ? null : new \Illuminate\Support\HtmlString(
        '<span>Placed <span class="mono">'.e($order->created_at->format('Y-m-d H:i')).'</span></span>'
    );
@endphp
<x-admin.page :title="'Order #'.$id" :trail="[['Orders', $list]]" :stamp="$stamp" :styles="['resources/css/pages/orders.css']">
    @if ($mayEdit || $mayDelete)
        <x-slot:actions>
            @if ($mayEdit)
                <x-ui.button icon="pencil" :href="route('admin.orders.edit', $order)">Edit</x-ui.button>
            @endif
            @if ($mayDelete)
                <x-ui.row-menu :label="'More actions for order #'.$id" id="order-more">
                    <form method="POST" action="{{ route('admin.orders.destroy', $order) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.menu-item icon="trash" type="submit" danger
                            :data-confirm="'Delete order #'.$id.'?'"
                            data-confirm-text="Its history goes with it. This cannot be undone."
                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                    </form>
                </x-ui.row-menu>
            @endif
        </x-slot:actions>
    @endif
    @if ($order->review_reason)
        <x-slot:banners>
            <x-ui.banner state="warn" data-review>
                <strong>This order needs review</strong>
                <p>{{ $order->review_reason }}</p>
                <x-slot:action>
                    <form method="POST" action="{{ route('admin.orders.review.clear', $order) }}">
                        @csrf
                        <x-ui.button type="submit">Mark reviewed</x-ui.button>
                    </form>
                </x-slot:action>
            </x-ui.banner>
        </x-slot:banners>
    @endif

    <div class="pform pform--record pform--main-first oview">
        <div class="pform__main">
            @include('admin.sales.orders.show.order')
            @include('admin.sales.orders.show.customer')
            @include('admin.sales.orders.show.addresses')
            @include('admin.sales.orders.show.products')
            @include('admin.sales.orders.show.shipping')
        </div>
        <aside class="pform__side" aria-label="Order details">
            @include('admin.sales.orders.show.status')
            @include('admin.sales.orders.show.history')
        </aside>
    </div>
</x-admin.page>
