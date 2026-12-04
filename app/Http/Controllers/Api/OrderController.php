<?php

namespace App\Http\Controllers\Api;

use App\Actions\Order\ChangeOrderStatus;
use App\Actions\Order\CreateOrder;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListOrdersRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrderController extends Controller
{
    public function index(ListOrdersRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $orders = Order::query()
            ->with('customer')
            ->withCount('items')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['customer_id'] ?? null, fn ($query, $id) => $query->where('customer_id', $id))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    public function store(StoreOrderRequest $request, CreateOrder $createOrder): JsonResponse
    {
        $order = $createOrder->handle(
            $request->integer('customer_id'),
            $request->validated('items'),
        );

        return (new OrderResource($order))->response()->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($order->load(['customer', 'items']));
    }

    public function updateStatus(
        UpdateOrderStatusRequest $request,
        Order $order,
        ChangeOrderStatus $changeOrderStatus,
    ): OrderResource {
        return new OrderResource(
            $changeOrderStatus->handle($order, $request->enum('status', OrderStatus::class)),
        );
    }
}
