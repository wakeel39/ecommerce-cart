<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(
        private CartService $cart
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'items' => $this->cart->getItems(),
            'total' => $this->cart->total(),
            'count' => $this->cart->count(),
        ]);
    }

    public function add(Request $request): JsonResponse
    {
        $request->validate(['product_id' => 'required|exists:products,id', 'quantity' => 'integer|min:1']);
        $this->cart->add($request->product_id, $request->input('quantity', 1));
        return response()->json(['items' => $this->cart->getItems(), 'total' => $this->cart->total()]);
    }

    public function update(Request $request, int $productId): JsonResponse
    {
        $request->validate(['quantity' => 'required|integer|min:0']);
        $this->cart->update($productId, $request->quantity);
        return response()->json(['items' => $this->cart->getItems(), 'total' => $this->cart->total()]);
    }

    public function remove(int $productId): JsonResponse
    {
        $this->cart->remove($productId);
        return response()->json(['items' => $this->cart->getItems(), 'total' => $this->cart->total()]);
    }
}
