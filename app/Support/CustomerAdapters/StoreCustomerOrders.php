<?php

namespace App\Support\CustomerAdapters;

use App\Models\Order;
use App\Models\User;
use App\Support\Customers\Contracts\CustomerOrders;
use App\Support\Customers\CustomerOrderRow;
use App\Support\OrderStatusTone;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * A store customer's orders, newest first, for an admin who may see orders. Every order of the
 * customer is listed, including ones the storefront hides from the customer (an unpaid online
 * payment, say).
 */
class StoreCustomerOrders implements CustomerOrders
{
    public function visibleTo(?Authenticatable $user): bool
    {
        return $user instanceof User && Gate::forUser($user)->allows('orders.view');
    }

    public function forCustomer(Model $customer, int $perPage, int $page = 1): LengthAwarePaginator
    {
        $links = Route::has('admin.orders.show');

        return Order::query()
            ->where('customer_id', $customer->getKey())
            ->with('status:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(max(1, $perPage), ['*'], 'page', max(1, $page))
            ->through(function (Order $order) use ($links): CustomerOrderRow {
                $status = $order->status?->name ?? $order->order_status_name;

                return new CustomerOrderRow(
                    id: (int) $order->id,
                    number: (string) $order->id,
                    placedAt: $order->created_at,
                    status: $status,
                    tone: OrderStatusTone::state($status),
                    total: $order->money($order->total),
                    url: $links ? route('admin.orders.show', $order) : null,
                );
            });
    }
}
