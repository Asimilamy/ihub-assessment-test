<?php

namespace Database\Seeders;

use App\Actions\Order\ChangeOrderStatus;
use App\Actions\Order\CreateOrder;
use App\Enums\OrderStatus;
use App\Models\Customer;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Sample data is built through the Actions, so it obeys the same rules as the API.
     */
    public function run(CreateOrder $createOrder, ChangeOrderStatus $changeOrderStatus): void
    {
        $paths = [
            [],
            [OrderStatus::Processing],
            [OrderStatus::Processing, OrderStatus::Completed],
            [OrderStatus::Cancelled],
        ];

        $products = ['Keyboard' => 350000, 'Mouse' => 150000, 'Monitor' => 2100000, 'USB Hub' => 125000];

        Customer::factory()->count(5)->create()->each(
            function (Customer $customer) use ($createOrder, $changeOrderStatus, $paths, $products): void {
                foreach ($paths as $path) {
                    $name = array_rand($products);

                    $order = $createOrder->handle($customer->id, [
                        ['product_name' => $name, 'quantity' => random_int(1, 5), 'price' => $products[$name]],
                    ]);

                    foreach ($path as $status) {
                        $order = $changeOrderStatus->handle($order, $status);
                    }
                }
            },
        );

        // A customer without orders, handy for trying out deletion.
        Customer::factory()->create(['name' => 'Customer Without Orders', 'email' => 'no-orders@example.com']);
    }
}
