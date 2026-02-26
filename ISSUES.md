# Deliberately Introduced Issues

This document describes the **intentional** anti-patterns and bugs in the E-Commerce Cart system. Each section shows the problematic code location and the impact. Use this as a refactoring or training guide.

---

## 1. Cart stored in PHP session (not Redis) — lost on logout

**Intent:** Cart is stored in the PHP session. When the user logs out (or session expires), the cart is lost.

### Problematic code

**File:** `app/Services/CartService.php`

```php
private const SESSION_KEY = 'cart';

public function getItems(): array
{
    return Session::get(self::SESSION_KEY, []);
}
// ...
Session::put(self::SESSION_KEY, $cart);
```

All cart reads/writes use `Session::get()` and `Session::put()`. Redis is available in the stack but not used for cart.

### Impact

- **Lost on logout:** User adds items, logs out (or session invalidated), cart is empty after next login.
- **Not shared across devices:** Session is per-browser; cart on mobile and desktop are separate.
- **Scaling:** Session storage (e.g. file) does not scale across multiple app servers without sticky sessions or shared session store.

### Recommended fix

- Store cart in Redis keyed by `user_id` (or `session_id` for guests).
- Use a dedicated Redis key per user, e.g. `cart:{user_id}`, with TTL if needed.
- Keep cart across logout/login by binding to user when authenticated.

---

## 2. Product availability checked only at add-to-cart (not at checkout) — oversell risk

**Intent:** Stock is validated when adding to cart but **not** when placing the order. Between add-to-cart and checkout, stock can be sold to others.

### Problematic code

**File:** `app/Services/CartService.php` — stock check only here:

```php
public function add(int $productId, int $quantity = 1): array
{
    $product = Product::findOrFail($productId);
    // Issue #2: availability checked only at add-to-cart, not at checkout
    if (!$product->hasStock($quantity)) {
        throw new \RuntimeException("Insufficient stock...");
    }
    // ...
}
```

**File:** `app/Http/Controllers/Api/CheckoutController.php` — no stock check:

```php
public function store(Request $request): JsonResponse
{
    // ...
    foreach ($items as $row) {
        OrderItem::create([...]);
    }
    foreach ($items as $row) {
        \App\Models\Product::where('id', $row['product_id'])
            ->decrement('stock', $row['quantity']);
    }
    // No re-validation that current stock >= quantity before decrement
}
```

### Impact

- **Overselling:** Multiple users can add the same last unit; all can checkout; stock can go negative or orders exceed actual inventory.
- **Race conditions:** Two checkouts for the same product at the same time both pass.

### Recommended fix

- At checkout, inside a transaction: (1) lock and re-check stock for each line, (2) create order and order items, (3) decrement stock. Reject or partial-fill if any product is short.
- Optionally reserve stock (e.g. Redis or DB) when adding to cart and release on expiry or checkout.

---

## 3. No database transaction on order creation — partial orders possible

**Intent:** Order and order items are created with multiple separate writes. A failure after `Order::create()` but during `OrderItem::create()` or stock decrement leaves inconsistent data.

### Problematic code

**File:** `app/Http/Controllers/Api/CheckoutController.php`

```php
public function store(Request $request): JsonResponse
{
    // ...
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

    foreach ($items as $row) {
        \App\Models\Product::where('id', $row['product_id'])
            ->decrement('stock', $row['quantity']);
    }
    // ...
}
```

There is no `DB::transaction(function () { ... });` wrapping these steps.

### Impact

- **Partial orders:** Order row exists but some order items missing if an exception occurs mid-loop.
- **Inconsistent stock:** Order and items might be created but stock decrement fails (or the opposite), leading to wrong inventory.
- **No rollback:** Any failure leaves the database in an inconsistent state.

### Recommended fix

- Wrap the entire checkout logic in `DB::transaction(...)`.
- Include order create, order items create, and stock decrements in the same transaction so everything commits or rolls back together.

---

## 4. Product images stored on local disk

**Intent:** Product images are stored on the local/public filesystem instead of S3 (MinIO in local dev).

### Problematic code

**File:** `app/Http/Controllers/Api/ProductController.php`

```php
if ($request->hasFile('image')) {
    $path = $request->file('image')->store('products', 'public');
    $validated['image_path'] = $path;
}
```

**File:** `app/Models/Product.php`

```php
public function getImageUrlAttribute(): ?string
{
    if (!$this->image_path) return null;
    return asset('storage/' . $this->image_path);
}
```

`'public'` disk is local (e.g. `storage/app/public`). S3/MinIO is configured in `config/filesystems.php` and `.env` but not used for product images.

### Impact

- **Not horizontally scalable:** Multiple app instances do not share the same filesystem; images uploaded on one server are not visible on others.
- **Backup/durability:** Local disk is not as durable or backed up like object storage.
- **No CDN:** Harder to serve images via CDN when they are on local disk.

### Recommended fix

- Store product images on the `s3` disk (MinIO locally, real S3 in production).
- Save `image_path` as the S3 key and generate URL via `Storage::disk('s3')->url($path)` or a signed URL.

---

## 5. Order confirmation email sent synchronously in the controller

**Intent:** The order confirmation email is sent with `Mail::send()` inside the controller, blocking the HTTP response until the mail is sent.

### Problematic code

**File:** `app/Http/Controllers/Api/CheckoutController.php`

```php
// Issue #5: Synchronous email in controller — blocks response, can timeout or fail after order saved
Mail::to($user->email)->send(new OrderConfirmation($order));
$order->update(['email_sent_at' => now()]);
```

`QUEUE_CONNECTION=sync` in `.env.example` means mail is sent immediately in the same process.

### Impact

- **Slower response:** User waits for SMTP/API before getting a response; timeouts possible.
- **Failure after order saved:** If sending fails, the order is already committed; user may not get the email and we only know after the fact.
- **No retries:** Synchronous send has no built-in retry; transient mail failures directly affect the request.

### Recommended fix

- Dispatch a job (e.g. `SendOrderConfirmationEmail`) and send the email inside the job.
- Use `QUEUE_CONNECTION=redis` (or database) and a queue worker so email is sent asynchronously with retries.
- Optionally set `email_sent_at` only after the job completes (e.g. in the job) or track job status separately.
