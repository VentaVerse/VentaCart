<?php

namespace App\Http\Controllers\Admin\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkSelectionRequest;
use App\Support\Customers\CustomerWriter;
use App\Support\Pricing\PriceResolver;
use App\Models\CustomerGroup;
use App\Models\Country;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Costs\OrderLineCost;
use App\Services\OrderNotificationService;
use App\Models\ShippingCourier;
use App\Services\Address\DeepAddressRules;
use Illuminate\Http\Request;
use App\Services\OrderStatusChanger;
use App\Services\StockService;
use App\Services\Webhooks\OrderWebhooks;
use App\Support\NotifyChoice;
use App\Support\Media\MediaCache;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        // No eager loads: the index renders only columns the order owns.
        $query = Order::query();

        if ($request->filled('store_id')) {
            $query->where('store_id', $request->input('store_id'));
        }

        if ($request->input('order_status_id') === 'missing') {
            // "Missing" means the order never reached a status at all, so it
            // carries NEITHER the snapshot nor the foreign key.
            //
            // Testing the snapshot alone is what emptied this list on live
            // (2026-08-20): the migration that added order_status_name
            // backfilled nothing, so 27,706 real orders read as ghosts and
            // vanished. A real order always has order_status_id even before
            // its snapshot is written; a genuine ghost has neither. Requiring
            // both keeps the original meaning (a deleted status row nulls the
            // foreign key but leaves the snapshot, so real orders stay real)
            // while making a missed backfill cosmetic instead of catastrophic.
            $query->whereNull('order_status_name')->whereNull('order_status_id');
        } elseif ($request->filled('order_status_id')) {
            // Filtering BY a status is a live question about a status that
            // still exists, so it stays on the foreign key.
            $query->where('order_status_id', $request->input('order_status_id'));
        } else {
            // Everything that is not a genuine ghost. See the comment above.
            $query->where(function ($q) {
                $q->whereNotNull('order_status_name')->orWhereNotNull('order_status_id');
            });
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            // Same name rule as the customers list. An order number and a
            // tracking number are matched whole, and a numeric search still
            // finds the order by id.
            $query->where(function ($q) use ($search) {
                if (is_numeric($search)) {
                    $q->orWhere('id', (int) $search);
                }
                $q->orWhere(fn ($n) => \App\Support\NameSearch::apply($n, $search, ['email', 'tracking_number']));
            });
        }

        // The pager's rows choice, bounded to the sizes it offers.
        $perPage = (int) $request->input('per', 20);
        $perPage = in_array($perPage, [20, 50, 100], true) ? $perPage : 20;

        $orders = $query->orderBy('created_at', 'desc')->paginate($perPage)->withQueryString();
        $statuses = OrderStatus::where('store_id', (int) config('app.store_id', 1))->orderBy('sort_order')->get();

        return view('admin.sales.orders.index', compact('orders', 'statuses'));
    }

    public function create()
    {
        $statuses = OrderStatus::where('store_id', (int) config('app.store_id', 1))->orderBy('sort_order')->get();
        $couriers = ShippingCourier::where('store_id', (int) config('app.store_id', 1))->where('is_active', true)->orderBy('sort_order')->get();
        $countries = Country::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();

        [$customerGroupId, $customerGroupName] = $this->customerGroupFromOldInput() ?? [null, null];

        return view('admin.sales.orders.form', [
            'order' => null,
            'statuses' => $statuses,
            'couriers' => $couriers,
            'countries' => $countries,
            'customerGroupId' => $customerGroupId,
            'customerGroupName' => $customerGroupName,
        ]);
    }

    /**
     * The group of the customer picked before a rejected save, or null when
     * this is not a redirect back. The group is not a form field (the page
     * learns it when a customer is picked), so without this the page comes
     * back asking for shipping and payment methods as a guest would.
     *
     * @return array{0: ?int, 1: ?string}|null
     */
    private function customerGroupFromOldInput(): ?array
    {
        if (!session()->hasOldInput('customer_id')) {
            return null;
        }

        $customer = Customer::with('customerGroup')->find(old('customer_id'));

        return [$customer?->customer_group_id, $customer?->customerGroup?->name];
    }

    public function show(Order $order)
    {
        // customer stays only because the page links to its profile; every
        // value rendered here now comes off the order itself.
        // products.product:id only says whether the product still exists,
        // which is what decides if the line's name is a link to its edit page.
        $order->load(['customer:id', 'products.product:id', 'histories']);
        $statuses = OrderStatus::where('store_id', (int) config('app.store_id', 1))->orderBy('sort_order')->get();
        $couriers = ShippingCourier::where('store_id', (int) config('app.store_id', 1))->where('is_active', true)->orderBy('sort_order')->get();

        // Each channel's own answer for every status, so the page can
        // pre-tick a channel's box from the channel's own list. The email
        // box is never pre-ticked here: by hand, the person decides.
        $notifyChannels = OrderNotificationService::channels();
        $channelWantsByStatus = [];
        foreach ($notifyChannels as $channel) {
            foreach ($statuses as $status) {
                $channelWantsByStatus[$channel->key()][$status->id] = $channel->wantsStatus($status->id);
            }
        }

        return view('admin.sales.orders.show', compact('order', 'statuses', 'couriers', 'notifyChannels', 'channelWantsByStatus'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateOrder($request);

        $newCustomerPassword = null;

        // Snapshot human-facing facts at order time (order-snapshots spec).
        $validated['payment_method_title'] = $this->resolvePaymentTitle($request->input('payment_method'));
        $validated['shipping_country_name'] = Country::find($validated['shipping_country_id'] ?? null)?->name;
        $validated['billing_country_name'] = Country::find($validated['billing_country_id'] ?? null)?->name;

        $order = DB::transaction(function () use ($request, $validated, &$newCustomerPassword) {
            $validated['created_by'] = Auth::id();
            $validated['subtotal'] = 0;

            // Create new customer if requested
            if ($request->boolean('is_new_customer') && empty($validated['customer_id'])) {
                $storeId = (int) config('app.store_id', 1);
                $newCustomerPassword = Str::random(12);

                $defaultGroup = \App\Models\CustomerGroup::where('store_id', $storeId)->where('is_default', true)->first();

                $customer = [
                    'customer_group_id' => $defaultGroup?->id,
                    'first_name' => $validated['first_name'],
                    'last_name' => $validated['last_name'],
                    'email' => $validated['email'],
                    'password' => $newCustomerPassword,
                    'enabled' => true,
                ];

                // The shipping address becomes the customer's default address.
                if (!empty($validated['shipping_address_1'])) {
                    $customer['addresses'] = [[
                        'first_name' => $validated['shipping_first_name'] ?? $validated['first_name'],
                        'last_name' => $validated['shipping_last_name'] ?? $validated['last_name'],
                        'address_1' => $validated['shipping_address_1'],
                        'city' => $validated['shipping_city'] ?? null,
                        'district' => $validated['shipping_district'] ?? null,
                        'barangay' => $validated['shipping_barangay'] ?? null,
                        'state' => $validated['shipping_state'] ?? null,
                        'postcode' => $validated['shipping_postcode'] ?? null,
                        'country_id' => $validated['shipping_country_id'] ?? null,
                        'telephone' => $validated['shipping_phone'] ?? null,
                        'is_default' => true,
                    ]];
                }

                // An email another customer of the store holds is refused here, and the
                // order is not placed.
                $validated['customer_id'] = app(CustomerWriter::class)->create($customer)->id;
            }

            $order = Order::create($validated);

            $this->syncProducts($order, $request);
            $this->recalculateTotals($order);

            // Adjust stock based on initial status
            $initialStatus = OrderStatus::find($order->order_status_id);
            if ($initialStatus) {
                StockService::adjustForStatusChange($order, $initialStatus);
            }

            // Create initial history entry
            $notifyCustomer = $request->boolean('notify_customer');
            $order->histories()->create([
                'order_status_id' => $order->order_status_id,
                'created_by' => Auth::id(),
                'comment' => 'Order created manually from admin.',
                'notify_customer' => $notifyCustomer,
            ]);

            return $order;
        });

        // Send emails after transaction commits
        $order->load('products', 'status');
        if ($request->boolean('notify_customer') && $order->email) {
            \App\Services\CheckoutService::sendOrderConfirmationEmail($order);
        }
        if ($request->boolean('notify_admin')) {
            \App\Services\CheckoutService::sendAdminOrderNotification($order);
        }

        // Send account creation email to new customer
        if ($newCustomerPassword) {
            \App\Services\TemplateMailService::send('account_created_by_admin', $order->email, [
                'customer_name' => $order->first_name . ' ' . $order->last_name,
                'email' => $order->email,
                'password' => $newCustomerPassword,
                'store_name' => config('app.name'),
                'login_url' => route('customer.login'),
            ]);
        }

        $message = 'Order created successfully.';
        if ($newCustomerPassword) {
            $message .= ' New customer account created and credentials emailed.';
        }

        return redirect()->route('admin.orders.index')
            ->with('success', $message);
    }

    public function edit(Order $order)
    {
        // products.product and customer are live links on purpose here: the edit
        // screen reprices against today's specials and today's customer group.
        $order->load(['customer', 'products.product']);
        $statuses = OrderStatus::where('store_id', (int) config('app.store_id', 1))->orderBy('sort_order')->get();
        $couriers = ShippingCourier::where('store_id', (int) config('app.store_id', 1))->where('is_active', true)->orderBy('sort_order')->get();
        $countries = Country::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();

        $customerGroupId = $order->customer?->customer_group_id;
        // The name the order owns, not the group's current name. The badge on
        // this page is history, while $customerGroupId above drives live
        // repricing and so must stay a live link.
        $customerGroupName = $order->customer_group_name;

        // A rejected save that had switched the customer comes back with the
        // new customer's group, live, since the order does not own it yet.
        $old = $this->customerGroupFromOldInput();
        if ($old !== null && (int) old('customer_id') !== (int) $order->customer_id) {
            [$customerGroupId, $customerGroupName] = $old;
        }

        $existingItems = $order->products->map(function ($item) use ($customerGroupId) {
            $image = $item->image ? app(MediaCache::class)->url($item->image, 'thumb', true) : null;

            // Resolve base price, then price the line as a guest of the
            // customer's group would pay, at the line's own quantity. A line
            // whose variant is gone keeps its own price: there is nothing
            // left to reprice it from.
            $variant = $item->product_variant_id ? \App\Models\ProductVariant::find($item->product_variant_id) : null;
            $basePrice = $item->product_variant_id
                ? ((float) ($variant?->price ?? $item->price))
                : ((float) ($item->product?->price ?? $item->price));

            $priced = ['group_price' => $basePrice, 'group_price_mode' => 'regular', 'base_price' => $basePrice];
            $repriceable = $item->product && ($item->product_variant_id === null
                || ($variant !== null && (int) $variant->product_id === (int) $item->product_id));
            if ($repriceable) {
                $item->product->loadMissing(['specials', 'discounts']);
                $priced = $this->linePrice($item->product, $variant, $customerGroupId ?? CustomerGroup::defaultId(), max(1, (int) $item->quantity));
            }

            return [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'name' => $item->name,
                'sku' => $item->sku ?? '',
                'variant_label' => $item->variant_label ?? '',
                'price' => $item->price,
                'quantity' => $item->quantity,
                'is_custom' => $item->is_custom,
                'image' => $image,
                'group_price' => $priced['group_price'],
                'group_price_mode' => $priced['group_price_mode'],
                'base_price' => $priced['base_price'],
            ];
        })->toArray();

        return view('admin.sales.orders.form', compact('order', 'statuses', 'couriers', 'countries', 'existingItems', 'customerGroupId', 'customerGroupName'));
    }

    public function update(Request $request, Order $order)
    {
        $validated = $this->validateOrder($request, $order->id);

        // Re-snapshot human-facing facts only when their underlying fields changed.
        if ($request->has('payment_method') && $request->input('payment_method') !== $order->payment_method) {
            $validated['payment_method_title'] = $this->resolvePaymentTitle($request->input('payment_method'));
        }
        if (array_key_exists('shipping_country_id', $validated)) {
            $validated['shipping_country_name'] = Country::find($validated['shipping_country_id'])?->name;
        }
        if (array_key_exists('billing_country_id', $validated)) {
            $validated['billing_country_name'] = Country::find($validated['billing_country_id'])?->name;
        }

        $productsChanged = false;

        DB::transaction(function () use ($request, $order, $validated, &$productsChanged) {
            $statusChanged = (int) $order->order_status_id !== (int) $validated['order_status_id'];

            // Detect if products changed before sync
            $oldProducts = $order->products->map(fn($p) => $p->product_id . '-' . $p->product_variant_id . '-' . $p->quantity . '-' . $p->price)->sort()->values()->toJson();

            // The lines themselves, not just their fingerprint: if they change
            // while this order's units are out of inventory, stock has to be
            // settled against what was actually deducted. Loaded here because
            // syncProducts() deletes the rows.
            $oldLines = $order->products->load('product', 'productVariant');

            // order_status_id is excluded here and applied below, through the
            // one doorway every other status change uses: a mass update that
            // set it early would make OrderStatusChanger::apply() read the
            // order as already on its new status and skip the history row,
            // the stock adjustment and the announcement entirely.
            $order->update(Arr::except($validated, ['order_status_id']));

            $this->syncProducts($order, $request);
            $this->recalculateTotals($order);

            $order->load('products');
            $newProducts = $order->products->map(fn($p) => $p->product_id . '-' . $p->product_variant_id . '-' . $p->quantity . '-' . $p->price)->sort()->values()->toJson();
            $productsChanged = $oldProducts !== $newProducts;

            // Order matters: settle the lines FIRST, under the flag as it
            // stands, so stock reflects the new lines. Only then does the
            // status change apply its own rule, which reads those same new
            // lines. Doing it the other way round would deduct or return a
            // list that was about to be replaced.
            if ($productsChanged) {
                StockService::reconcileLines($order, $oldLines);
                // Lines can change while the order row does not (the same
                // total), so the edit is told here, not left to the model.
                OrderWebhooks::changed($order);
            }

            if ($statusChanged) {
                // Same doorway every other status change uses: history row +
                // status update + stock adjustment + the one announcement.
                // This form carries no per-change notify tick, so the
                // store's own ticks on the target status decide, exactly as
                // an ERP call or a courier poll landing here would.
                OrderStatusChanger::apply(
                    $order,
                    (int) $validated['order_status_id'],
                    null,
                    NotifyChoice::follow(),
                    Auth::id(),
                );
            }

            // Stock moving with nothing to show for it is how this went
            // unnoticed for so long. If units moved, the order says so.
            if ($productsChanged && $order->fresh()->stock_adjusted) {
                \App\Models\OrderHistory::create([
                    'order_id'        => $order->id,
                    'order_status_id' => $order->order_status_id,
                    'comment'         => 'Products edited while stock was deducted. Inventory reconciled: the previous items were returned and the current items taken out.',
                    'notify_customer' => false,
                ]);
            }
        });

        // Resend order confirmation if products changed
        if ($productsChanged && $order->email) {
            $order->load('products');
            \App\Services\CheckoutService::sendOrderConfirmationEmail($order);
        }

        return redirect()->route('admin.orders.edit', $order)
            ->with('success', 'Order updated successfully.' . ($productsChanged ? ' Confirmation email resent.' : ''));
    }

    public function destroy(Order $order)
    {
        // An unpaid order gives back the store credit it holds before it
        // goes, once its payment is closed with the gateway; the ledger
        // keeps the lines without the link. A placed order's credit stays
        // the merchant's call, as on cancelling one.
        \App\Services\UnpaidOrderAbandonment::abandon($order);

        // An extension may keep an order from a `deleting` listener, by
        // returning false or by throwing. A DomainException's message is
        // written for the merchant; anything else is logged and a plain
        // message shown. Either way the order stays and the admin is told.
        // An unpaid order kept this way has already given back its credit,
        // so it stays as an abandoned order.
        try {
            $deleted = StockService::deleteOrder($order);
        } catch (\DomainException $e) {
            return redirect()->to($this->afterRefusedDelete($order))->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            $deleted = false;
        }

        if (!$deleted) {
            return redirect()->to($this->afterRefusedDelete($order))->with('error', 'This order was not deleted.');
        }

        return redirect()->route('admin.orders.index')
            ->with('success', 'Order deleted successfully.');
    }

    /**
     * Delete the ticked orders, each the same way as destroy(): an unpaid
     * order gives back its store credit, stock returns, and an extension may
     * keep an order. One order at a time, not all or none, because closing an
     * unpaid order's payment with its gateway cannot be rolled back; the
     * orders that stay are named with their reason.
     */
    public function bulkDelete(BulkSelectionRequest $request)
    {
        $deleted = 0;
        $kept = [];

        foreach (Order::whereIn('id', $request->ids())->orderBy('id')->get() as $order) {
            \App\Services\UnpaidOrderAbandonment::abandon($order);

            try {
                $done = StockService::deleteOrder($order);
                $reason = 'not deleted';
            } catch (\DomainException $e) {
                $done = false;
                $reason = $e->getMessage();
            } catch (\Throwable $e) {
                report($e);
                $done = false;
                $reason = 'not deleted';
            }

            if ($done) {
                $deleted++;
            } else {
                $kept[] = '#' . $order->id . ': ' . rtrim($reason, '.');
            }
        }

        return $this->afterBulk(
            $deleted > 0 ? sprintf('%d %s deleted.', $deleted, Str::plural('order', $deleted)) : null,
            $kept === [] ? null : 'Kept ' . implode('; ', $kept) . '.',
        );
    }

    /**
     * Move the ticked orders to one status, each through the same change as
     * the order page (history entry, stock, and the email only when ticked).
     * An order already on that status is left alone, so it gets no second
     * history entry or email. Courier and tracking stay per order.
     */
    public function bulkStatus(BulkSelectionRequest $request)
    {
        $validated = $request->validate([
            'order_status_id' => ['required', 'integer', 'exists:order_statuses,id'],
            'comment' => ['nullable', 'string', 'max:5000'],
            'notify_customer' => ['sometimes', 'boolean'],
        ], [
            'order_status_id.required' => 'Pick a status first.',
        ]);

        $statusId = (int) $validated['order_status_id'];
        $statusName = OrderStatus::whereKey($statusId)->value('name');
        $comment = filled($validated['comment'] ?? null) ? $validated['comment'] : null;
        $notify = NotifyChoice::explicit($request->boolean('notify_customer'), []);
        $changed = 0;
        $already = 0;
        $failed = [];

        foreach (Order::whereIn('id', $request->ids())->orderBy('id')->get() as $order) {
            if ((int) $order->order_status_id === $statusId) {
                $already++;
                continue;
            }

            try {
                OrderStatusChanger::apply($order, $statusId, $comment, $notify, Auth::id());
                $changed++;
            } catch (\Throwable $e) {
                report($e);
                $failed[] = '#' . $order->id;
            }
        }

        $done = [];
        if ($changed > 0) {
            $done[] = sprintf('%d %s changed to %s.', $changed, Str::plural('order', $changed), $statusName);
        }
        if ($already > 0) {
            $done[] = sprintf('%d already %s.', $already, $statusName);
        }

        return $this->afterBulk(
            $done === [] ? null : implode(' ', $done),
            $failed === [] ? null : 'Not changed: ' . implode(', ', $failed) . '.',
        );
    }

    /** Back to the list the ticks came from, with what was done and what was not. */
    private function afterBulk(?string $done, ?string $refused)
    {
        $redirect = redirect()->back();
        if ($done !== null) {
            $redirect->with('success', $done);
        }
        if ($refused !== null) {
            $redirect->with('error', $refused);
        }

        return $redirect;
    }

    /**
     * Where a refused delete lands: back to the orders list or this order's
     * page the admin came from, on this host only, else this order's page.
     * Never wherever a Referer header points.
     */
    private function afterRefusedDelete(Order $order): string
    {
        $fallback = route('admin.orders.show', $order);
        $previous = url()->previous();
        $parts = parse_url($previous);
        $here = parse_url(request()->getSchemeAndHttpHost());

        if (!is_array($parts) || !is_array($here)
            || isset($parts['user']) || isset($parts['pass'])
            || ($parts['scheme'] ?? null) !== ($here['scheme'] ?? null)
            || strcasecmp($parts['host'] ?? '', $here['host'] ?? '') !== 0
            || ($parts['port'] ?? null) !== ($here['port'] ?? null)) {
            return $fallback;
        }

        $path = '/' . ltrim($parts['path'] ?? '', '/');
        $allowed = [parse_url(route('admin.orders.index'), PHP_URL_PATH), parse_url($fallback, PHP_URL_PATH)];

        return in_array(rtrim($path, '/'), $allowed, true) ? $previous : $fallback;
    }

    public function addHistory(Request $request, Order $order)
    {
        $validated = $request->validate([
            'order_status_id' => ['required', 'exists:order_statuses,id'],
            'comment' => ['nullable', 'string'],
            'notify_customer' => ['boolean'],
            'channels' => ['array'],
            'channels.*' => ['string', 'max:32'],
            'shipping_courier_id' => ['nullable', 'exists:shipping_couriers,id'],
            'tracking_number' => ['nullable', 'string', 'max:255'],
        ]);

        $validated['created_by'] = Auth::id();
        $validated['notify_customer'] = $request->has('notify_customer');

        // Update courier/tracking on the order if provided
        $courierChanged = false;
        if ($request->filled('shipping_courier_id') || $request->filled('tracking_number')) {
            $order->update([
                'shipping_courier_id' => $validated['shipping_courier_id'] ?? $order->shipping_courier_id,
                'tracking_number' => $validated['tracking_number'] ?? $order->tracking_number,
            ]);
            $order->refresh();
            $order->update([
                'tracking_link' => ($order->tracking_number && $order->shippingCourier)
                    ? $order->shippingCourier->getTrackingLink($order->tracking_number)
                    : null,
            ]);
            $courierChanged = true;
        }

        // Build comment with tracking link if tracking was provided. Through
        // the shared builder, so the fulfilment queue says this the same way.
        $comment = $validated['comment'] ?? '';
        if ($courierChanged && !empty($order->tracking_number)) {
            $comment = OrderNotificationService::withTracking($order, $comment);
        }

        $validated['comment'] = $comment ?: null;

        // Shared status-change core (history row + status update + stock
        // adjustment + the one announcement), the same mechanics the
        // fulfillment queue's Cancel order action applies
        // (App\Services\OrderStatusChanger). The operator's own ticks on
        // this page are the explicit choice; the doorway sends, once.
        OrderStatusChanger::apply(
            $order,
            (int) $validated['order_status_id'],
            $validated['comment'],
            NotifyChoice::explicit(
                (bool) $validated['notify_customer'],
                $validated['channels'] ?? [],
            ),
            $validated['created_by'],
        );

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'Order updated.');
    }

    /** The merchant has looked at what the order was marked for; the history keeps who and when. */
    public function clearReview(Order $order)
    {
        if ($order->review_reason !== null) {
            DB::transaction(function () use ($order): void {
                $order->histories()->create([
                    'order_status_id' => $order->order_status_id,
                    'comment' => 'Marked reviewed: ' . $order->review_reason,
                    'notify_customer' => false,
                    'created_by' => Auth::id(),
                ]);
                $order->forceFill(['review_reason' => null])->save();
            });
        }

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'Order marked reviewed.');
    }

    public function deleteHistory(Order $order, int $historyId)
    {
        $order->histories()->where('id', $historyId)->delete();

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'History entry deleted.');
    }

    public function updateTracking(Request $request, Order $order)
    {
        $validated = $request->validate([
            'shipping_courier_id' => ['nullable', 'exists:shipping_couriers,id'],
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'notify_customer' => ['nullable', 'boolean'],
        ]);

        $hadTracking = !empty($order->tracking_number);
        $notify = $request->boolean('notify_customer');

        $order->update([
            'shipping_courier_id' => $validated['shipping_courier_id'],
            'tracking_number' => $validated['tracking_number'],
        ]);
        $order->refresh();
        $order->update([
            'tracking_link' => ($order->tracking_number && $order->shippingCourier)
                ? $order->shippingCourier->getTrackingLink($order->tracking_number)
                : null,
        ]);

        if ($notify) {
            OrderNotificationService::shipped($order);
        }

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'Tracking information updated.');
    }

    // validateCoupon moved to the coupons extension (route name
    // admin.orders.validate-coupon frozen; the order form's coupon box
    // renders only while that route exists).

    public function searchProducts(Request $request)
    {
        $request->validate([
            'store_id' => ['required', 'exists:stores,id'],
            'q' => ['required', 'string', 'min:1'],
        ]);

        $search = $request->input('q');
        $storeId = $request->input('store_id');

        $customerGroupId = $request->input('customer_group_id');

        $customerGroupId = $customerGroupId ? (int) $customerGroupId : null;
        // No customer yet prices like a guest, who gets the default group's discounts.
        $pickerGroupId = $customerGroupId ?? CustomerGroup::defaultId();

        $products = Product::where('store_id', $storeId)
            ->where('is_active', true)
            ->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%");
            })
            ->with(['variants' => function ($q) {
                $q->where('is_active', true);
            }, 'brand', 'specials', 'discounts'])
            ->limit(15)
            ->get();

        $results = [];
        foreach ($products as $product) {
            $image = $product->image ? storage_url($product->image) : null;

            if ($product->has_variants) {
                foreach ($product->variants as $variant) {
                    // The row IS the colourway, so it wears the colourway's
                    // photo. Only a variant with none of its own falls back to
                    // the parent picture.
                    $variantImage = $variant->image ? storage_url($variant->image) : $image;

                    $results[] = [
                        'product_id' => $product->id,
                        'product_variant_id' => $variant->id,
                        'name' => $product->name,
                        'sku' => $variant->sku,
                        'variant_label' => $variant->name,
                        'stock' => $variant->quantity,
                        'image' => $variantImage,
                    ] + $this->linePrice($product, $variant, $pickerGroupId, 1);
                }
            } else {
                $results[] = [
                    'product_id' => $product->id,
                    'product_variant_id' => null,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'variant_label' => null,
                    'stock' => $product->quantity,
                    'image' => $image,
                ] + $this->linePrice($product, null, $pickerGroupId, 1);
            }
        }

        return response()->json($results);
    }

    /**
     * What each line of the order form costs the customer's group at its quantity, in the order
     * asked. A line the catalog can no longer price answers null.
     */
    public function linePrices(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'customer_group_id' => ['nullable', 'integer'],
            'items' => ['present', 'array'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $items = collect($validated['items']);
        // As the save does, a product that is no longer on sale is still priced.
        $products = Product::withoutGlobalScopes()->with(['specials', 'discounts'])
            ->whereIn('id', $items->pluck('product_id')->unique())->get()->keyBy('id');
        $variants = ProductVariant::whereIn('id', $items->pluck('product_variant_id')->filter()->unique())->get()->keyBy('id');
        $groupId = ($validated['customer_group_id'] ?? null) ?: CustomerGroup::defaultId();

        $prices = $items->map(function (array $item) use ($products, $variants, $groupId) {
            $product = $products->get((int) $item['product_id']);
            $variantId = (int) ($item['product_variant_id'] ?? 0);
            $variant = $variantId === 0 ? null : $variants->get($variantId);
            if ($product === null || ($variantId !== 0 && (int) $variant?->product_id !== (int) $product->id)) {
                return null;
            }

            return $this->linePrice($product, $variant, $groupId === null ? null : (int) $groupId, (int) $item['quantity']);
        });

        return response()->json(['prices' => $prices->values()]);
    }

    /**
     * One line's price for a customer group at a quantity, with the regular price beside it.
     *
     * @return array{price: float, base_price: float, group_price: float, group_price_mode: string}
     */
    private function linePrice(Product $product, ?ProductVariant $variant, ?int $groupId, int $qty): array
    {
        $basePrice = (float) ($variant ? $variant->price : $product->price);
        $resolved = app(PriceResolver::class)->resolve($product, $variant, $groupId, $qty);
        $price = (float) $resolved->price;

        return [
            'price' => $price,
            'base_price' => $basePrice,
            'group_price' => $price,
            'group_price_mode' => $resolved->source !== null && $price < $basePrice ? 'sale' : 'regular',
        ];
    }

    public function searchCustomers(Request $request)
    {
        $request->validate([
            'store_id' => ['required', 'exists:stores,id'],
            'q' => ['required', 'string', 'min:1'],
        ]);

        $search = $request->input('q');

        $customers = Customer::where('store_id', $request->input('store_id'))
            ->where('enabled', true)
            // The picker searches names the same way the lists do, so a
            // customer findable in one screen is findable in all three.
            ->where(fn ($q) => \App\Support\NameSearch::apply($q, $search, ['email']))
            ->with(['addresses', 'customerGroup'])
            ->limit(10)
            ->get()
            ->map(function ($c) {
                $defaultAddr = $c->addresses->where('is_default', true)->first();
                return [
                    'id' => $c->id,
                    'name' => $c->full_name,
                    'email' => $c->email,
                    'phone' => $c->telephone,
                    'first_name' => $c->first_name,
                    'last_name' => $c->last_name,
                    'customer_group_id' => $c->customer_group_id,
                    'customer_group_name' => $c->customerGroup?->name,
                    'address' => $defaultAddr ? [
                        'first_name' => $defaultAddr->first_name,
                        'last_name' => $defaultAddr->last_name,
                        'address_1' => $defaultAddr->address_1,
                        'city' => $defaultAddr->city,
                        'district' => $defaultAddr->district,
                        'barangay' => $defaultAddr->barangay,
                        'state' => $defaultAddr->state,
                        'postcode' => $defaultAddr->postcode,
                        'country_id' => $defaultAddr->country_id,
                        'phone' => $defaultAddr->telephone,
                    ] : null,
                    'addresses' => $c->addresses->map(function ($a) {
                        return [
                            'id' => $a->id,
                            'label' => $a->address_1 . ', ' . $a->city . ($a->state ? ', ' . $a->state : '') . ($a->is_default ? ' (Default)' : ''),
                            'first_name' => $a->first_name,
                            'last_name' => $a->last_name,
                            'address_1' => $a->address_1,
                            'city' => $a->city,
                            'district' => $a->district,
                            'barangay' => $a->barangay,
                            'state' => $a->state,
                            'postcode' => $a->postcode,
                            'country_id' => $a->country_id,
                            'phone' => $a->telephone,
                            'is_default' => $a->is_default,
                        ];
                    })->values(),
                ];
            });

        return response()->json($customers);
    }

    public function availableShipping(Request $request): \Illuminate\Http\JsonResponse
    {
        $address = [
            'country_id' => $request->input('country_id'),
            'province' => $request->input('state', ''),
            'state' => $request->input('state', ''),
            'city' => $request->input('city', ''),
            'barangay' => $request->input('barangay', ''),
            'postcode' => $request->input('postcode', ''),
        ];

        $customerGroupId = $request->input('customer_group_id');
        $brandIds = [];
        $categoryIds = [];

        $items = collect($request->input('items', []))->map(function ($item) use (&$brandIds, &$categoryIds) {
            $product = \App\Models\Product::with('categories')->find($item['product_id'] ?? null);
            $variant = !empty($item['product_variant_id']) ? \App\Models\ProductVariant::find($item['product_variant_id']) : null;

            if ($product) {
                if ($product->brand_id) $brandIds[] = $product->brand_id;
                $categoryIds = array_merge($categoryIds, $product->categories->pluck('id')->all());
            }

            return (object) [
                'product_id' => $item['product_id'] ?? null,
                'quantity' => (int) ($item['quantity'] ?? 1),
                'price' => (float) ($item['price'] ?? 0),
                'weight' => (float) ($variant?->weight ?? $product?->weight ?? 0),
                'length' => (float) ($product?->length ?? 0),
                'width' => (float) ($product?->width ?? 0),
                'height' => (float) ($product?->height ?? 0),
            ];
        });

        $subtotal = $items->sum(fn($i) => $i->price * $i->quantity);

        $quoteService = app(\App\Services\Shipping\ShippingQuoteService::class);
        $quotes = $quoteService->getQuotes($address, $items, $subtotal, [
            'customer_group_id' => $customerGroupId ? (int) $customerGroupId : null,
            'brand_ids' => array_values(array_unique($brandIds)),
            'category_ids' => array_values(array_unique($categoryIds)),
            'items' => $items,
        ]);

        return response()->json(['methods' => $quotes]);
    }

    public function availablePayments(Request $request): \Illuminate\Http\JsonResponse
    {
        $address = [
            'country_id' => $request->input('country_id'),
            'state' => $request->input('state', ''),
            'city' => $request->input('city', ''),
            'barangay' => $request->input('barangay', ''),
            'postcode' => $request->input('postcode', ''),
        ];

        $subtotal = (float) $request->input('subtotal', 0);
        $weight = (float) $request->input('weight', 0);
        $quantity = (int) $request->input('quantity', 0);
        $customerGroupId = $request->input('customer_group_id');
        $categoryIds = $request->input('category_ids', []);
        $brandIds = $request->input('brand_ids', []);
        $shippingMethodKey = $request->input('shipping_method_key');

        $checkoutService = app(\App\Services\CheckoutService::class);
        $methods = $checkoutService->getAvailablePaymentMethods($address, $subtotal, [
            'weight' => $weight,
            'quantity' => $quantity,
            'customer_group_id' => $customerGroupId,
            'category_ids' => $categoryIds,
            'brand_ids' => $brandIds,
            'shipping_method_key' => $shippingMethodKey,
        ]);

        $result = collect($methods)->map(function ($m) {
            return [
                'key' => $m->getKey(),
                'name' => $m->getName(),
                'description' => $m->getDescription(),
            ];
        })->values();

        return response()->json(['methods' => $result]);
    }

    /** Human title for a picked payment key; free-text methods snapshot as themselves. */
    private function resolvePaymentTitle(?string $key): ?string
    {
        if (!$key) {
            return null;
        }
        foreach (app(\App\Services\CheckoutService::class)->getAvailablePaymentMethods() as $m) {
            if ($m->getKey() === $key) {
                return $m->getName();
            }
        }
        return $key; // admin typed a free-text method — the text IS the title
    }

    protected function validateOrder(Request $request, ?int $orderId = null): array
    {
        $isCreate = $orderId === null;
        $r = $isCreate ? 'required' : 'nullable';

        $validated = $request->validate([
            'store_id' => ['required', 'exists:stores,id'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'order_status_id' => ['required', 'exists:order_statuses,id'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'shipping_first_name' => [$r, 'string', 'max:255'],
            'shipping_last_name' => [$r, 'string', 'max:255'],
            'shipping_address_1' => [$r, 'string'],
            'shipping_city' => [$r, 'string', 'max:255'],
            'shipping_district' => ['nullable', 'string', 'max:255'],
            'shipping_barangay' => ['nullable', 'string', 'max:255'],
            'shipping_state' => ['nullable', 'string', 'max:255'],
            'shipping_postcode' => ['nullable', 'string', 'max:50'],
            'shipping_country_id' => [$r, 'integer', 'exists:countries,id'],
            'shipping_phone' => ['nullable', 'string', 'max:30'],
            'billing_first_name' => ['nullable', 'string', 'max:255'],
            'billing_last_name' => ['nullable', 'string', 'max:255'],
            'billing_address_1' => ['nullable', 'string'],
            'billing_city' => ['nullable', 'string', 'max:255'],
            'billing_district' => ['nullable', 'string', 'max:255'],
            'billing_barangay' => ['nullable', 'string', 'max:255'],
            'billing_state' => ['nullable', 'string', 'max:255'],
            'billing_postcode' => ['nullable', 'string', 'max:50'],
            'billing_country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'billing_phone' => ['nullable', 'string', 'max:30'],
            'payment_method' => [$r, 'string', 'max:255'],
            'shipping_method' => [$r, 'string', 'max:255'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0'],
            'shipping_courier_id' => ['nullable', 'exists:shipping_couriers,id'],
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'comment' => ['nullable', 'string'],
            'coupon_code' => ['nullable', 'string', 'max:32'],
            'coupon_discount' => ['nullable', 'numeric', 'min:0'],
            'items' => $isCreate ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'items.*.name' => ['required', 'string'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        // A new order, or an address edited here, must be complete. An old
        // order left as it was (imported ones never had a barangay) is not
        // held hostage to a rule written after it.
        $existing = $orderId ? Order::find($orderId) : null;
        $rules = app(DeepAddressRules::class);
        foreach (['shipping_', 'billing_'] as $prefix) {
            if (empty($validated[$prefix . 'country_id'])) {
                continue;
            }
            if ($existing && !$this->addressChanged($existing, $validated, $prefix)) {
                continue;
            }
            $rules->validate($validated, $prefix);
        }

        return $validated;
    }

    private function addressChanged(Order $order, array $validated, string $prefix): bool
    {
        foreach (['country_id', 'state', 'city', 'district', 'barangay'] as $field) {
            if ((string) ($validated[$prefix . $field] ?? '') !== (string) ($order->{$prefix . $field} ?? '')) {
                return true;
            }
        }

        return false;
    }

    protected function syncProducts(Order $order, Request $request): void
    {
        // The unit cost each stored catalog line recorded, by product and Variation, in line
        // order. A posted line that matches one keeps it, so editing an order never moves the
        // cost of what was sold; each stored line is matched once.
        $storedCosts = [];
        foreach ($order->products()->where('is_custom', false)->orderBy('id')->get(['product_id', 'product_variant_id', 'unit_cost']) as $line) {
            $storedCosts[$line->product_id.':'.$line->product_variant_id][] = $line->unit_cost;
        }

        $order->products()->delete();

        $items = $request->input('items', []);

        // One lookup per table for the whole basket, never a find per line.
        // The variant's own photo wins where there is one: the snapshot has to
        // remember the colourway that was actually sold.
        $products = Product::withoutGlobalScopes()->whereIn('id', collect($items)->pluck('product_id')->filter()->unique())
            ->get()->keyBy('id');
        $variants = ProductVariant::whereIn('id', collect($items)->pluck('product_variant_id')->filter()->unique())
            ->get()->keyBy('id');
        $images = $products->map(fn (Product $product) => $product->image);
        $variantImages = $variants->map(fn (ProductVariant $variant) => $variant->image);
        $groupId = $order->customer_group_id ?? $order->customer?->customer_group_id ?? CustomerGroup::defaultId();

        foreach ($items as $item) {
            if (empty($item['name'])) {
                continue;
            }

            $price = (float) ($item['price'] ?? 0);
            $qty = (int) ($item['quantity'] ?? 1);
            $productId = ($item['product_id'] ?? null) ?: null;
            $variantId = ($item['product_variant_id'] ?? null) ?: null;

            // A custom line has no catalog cost. A catalog line keeps the cost it recorded, or
            // takes the catalog's cost now when it is new to the order.
            $unitCost = null;
            if (empty($item['is_custom']) && $productId !== null) {
                $key = (int) $productId.':'.($variantId === null ? '' : (int) $variantId);
                if (! empty($storedCosts[$key])) {
                    $unitCost = array_shift($storedCosts[$key]);
                } else {
                    $unitCost = OrderLineCost::of($products->get((int) $productId), $variantId === null ? null : $variants->get((int) $variantId));
                }
            }

            $order->products()->create([
                // ?? before ?:, because neither key is required by the
                // validation rules above: a client that posts a line without
                // them (the ERP, a script, a form that omits the hidden
                // input) used to raise "Undefined array key" and 500 the save.
                'product_id' => ($item['product_id'] ?? null) ?: null,
                'product_variant_id' => ($item['product_variant_id'] ?? null) ?: null,
                'name' => $item['name'],
                'sku' => $item['sku'] ?? null,
                'variant_label' => $item['variant_label'] ?? null,
                'price' => $price,
                'quantity' => $qty,
                'total' => $price * $qty,
                'is_custom' => !empty($item['is_custom']),
                'unit_cost' => $unitCost,
                'image' => ($variantImages[$item['product_variant_id'] ?? null] ?? null)
                    ?: ($images[$item['product_id'] ?? null] ?? null),
            ] + $this->priceSource($item, $price, $qty, $groupId));
        }
    }

    /**
     * The rule a hand-entered line was priced by. A price typed in the admin
     * is the merchant's own, so the rule is recorded only when the typed
     * price is exactly what the resolver charges the order's group for that
     * product, Variation and quantity; any other price records nothing.
     *
     * @param  array<string, mixed>  $item
     * @return array{regular_price?: string, price_source?: ?string, price_rule_id?: ?int}
     */
    private function priceSource(array $item, float $price, int $qty, ?int $groupId): array
    {
        $productId = (int) (($item['product_id'] ?? null) ?: 0);
        if ($productId === 0 || ! empty($item['is_custom']) || $qty < 1) {
            return [];
        }

        $product = Product::withoutGlobalScopes()->with(['specials', 'discounts'])->find($productId);
        $variantId = (int) (($item['product_variant_id'] ?? null) ?: 0);
        $variant = $variantId === 0 ? null : ProductVariant::where('product_id', $productId)->find($variantId);
        if ($product === null || ($variantId !== 0 && $variant === null)) {
            return [];
        }

        $resolved = app(PriceResolver::class)->resolve($product, $variant, $groupId, $qty);
        if (round($price, 2) !== round((float) $resolved->price, 2)) {
            return [];
        }

        return [
            'regular_price' => $resolved->regularPrice,
            'price_source' => $resolved->source,
            'price_rule_id' => $resolved->ruleId(),
        ];
    }

    /**
     * Every deduction the order carries, not just the coupon. Store credit is
     * spent from the customer's balance at checkout and never handed back, so
     * a recompute that dropped it billed the customer again for money they had
     * already paid in credit.
     */
    protected function recalculateTotals(Order $order): void
    {
        $subtotal = (float) $order->products()->sum('total');
        $adjustments = array_sum(array_column($order->adjustmentLines(), 'amount'));
        $order->update([
            'subtotal' => $subtotal,
            'total' => max(0, round($subtotal + (float) ($order->shipping_cost ?? 0) + $adjustments, 2)),
        ]);
    }
}
