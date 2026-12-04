<?php

namespace App\Http\Controllers\Api;

use App\Actions\Customer\DeleteCustomer;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return CustomerResource::collection(
            Customer::query()->withCount('orders')->latest('id')->paginate(15),
        );
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $customer = $this->rejectDuplicateEmail(fn () => Customer::create($request->validated()));

        return (new CustomerResource($customer))->response()->setStatusCode(201);
    }

    public function show(Customer $customer): CustomerResource
    {
        return new CustomerResource($customer->loadCount('orders'));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): CustomerResource
    {
        $this->rejectDuplicateEmail(fn () => $customer->update($request->validated()));

        return new CustomerResource($customer);
    }

    public function destroy(Customer $customer, DeleteCustomer $deleteCustomer): Response
    {
        $deleteCustomer->handle($customer);

        return response()->noContent();
    }

    /**
     * Two concurrent requests can both pass the unique rule. The unique index stops the second
     * write, which is reported as the same validation error instead of a server error.
     */
    private function rejectDuplicateEmail(Closure $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'The email has already been taken.']);
        }
    }
}
