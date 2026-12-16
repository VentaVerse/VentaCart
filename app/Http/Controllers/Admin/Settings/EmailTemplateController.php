<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Services\TemplateMailService;
use App\Support\OrderEmail;
use App\Support\StoreIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmailTemplateController extends Controller
{
    private const PLACEHOLDER_MAP = [
        'order_confirmation' => ['customer_name', 'customer_email', 'order_id', 'order_date', 'order_status', 'order_details', 'order_items', 'totals', 'subtotal', 'shipping_method', 'shipping_cost', 'order_total', 'shipping_address', 'billing_details', 'billing_address', 'payment_method', 'payment_details', 'comment', 'order_link', 'order_url', 'store_name'],
        'order_status_update' => ['customer_name', 'order_id', 'old_status', 'new_status', 'comment', 'tracking_details', 'carrier_name', 'tracking_number', 'tracking_url', 'store_name'],
        'shipping_notification' => ['customer_name', 'order_id', 'tracking_details', 'tracking_number', 'carrier_name', 'tracking_url', 'store_name'],
        'welcome' => ['customer_name', 'store_name', 'store_url'],
        'password_reset' => ['customer_name', 'reset_url', 'store_name'],
        'review_request' => ['customer_name', 'product_name', 'product_image', 'review_url', 'store_name'],
        'order_cancelled_by_customer_admin' => ['order_id', 'customer_name', 'customer_email', 'order_total', 'old_status', 'new_status', 'comment', 'store_name'],
        'new_order_admin' => ['order_id', 'order_date', 'order_status', 'order_details', 'customer_name', 'customer_email', 'order_items', 'totals', 'subtotal', 'shipping_method', 'shipping_cost', 'order_total', 'shipping_address', 'billing_details', 'billing_address', 'payment_method', 'comment', 'order_link', 'order_url', 'store_name'],
        'low_stock_admin' => ['product_name', 'product_sku', 'current_qty', 'store_name'],
    ];

    private static function testData(): array
    {
        return [
            'customer_name' => 'Juan Dela Cruz',
            'order_id' => '1001',
            'order_date' => now()->format('F j, Y g:i A'),
            'order_status' => 'Pending',
            'order_details' => OrderEmail::box('Order Details', [['Order', '#1001'], ['Date', now()->format('F j, Y g:i A')], ['Status', 'Pending'], ['Email', 'juan@example.com'], ['Phone', '+63 917 000 0000']]),
            'order_items' => view('emails.order.items', ['items' => [
                (object) ['name' => 'Canvas Bag', 'variant_label' => 'Blue', 'image' => null, 'quantity' => 1, 'price' => 2499, 'total' => 2499],
                (object) ['name' => 'Linen Shirt', 'variant_label' => null, 'image' => null, 'quantity' => 2, 'price' => 1050, 'total' => 2100],
            ]])->render(),
            'totals' => OrderEmail::totalsBlock([
                ['label' => 'Subtotal', 'amount' => store_money(4599), 'total' => false],
                ['label' => 'Coupon (WELCOME)', 'amount' => '-' . store_money(200), 'total' => false],
                ['label' => 'Shipping (Weight Based)', 'amount' => store_money(150), 'total' => false],
                ['label' => 'Total', 'amount' => store_money(4549), 'total' => true],
            ]),
            'order_total' => store_money(4549),
            'subtotal' => store_money(4599),
            'shipping_method' => 'Weight Based',
            'shipping_cost' => store_money(150),
            'billing_address' => 'Juan Dela Cruz<br>123 Sample Street<br>Makati City<br>Metro Manila 1200<br>Philippines',
            'billing_details' => view('emails.order.address', ['title' => 'Billing Address', 'address' => 'Juan Dela Cruz<br>123 Sample Street<br>Makati City<br>Metro Manila 1200<br>Philippines'])->render(),
            'order_url' => '#',
            'order_link' => view('emails.order.link', ['url' => '#', 'text' => 'View your order'])->render(),
            'shipping_address' => 'Juan Dela Cruz<br>123 Sample Street<br>Makati City<br>Metro Manila 1200<br>Philippines<br>Phone: 09171234567',
            'payment_method' => 'Bank Transfer',
            'payment_details' => '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 0 0 16px 0;"><tr><td style="padding: 16px 20px; background-color: #222222; border-radius: 6px;"><p style="margin: 0 0 6px 0; font-size: 11px; font-weight: 700; color: #999; text-transform: uppercase; letter-spacing: 1px;">Payment Method</p><p style="margin: 0; font-size: 14px; color: #e8e8e8;">Bank Transfer: Maya</p></td></tr></table>',
            'comment' => '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 12px 0; background-color: #222222; border-radius: 6px;"><tr><td style="padding: 16px 20px;"><p style="margin: 0 0 6px 0; font-size: 11px; font-weight: 700; color: #999; text-transform: uppercase; letter-spacing: 1px;">Order Note</p><p style="margin: 0; font-size: 13px; color: #e8e8e8; line-height: 1.5;">Please deliver between 9am-5pm. Leave with building guard if not home.</p></td></tr></table>',
            'old_status' => 'Processing',
            'new_status' => 'Shipped',
            'tracking_number' => '<a href="https://www.jtexpress.ph/trajectoryQuery?billcode=PH123456789" style="color: #F5A623; text-decoration: underline;">PH123456789</a>',
            'carrier_name' => 'J&T Express',
            'tracking_url' => 'https://www.jtexpress.ph/trajectoryQuery?billcode=PH123456789',
            'tracking_details' => '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 20px 0;"><tr><td style="padding: 16px; background-color: #222222; border-radius: 6px;"><p style="margin: 0 0 4px 0; font-size: 12px; color: #999999; text-transform: uppercase; letter-spacing: 1px;">Tracking</p><p style="margin: 0 0 4px 0; font-size: 14px; color: #e8e8e8;"><strong>Courier:</strong> J&amp;T Express</p><p style="margin: 0; font-size: 14px; color: #e8e8e8;"><strong>Tracking number:</strong> <span style="color: #F5A623;"><a href="https://www.jtexpress.ph/trajectoryQuery?billcode=PH123456789" style="color: #F5A623; text-decoration: underline;">PH123456789</a></span></p></td></tr></table>',
            'store_name' => StoreIdentity::name(),
            'store_url' => '#',
            'reset_url' => '#',
            'product_name' => 'Canvas Bag',
            'product_image' => '',
            'review_url' => '#',
            'customer_email' => 'juan@example.com',
            'product_sku' => 'DEMO-001',
            'current_qty' => '2',
        ];
    }

    public function index()
    {
        $templates = EmailTemplate::where('slug', 'not like', 'abandoned_cart_%')
            ->orderBy('type')->orderBy('name')->get();

        return view('admin.settings.email-templates.index', compact('templates'));
    }

    public function edit(EmailTemplate $emailTemplate)
    {
        $placeholders = self::PLACEHOLDER_MAP[$emailTemplate->slug] ?? [];

        return view('admin.settings.email-templates.edit', compact('emailTemplate', 'placeholders'));
    }

    public function update(Request $request, EmailTemplate $emailTemplate)
    {
        $validated = $request->validate([
            'subject' => 'required|string|max:255',
            'body' => 'required|string',
        ]);

        $emailTemplate->update($validated);

        return redirect()->route('admin.email-templates.edit', $emailTemplate)
            ->with('success', 'Email template updated successfully.');
    }

    /** One save for every template's active flag (the toggle law). */
    public function updateAll(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'rows' => ['required', 'array'],
            'rows.*.is_active' => ['boolean'],
        ]);

        $templates = EmailTemplate::whereIn('id', array_keys($validated['rows']))->get()->keyBy('id');
        foreach ($validated['rows'] as $id => $row) {
            $templates->get((int) $id)?->update([
                'is_active' => filter_var($row['is_active'] ?? false, FILTER_VALIDATE_BOOL),
            ]);
        }

        return redirect()->route('admin.email-templates.index')->with('success', 'Templates saved.');
    }

    public function toggleActive(EmailTemplate $emailTemplate)
    {
        $emailTemplate->update(['is_active' => !$emailTemplate->is_active]);

        $status = $emailTemplate->is_active ? 'enabled' : 'disabled';

        return back()->with('success', "Template \"{$emailTemplate->name}\" {$status}.");
    }

    public function sendTest(EmailTemplate $emailTemplate)
    {
        $user = Auth::user();
        $result = TemplateMailService::send($emailTemplate->slug, $user->email, self::testData());

        $message = $result
            ? "Test email sent to {$user->email}."
            : 'Failed to send the test email. Check the logs for details.';

        // v pages test in place and never navigate.
        if (request()->wantsJson()) {
            return response()->json(['ok' => $result, 'message' => $message]);
        }

        if ($result) {
            return back()->with('success', $message);
        }

        return back()->with('error', $message);
    }
}
