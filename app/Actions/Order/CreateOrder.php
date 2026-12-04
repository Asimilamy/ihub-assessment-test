<?php

namespace App\Actions\Order;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateOrder
{
    /**
     * @param int $customerId
     * @param list<array{product_name: string, quantity: int|string, price: int|float|string}> $items
     *
     * @return Order
     */
    public function handle(int $customerId, array $items): Order
    {
        return DB::transaction(function () use ($customerId, $items): Order {
            // Re-checked under a shared lock: the customer may have been deleted after validation.
            $customer = Customer::query()->whereKey($customerId)->sharedLock()->first();

            if ($customer === null) {
                throw ValidationException::withMessages(['customer_id' => 'The selected customer does not exist.']);
            }

            $totalInCents = 0;
            $rows = [];

            foreach ($items as $item) {
                // Money is summed in integer cents to avoid floating point drift.
                $priceInCents = (int) round((float) $item['price'] * 100);
                $quantity = (int) $item['quantity'];
                $totalInCents += $priceInCents * $quantity;

                $rows[] = [
                    'product_name' => $item['product_name'],
                    'quantity' => $quantity,
                    'price' => $this->toDecimal($priceInCents),
                ];
            }

            $order = $customer->orders()->create([
                'status' => OrderStatus::Pending,
                'total_amount' => $this->toDecimal($totalInCents),
            ]);

            $order->items()->createMany($rows);

            return $order->load(['customer', 'items']);
        }, attempts: 3);
    }

    /**
     * @param int $cents
     *
     * @return string
     */
    private function toDecimal(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
