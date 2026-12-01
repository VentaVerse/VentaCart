<?php

namespace Extensions\CourierFulfillment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Extensions\CourierFulfillment\Contracts\CourierFulfillmentInterface;
use Extensions\CourierFulfillment\CourierManager;
use Extensions\CourierFulfillment\FulfillmentService;
use Extensions\CourierFulfillment\Database\Seeders\CourierFulfillmentScheduledTaskSeeder;
use Extensions\CourierFulfillment\Http\Requests\RevealCourierSecretRequest;
use Extensions\CourierFulfillment\Http\Requests\UpdateCourierSettingsRequest;
use Extensions\CourierFulfillment\PlacementMap;
use Extensions\CourierFulfillment\Support\CourierSecrets;
use App\Services\ScheduledTaskInput;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Fulfillment settings — self-contained (own encryption, own save). Named to
 * stay clear of core's own Couriers under Sales, which is an unrelated list of
 * carrier names and tracking-URL templates for manually shipped orders.
 * Stores under
 * settings group 'courier'. Credentials are encrypted at rest and masked in
 * the UI. The webhook URL is derived from THIS install's APP_URL so each
 * deployed store shows its own copy-able URL.
 *
 * Task W3 (spx-courier plan) split the single combined page into:
 *
 *  - a HUB (index/update) — module-level settings only (the MODULE_KEYS
 *    below + the server-generated per-courier webhook tokens) plus one card
 *    per registered courier (name, enabled state, mode chip,
 *    credential-completeness hint) linking to…
 *  - a PER-COURIER PAGE (show/updateCourier) — that courier's own
 *    settingsSchema() fields, its Test Connection / Refresh statuses
 *    actions, and its status-mapping table.
 *
 * The write-allowlists are scoped per surface: the hub persists ONLY the
 * module keys, and a courier's page persists ONLY keys derived from THAT
 * courier's settingsSchema() (plus its "{key}_status_map") — so saving one
 * courier's page can never touch another courier's keys or the module's.
 * Everything is generated from CourierFulfillmentInterface — adding a
 * courier (a new Couriers/{Name}/ folder + one CourierManager::register()
 * call) never requires editing this controller. Settings keys and stored
 * values are FROZEN across this split (page split, not a data change).
 */
class CourierSettingsController extends Controller
{
    /**
     * Settings that belong to the module as a whole, not to any one
     * courier's schema — never renamed without a data migration, since
     * they're read by literal key name elsewhere too: 'fulfillment_enabled'
     * by FulfillmentController::index() (opt-out pause toggle — missing/NULL
     * means active, only an explicit '0' pauses the queue), 'cod_payment_methods'
     * by FulfillmentService::isCodOrder(), 'cancel_order_status_id' by
     * FulfillmentController::cancelOrder() (fulfillment-tabs-v Task 4: the
     * core status a queue "Cancel order" sets; default is the status named
     * "Canceled"), 'booked_order_status_id' / 'unbooked_order_status_id' by
     * FulfillmentService::bookedStatus()/unbookedStatus()
     * (fulfillment-placement Task 3: the core status a successful booking
     * sets, and the one a cancelled booking returns the order to).
     * ("{courier}_webhook_token" is neither: it is server-generated below,
     * per registered courier, and deliberately never part of any allowlist
     * at all.)
     */
    private const MODULE_KEYS = [
        'fulfillment_enabled',
        'cod_payment_methods',
        'cancel_order_status_id',
        'booked_order_status_id',
        'unbooked_order_status_id',
    ];

    /**
     * Couriers this store generates no `?token=` webhook token for, and so
     * has no token-bearing URL to hand out. Two different reasons, both
     * about not showing a value nobody checks:
     *
     *  - `spx` authenticates its webhook with a signed `check-sign` header
     *    it computes from its own app-secret (see CourierWebhookController's
     *    SPX branch), so a token in the URL would never be read. Its card
     *    still shows the bare URL, which SPX genuinely posts to.
     *  - `lbc` has no push API at all. All four documented LBC APIs are
     *    request/response, and Track and Trace V2 is POLLED over SOAP, so
     *    there is no URL to give LBC and its card shows none.
     */
    private const NO_WEBHOOK_URL = ['spx', 'lbc'];

