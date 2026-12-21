<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Models\Webhook;
use App\Services\Webhooks\WebhookSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Settings > API, Webhooks tab: adding, testing, turning on and off and
 * deleting the addresses the store tells about order events. Every write is
 * super admin only (config/admin-permissions.php), as with API keys.
 */
class WebhookController extends Controller
{
    /** Add a webhook and show its signing secret once. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2000', 'url:http,https'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', Rule::in(array_keys(Webhook::EVENTS))],
        ], [
            'url.url' => 'Enter a full address starting with http:// or https://.',
            'events.required' => 'Choose at least one event for this webhook.',
            'events.min' => 'Choose at least one event for this webhook.',
        ]);

        $secret = Webhook::newSecret();
        Webhook::create([
            'url' => $data['url'],
            'events' => Webhook::cleanEvents($data['events']),
            'secret' => $secret,
            'is_active' => true,
        ]);

        return $this->tab()
            ->with('new_webhook_secret', $secret)
            ->with('new_webhook_line', 'Webhook added.');
    }

    /** Send the ping message now, through the same queue and tries as any other. */
    public function test(Webhook $webhook): RedirectResponse
    {
        if (! $webhook->is_active) {
            return $this->tab()->with('error', 'Turn this webhook on before sending a test.');
        }

        WebhookSender::ping($webhook);

        return $this->tab()->with('success', 'Test message sent. Its result shows in the Log tab.');
    }

    /** A new signing secret, shown once. The old one stops signing at once. */
    public function rotate(Webhook $webhook): RedirectResponse
    {
        $secret = Webhook::newSecret();
        $webhook->update(['secret' => $secret]);

        return $this->tab()
            ->with('new_webhook_secret', $secret)
            ->with('new_webhook_line', 'New secret made.');
    }

    public function toggle(Webhook $webhook): RedirectResponse
    {
        $webhook->update(['is_active' => ! $webhook->is_active]);

        return $this->tab()->with('success', $webhook->is_active ? 'Webhook turned on.' : 'Webhook turned off. It gets no messages until it is turned on.');
    }

    public function destroy(Webhook $webhook): RedirectResponse
    {
        $webhook->delete();

        return $this->tab()->with('success', 'Webhook deleted.');
    }

    private function tab(): RedirectResponse
    {
        return redirect()->route('admin.settings.section', ['section' => 'api', 'tab' => 'webhooks']);
    }
}
