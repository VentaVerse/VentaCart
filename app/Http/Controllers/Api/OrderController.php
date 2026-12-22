<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderStatusChanger;
use App\Support\NotifyChoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    use LogsApiCalls;

    public function index(Request $request): JsonResponse
    {
        $perPage = min((int) $request->input('per_page', 20), 100);

        $query = Order::query()
            ->with('shippingCourier')
            ->withCount('products as item_count');

        if ($request->filled('status_id')) {
            $query->where('order_status_id', $request->input('status_id'));
        } else {
            $query->whereNotNull('order_status_name');
        }

        if ($request->filled('since')) {
            $query->where('created_at', '>=', $request->input('since'));
        }

        // What changed since the ERP last looked, bookings included: a
        // booking made in this admin touches updated_at, so the ERP's
        // minute-by-minute pull can ask for only those rows instead of
        // re-reading the store.
        if ($request->filled('updated_since')) {
            $query->where('updated_at', '>=', $request->input('updated_since'));
        }

        if ($request->filled('customer_email')) {
            $query->where('email', $request->input('customer_email'));
        }

        $orders = $query->orderBy('created_at', 'desc')->paginate($perPage);

        $data = $orders->through(function ($order) {
            return [
                'id' => $order->id,
                'order_number' => $order->id,
                'status' => $order->order_status_name,
                // The group this order was placed under, informational only.
                // A snapshot on the order rather than a lookup, so it answers
                // what the buyer was at the time and does not change when a
                // customer is later moved between groups.
                'customer_group' => $order->customer_group_name,
                'customer_name' => $order->full_name,
                // The customer's message from checkout, on the LIST as well as
                // the detail, so the ERP can flag an order that carries one
                // without fetching every order. Informational, never written
                // back through this API.
                'comment' => $order->comment,
                'courier_comment' => $order->courier_comment,
                'customer_email' => $order->email,
                'total' => $order->total,
                // The currency code the order's amounts are in: the one it
                // was charged in, which a later change of the store's
                // default currency does not touch.
                'currency' => $order->currencyCode(),
                'item_count' => $order->item_count,
                'tracking_number' => $order->tracking_number,
                'tracking_link' => $order->tracking_link,
                'courier' => $this->courierPayload($order),
                'created_at' => $order->created_at?->toIso8601String(),
                'updated_at' => $order->updated_at?->toIso8601String(),
            ];
        });

        return $this->logAndRespond($request, $data);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $order = Order::with([
            'customer:id,first_name,last_name,email',
            'products',
            'histories',
        ])->find($id);

        if (!$order) {
            return $this->logAndRespond($request, ['error' => 'Order not found'], 404);
        }

        $data = [
            'id' => $order->id,
            'order_number' => $order->id,
            'status' => $order->order_status_name,
            'status_id' => $order->order_status_id,
            // The currency code every amount of this order is in.
            'currency' => $order->currencyCode(),
            // Null on the 24,237 migrated orders that never captured it, and
            // deliberately not backfilled from the customer: not one of them
            // has a customer attached, so there is nothing to fall back to
            // and a guess would read as fact.
            'customer_group' => $order->customer_group_name,
            'customer' => $order->customer ? [
                'id' => $order->customer->id,
                'name' => $order->customer->first_name . ' ' . $order->customer->last_name,
                'email' => $order->customer->email,
            ] : null,
            'contact' => [
                'name' => $order->full_name,
                'email' => $order->email,
                'phone' => $order->phone,
            ],
            'shipping_address' => [
                'first_name' => $order->shipping_first_name,
                'last_name' => $order->shipping_last_name,
                'address_1' => $order->shipping_address_1,
                'city' => $order->shipping_city,
                'district' => $order->shipping_district,
                'barangay' => $order->shipping_barangay,
                'state' => $order->shipping_state,
                'postcode' => $order->shipping_postcode,
                'country_code' => $order->shippingCountry?->iso2,
            ],
            'billing_address' => $order->billing_first_name ? [
                'first_name' => $order->billing_first_name,
                'last_name' => $order->billing_last_name,
                'address_1' => $order->billing_address_1,
                'city' => $order->billing_city,
                'district' => $order->billing_district,
                'barangay' => $order->billing_barangay,
                'state' => $order->billing_state,
                'postcode' => $order->billing_postcode,
                'country_code' => $order->billingCountry?->iso2,
            ] : null,
            'items' => $order->products->map(function ($item) {
                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'name' => $item->name,
                    'sku' => $item->sku,
                    'variant_label' => $item->variant_label,
                    'price' => $item->price,
                    'quantity' => $item->quantity,
                    'total' => $item->total,
                    'is_custom' => $item->is_custom,
                ];
            }),
            'totals' => [
                'subtotal' => $order->subtotal,
                // What the CUSTOMER was charged for shipping. Not the same
                // number as fees.shipping_cost, which is what the courier
                // charged the store, and the two must never be conflated.
                'shipping' => $order->shipping_cost,
                'total' => $order->total,
                // Every line between the subtotal and the total (coupon,
                // store credit, any later total extension), signed, so
                // subtotal + shipping + the lines adds up to the total.
                // Empty on an order with nothing in between, and on the
                // migrated OpenCart orders, whose lines were never copied.
                'lines' => array_map(function (array $line) {
                    return [
                        'code' => $line['code'],
                        'label' => $line['label'],
                        'amount' => number_format($line['amount'], 2, '.', ''),
                    ];
                }, $order->adjustmentLines()),
            ],
            // What the order cost the store. Deliberately outside `totals`:
            // the total is what the customer owed and these do not reduce it.
            // The ERP computes margin from them itself.
            //
            // null means NOT KNOWN YET, not zero. A payment fee arrives at
            // settlement and a courier's charge at booking, so an order can
            // legitimately have neither. Reading null as 0 would report an
            // unbooked parcel as free and overstate the margin.
            'fees' => [
                'payment_fee' => $order->payment_fee,
                'shipping_cost' => $order->shipping_cost_actual,
                // Derived, never stored, so it cannot drift from its inputs.
                // Only offered once BOTH are known: a partial subtraction
                // would look like a finished figure and read too high.
                'net_after_fees' => ($order->payment_fee !== null && $order->shipping_cost_actual !== null)
                    ? round((float) $order->total - (float) $order->payment_fee - (float) $order->shipping_cost_actual, 2)
                    : null,
            ],
            'payment_method' => $order->payment_method_label,
            'payment_method_key' => $order->payment_method,
            'payment_reference' => $order->payment_reference,
            'shipping_method' => $order->shipping_method,
            'tracking_number' => $order->tracking_number,
            // The store's own page for this parcel: the link saved with the
            // order, else the order's courier's link for the number. null when
            // the store has none; a general tracking site is never offered.
            'tracking_link' => $order->tracking_link,
            'courier' => $this->courierPayload($order),
            'comment' => $order->comment,
            'courier_comment' => $order->courier_comment,
            'history' => $order->histories->map(function ($h) {
                return [
                    'id' => $h->id,
                    'status' => $h->order_status_name,
                    'comment' => $h->comment,
                    'created_at' => $h->created_at?->toIso8601String(),
                ];
            }),
            'created_at' => $order->created_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];

        return $this->logAndRespond($request, $data);
    }

    /**
     * The courier booking on this order, as the ERP needs to read it.
     *
     * Three cases, told apart the way FulfillmentService tells them apart:
     * an integrated booking carries a provider key; a shipment recorded by
     * hand carries a courier from the store's own list and no provider; and
     * an order nobody has booked carries neither. The columns come from the
     * courier-fulfillment extension's migration and are simply null on an
     * install without it, so this reads as "no booking" there too.
     *
     * @return array{provider: ?string, tracking_number: ?string, status: ?string, booked_at: ?string, manual: bool, manual_courier: ?string}
     */
    private function courierPayload(Order $order): array
    {
        $provider = $order->getAttribute('courier_provider');
        $manual = $provider === null && $order->shipping_courier_id !== null;

        return [
            'provider' => $provider,
            'tracking_number' => $manual
                ? $order->tracking_number
                : $order->getAttribute('courier_tracking_number'),
            'status' => $order->getAttribute('courier_status'),
            'booked_at' => ($at = $order->getAttribute('courier_booked_at'))
                ? \Illuminate\Support\Carbon::parse($at)->toIso8601String()
                : null,
            'manual' => $manual,
            'manual_courier' => $manual
                ? ($order->shipping_courier_name ?: $order->shippingCourier?->name)
                : null,
        ];
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $order = Order::find($id);

        if (!$order) {
            return $this->logAndRespond($request, ['error' => 'Order not found'], 404);
        }

        $validated = $request->validate([
            'status_id' => 'required|integer|exists:order_statuses,id',
            'comment' => 'nullable|string|max:1000',
            'notify' => 'sometimes|boolean',
            'notify_sms' => 'sometimes|boolean',
        ]);

        OrderStatusChanger::apply(
            $order,
            (int) $validated['status_id'],
            $validated['comment'] ?? 'Status updated via ERP API',
            $this->notifyChoice($validated),
            null,
            // The fallback wording above is for the record. The customer
            // reads only what the ERP actually wrote, which may be nothing.
            $validated['comment'] ?? '',
        );

        $data = [
            'id' => $order->id,
            'status' => $order->order_status_name,
            'status_id' => $order->order_status_id,
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];

        return $this->logAndRespond($request, $data);
    }

    /**
     * Who hears about this change.
     *
     * The caller moving the order may say, like a person ticking the boxes
     * on the order page: notify for the email, notify_sms for a text. A half
     * it leaves out follows the store's automatic settings (the email list
     * and each channel's own list), and a call that says neither follows
     * them entirely, which is how every call behaved before these fields.
     * A text needs a messaging extension that is on and has a message for
     * the status; asking for one where there is none sends nothing.
     *
     * @param  array{status_id: int, notify?: bool, notify_sms?: bool}  $validated
     */
    private function notifyChoice(array $validated): NotifyChoice
    {
        $saysEmail = array_key_exists('notify', $validated);
        $saysSms = array_key_exists('notify_sms', $validated);

        if (! $saysEmail && ! $saysSms) {
            return NotifyChoice::follow();
        }

        $automatic = \App\Services\OrderNotificationService::plan(
            \App\Models\OrderStatus::find((int) $validated['status_id']),
            NotifyChoice::follow(),
        );

        $email = $saysEmail ? (bool) $validated['notify'] : $automatic['email'];

        $channels = $automatic['channels'];
        if ($saysSms) {
            $channels = array_values(array_diff($channels, ['sms']));
            if ($validated['notify_sms']) {
                $channels[] = 'sms';
            }
        }

        return NotifyChoice::explicit($email, $channels);
    }
}
