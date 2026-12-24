<?php

namespace Tests\Unit;

use App\Models\DeliveryConfig;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DeliveryConfigPauseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-24 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_manual_pause_expires_at_its_optional_end_time(): void
    {
        $config = new DeliveryConfig(['manual_pause' => true]);

        $this->assertSame('manual', $config->pauseStatus());
        $this->assertTrue($config->isOrderingPaused());

        $config->manual_pause_until = Carbon::parse('2026-12-24 12:01:00');
        $this->assertSame('manual', $config->pauseStatus());

        $config->manual_pause_until = Carbon::parse('2026-12-24 11:59:00');
        $this->assertSame('open', $config->pauseStatus());
    }

    public function test_scheduled_pause_activates_and_ends_at_its_configured_times(): void
    {
        $config = new DeliveryConfig([
            'scheduled_pause_starts_at' => Carbon::parse('2026-12-24 12:00:00'),
            'scheduled_pause_ends_at' => Carbon::parse('2026-12-24 13:00:00'),
        ]);

        $this->assertSame('scheduled', $config->pauseStatus());
        $this->assertTrue($config->isOrderingPaused());

        Carbon::setTestNow(Carbon::parse('2026-12-24 13:00:00'));
        $this->assertSame('open', $config->pauseStatus());
        $this->assertFalse($config->isOrderingPaused());
    }

    public function test_ordering_remains_open_before_a_scheduled_pause_starts(): void
    {
        $config = new DeliveryConfig([
            'scheduled_pause_starts_at' => Carbon::parse('2026-12-24 12:01:00'),
            'scheduled_pause_ends_at' => Carbon::parse('2026-12-24 13:00:00'),
        ]);

        $this->assertSame('open', $config->pauseStatus());
    }

    public function test_pickup_only_orders_are_allowed_only_during_an_enabled_pause(): void
    {
        $config = new DeliveryConfig([
            'manual_pause' => true,
            'pickup_only_during_pause' => true,
        ]);

        $this->assertTrue($config->allowsPickupOnlyOrders());

        $config->pickup_only_during_pause = false;
        $this->assertFalse($config->allowsPickupOnlyOrders());

        $config->manual_pause = false;
        $config->pickup_only_during_pause = true;
        $this->assertFalse($config->allowsPickupOnlyOrders());
    }
}
