<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\OrderConfirmation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class CheckoutController extends Controller
{
    public function __construct(
        private CartService $cart
    ) {}

    /**
     * Issue #2: No product availability check at checkout — oversell risk.
     * Issue #3: No DB transaction — partial orders possible if something fails mid-way.
     * Issue #5: Order confirmation email sent synchronously — blocks response, can fail with order saved.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate(['payment_reference' => 'nullable|string|max:255']);

        $items = $this->cart->getItems();
        if (empty($items)) {
            return response()->json(['message' => 'Cart is empty'], 422);
        }

        $user = $request->user();
        $total = $this->cart->total();

        // Issue #3: No DB::transaction() — order and items created without atomicity
        $order = Order::create([
            'user_id' => $user->id,
            'status' => 'confirmed',
            'total' => $total,
        ]);

        foreach ($items as $row) {
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $row['product_id'],
                'quantity' => $row['quantity'],
                'price' => $row['price'],
            ]);
        }

        // Decrement stock (not in transaction; if email fails below, stock already decremented)
        foreach ($items as $row) {
            \App\Models\Product::where('id', $row['product_id'])
                ->decrement('stock', $row['quantity']);
        }

        // Issue #5: Synchronous email in controller — blocks response, can timeout or fail after order saved
        Mail::to($user->email)->send(new OrderConfirmation($order));
        $order->update(['email_sent_at' => now()]);

        $this->cart->clear();

        return response()->json(['order' => $order->load('items'), 'message' => 'Order placed'], 201);
    }
}
