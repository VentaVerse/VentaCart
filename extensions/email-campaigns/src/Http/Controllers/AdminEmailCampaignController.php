<?php

namespace Extensions\EmailCampaigns\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\Setting;
use App\Support\StoreIdentity;
use Extensions\EmailCampaigns\Audiences\AudienceRegistry;
use Extensions\EmailCampaigns\Http\Requests\EmailCampaignRequest;
use Extensions\EmailCampaigns\Jobs\SendCampaignJob;
use Extensions\EmailCampaigns\Mail\CampaignMail;
use Extensions\EmailCampaigns\Models\EmailCampaign;
use Extensions\EmailCampaigns\Services\CampaignRecipients;
use Extensions\EmailCampaigns\Services\CampaignRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * Marketing > Email: one page that writes an email and sends it to the
 * chosen customers, showing the send's progress until it ends.
 */
class AdminEmailCampaignController extends Controller
{
    /** How many matches a picker search returns. */
    private const SEARCH_LIMIT = 20;

    public function index()
    {
        $pickedCustomers = Customer::query()
            ->whereIn('id', array_map('intval', (array) old('customer_ids', [])))
            ->get(['id', 'first_name', 'last_name', 'email']);
        $pickedProducts = Product::query()
            ->whereIn('id', array_map('intval', (array) old('product_ids', [])))
            ->get(['id', 'name', 'sku']);

        $send = EmailCampaign::unfinished() ?? EmailCampaign::sends()->orderByDesc('id')->first();

        return view('email-campaigns::index', [
            'audiences' => AudienceRegistry::all(),
            'groups' => CustomerGroup::orderBy('name')->get(['id', 'name']),
            'tokens' => CampaignRenderer::tokens(),
            'pickedCustomers' => $pickedCustomers,
            'pickedProducts' => $pickedProducts,
            'send' => $send?->progress(),
        ]);
    }

    /** How many people the email would reach with the choice on the page. */
    public function recipientCount(Request $request): JsonResponse
    {
        $request->validate([
            'audience_type' => ['required', Rule::in(array_keys(AudienceRegistry::all()))],
            'group_id' => ['nullable', 'integer'],
            'customer_ids' => ['nullable', 'array', 'max:' . EmailCampaignRequest::PICKS_MAX],
            'customer_ids.*' => ['integer'],
            'product_ids' => ['nullable', 'array', 'max:' . EmailCampaignRequest::PICKS_MAX],
            'product_ids.*' => ['integer'],
        ]);

        $draft = new EmailCampaign([
            'audience_type' => $request->input('audience_type'),
            'audience_params' => EmailCampaignRequest::paramsFor($request->input('audience_type'), $request->all()),
        ]);

        return response()->json(['count' => CampaignRecipients::count($draft)]);
    }

    /**
     * Starts a send. Only one runs at a time: the check and the new row are
     * made under one lock, so two clicks cannot start two sends.
     */
    public function send(EmailCampaignRequest $request): RedirectResponse
    {
        $lock = Cache::lock('email-campaigns:start', 10);

        if (! $lock->get()) {
            return back()->withInput()->with('error', 'Another send is starting. Try again in a moment.');
        }

        try {
            if (EmailCampaign::unfinished()) {
                return back()->withInput()->with('error', 'An email is still being sent. Wait for it to finish, or continue it, before sending another.');
            }

            $campaign = new EmailCampaign([
                'store_id' => 1,
                'subject' => $request->input('subject'),
                'body' => $request->input('body'),
                'audience_type' => $request->input('audience_type'),
                'audience_params' => $request->audienceParams(),
            ]);

            $total = CampaignRecipients::count($campaign);
            if ($total === 0) {
                return back()->withInput()->with('error', 'Nobody would receive this email.');
            }

            $campaign->fill([
                'status' => EmailCampaign::QUEUED,
                'recipients_total' => $total,
                'started_at' => now(),
            ])->save();
        } finally {
            $lock->release();
        }

        SendCampaignJob::dispatch($campaign->id);

        return redirect()->route('admin.email-campaigns.index')
            ->with('success', 'Sending to ' . number_format($total) . ' ' . ($total === 1 ? 'person' : 'people') . '.');
    }

