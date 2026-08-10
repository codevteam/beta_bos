<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Api\V1\Concerns\SerializesOrders;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    use SerializesOrders;

    public function __construct(private readonly OrderService $orders) {}

    public function index(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->with(['items', 'payment'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest('id')
            ->get();

        return response()->json([
            'orders' => $orders->map(fn (Order $order): array => $this->serializeOrder($order))->values(),
        ]);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json([
            'order' => $this->serializeOrder($order->load(['items', 'payment'])),
        ]);
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        $order = $this->orders->cancel($order, $request);

        return response()->json([
            'order' => $this->serializeOrder($order->load(['items', 'payment'])),
        ]);
    }
}
