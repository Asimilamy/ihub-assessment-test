<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderStatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The allowed pairs are spelled out here on purpose, independently of the enum.
     */
    public static function transitions(): array
    {
        $allowed = ['pending>processing', 'pending>cancelled', 'processing>completed', 'processing>cancelled'];
        $cases = [];

        foreach (OrderStatus::cases() as $from) {
            foreach (OrderStatus::cases() as $to) {
                $key = "{$from->value}>{$to->value}";
                $cases[$key] = [$from, $to, in_array($key, $allowed, true)];
            }
        }

        return $cases;
    }

    #[DataProvider('transitions')]
    public function test_status_transition_rules(OrderStatus $from, OrderStatus $to, bool $allowed): void
    {
        $order = Order::factory()->status($from)->create();

        $response = $this->patchJson("/api/orders/{$order->id}/status", ['status' => $to->value]);

        $allowed ? $response->assertOk() : $response->assertConflict();
        $this->assertSame($allowed ? $to : $from, $order->refresh()->status);
    }

    public function test_unknown_status_is_rejected(): void
    {
        $order = Order::factory()->create();

        $this->patchJson("/api/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }
}