    /** Continues a send that stopped, from the customer after the last one it reached. */
    public function continueSend(EmailCampaign $campaign): RedirectResponse
    {
        if ($campaign->started_at === null || ! $campaign->canContinue()) {
            return back()->with('error', 'This send is not stopped.');
        }

        $campaign->update(['status' => EmailCampaign::QUEUED]);
        SendCampaignJob::dispatch($campaign->id);

        return redirect()->route('admin.email-campaigns.index')->with('success', 'Sending continues.');
    }

    /** The current or latest send, for the page's progress line. */
    public function status(): JsonResponse
    {
        $send = EmailCampaign::unfinished() ?? EmailCampaign::sends()->orderByDesc('id')->first();

        return response()->json(['send' => $send?->progress()]);
    }

    /**
     * Mails what is on the page to the signed-in admin, without sending it to
     * anyone else and without leaving the page.
     */
    public function test(Request $request): JsonResponse
    {
        $request->validate(['subject' => ['required', 'string', 'max:255'], 'body' => ['nullable', 'string', 'max:500000']]);

        $admin = Auth::user();
        $storeName = StoreIdentity::name();

        $sample = [
            'first_name' => $admin->name,
            'last_name' => '',
            'email' => $admin->email,
            'store_name' => $storeName,
            'unsubscribe_url' => '#',
        ];

        $logo = Setting::where('group', 'identity')->where('key', 'logo')->value('value');

        Mail::to($admin->email)->send(new CampaignMail(
            CampaignRenderer::renderWith($request->input('subject'), $sample),
            CampaignRenderer::renderWith($request->input('body') ?? '', $sample),
            $storeName,
            $logo ? storage_url($logo) : null,
            $request->input('audience_type') === 'subscribers' ? '#' : null,
        ));

        return response()->json(['ok' => true, 'message' => 'Test sent to ' . $admin->email . '.']);
    }

    /** Customers matching a name or address, for the Customers choice. */
    public function customers(Request $request): JsonResponse
    {
        $term = $this->term($request);

        // Every word must match the name or the address: "juan cruz" finds Juan Dela Cruz.
        $query = Customer::query();
        foreach (preg_split('/\s+/', $term) as $word) {
            $query->where(fn ($q) => $q->where('email', 'like', "%{$word}%")
                ->orWhere('first_name', 'like', "%{$word}%")
                ->orWhere('last_name', 'like', "%{$word}%"));
        }

        $customers = $query
            ->orderBy('first_name')->orderBy('last_name')
            ->limit(self::SEARCH_LIMIT)
            ->get(['id', 'first_name', 'last_name', 'email']);

        return response()->json(['data' => $customers->map(fn (Customer $c) => [
            'id' => (int) $c->id,
            'name' => trim($c->first_name . ' ' . $c->last_name) ?: (string) $c->email,
            'note' => (string) $c->email,
        ])->all()]);
    }

    /** Products matching a name or SKU, for the Products choice. */
    public function products(Request $request): JsonResponse
    {
        $term = $this->term($request);

        $products = Product::query()
            ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%"))
            ->orderBy('name')
            ->limit(self::SEARCH_LIMIT)
            ->get(['id', 'name', 'sku']);

        return response()->json(['data' => $products->map(fn (Product $p) => [
            'id' => (int) $p->id,
            'name' => (string) $p->name,
            'note' => (string) $p->sku,
        ])->all()]);
    }

    /** The search words, with LIKE's own wildcards taken literally. */
    private function term(Request $request): string
    {
        $request->validate(['q' => ['required', 'string', 'max:100']]);

        return addcslashes(trim((string) $request->input('q')), '%_\\');
    }
}
