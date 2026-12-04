<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\CustomerHasActiveOrdersException;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerDeletionTest extends TestCase
{
    use RefreshDatabase;

    public static function activeStatuses(): array
    {
        return ['pending' => [OrderStatus::Pending], 'processing' => [OrderStatus::Processing]];
    }

    #[DataProvider('activeStatuses')]
    public function test_a_customer_with_an_active_order_cannot_be_deleted(OrderStatus $status): void
    {
        $order = Order::factory()->status($status)->create();

        $this->deleteJson("/api/customers/{$order->customer_id}")
            ->assertConflict()
            ->assertJsonPath('message', 'Customer cannot be deleted while they still have pending or processing orders.');

        $this->assertNotSoftDeleted('customers', ['id' => $order->customer_id]);
    }

    #[DataProvider('activeStatuses')]
    public function test_force_delete_is_blocked_as_well(OrderStatus $status): void
    {
        $customer = Order::factory()->status($status)->create()->customer()->firstOrFail();

        $this->expectException(CustomerHasActiveOrdersException::class);

        $customer->forceDelete();
    }

    public function test_a_customer_with_only_final_orders_is_soft_deleted_and_history_stays_readable(): void
    {
        $customer = Customer::factory()->create();
        $completed = Order::factory()->for($customer)->status(OrderStatus::Completed)->create();
        Order::factory()->for($customer)->status(OrderStatus::Cancelled)->create();

        $this->deleteJson("/api/customers/{$customer->id}")->assertNoContent();

        $this->assertSoftDeleted($customer);
        $this->getJson("/api/orders/{$completed->id}")->assertOk()->assertJsonPath('data.customer.id', $customer->id);
    }
}
