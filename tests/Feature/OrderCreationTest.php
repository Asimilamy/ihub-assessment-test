<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class OrderCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_total_is_calculated_on_the_server_and_client_values_are_ignored(): void
    {
        $customer = Customer::factory()->create();

        $response = $this->postJson('/api/orders', [
            'customer_id' => $customer->id,
            'total_amount' => 1,
            'status' => 'completed',
            'items' => [
                ['product_name' => 'Keyboard', 'quantity' => 2, 'price' => '350000.10', 'subtotal' => 1],
                ['product_name' => 'Cable', 'quantity' => 3, 'price' => 0.2],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total_amount', '700000.80')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonCount(2, 'data.items');

        $this->assertDatabaseHas('orders', ['total_amount' => '700000.80', 'status' => 'pending']);
    }

    public static function invalidPayloads(): array
    {
        $item = ['product_name' => 'Keyboard', 'quantity' => 1, 'price' => 1000];

        return [
            'no items' => [['items' => []], 'items'],
            'zero quantity' => [['items' => [[...$item, 'quantity' => 0]]], 'items.0.quantity'],
            'fractional quantity' => [['items' => [[...$item, 'quantity' => 1.5]]], 'items.0.quantity'],
            'zero price' => [['items' => [[...$item, 'price' => 0]]], 'items.0.price'],
            'negative price' => [['items' => [[...$item, 'price' => -1]]], 'items.0.price'],
            'too many decimals' => [['items' => [[...$item, 'price' => '10.005']]], 'items.0.price'],
            'missing product name' => [['items' => [[...$item, 'product_name' => '']]], 'items.0.product_name'],
        ];
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_orders_are_rejected(array $override, string $errorKey): void
    {
        $customer = Customer::factory()->create();

        $this->postJson('/api/orders', ['customer_id' => $customer->id, ...$override])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorKey);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_orders_cannot_be_created_for_a_missing_or_deleted_customer(): void
    {
        $deleted = Customer::factory()->create();
        $deleted->delete();

        foreach ([999999, $deleted->id] as $customerId) {
            $this->postJson('/api/orders', [
                'customer_id' => $customerId,
                'items' => [['product_name' => 'Keyboard', 'quantity' => 1, 'price' => 1000]],
            ])->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        }

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_nothing_is_saved_when_an_item_fails_to_persist(): void
    {
        $customer = Customer::factory()->create();

        OrderItem::creating(function (OrderItem $item): void {
            if ($item->product_name === 'Broken') {
                throw new RuntimeException('Simulated failure');
            }
        });

        $this->postJson('/api/orders', [
            'customer_id' => $customer->id,
            'items' => [
                ['product_name' => 'Keyboard', 'quantity' => 1, 'price' => 1000],
                ['product_name' => 'Broken', 'quantity' => 1, 'price' => 1000],
            ],
        ])->assertServerError();

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }

    public function test_order_list_does_not_have_an_n_plus_one_problem(): void
    {
        Order::factory()->count(10)->create();

        DB::enableQueryLog();
        $this->getJson('/api/orders')->assertOk()->assertJsonCount(10, 'data');

        // pagination count, orders with items count, customers
        $this->assertCount(3, DB::getQueryLog());
    }
}
