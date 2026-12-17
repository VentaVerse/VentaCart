<?php

namespace Extensions\AbandonedCarts\Http\Controllers;

use App\Http\Controllers\Controller;
use Extensions\AbandonedCarts\Models\AbandonedCartNotification;
use Extensions\AbandonedCarts\Models\AbandonedCartRule;
use App\Models\Cart;
use App\Models\CustomerGroup;
use App\Models\EmailTemplate;
use App\Models\OrderProduct;
use App\Models\Setting;
use App\Services\TemplateMailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AbandonedCartController extends Controller
{
    private const ABANDONED_CART_PLACEHOLDERS = ['customer_name', 'cart_items', 'cart_total', 'cart_url', 'store_name'];

    private static function testData(): array
    {
        return [
            'customer_name' => 'Juan Dela Cruz',
            'cart_items' => '<p style="margin: 4px 0; font-size: 14px; color: #e8e8e8;">1x Demo Pedal: 2,499.00</p><p style="margin: 4px 0; font-size: 14px; color: #e8e8e8;">1x Demo Cable 3 m: 2,100.00</p>',
            'cart_total' => '4,599.00',
            'cart_url' => '#',
            'store_name' => config('app.name'),
        ];
    }
    public function index(Request $request)
    {
        $query = Cart::with(['customer', 'items.product'])
            ->whereHas('items')
            ->where('updated_at', '<', now()->subHour());

        $search = $request->input('search');
        $search = is_string($search) ? mb_substr(trim($search), 0, 200) : '';
        if ($search !== '') {
            $query->whereHas('customer', function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->input('type') === 'guest') {
            $query->whereNull('customer_id');
        } elseif ($request->input('type') === 'registered') {
            $query->whereNotNull('customer_id');
        }

        $carts = $query->orderByDesc('updated_at')->orderByDesc('id')->paginate($this->rows($request))->withQueryString();

        $totalAbandoned = Cart::whereHas('items')->where('updated_at', '<', now()->subHour())->count();
        // What could still be bought: a line whose product is gone or
        // switched off is worth nothing to win back.
        $totalValue = Cart::whereHas('items')
            ->where('updated_at', '<', now()->subHour())
            ->with('items.product')
            ->get()
            ->sum(fn ($cart) => $cart->items
                ->filter(fn ($item) => $item->product && $item->product->is_active)
                ->sum(fn ($item) => $item->price * $item->quantity));

        return view('abandoned-carts::index', compact('carts', 'totalAbandoned', 'totalValue'));
    }

    public function show(Cart $cart)
    {
        $cart->load(['customer', 'items.product']);

        return view('abandoned-carts::show', compact('cart'));
    }

    public function destroy(Cart $cart)
    {
        $cart->items()->delete();
        $cart->delete();

        return redirect()->route('admin.abandoned-carts.index')->with('success', 'Abandoned cart deleted.');
    }

    public function massDelete(Request $request)
    {
        $type = $request->input('type');

        $query = Cart::whereHas('items')
            ->where('updated_at', '<', now()->subHour());

        if ($type === 'guest') {
            $query->whereNull('customer_id');
        }

        $count = 0;
        $query->each(function ($cart) use (&$count) {
            $cart->items()->delete();
            $cart->delete();
            $count++;
        });

        $label = $type === 'guest' ? 'guest ' : '';

        return redirect()->route('admin.abandoned-carts.index')
            ->with('success', "{$count} {$label}abandoned cart(s) deleted.");
    }

    // --- Templates ---

    public function templates()
    {
        $templates = EmailTemplate::where('slug', 'like', 'abandoned_cart_%')
            ->orderBy('name')
            ->get();

        return view('abandoned-carts::templates', compact('templates'));
    }

    public function createTemplate()
    {
        $placeholders = self::ABANDONED_CART_PLACEHOLDERS;

        return view('abandoned-carts::template-form', [
            'emailTemplate' => null,
            'placeholders' => $placeholders,
        ]);
    }

    public function storeTemplate(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|regex:/^abandoned_cart_/|unique:email_templates,slug',
            'subject' => 'required|string|max:500',
            'body' => 'required|string',
        ]);

        $validated['store_id'] = 1;
        $validated['type'] = 'customer';
        $validated['is_active'] = true;

        EmailTemplate::create($validated);

        return redirect()->route('admin.abandoned-carts.templates')
            ->with('success', 'Template created.');
    }

    /**
     * The wildcard binds any EmailTemplate row; this space only owns the
     * abandoned_cart_ family. Everything else 404s here so a core
     * transactional template can never be edited, toggled, or deleted
     * through this extension's routes.
     */
    private function assertOwnsTemplate(EmailTemplate $emailTemplate): void
    {
        abort_unless(str_starts_with($emailTemplate->slug, 'abandoned_cart_'), 404);
    }

    public function editTemplate(EmailTemplate $emailTemplate)
    {
        $this->assertOwnsTemplate($emailTemplate);
        $placeholders = self::ABANDONED_CART_PLACEHOLDERS;

        return view('abandoned-carts::template-form', compact('emailTemplate', 'placeholders'));
    }

    public function updateTemplate(Request $request, EmailTemplate $emailTemplate)
    {
        $this->assertOwnsTemplate($emailTemplate);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'subject' => 'required|string|max:500',
            'body' => 'required|string',
        ]);

        $emailTemplate->update($validated);

        return redirect()->route('admin.abandoned-carts.templates')
            ->with('success', 'Template updated.');
    }

    public function destroyTemplate(EmailTemplate $emailTemplate)
    {
        $this->assertOwnsTemplate($emailTemplate);

        $inUse = AbandonedCartRule::where('email_template_id', $emailTemplate->id)->exists();

        if ($inUse) {
            return back()->with('error', 'Cannot delete: this template is used by a rule.');
        }

        $emailTemplate->delete();

        return redirect()->route('admin.abandoned-carts.templates')
            ->with('success', 'Template deleted.');
    }

    public function toggleTemplate(EmailTemplate $emailTemplate)
    {
        $this->assertOwnsTemplate($emailTemplate);

        $emailTemplate->update(['is_active' => !$emailTemplate->is_active]);

        return back()->with('success', 'Template ' . ($emailTemplate->is_active ? 'enabled' : 'disabled') . '.');
    }

    public function testTemplate(EmailTemplate $emailTemplate)
    {
        $this->assertOwnsTemplate($emailTemplate);

        $adminEmail = Auth::user()->email;
        $success = TemplateMailService::send($emailTemplate->slug, $adminEmail, self::testData());

        return back()->with(
            $success ? 'success' : 'error',
            $success ? "Test email sent to {$adminEmail}." : 'Failed to send test email.'
        );
    }

    // --- Rules ---

    public function rules()
    {
        $rules = AbandonedCartRule::with(['emailTemplate', 'customerGroup'])
            ->orderByDesc('priority')
            ->get();

        return view('abandoned-carts::rules', compact('rules'));
    }

    public function createRule()
    {
        $templates = EmailTemplate::where('slug', 'like', 'abandoned_cart_%')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $customerGroups = CustomerGroup::orderBy('name')->get();

        return view('abandoned-carts::rule-form', [
            'rule' => null,
            'templates' => $templates,
            'customerGroups' => $customerGroups,
        ]);
    }

    public function storeRule(Request $request)
    {
        $validated = $request->validate([
            'email_template_id' => ['required', \Illuminate\Validation\Rule::exists('email_templates', 'id')->where(fn ($q) => $q->where('slug', 'like', 'abandoned_cart_%'))],
            'customer_group_id' => 'nullable|exists:customer_groups,id',
            'max_sends' => 'required|integer|min:1|max:100',
            'min_cart_age_hours' => 'required|integer|min:1|max:8760',
            'priority' => 'required|integer|min:0|max:999',
            'is_active' => 'boolean',
        ]);

        $validated['store_id'] = 1;
        $validated['is_active'] = $request->boolean('is_active');

        AbandonedCartRule::create($validated);

        return redirect()->route('admin.abandoned-carts.rules')->with('success', 'Rule created.');
    }

    public function editRule(AbandonedCartRule $rule)
    {
        $templates = EmailTemplate::where('slug', 'like', 'abandoned_cart_%')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $customerGroups = CustomerGroup::orderBy('name')->get();

        return view('abandoned-carts::rule-form', compact('rule', 'templates', 'customerGroups'));
    }

    public function updateRule(Request $request, AbandonedCartRule $rule)
    {
        $validated = $request->validate([
            'email_template_id' => ['required', \Illuminate\Validation\Rule::exists('email_templates', 'id')->where(fn ($q) => $q->where('slug', 'like', 'abandoned_cart_%'))],
            'customer_group_id' => 'nullable|exists:customer_groups,id',
            'max_sends' => 'required|integer|min:1|max:100',
            'min_cart_age_hours' => 'required|integer|min:1|max:8760',
            'priority' => 'required|integer|min:0|max:999',
            'is_active' => 'boolean',
        ]);

        $validated['is_active'] = $request->boolean('is_active');

        $rule->update($validated);

        return redirect()->route('admin.abandoned-carts.rules')->with('success', 'Rule updated.');
    }

    public function destroyRule(AbandonedCartRule $rule)
    {
        $rule->delete();

        return redirect()->route('admin.abandoned-carts.rules')->with('success', 'Rule deleted.');
    }

    // --- Notification Log ---

    public function notifications(Request $request)
    {
        $query = AbandonedCartNotification::with(['customer', 'cart.items', 'rule', 'emailTemplate'])
            ->orderByDesc('last_sent_at');

        if ($templateId = $request->input('template')) {
            $query->where('email_template_id', $templateId);
        }

        $notifications = $query->paginate($this->rows($request))->withQueryString();

        $templates = EmailTemplate::where('slug', 'like', 'abandoned_cart_%')
            ->orderBy('name')
            ->get();

        return view('abandoned-carts::notifications', compact('notifications', 'templates'));
    }

    // --- Recovered Carts ---

    public function recovered()
    {
        $notifications = AbandonedCartNotification::where('send_count', '>', 0)
            ->with(['customer', 'cart.items'])
            ->get();

        $recoveredCarts = [];

        foreach ($notifications as $notification) {
            $cart = $notification->cart;
            $customer = $notification->customer;

            if (!$cart || !$customer) {
                continue;
            }

            $cartProductIds = $cart->items->pluck('product_id')->filter()->unique()->values()->toArray();

            if (empty($cartProductIds)) {
                continue;
            }

            $matchingOrderProduct = OrderProduct::whereHas('order', function ($q) use ($customer, $notification) {
                $q->where('customer_id', $customer->id)
                  ->where('created_at', '>', $notification->last_sent_at);
            })->whereIn('product_id', $cartProductIds)->with('order')->first();

            if ($matchingOrderProduct) {
                $recoveredCarts[] = [
                    'customer' => $customer,
                    'cart_items' => $cart->items->pluck('name')->implode(', '),
                    'send_count' => $notification->send_count,
                    'last_sent_at' => $notification->last_sent_at,
                    'order' => $matchingOrderProduct->order,
                    'recovery_time' => $notification->last_sent_at->diffForHumans($matchingOrderProduct->order->created_at, true),
                ];
            }
        }

        return view('abandoned-carts::recovered', compact('recoveredCarts'));
    }

    // --- Settings ---

    public function settings()
    {
        $settings = Setting::where('group', 'abandoned_cart')
            ->whereIn('key', ['enabled', 'skip_out_of_stock'])
            ->pluck('value', 'key');

        $enabled = ($settings->get('enabled') ?? '0') === '1';
        $skipOutOfStock = ($settings->get('skip_out_of_stock') ?? '1') === '1';

        return view('abandoned-carts::settings', compact('enabled', 'skipOutOfStock'));
    }

    public function updateSettings(Request $request)
    {
        Setting::updateOrCreate(
            ['group' => 'abandoned_cart', 'key' => 'enabled'],
            ['value' => $request->boolean('enabled') ? '1' : '0']
        );

        Setting::updateOrCreate(
            ['group' => 'abandoned_cart', 'key' => 'skip_out_of_stock'],
            ['value' => $request->boolean('skip_out_of_stock') ? '1' : '0']
        );

        return redirect()->route('admin.abandoned-carts.settings')
            ->with('success', 'Settings updated.');
    }

    /** The pager's rows choice, bounded to the sizes it offers. */
    private function rows(Request $request): int
    {
        $rows = (int) $request->input('per', 25);

        return in_array($rows, [25, 50, 100], true) ? $rows : 25;
    }
}