    /**
     * Mode values that mean "the real environment", and so earn no chip on a
     * courier's hub card. One list rather than one literal because the word
     * is the courier's own: QuadX and SPX call it production, LBC calls it
     * live. Every other value is a test environment and gets the chip.
     */
    private const LIVE_MODES = ['production', 'live'];

    /**
     * The ONLY keys writable via the given courier's page. Anything else in
     * the request is ignored — prevents arbitrary writes into the 'courier'
     * settings group (e.g. overwriting the server-generated
     * {provider}_webhook_token, which is deliberately never part of any
     * schema) AND cross-courier/module writes from a courier's own form.
     */
    private static function courierAllowedKeys(CourierFulfillmentInterface $courier): array
    {
        $keys = array_map(fn (array $field) => $field['key'], $courier->settingsSchema());

        // Status mapping is a per-lifecycle-status nested structure, not a
        // flat schema field, so it isn't declared via settingsSchema() —
        // kept writable per courier here in the meantime. Full derivation of
        // StatusMapper's storage key from the provider key is tracked
        // separately (courier-agnostic status/tracking pass).
        $keys[] = $courier->getKey() . '_status_map';

        return array_values(array_unique($keys));
    }

    private static function courierEncryptedKeys(CourierFulfillmentInterface $courier): array
    {
        return CourierSecrets::keys($courier);
    }

