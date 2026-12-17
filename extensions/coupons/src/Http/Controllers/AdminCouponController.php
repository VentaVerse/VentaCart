<?php

namespace Extensions\Coupons\Http\Controllers;

use App\Http\Controllers\Controller;
use Extensions\Coupons\Http\Requests\CouponRequest;
use Extensions\Coupons\Models\Coupon;
use Extensions\Coupons\Models\CouponRestriction;
use App\Models\CustomerGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminCouponController extends Controller
{
    /**
     * The admin order form's coupon check (moved here with the endpoint
     * it serves; route name admin.orders.validate-coupon is frozen).
     * Validated WITHOUT the shipping cost for the same reason as the
     * storefront path: free shipping zeroes the shipping line, it is
     * not part of the discount amount. The order's lines decide a coupon
     * limited to some products; a custom line has no product, so it counts
     * only in the sub-total.
     */
    public function validateForOrder(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
            'subtotal' => 'required|numeric',
            'order_id' => 'nullable|integer',
            'items' => 'nullable|array',
            'items.*.product_id' => 'nullable|integer',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        $customerId = $request->input('customer_id');
        $customer = $customerId ? \App\Models\Customer::find($customerId) : null;

        $lines = collect($request->input('items', []));
        $products = \App\Models\Product::withoutGlobalScopes()->with('categories')
            ->whereIn('id', $lines->pluck('product_id')->filter()->unique())->get()->keyBy('id');
        $items = $lines->map(fn (array $line) => (object) [
            'product' => $products->get($line['product_id'] ?? null),
            'price' => (float) $line['price'],
            'quantity' => (int) $line['quantity'],
        ]);

        $orderId = $request->input('order_id');

        $result = app(\Extensions\Coupons\Services\CouponService::class)->validate(
            $request->input('code'),
            $customer,
            $items,
            (float) $request->input('subtotal'),
            order: $orderId ? \App\Models\Order::find($orderId) : null,
        );

        if ($result->success) {
            return response()->json([
                'success' => true,
                'coupon_code' => $result->coupon->code,
                'discount' => $result->discount,
                'free_shipping' => $result->freeShipping,
                'message' => $result->message,
            ]);
        }

        return response()->json(['success' => false, 'message' => $result->message], 422);
    }

    /**
     * Configure lands here: the OC-style thin page for an Order Totals
     * extension — enable switch (header) + checkout sort order. Coupon
     * MANAGEMENT stays on index(), pointed at from Marketing.
     */
    public function settings()
    {
        return view('coupons::settings', [
            // 400 = the provider-registered default (CouponsServiceProvider):
            // before store credit, so the coupon shrinks the total first.
            'sortOrder' => (int) (\App\Models\Setting::where('group', 'totals')->where('key', 'coupon_sort_order')->value('value') ?? 400),
        ]);
    }

    public function index(Request $request)
    {
        $search = $request->input('search');
        $search = is_string($search) ? mb_substr(trim($search), 0, 200) : '';
        $type = $request->input('type');
        $type = in_array($type, ['percent', 'fixed', 'free_shipping'], true) ? $type : '';
        $status = $request->input('status');
        $status = in_array($status, ['active', 'inactive', 'expired'], true) ? $status : '';
        $filtered = $search !== '' || $type !== '' || $status !== '';

        // The pager's rows choice, bounded to the sizes it offers.
        $perPage = (int) $request->input('per', 25);
        $perPage = in_array($perPage, [20, 25, 50, 100], true) ? $perPage : 25;

        $coupons = Coupon::query()
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            }))
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($status === 'expired', fn ($q) => $q->where('date_end', '<', now()->toDateString()))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('coupons::index', compact('coupons', 'search', 'type', 'status', 'filtered'));
    }

    public function create()
    {
        $customerGroups = CustomerGroup::orderBy('name')->get();

        return view('coupons::form', [
            'coupon' => null,
            'customerGroups' => $customerGroups,
            'restrictions' => ['product' => [], 'category' => [], 'brand' => []],  // Arrays of {id, label} objects
        ]);
    }

    public function store(CouponRequest $request)
    {
        $validated = $request->validated();
        $validated['code'] = strtoupper($validated['code']);
        $validated['is_active'] = $request->boolean('is_active');
        $validated['free_shipping'] = $request->boolean('free_shipping');
        $validated['discount_value'] = $validated['discount_value'] ?? 0;

        DB::transaction(function () use ($validated, $request) {
            $coupon = Coupon::create($validated);
            $this->syncRestrictions($coupon, $request);
        });

        return redirect()->route('admin.coupons.index')
            ->with('success', 'Coupon created successfully.');
    }

    public function edit(Coupon $coupon)
    {
        $customerGroups = CustomerGroup::orderBy('name')->get();

        // Load restrictions with names for the dual-list UI
        $productIds = $coupon->restrictions()->where('restriction_type', 'product')->pluck('restriction_id');
        $categoryIds = $coupon->restrictions()->where('restriction_type', 'category')->pluck('restriction_id');
        $brandIds = $coupon->restrictions()->where('restriction_type', 'brand')->pluck('restriction_id');

        $restrictions = [
            'product' => \App\Models\Product::whereIn('id', $productIds)->get(['id', 'name', 'sku'])
                ->map(fn($p) => ['id' => $p->id, 'label' => $p->name . ($p->sku ? " ({$p->sku})" : '')])->values()->toArray(),
            'category' => \App\Models\Category::whereIn('id', $categoryIds)->get(['id', 'name'])
                ->map(fn($c) => ['id' => $c->id, 'label' => $c->name])->values()->toArray(),
            'brand' => \App\Models\Brand::whereIn('id', $brandIds)->get(['id', 'name'])
                ->map(fn($b) => ['id' => $b->id, 'label' => $b->name])->values()->toArray(),
        ];

        return view('coupons::form', compact('coupon', 'customerGroups', 'restrictions'));
    }

    public function update(CouponRequest $request, Coupon $coupon)
    {
        $validated = $request->validated();
        $validated['code'] = strtoupper($validated['code']);
        $validated['is_active'] = $request->boolean('is_active');
        $validated['free_shipping'] = $request->boolean('free_shipping');
        $validated['discount_value'] = $validated['discount_value'] ?? 0;

        DB::transaction(function () use ($coupon, $validated, $request) {
            $coupon->update($validated);
            $this->syncRestrictions($coupon, $request);
        });

        return redirect()->route('admin.coupons.index')
            ->with('success', 'Coupon updated successfully.');
    }

    public function destroy(Coupon $coupon)
    {
        $coupon->delete();

        return redirect()->route('admin.coupons.index')
            ->with('success', 'Coupon deleted successfully.');
    }

    public function searchProducts(Request $request)
    {
        $q = $request->input('q', '');
        $products = \App\Models\Product::where('name', 'like', "%{$q}%")
            ->orWhere('sku', 'like', "%{$q}%")
            ->limit(15)
            ->get(['id', 'name', 'sku']);

        return response()->json($products->map(fn($p) => ['id' => $p->id, 'label' => $p->name . ($p->sku ? " ({$p->sku})" : '')]));
    }

    public function searchCategories(Request $request)
    {
        $q = $request->input('q', '');
        $categories = \App\Models\Category::where('name', 'like', "%{$q}%")
            ->limit(15)
            ->get(['id', 'name']);

        return response()->json($categories->map(fn($c) => ['id' => $c->id, 'label' => $c->name]));
    }

    public function searchBrands(Request $request)
    {
        $q = $request->input('q', '');
        $brands = \App\Models\Brand::where('name', 'like', "%{$q}%")
            ->limit(15)
            ->get(['id', 'name']);

        return response()->json($brands->map(fn($b) => ['id' => $b->id, 'label' => $b->name]));
    }

    protected function syncRestrictions(Coupon $coupon, Request $request): void
    {
        $coupon->restrictions()->delete();

        $types = ['product', 'category', 'brand'];

        foreach ($types as $type) {
            $field = "restriction_{$type}s";
            $raw = $request->input($field, '');

            if (empty($raw)) {
                continue;
            }

            // Accept JSON array or comma-separated IDs
            $ids = json_decode($raw, true);
            if (!is_array($ids)) {
                $ids = collect(explode(',', $raw))
                    ->map(fn ($v) => trim($v))
                    ->filter(fn ($v) => is_numeric($v) && (int) $v > 0)
                    ->unique()
                    ->values()
                    ->toArray();
            }

            foreach ($ids as $id) {
                if ((int) $id > 0) {
                    CouponRestriction::create([
                        'coupon_id' => $coupon->id,
                        'restriction_type' => $type,
                        'restriction_id' => (int) $id,
                    ]);
                }
            }
        }
    }
}
