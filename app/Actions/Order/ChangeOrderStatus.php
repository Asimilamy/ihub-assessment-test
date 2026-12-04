<?php

namespace App\Actions\Order;

use App\Enums\OrderStatus;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

class ChangeOrderStatus
{
    /**
     * @throws InvalidStatusTransitionException
     */
    public function handle(Order $order, OrderStatus $target): Order
    {
        return DB::transaction(function () use ($order, $target): Order {
            // Validate against the locked row, not the possibly stale model passed in.
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo($target)) {
                throw new InvalidStatusTransitionException($locked, $target);
            }

            $locked->update(['status' => $target]);

            return $locked->load(['customer', 'items']);
        }, attempts: 3);
    }
}