    /** The "{key}_mode"-suffixed schema field driving a courier's mode-scoped groups, or null. */
    private static function modeField(array $schema): ?array
    {
        foreach ($schema as $field) {
            if (str_ends_with($field['key'], '_mode')) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Hub: module-level settings + one card per registered courier. No
     * courier schema field renders here anymore — each courier's page owns
     * its own form (see show()).
     */
    public function index()
    {
        // The poll's scheduled task row is seeded by db:seed, which a store that
        // installed this module and never seeded again does not have, and
        // then nothing polls no matter what the crontab says. firstOrCreate,
        // so a store that has the row keeps every edit it made.
        (new CourierFulfillmentScheduledTaskSeeder())->run();

        $settings = Setting::where('group', 'courier')->pluck('value', 'key')->toArray();

        // Ensure a stable webhook token exists per registered courier —
        // matches CourierWebhookController's generic "{provider}_webhook_token"
        // lookup, so every registered courier gets a working webhook URL
        // without this controller knowing any courier's literal key.
        // Task T3 exception: SPX authenticates its webhook via a signed
        // `check-sign` header (its own app-secret), not this shared
        // `?token=` scheme — see CourierWebhookController's SPX branch — so
        // no token is generated for it; the webhook URL built below omits
        // the query string entirely rather than showing a value that's
        // never actually checked.
        foreach (CourierManager::all() as $courier) {
            if (in_array($courier->getKey(), self::NO_WEBHOOK_URL, true)) {
                continue;
            }
            $tokenKey = $courier->getKey() . '_webhook_token';
            if (empty($settings[$tokenKey])) {
                $token = Str::random(40);
                Setting::updateOrCreate(
                    ['group' => 'courier', 'key' => $tokenKey],
                    ['value' => $token]
                );
                $settings[$tokenKey] = $token;
            }
        }

        // Card view model per registered courier — everything derived from
        // its own settingsSchema() + stored settings, never a literal key.
        $courierCards = [];
        foreach (CourierManager::all() as $courier) {
            $key = $courier->getKey();
            $schema = $courier->settingsSchema();

            $modeField = self::modeField($schema);
            $mode = $modeField
                ? ($settings[$modeField['key']] ?? ($modeField['options'][0]['value'] ?? null))
                : null;

            // Mode chip label — shown only when the mode is NOT the real one
            // (same convention as the booking modal's step-1 courier cards):
            // the live environment is the unremarkable default, anything else
            // deserves a loud chip so test credentials are never mistaken for
            // live ones. Couriers spell that environment differently (QuadX
            // and SPX say "production", LBC says "live"), so both words count.
            $modeLabel = null;
            if ($modeField && $mode !== null && !in_array($mode, self::LIVE_MODES, true)) {
                $modeLabel = collect($modeField['options'] ?? [])
                    ->firstWhere('value', $mode)['label'] ?? ucfirst($mode);
            }

            // Credential completeness for the CURRENT mode: encrypted fields
            // scoped to that mode (plus unscoped encrypted fields) that have
            // no stored value yet.
            $credFields = array_filter($schema, function (array $field) use ($mode) {
                $scope = $field['mode_scoped'] ?? null;

                return !empty($field['encrypted']) && ($scope === null || $scope === $mode);
            });
            $credTotal = count($credFields);
            $credMissing = count(array_filter(
                $credFields,
                fn (array $field) => empty($settings[$field['key']])
            ));

            $courierCards[$key] = [
                'courier'        => $courier,
                'enabled'        => ($settings[$key . '_enabled'] ?? '0') === '1',
                'modeLabel'      => $modeLabel,
                'credentialHint' => $credTotal === 0
                    ? null
                    : ($credMissing === 0
                        ? 'Credentials set'
                        : $credMissing . ' of ' . $credTotal . ' credentials missing'),
                // This store's own webhook URL — copy and send to the courier.
                // Module-level plumbing (server-generated token), so it lives
                // on the hub, not the courier's own form. SPX gets no
                // `?token=` (see NO_WEBHOOK_URL): its auth is a signed
                // header SPX computes itself from the app-secret it was
                // issued, nothing this store needs to hand it via the URL.
                // LBC gets no URL at all: it has no push API to give one to,
                // and the hub renders nothing for a null (see settings.blade).
                'webhookUrl'     => $key === 'lbc' ? null : (
                    rtrim((string) config('app.url'), '/')
                    . '/webhooks/courier/' . $key
                    . ($key === 'spx' ? '' : ('?token=' . ($settings[$key . '_webhook_token'] ?? '')))
                ),
                'url'            => route('admin.fulfillment.settings.courier', $key),
            ];
        }

        // The COD list is built from the payment methods Venta actually has
        // INSTALLED, never from what the orders table happens to contain.
        // Deriving it from order history resurrected every retired slug the
        // store ever wrote (the per-bank-account `bank_transfer_<id>` format,
        // for one) and offered them as if they were live methods. The registry
        // is the truth about what exists; the orders table is only the truth
        // about what happened.
        $paymentMethodOptions = [];
        foreach (\App\Services\PaymentManager::registeredBaseKeys() as $slug) {
            $probe = new \App\Models\Order();
            $probe->payment_method = $slug;
            $label = $probe->payment_method_label;
            if ($label === '') {
                $label = ucwords(str_replace('_', ' ', $slug));
            }
            $paymentMethodOptions[$slug] = ['label' => $label];
        }
        ksort($paymentMethodOptions);

        $codRaw = $settings['cod_payment_methods'] ?? null;
        if ($codRaw !== null) {
            $codMethods = array_values(array_filter((array) json_decode($codRaw, true), fn ($v) => $v !== '' && $v !== '__none__'));
        } else {
            // Unconfigured: pre-check the heuristic matches so first save codifies today's behavior.
            $codMethods = array_values(array_filter(array_keys($paymentMethodOptions), fn ($m) => str_contains(strtolower($m), 'cod')));
        }

        // fulfillment-tabs-v Task 4: the queue's "Cancel order" target
        // status. Null when unset — the view renders a "Use default"
        // placeholder for that case (fix-round minor: pre-selecting the
        // default status here made the first hub save silently PERSIST it,
        // turning "never chose" into "explicitly chose"). The default
        // itself (the status named "Canceled") is resolved at cancel time
        // by FulfillmentController::cancelOrder().
        //
        // FINAL-review fix (F5): only cancelled-STAGE statuses are offered -
        // they are the only coherent targets (a Cancel order that lands the
        // order anywhere but the Cancelled tab would contradict the whole
        // stage model). update() enforces the same scope server-side.
        $orderStatuses = \App\Models\OrderStatus::whereIn('id', PlacementMap::statusIdsFor('cancelled'))
            ->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->toArray();
        $cancelOrderStatusId = $settings['cancel_order_status_id'] ?? null;

        // fulfillment-placement Task 3: the two statuses that carry an order
        // ACROSS the To Pack / To Handover line, each select scoped to the
        // placement that makes it coherent (update() enforces the same scope
        // server-side). Same "never pre-select" convention as the cancel
        // select above: an unset value keeps the placeholder selected so
        // saving the hub cannot turn "never chose" into "explicitly chose" -
        // the placeholder NAMES the status that would be used instead, which
        // is resolved by FulfillmentService and shown here so the admin can
        // see the default without having to save it.
        $handoverStatuses = \App\Models\OrderStatus::whereIn('id', PlacementMap::statusIdsFor(FulfillmentService::BOOKED_PLACEMENT))
            ->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->toArray();
        $packStatuses = \App\Models\OrderStatus::whereIn('id', PlacementMap::statusIdsFor(FulfillmentService::UNBOOKED_PLACEMENT))
            ->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->toArray();

        // Status placement summary for the hub's own card: how much of the
        // mapping is done, without duplicating the page that owns it.
        $storeStatusIds = \App\Models\OrderStatus::where('store_id', (int) config('app.store_id', 1))->pluck('id');
        $placedStatusCount = $storeStatusIds->filter(fn ($id) => PlacementMap::isMapped((int) $id))->count();
        $unplacedStatusCount = $storeStatusIds->count() - $placedStatusCount;

        $bookedOrderStatusId = $settings[FulfillmentService::BOOKED_STATUS_SETTING] ?? null;
        $unbookedOrderStatusId = $settings[FulfillmentService::UNBOOKED_STATUS_SETTING] ?? null;
        $bookedDefaultName = FulfillmentService::bookedStatus()?->name;
        $unbookedDefaultName = FulfillmentService::unbookedStatus()?->name;

        return view('courier-fulfillment::settings', compact(
            'settings',
            'paymentMethodOptions',
            'codMethods',
            'courierCards',
            'orderStatuses',
            'cancelOrderStatusId',
            'handoverStatuses',
            'packStatuses',
            'placedStatusCount',
            'unplacedStatusCount',
            'bookedOrderStatusId',
            'unbookedOrderStatusId',
            'bookedDefaultName',
            'unbookedDefaultName'
        ) + [
            // The store's origin, one readable line, so the hub says whether
            // booking has somewhere to leave from without a second click.
            'defaultPickupAddress' => \Extensions\CourierFulfillment\Models\PickupAddress::defaultAddress()?->summary(),
        ]);
    }

    /**
     * Per-courier page: this courier's own schema-driven form, its Test
     * Connection / Refresh statuses actions, and its status-mapping table.
     * Unknown courier key -> 404.
     */
    public function show(string $courier)
    {
        $c = CourierManager::get($courier);
        abort_if(!$c, 404);

        $settings = Setting::where('group', 'courier')->pluck('value', 'key')->toArray();
        $key = $c->getKey();

        // This courier's webhook URL (owner ruling 2026-08-19: it lives on
        // the courier's own page). SPX gets no ?token= (signed-header auth);
        // LBC has no push API, so null renders nothing.
        $webhookUrl = $key === 'lbc' ? null : (
            rtrim((string) config('app.url'), '/')
            . '/webhooks/courier/' . $key
            . ($key === 'spx' ? '' : ('?token=' . ($settings[$key . '_webhook_token'] ?? '')))
        );

        // The state chips the hub cards used to carry (owner ruling
        // 2026-08-19: couriers are menu entries now, so each page shows
        // its own state). Same derivation as before the move.
        $modeFieldForState = self::modeField($schema ?? $c->settingsSchema());
        $modeForState = $modeFieldForState
            ? ($settings[$modeFieldForState['key']] ?? ($modeFieldForState['options'][0]['value'] ?? null))
            : null;
        $stateModeLabel = null;
        if ($modeFieldForState && $modeForState !== null && !in_array($modeForState, self::LIVE_MODES, true)) {
            $stateModeLabel = collect($modeFieldForState['options'] ?? [])
                ->firstWhere('value', $modeForState)['label'] ?? ucfirst($modeForState);
        }
        $credFieldsForState = array_filter($c->settingsSchema(), function (array $field) use ($modeForState) {
            $scope = $field['mode_scoped'] ?? null;

            return !empty($field['encrypted']) && ($scope === null || $scope === $modeForState);
        });
        $credTotalForState = count($credFieldsForState);
        $credMissingForState = count(array_filter(
            $credFieldsForState,
            fn (array $field) => empty($settings[$field['key']])
        ));
        $courierState = [
            'enabled' => ($settings[$key . '_enabled'] ?? '0') === '1',
            'modeLabel' => $stateModeLabel,
            'credentialHint' => $credTotalForState === 0
                ? null
                : ($credMissingForState === 0
                    ? 'Credentials set'
                    : $credMissingForState . ' of ' . $credTotalForState . ' credentials missing'),
        ];
        $schema = $c->settingsSchema();

        // Every encrypted field renders as a stored-secret control: the
        // mask (bullets plus the last four) is all the page carries, and
        // View fetches the value from revealSecret() on click. A value that
        // no longer decrypts (saved under a previous APP_KEY) is flagged so
        // the control can say so and offer Edit instead of View.
        $masked = [];
        $unreadable = [];
        foreach (self::courierEncryptedKeys($c) as $k) {
            if (!empty($settings[$k])) {
                try {
                    $masked[$k] = CourierSecrets::mask(Crypt::decryptString($settings[$k]));
                } catch (DecryptException) {
                    $unreadable[$k] = true;
                }
            }
        }

        // Schema fields split into always-visible ("top") vs. mode-scoped
        // groups (see settingsSchema()'s docblock for the "_mode"-suffixed-key
        // convention).
        $modeField = self::modeField($schema);

        $topFields = [];
        $modeGroups = [];
        foreach ($schema as $field) {
            $scope = $field['mode_scoped'] ?? null;
            if ($scope) {
                $modeGroups[$scope][] = $field;
            } else {
                $topFields[] = $field;
            }
        }

        // Labels come from a cache populated by this page's "Refresh from
        // {courier}" button (see refreshStatuses()) — never a live API call
        // on page load.
        $cachedLabelsRaw = $settings[$key . '_status_labels'] ?? null;
        $cachedLabels = $cachedLabelsRaw ? json_decode($cachedLabelsRaw, true) : [];
        $cachedLabels = is_array($cachedLabels) ? $cachedLabels : [];

        // Owner task (2026-08-08, "SPX status from code to their actual
        // meaning"): a courier MAY expose a static, pre-known vocabulary via
        // statusLabels() (SpxFulfillment does — see its docblock) so the
        // page reads meaningful text even before the admin ever clicks
        // Refresh. Dispatched via method_exists() since it isn't part of
        // CourierFulfillmentInterface (same convention as
        // createShipperAccount() above) — a courier without it (QuadX) is
        // unaffected, falling straight through to the cache-then-ucwords
        // chain exactly as before.
        $builtinLabels = method_exists($c, 'statusLabels') ? $c->statusLabels() : [];

        $labelFor = fn (string $name) => $cachedLabels[$name] ?? $builtinLabels[$name] ?? ucwords(str_replace('_', ' ', $name));

        // Rows in the courier's own reading order, under its own headings
        // when it offers them (QuadX does), one unnamed group otherwise.
        $groups = method_exists($c, 'mappableStatusGroups') ? $c->mappableStatusGroups() : ['' => $c->mappableStatuses()];
        $courierStatusGroups = [];
        $courierStatuses = [];
        foreach ($groups as $heading => $names) {
            foreach ($names as $name) {
                $courierStatusGroups[$heading][$name] = $labelFor($name);
                $courierStatuses[$name] = $courierStatusGroups[$heading][$name];
            }
        }

        // Anything this store's parcels have ACTUALLY reported that the list
        // above does not carry: shown so a new courier status can never
        // strand an order out of sight again (a live QuadX order sat on
        // received_at_pickup_hub with no row to map it by). Recent bookings
        // only, one query, the timeline read once per order.
        $seen = [];
        \App\Models\Order::query()
            ->where('courier_provider', $key)
            ->whereNotNull('courier_meta')
            ->latest('id')
            ->limit(200)
            ->get(['id', 'courier_status', 'courier_meta'])
            ->each(function ($order) use (&$seen) {
                if ($order->courier_status) {
                    $seen[$order->courier_status] = true;
                }
                $meta = json_decode($order->courier_meta, true) ?: [];
                foreach (($meta['timeline'] ?? []) as $event) {
                    if (!empty($event['status'])) {
                        $seen[$event['status']] = true;
                    }
                }
            });
        $unlisted = array_values(array_diff(array_keys($seen), array_keys($courierStatuses)));
        sort($unlisted);
        foreach ($unlisted as $name) {
            $courierStatusGroups['Seen on your orders, not listed above'][$name] = $labelFor($name);
            $courierStatuses[$name] = $courierStatusGroups['Seen on your orders, not listed above'][$name];
        }

        // Smart defaults for the status-mapping table: only applied when this
        // courier's own map is still unconfigured, and only for names that
        // are actually in its own mappableStatuses() — inert data, not a
        // QuadX special case. Display-only pre-selections; nothing is written
        // to the DB here — the admin's first Save is what persists them.
        // A courier may suggest where each row starts (QuadX does); the old
        // five-name table stays as the fallback for one that does not.
        $defaultStatusNames = method_exists($c, 'suggestedStatusMap') ? $c->suggestedStatusMap() : [
            'picked_up'        => 'Shipped',
            'in_transit'       => 'Shipped',
            'out_for_delivery' => 'Shipped',
            'delivered'        => 'Delivered',
            'canceled'         => 'Canceled',
        ];
        // Per ROW, not only when the whole map is empty: a status added to
        // the vocabulary after the merchant saved their map arrives with its
        // suggestion pre-selected instead of blank. Display-only until the
        // merchant's own Save persists it.
        $statusMap = \Extensions\CourierFulfillment\StatusMapper::currentMap($key);
        $bookedName = FulfillmentService::bookedStatus()?->name;
        foreach ($defaultStatusNames as $statusName => $ventaName) {
            if (!array_key_exists($statusName, $courierStatuses) || array_key_exists($statusName, $statusMap)) {
                continue; // not this courier's vocabulary, or the merchant already chose
            }
            $ventaName = $ventaName === '@booked' ? $bookedName : $ventaName;
            $id = $ventaName ? \App\Models\OrderStatus::where('name', $ventaName)->value('id') : null;
            if ($id) {
                $statusMap[$statusName] = ['order_status_id' => $id];
            }
        }

        $orderStatuses = \App\Models\OrderStatus::orderBy('name')->pluck('name', 'id')->toArray();

        return view('courier-fulfillment::settings-courier', [
            'courier'         => $c,
            'webhookUrl'      => $webhookUrl,
            'courierState'    => $courierState,
            'settings'        => $settings,
            'masked'          => $masked,
            'unreadable'      => $unreadable,
            'topFields'       => $topFields,
            'modeGroups'      => $modeGroups,
            'modeFieldKey'    => $modeField['key'] ?? null,
            'initialMode'     => $modeField
                ? ($settings[$modeField['key']] ?? ($modeField['options'][0]['value'] ?? null))
                : null,
            'courierStatuses' => $courierStatuses,
            'courierStatusGroups' => $courierStatusGroups,
            'statusMap'       => $statusMap,
            'orderStatuses'   => $orderStatuses,
            // A courier that issues tracking numbers from a block of its own
            // (LBC) says how much of it is left. Reads this store's data only.
            'seriesStatus'    => method_exists($c, 'trackingNumberSeriesStatus') ? $c->trackingNumberSeriesStatus() : null,
            // A courier that publishes no status list gets no Refresh button.
            'canRefreshStatuses' => !method_exists($c, 'publishesStatusList') || $c->publishesStatusList(),
        ]);
    }

    /** Hub save: the module-level keys ONLY — never any courier's schema keys. */
    public function update(Request $request)
    {
        // fulfillment-tabs-v Task 4: the cancel-status target must be a
        // real order status — an arbitrary id would send every queue
        // "Cancel order" into a silent fallback. FINAL-review fix (F5):
        // and a cancelled-STAGE one, matching the select's own scope -
        // any other stage would cancel the order into a tab that denies
        // it was cancelled.
        $request->validate([
            'settings.cancel_order_status_id' => [
                'nullable',
                'integer',
                \Illuminate\Validation\Rule::exists(PlacementMap::TABLE, 'order_status_id')->where('placement', 'cancelled'),
            ],
            // fulfillment-placement Task 3: each target must not only exist,
            // it must carry the placement that makes it do its job - a
            // booked status placed anywhere but To Handover would book
            // orders straight out of the queue's working tabs, and an
            // unbooked status placed anywhere but To Pack would leave a
            // cancelled booking unbookable.
            'settings.' . FulfillmentService::BOOKED_STATUS_SETTING => [
                'nullable',
                'integer',
                \Illuminate\Validation\Rule::exists(PlacementMap::TABLE, 'order_status_id')
                    ->where('placement', FulfillmentService::BOOKED_PLACEMENT),
            ],
            'settings.' . FulfillmentService::UNBOOKED_STATUS_SETTING => [
                'nullable',
                'integer',
                \Illuminate\Validation\Rule::exists(PlacementMap::TABLE, 'order_status_id')
                    ->where('placement', FulfillmentService::UNBOOKED_PLACEMENT),
            ],
        ]);

        // The poll's switch and schedule ride this same form and land on the
        // scheduled_tasks row the global page and the heartbeat read. Validated
        // and written before the module keys, so a bad interval saves
        // nothing at all.
        ScheduledTaskInput::apply('courier_poll_status', $request->all());

        $data = array_intersect_key(
            $request->input('settings', []),
            array_flip(self::MODULE_KEYS)
        );

        // "Use default" placeholder submitted (empty -> null via
        // ConvertEmptyStringsToNull): unset the stored override entirely so
        // each reader falls back to its own default (cancelOrder() to the
        // status named "Canceled", FulfillmentService::bookedStatus()/
        // unbookedStatus() to their own resolution chains). Never persist an
        // empty/placeholder value.
        $clearable = [
            'cancel_order_status_id',
            FulfillmentService::BOOKED_STATUS_SETTING,
            FulfillmentService::UNBOOKED_STATUS_SETTING,
        ];
        foreach ($clearable as $key) {
            if (array_key_exists($key, $data) && ($data[$key] === null || $data[$key] === '')) {
                Setting::where('group', 'courier')->where('key', $key)->delete();
                unset($data[$key]);
            }
        }

        $this->persist($data, []);

        return back()->with('success', 'Fulfillment settings saved.');
    }

    /**
     * Per-courier save: restricted to the allowlist derived from THAT
     * courier's own schema (plus its status map). Unknown courier key -> 404.
     */
    public function updateCourier(UpdateCourierSettingsRequest $request, string $courier)
    {
        $c = CourierManager::get($courier);
        abort_if(!$c, 404);

        $encryptedKeys = self::courierEncryptedKeys($c);

        $data = array_intersect_key(
            (array) $request->input('settings', []),
            array_flip(self::courierAllowedKeys($c))
        );

        // A secret is cleared only when named in remove_secrets[] (the
        // control's Remove action), never because its field came in blank.
        // A new value typed for the same key in the same save wins.
        $remove = array_values(array_filter(
            array_intersect((array) $request->validated('remove_secrets', []), $encryptedKeys),
            fn (string $key) => !is_string($data[$key] ?? null) || trim($data[$key]) === ''
        ));

        DB::transaction(function () use ($data, $encryptedKeys, $remove) {
            $this->persist($data, $encryptedKeys);

            if ($remove !== []) {
                Setting::where('group', 'courier')->whereIn('key', $remove)->delete();
            }
        });

        return back()->with('success', $c->getName() . ' settings saved.');
    }

    /**
     * One saved secret of this courier, decrypted, for the settings page's
     * View button. The page itself only ever carries the mask.
     *
     * Guarded like the page's own save (the route's permission entry), CSRF
     * protected, rate limited per admin (the 'courier-secret-reveal'
     * limiter), and limited to this courier's encrypted keys by the request.
     * Each view is written to the application log with who looked at which
     * field; the value itself is never logged.
     */
    public function revealSecret(RevealCourierSecretRequest $request, string $courier): JsonResponse
    {
        $c = CourierManager::get($courier);
        abort_if(!$c, 404);

        $key = (string) $request->validated('key');
        $stored = Setting::where('group', 'courier')->where('key', $key)->value('value');

        if ($stored === null || $stored === '') {
            return $this->secretResponse(false, 'No value is saved for this field.', null, 404);
        }

        $context = [
            'courier' => $c->getKey(),
            'field' => $key,
            'user_id' => $request->user()?->id,
            'ip' => $request->ip(),
        ];

        try {
            $value = Crypt::decryptString($stored);
        } catch (DecryptException) {
            Log::warning('Courier secret could not be decrypted for viewing.', $context);

            return $this->secretResponse(false, 'The saved value can\'t be read. Enter it again.', ['reason' => 'unreadable'], 422);
        }

        Log::info('Courier secret viewed.', $context);

        return $this->secretResponse(true, 'Saved value.', ['value' => $value]);
    }

    private function secretResponse(bool $success, string $message, ?array $data, int $status = 200): JsonResponse
    {
        return response()
            ->json(['success' => $success, 'message' => $message, 'data' => $data], $status)
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Shared persistence: encrypt the given keys (a blank submission keeps
     * the stored secret), JSON-encode array values, upsert into group
     * 'courier'. $data must already be allowlist-filtered by the caller.
     */
    private function persist(array $data, array $encryptedKeys): void
    {
        foreach ($data as $key => $value) {
            if (in_array($key, $encryptedKeys, true)) {
                $value = is_string($value) ? trim($value) : '';
                if ($value === '') {
                    continue; // never overwrite a stored secret with blank
                }
                $value = Crypt::encryptString($value);
            }
            if (is_array($value)) {
                $value = json_encode($value);
            }
            Setting::updateOrCreate(
                ['group' => 'courier', 'key' => $key],
                ['value' => $value]
            );
        }
    }

    /**
     * Pull the live status list from the given courier and cache it as its
     * own admin-facing labels used by show() (and by the queue view's
     * status humanization). Explicit per-courier admin action only — never
     * called on page load. Delegates the actual API call to the courier
     * itself (CourierFulfillmentInterface::refreshStatusLabels()) — this
     * controller never talks to a courier's client directly.
     */
    public function refreshStatuses(string $courier)
    {
        $c = CourierManager::get($courier);
        if (!$c) {
            return back()->with('error', 'Courier not registered.');
        }

        $res = $c->refreshStatusLabels();
        if (!($res['ok'] ?? false)) {
            return back()->with('error', $res['error'] ?? 'Refresh failed: unknown error');
        }

        Setting::updateOrCreate(
            ['group' => 'courier', 'key' => $c->getKey() . '_status_labels'],
            ['value' => json_encode($res['labels'] ?? [])]
        );

        return back()->with('success', $c->getName() . ' status list refreshed.');
    }

    /**
     * Task T4: "Create shipper account" — dispatches to a courier's own
     * createShipperAccount() (SPX's 3.1 Create Account) IF it has one.
     * Not part of CourierFulfillmentInterface (no other courier has an
     * equivalent concept — see SpxFulfillment::createShipperAccount()'s
     * docblock for why it lives there instead), so this is a
     * method_exists() dispatch rather than an interface call: a future
     * courier can opt into the same button/route by adding the same method,
     * without any change here. Unknown courier key -> 404, same as every
     * other per-courier route in this controller.
     */
    public function createShipperAccount(string $courier)
    {
        $c = CourierManager::get($courier);
        abort_if(!$c, 404);

        if (!method_exists($c, 'createShipperAccount')) {
            return back()->with('error', $c->getName() . ' does not support creating a shipper account.');
        }

        $result = $c->createShipperAccount();
        if (!($result['ok'] ?? false)) {
            return back()->with('error', $result['error'] ?? 'Account creation failed.');
        }

        return back()->with('success', $result['message'] ?? ($c->getName() . ' shipper account created.'));
    }

    /**
     * Verify the given courier's saved credentials by delegating to its own
     * CourierFulfillmentInterface::testConnection() — this controller never
     * talks to a courier's client directly.
     */
    public function testConnection(string $courier)
    {
        $c = CourierManager::get($courier);
        if (!$c) {
            return response()->json(['ok' => false, 'message' => 'Courier not registered.']);
        }

        return response()->json($c->testConnection());
    }
}
