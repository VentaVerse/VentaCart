<?php

namespace Extensions\EmailCampaigns\Audiences;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;

/**
 * Customers who ordered any of the chosen products. Only orders that reached
 * a status count: an abandoned checkout is not a purchase. A customer who
 * ordered several of them, or ordered more than once, is still one person.
 */
class ProductsAudience implements Audience
{
    public function query(array $params): Builder
    {
        $productIds = array_values(array_filter(array_map('intval', (array) ($params['product_ids'] ?? []))));

        return Customer::query()->whereIn('id', Order::query()
            ->visibleToCustomer()
            ->whereNotNull('customer_id')
            ->whereExists(fn ($lines) => $lines->selectRaw('1')
                ->from('order_products')
                ->whereColumn('order_products.order_id', 'orders.id')
                ->whereIn('order_products.product_id', $productIds === [] ? [0] : $productIds))
            ->select('customer_id'));
    }

    public function label(): string
    {
        return 'Products';
    }
}
