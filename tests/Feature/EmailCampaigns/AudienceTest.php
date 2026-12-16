<?php

namespace Tests\Feature\EmailCampaigns;

use Extensions\EmailCampaigns\Services\CampaignRecipients;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Who each To choice reaches. Only "All newsletter subscribers" asks about the newsletter. */
class AudienceTest extends TestCase
{
    use BuildsEmailData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootEmail();
    }

    private function emails(string $audience, ?array $params = null): array
    {
        return CampaignRecipients::for($this->send($audience, $params))->pluck('email')->all();
    }

    public function test_a_customer_who_said_no_to_the_newsletter_gets_all_customers_but_not_subscribers(): void
    {
        $this->customer('yes@example.com');
        $this->customer('no@example.com', false);

        $this->assertEqualsCanonicalizing(['yes@example.com', 'no@example.com'], $this->emails('all'));
        $this->assertSame(['yes@example.com'], $this->emails('subscribers'));
    }

    public function test_a_customer_group_ignores_the_newsletter_answer(): void
    {
        $wholesale = $this->group('Wholesale');
        $this->customer('member@example.com', false, ['customer_group_id' => $wholesale->id]);
        $this->customer('other@example.com');

        $this->assertSame(['member@example.com'], $this->emails('group', ['group_id' => $wholesale->id]));
    }

    public function test_picked_customers_ignore_the_newsletter_answer(): void
    {
        $picked = $this->customer('picked@example.com', false);
        $this->customer('left@example.com');

        $this->assertSame(['picked@example.com'], $this->emails('selected', ['customer_ids' => [$picked->id]]));
    }

    public function test_products_reach_each_buyer_once_and_only_for_placed_orders(): void
    {
        $phone = $this->product('DEMO-001');
        $case = $this->product('DEMO-002');
        $other = $this->product('DEMO-003');

        $twice = $this->customer('twice@example.com', false);
        $this->order($twice, [$phone]);
        $this->order($twice, [$phone, $case]);
        $this->order($this->customer('case@example.com'), [$case]);
        $this->order($this->customer('abandoned@example.com'), [$phone], placed: false);
        $this->order($this->customer('other@example.com'), [$other]);

        $this->assertEqualsCanonicalizing(
            ['twice@example.com', 'case@example.com'],
            $this->emails('products', ['product_ids' => [$phone->id, $case->id]]),
        );
    }

    public function test_disabled_accounts_and_empty_addresses_are_skipped_by_every_choice(): void
    {
        $this->customer('ok@example.com');
        $this->customer('off@example.com', true, ['enabled' => false]);
        $this->customer('', true);

        $this->assertSame(['ok@example.com'], $this->emails('all'));
        $this->assertSame(['ok@example.com'], $this->emails('subscribers'));
    }
}
