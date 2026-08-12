<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Concerns\SerializesOrders;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerOrderController extends Controller
{
    use SerializesOrders;

    public function index(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->with(['items', 'payment'])
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->get();

        return response()->json([
            'orders' => $orders->map(fn (Order $order): array => $this->serializeOrder($order))->values(),
        ]);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        if ($order->user_id !== $request->user()->id) {
            abort(404);
        }

        return response()->json([
            'order' => $this->serializeOrder($order->load(['items', 'payment'])),
        ]);
    }
}
