<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><title>Order Confirmation</title></head>
<body>
<h1>Order #{{ $order->id }} confirmed</h1>
<p>Thank you for your order. Total: ${{ number_format($order->total, 2) }}</p>
<p>Status: {{ $order->status }}</p>
</body>
</html>
