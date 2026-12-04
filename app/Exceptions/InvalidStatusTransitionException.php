<?php

namespace App\Exceptions;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class InvalidStatusTransitionException extends RuntimeException
{
    public function __construct(
        public readonly Order $order,
        public readonly OrderStatus $target,
    ) {
        parent::__construct("Order status cannot change from {$order->status->value} to {$target->value}.");
    }

    /** @return array<string, mixed> */
    public function context(): array
    {
        return [
            'order_id' => $this->order->getKey(),
            'from' => $this->order->status->value,
            'to' => $this->target->value,
        ];
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'allowed_transitions' => array_column($this->order->status->allowedTransitions(), 'value'),
        ], 409);
    }
}
