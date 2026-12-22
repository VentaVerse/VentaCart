<?php

namespace App\Support;

use App\Models\Order;

/**
 * What an order email says, as the placeholders its template is written with. Every amount on
 * the order is here: the totals are the lines the order page shows (subtotal, shipping, the
 * coupon with its code, store credit and any other total), so what is listed always adds up to
 * the total. Whole blocks are drawn by the views in emails/order; a template places them.
 */
final class OrderEmail
{
    /** @return array<string, string> the placeholders of the confirmation a customer gets */
    public static function forCustomer(Order $order): array
    {
        return self::data($order, 'Order Note', route('account.orders.show', $order), 'View your order');
    }

    /** @return array<string, string> the placeholders of the store's own new-order alert */
    public static function forStore(Order $order): array
    {
        return self::data($order, 'Customer Note', route('admin.orders.show', $order), 'Open the order');
    }

    /**
     * The order's amounts in the order they are read, the total last.
     *
     * @return list<array{label: string, amount: string, total: bool}>
     */
    public static function totals(Order $order): array
    {
        $shipping = (float) $order->shipping_cost;
        $lines = [
            ['label' => 'Subtotal', 'amount' => $order->money($order->subtotal), 'total' => false],
        ];
        foreach ($order->adjustmentLines() as $line) {
            $lines[] = ['label' => $line['label'], 'amount' => ($line['amount'] < 0 ? '-' : '') . $order->money(abs($line['amount'])), 'total' => false];
        }
        $lines[] = [
            'label' => filled($order->courier_label) ? 'Shipping (' . $order->courier_label . ')' : 'Shipping',
            'amount' => $shipping > 0 ? $order->money($shipping) : 'Free',
            'total' => false,
        ];
        $lines[] = ['label' => 'Total', 'amount' => $order->money($order->total), 'total' => true];

        return $lines;
    }

    /** The totals block from ready lines; the admin's test email draws its sample with it. */
    public static function totalsBlock(array $lines): string
    {
        return view('emails.order.totals', ['lines' => $lines])->render();
    }

    /** @param list<array{0: string, 1: string}> $rows a titled box of name and value rows */
    public static function box(string $title, array $rows): string
    {
        return view('emails.order.box', ['title' => $title, 'rows' => $rows])->render();
    }

    /** @return array<string, string> */
    private static function data(Order $order, string $noteTitle, string $url, string $linkText): array
    {
        $order->loadMissing('products.product', 'status', 'shippingCountry', 'billingCountry');
        $billing = self::address($order, 'billing');

        return [
            'customer_name' => e(trim($order->first_name . ' ' . $order->last_name)),
            'customer_email' => e((string) $order->email),
            'order_id' => (string) $order->id,
            'order_date' => e((string) $order->created_at?->format('F j, Y g:i A')),
            'order_status' => e((string) $order->status?->name),
            'order_details' => self::box('Order Details', array_values(array_filter([
                ['Order', '#' . $order->id],
                ['Date', (string) $order->created_at?->format('F j, Y g:i A')],
                ['Status', (string) $order->status?->name],
                ['Email', (string) $order->email],
                ['Phone', (string) ($order->phone ?: $order->shipping_phone_display)],
            ], fn (array $row) => $row[1] !== ''))),
            'order_url' => e($url),
            'order_link' => view('emails.order.link', ['url' => $url, 'text' => $linkText])->render(),
            'order_items' => view('emails.order.items', ['items' => $order->products, 'order' => $order])->render(),
            'totals' => self::totalsBlock(self::totals($order)),
            'subtotal' => $order->money($order->subtotal),
            'shipping_method' => e((string) $order->courier_label),
            'shipping_cost' => (float) $order->shipping_cost > 0 ? $order->money($order->shipping_cost) : 'Free',
            'order_total' => $order->money($order->total),
            'shipping_address' => self::address($order, 'shipping'),
            'billing_address' => $billing,
            'billing_details' => $billing === '' ? '' : view('emails.order.address', ['title' => 'Billing Address', 'address' => $billing])->render(),
            'payment_method' => e((string) $order->payment_method_label),
            'payment_details' => view('emails.order.payment', ['order' => $order, 'bank' => self::bankAccount($order)])->render(),
            'comment' => view('emails.order.note', ['title' => $noteTitle, 'note' => (string) $order->comment, 'courierNote' => (string) $order->courier_comment])->render(),
            'store_name' => e(StoreIdentity::name()),
        ];
    }

    /** One of the order's addresses, a line each, escaped; '' when the order has none. */
    private static function address(Order $order, string $kind): string
    {
        $of = fn (string $field): string => trim((string) $order->getAttribute($kind . '_' . $field));
        if ($of('address_1') === '' && $of('first_name') === '') {
            return '';
        }
        $phone = (string) ($kind === 'shipping' ? $order->shipping_phone_display : $order->billing_phone_display);
        $country = $of('country_name') ?: (string) ($kind === 'shipping' ? $order->shippingCountry : $order->billingCountry)?->name;

        $lines = array_filter([
            trim($of('first_name') . ' ' . $of('last_name')),
            $of('address_1'),
            $of('barangay'),
            implode(', ', array_filter([$of('district'), $of('city')])),
            trim($of('state') . ' ' . $of('postcode')),
            $country,
            $phone !== '' ? 'Phone: ' . $phone : '',
        ], fn (string $line) => $line !== '');

        return implode('<br>', array_map('e', $lines));
    }

    /** The bank account a bank transfer order is paid into, when that payment method is installed. */
    private static function bankAccount(Order $order): ?object
    {
        $model = \Extensions\PaymentBankTransfer\Models\BankAccount::class;

        return preg_match('/^bank_transfer_(\d+)$/', (string) $order->payment_method, $m) === 1 && class_exists($model)
            ? $model::find((int) $m[1])
            : null;
    }
}
