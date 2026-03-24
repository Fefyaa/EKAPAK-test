<?php

namespace App\Http\Controllers\Api\V1;

use App\DTO\CreateOrderDTO;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateOrderRequest;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = Order::query()
            ->with(['customer', 'items.product'])
            ->when($request->filled('status'), fn ($q) => $q->byStatus($request->input('status')))
            ->when($request->filled('customer_id'), fn ($q) => $q->byCustomer((int) $request->input('customer_id')))
            ->inDateRange($request->input('date_from'), $request->input('date_to'))
            ->latest()
            ->paginate(15);

        return OrderResource::collection($orders);
    }

    public function store(CreateOrderRequest $request): JsonResponse
    {
        $dto = CreateOrderDTO::fromArray($request->validated());

        $order = $this->orderService->createOrder($dto);

        return (new OrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        $order->load(['customer', 'items.product']);

        return new OrderResource($order);
    }

    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): OrderResource
    {
        $newStatus = OrderStatus::from($request->validated('status'));

        $order = $this->orderService->changeStatus($order, $newStatus);
        $order->load(['customer', 'items.product']);

        return new OrderResource($order);
    }
}
