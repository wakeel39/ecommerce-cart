<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\Session;

/**
 * Cart Service — deliberately uses PHP session (not Redis).
 * Cart is lost on logout/session invalidation. See ISSUES.md #1.
 */
class CartService
{
    private const SESSION_KEY = 'cart';

    public function getItems(): array
    {
        return Session::get(self::SESSION_KEY, []);
    }

    public function add(int $productId, int $quantity = 1): array
    {
        $product = Product::findOrFail($productId);

        // Issue #2: availability checked only at add-to-cart, not at checkout
        if (!$product->hasStock($quantity)) {
            throw new \RuntimeException("Insufficient stock for {$product->name}. Available: {$product->stock}");
        }

        $cart = $this->getItems();
        $key = (string) $productId;
        $cart[$key] = [
            'product_id' => $productId,
            'name' => $product->name,
            'price' => (float) $product->price,
            'quantity' => ($cart[$key]['quantity'] ?? 0) + $quantity,
        ];
        Session::put(self::SESSION_KEY, $cart);
        return $cart;
    }

    public function update(int $productId, int $quantity): array
    {
        $cart = $this->getItems();
        $key = (string) $productId;
        if (!isset($cart[$key])) {
            throw new \RuntimeException('Product not in cart');
        }
        if ($quantity <= 0) {
            unset($cart[$key]);
        } else {
            $cart[$key]['quantity'] = $quantity;
        }
        Session::put(self::SESSION_KEY, $cart);
        return $cart;
    }

    public function remove(int $productId): array
    {
        return $this->update($productId, 0);
    }

    public function clear(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    public function total(): float
    {
        $total = 0.0;
        foreach ($this->getItems() as $item) {
            $total += $item['price'] * $item['quantity'];
        }
        return round($total, 2);
    }

    public function count(): int
    {
        $count = 0;
        foreach ($this->getItems() as $item) {
            $count += $item['quantity'];
        }
        return $count;
    }
}
