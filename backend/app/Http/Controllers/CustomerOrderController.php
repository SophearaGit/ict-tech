<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\PaymentInstructions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if (! $request->user()) {
            return response()->json(['ok' => false, 'error' => 'Please sign in.'], 401);
        }

        $orders = $request->user()->orders()
            ->with('items')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        // `payment` is only filled for a bank-transfer order that is still waiting to be paid.
        return response()->json($orders->map(fn (Order $order) => $order->toSummary() + ['payment' => PaymentInstructions::for($order)])->all());
    }
}
