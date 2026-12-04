<?php

namespace App\Actions\Customer;

use App\Exceptions\CustomerHasActiveOrdersException;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;

class DeleteCustomer
{
    /**
     * @throws CustomerHasActiveOrdersException
     */
    public function handle(Customer $customer): void
    {
        DB::transaction(function () use ($customer): void {
            // The exclusive lock conflicts with the shared lock taken by CreateOrder,
            // so no order can slip in between the check and the delete.
            $locked = Customer::query()->whereKey($customer->getKey())->lockForUpdate()->firstOrFail();

            // The active-order rule is enforced by the model's deleting hook.
            $locked->delete();
        }, attempts: 3);
    }
}
