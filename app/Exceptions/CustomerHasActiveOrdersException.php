<?php

namespace App\Exceptions;

use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class CustomerHasActiveOrdersException extends RuntimeException
{
    public function __construct(public readonly Customer $customer)
    {
        parent::__construct('Customer cannot be deleted while they still have pending or processing orders.');
    }

    /** @return array<string, mixed> */
    public function context(): array
    {
        return ['customer_id' => $this->customer->getKey()];
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
