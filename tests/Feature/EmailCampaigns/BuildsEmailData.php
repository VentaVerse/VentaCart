<?php

namespace Tests\Feature\EmailCampaigns;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\OrderStatus;
use App\Models\Product;
use App\Models\Store;
use Extensions\EmailCampaigns\Models\EmailCampaign;

/** Customers, orders and sends for the Email tests, with neutral data. */
trait BuildsEmailData
{
    protected function bootEmail(): void
    {
        app(\App\Services\ExtensionManager::class)->install('email-campaigns');
        app(\App\Services\ExtensionManager::class)->bootEnabled();
        Store::firstOrCreate(['id' => 1], ['name' => 'Demo Store', 'code' => 'demo']);
    }

    protected function group(string $name = 'Default'): CustomerGroup
    {
        return CustomerGroup::firstOrCreate(['store_id' => 1, 'name' => $name]);
    }

    protected function customer(string $email, bool $newsletter = true, array $extra = []): Customer
    {
        return Customer::create(array_merge([
            'store_id' => 1,
            'customer_group_id' => $this->group()->id,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => $email,
            'password' => bcrypt('secret'),
            'newsletter' => $newsletter,
            'enabled' => true,
        ], $extra));
    }

    protected function product(string $sku): Product
    {
        return Product::create([
            'store_id' => 1, 'name' => 'Demo ' . $sku, 'slug' => strtolower($sku), 'sku' => $sku,
            'price' => 100, 'quantity' => 10, 'is_active' => true,
        ]);
    }

    /** An order by $customer for $products; $placed false is a checkout that never reached a status. */
    protected function order(Customer $customer, array $products, bool $placed = true): Order
    {
        $status = OrderStatus::firstOrCreate(['store_id' => 1, 'name' => 'Pending'], ['deducts_stock' => false, 'sort_order' => 1]);

        $order = Order::create([
            'store_id' => 1,
            'customer_id' => $customer->id,
            'order_status_id' => $placed ? $status->id : null,
            'order_status_name' => $placed ? 'Pending' : null,
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => $customer->email,
            'shipping_first_name' => 'Juan', 'shipping_last_name' => 'Dela Cruz',
            'shipping_address_1' => '12 Demo Street', 'shipping_city' => 'Demo City', 'shipping_state' => 'Demo',
            'payment_method' => 'cod', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100,
        ]);

        foreach ($products as $product) {
            OrderProduct::create([
                'order_id' => $order->id, 'product_id' => $product->id, 'name' => $product->name,
                'sku' => $product->sku, 'price' => 100, 'quantity' => 1, 'total' => 100,
            ]);
        }

        return $order;
    }

    protected function send(string $audience = 'all', ?array $params = null, array $extra = []): EmailCampaign
    {
        return EmailCampaign::create(array_merge([
            'store_id' => 1,
            'subject' => 'Hello {first_name}',
            'body' => '<p>Hi {first_name}</p>',
            'audience_type' => $audience,
            'audience_params' => $params,
            'status' => EmailCampaign::QUEUED,
            'started_at' => now(),
        ], $extra));
    }
}
