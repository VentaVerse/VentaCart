<?php

namespace Tests\Feature\Notifications;

use App\Jobs\SendOrderStatusNotification;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Setting;
use App\Models\Store;
use App\Services\ExtensionManager;
use App\Services\OrderStatusChanger;
use App\Support\NotifyChoice;
use App\Support\Queue\SendRightAway;
use Database\Seeders\EmailTemplateSeeder;
use Extensions\SmsUnisms\SmsTemplate;
use Extensions\SmsUnisms\UniSms;
use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ResetsNotificationChannels;
use Tests\TestCase;

/**
 * A status change tells the customer as soon as the work that caused it has
 * finished, without waiting for a queue worker or the per-minute scheduled
 * task. Only a try that fails or is told to wait is left to the queue.
 *
 * These tests run on the database queue the stores use; the rest of the
 * suite runs on the sync queue, where a dispatch never reaches a table.
 */
class SendRightAwayTest extends TestCase
{
    use RefreshDatabase;
    use ResetsNotificationChannels;

    private OrderStatus $packing;

    private OrderStatus $shipped;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database']);
        $this->seed(EmailTemplateSeeder::class);
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
        $this->apiKey('erp-test-token');
        $this->packing = OrderStatus::create(['store_id' => 1, 'name' => 'Packing', 'sort_order' => 1]);
        $this->shipped = OrderStatus::create(['store_id' => 1, 'name' => 'Shipped', 'sort_order' => 2]);
        $this->emailAutomaticallyOn($this->shipped->id);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        $this->resetNotificationChannels();
        parent::tearDown();
    }

    private function order(): Order
    {
        return Order::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.com', 'phone' => '+639170000001',
            'order_status_id' => $this->packing->id,
        ]);
    }

    private function ship(Order $order): void
    {
        OrderStatusChanger::apply($order, $this->shipped->id, null, NotifyChoice::follow());
    }

    private function queued(): int
    {
        return DB::table('jobs')->count();
    }

    /** Run what the per-minute scheduled task runs, a while later. */
    private function drainLater(int $seconds = 61): void
    {
        $this->travel($seconds)->seconds();
        $this->artisan('queue:drain')->assertExitCode(0);
    }

    public function test_a_status_change_over_the_api_emails_right_after_the_request(): void
    {
        $order = $this->order();

        $this->withToken('erp-test-token')
            ->putJson('/api/v1/orders/' . $order->id . '/status', ['status_id' => $this->shipped->id])
            ->assertOk();

        Mail::assertSentCount(1);
        $this->assertSame(0, $this->queued(), 'Sent without the queue being worked.');
        $this->assertTrue($order->histories()->latest('id')->first()->notifications['email']['sent']);
    }

    public function test_the_message_is_queued_first_and_taken_back_when_the_work_ends(): void
    {
        $this->freezeTime();
        $this->ship($this->order());

        Mail::assertNothingSent();
        $row = DB::table('jobs')->sole();
        $this->assertSame(now()->getTimestamp() + SendRightAway::SAFETY_DELAY_SECONDS, (int) $row->available_at, 'Held back long enough for the first try to take it.');

        app(SendRightAway::class)->run();

        Mail::assertSentCount(1);
        $this->assertSame(0, $this->queued());

        $this->drainLater();
        Mail::assertSentCount(1);
    }

    public function test_the_queue_sends_it_if_the_first_try_never_happens(): void
    {
        $this->ship($this->order());
        Mail::assertNothingSent();

        // The process ends without trying it (killed, or out of time).
        $this->drainLater();

        Mail::assertSentCount(1);
        $this->assertSame(0, $this->queued());
    }

    public function test_a_message_a_worker_already_has_is_not_sent_twice(): void
    {
        $this->ship($this->order());
        DB::table('jobs')->update(['reserved_at' => now()->getTimestamp(), 'attempts' => 1]);

        app(SendRightAway::class)->run();

        Mail::assertNothingSent();
        $this->assertSame(1, $this->queued(), 'Left to the worker that reserved it.');
    }

    public function test_a_change_that_rolls_back_sends_nothing(): void
    {
        $order = $this->order();

        try {
            DB::transaction(function () use ($order) {
                $this->ship($order);

                throw new \RuntimeException('Something later in the same change failed.');
            });
        } catch (\RuntimeException) {
        }

        app(SendRightAway::class)->run();
        $this->drainLater();

        Mail::assertNothingSent();
        $this->assertSame(0, $this->queued());
    }

    public function test_a_command_sends_when_it_ends(): void
    {
        $order = $this->order();
        $shippedId = $this->shipped->id;
        Artisan::registerCommand(new ClosureCommand('demo:ship-order', function () use ($order, $shippedId) {
            OrderStatusChanger::apply($order, $shippedId, null, NotifyChoice::follow());
        }));

        // What the artisan script does: handle the command, then terminate.
        Artisan::call('demo:ship-order');
        Mail::assertNothingSent();
        $this->app->terminate();

        Mail::assertSentCount(1);
        $this->assertSame(0, $this->queued());
    }

    public function test_a_queued_job_sends_when_it_ends(): void
    {
        $orderId = $this->order()->id;
        $shippedId = $this->shipped->id;
        dispatch(function () use ($orderId, $shippedId) {
            OrderStatusChanger::apply(Order::findOrFail($orderId), $shippedId, null, NotifyChoice::follow());
        });

        $this->artisan('queue:drain')->assertExitCode(0);

        Mail::assertSentCount(1);
        $this->assertSame(0, $this->queued(), 'Sent at the end of that job, not left for the next run.');
    }

    public function test_a_throttled_text_is_queued_with_its_delay_and_sent_once_later(): void
    {
        $this->freezeTime();
        app(ExtensionManager::class)->install('sms-unisms');
        app(ExtensionManager::class)->bootEnabled();
        Setting::updateOrCreate(['group' => 'sms', 'key' => UniSms::KEY_ENABLED], ['value' => '1']);
        Setting::updateOrCreate(['group' => 'sms', 'key' => UniSms::KEY_API], ['value' => Crypt::encryptString('test-key')]);
        Setting::updateOrCreate(['group' => 'sms', 'key' => UniSms::KEY_SENDER], ['value' => 'DEMO']);
        SmsTemplate::create(['order_status_id' => $this->shipped->id, 'title' => 'Shipped', 'message' => UniSms::DEFAULT_TEMPLATE]);
        $answers = [Http::response(['message' => 'Too many requests'], 429), Http::response(['data' => ['reference_id' => 'msg_1']], 200)];
        Http::fake(['*' => function () use (&$answers) {
            return array_shift($answers);
        }]);
        $order = $this->order();

        $this->ship($order);
        app(SendRightAway::class)->run();

        Mail::assertSentCount(1);
        Http::assertSentCount(1);
        $history = $order->histories()->latest('id')->first();
        $this->assertArrayNotHasKey('sms', $history->notifications ?? [], 'Nothing is recorded until the text is really sent or refused.');
        $retry = DB::table('jobs')->sole();
        $this->assertSame(SendOrderStatusNotification::class, json_decode($retry->payload)->displayName);
        $this->assertSame(now()->getTimestamp() + UniSms::SECONDS_PER_REQUEST, (int) $retry->available_at);

        $this->drainLater(UniSms::SECONDS_PER_REQUEST + 1);
        $this->drainLater();

        Http::assertSentCount(2);
        Mail::assertSentCount(1);
        $this->assertTrue($history->fresh()->notifications['sms']['sent']);
        $this->assertSame(0, $this->queued());
    }

    public function test_a_text_held_by_the_rate_limiter_waits_on_the_queue(): void
    {
        $this->freezeTime();
        app(ExtensionManager::class)->install('sms-unisms');
        app(ExtensionManager::class)->bootEnabled();
        Setting::updateOrCreate(['group' => 'sms', 'key' => UniSms::KEY_ENABLED], ['value' => '1']);
        Setting::updateOrCreate(['group' => 'sms', 'key' => UniSms::KEY_API], ['value' => Crypt::encryptString('test-key')]);
        Setting::updateOrCreate(['group' => 'sms', 'key' => UniSms::KEY_SENDER], ['value' => 'DEMO']);
        SmsTemplate::create(['order_status_id' => $this->shipped->id, 'title' => 'Shipped', 'message' => UniSms::DEFAULT_TEMPLATE]);
        Http::fake(['*' => Http::response(['data' => ['reference_id' => 'msg_1']], 200)]);

        // Two orders shipped in one piece of work: the gateway allows one
        // text every two seconds, so the second waits its turn on the queue.
        $this->ship($this->order());
        $this->ship($this->order());
        app(SendRightAway::class)->run();

        Http::assertSentCount(1);
        $retry = DB::table('jobs')->sole();
        $this->assertGreaterThan(now()->getTimestamp(), (int) $retry->available_at);

        $this->drainLater((int) $retry->available_at - now()->getTimestamp());

        Http::assertSentCount(2);
        $this->assertSame(0, $this->queued());
    }
}
