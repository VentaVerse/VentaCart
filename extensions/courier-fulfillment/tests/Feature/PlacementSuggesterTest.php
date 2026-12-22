<?php

namespace Tests\Feature\CourierFulfillment;

use Extensions\CourierFulfillment\PlacementSuggester;
use App\Services\ExtensionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Processed" means the order is packed and waiting for the courier, so it is
 * suggested for To Handover, the column a booked order moves to.
 */
class PlacementSuggesterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(ExtensionManager::class)->install('courier-fulfillment');
        app(ExtensionManager::class)->bootEnabled();
    }

    public function test_processed_is_suggested_for_to_handover(): void
    {
        $this->assertSame('to_handover', PlacementSuggester::suggest('Processed'));
        $this->assertSame('to_handover', PlacementSuggester::suggest(' processed '));
    }

    public function test_processing_stays_under_to_pack(): void
    {
        $this->assertSame('to_pack', PlacementSuggester::suggest('Processing'));
        $this->assertSame('to_pack', PlacementSuggester::suggest('Payment Received'));
    }

    public function test_an_unknown_name_gets_no_suggestion(): void
    {
        $this->assertNull(PlacementSuggester::suggest('Awaiting Courier Call'));
    }
}
