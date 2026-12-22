<?php
// POST /api/order-status.php
// { order_id, phone }
// Consulta pública de estado de pedido. Solo devuelve datos si coinciden
// el número de pedido y el teléfono usado al comprar.

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('POST');
require_same_origin();

$body = body_json();
$orderId = clean_str(isset($body['order_id']) ? $body['order_id'] : (isset($body['order']) ? $body['order'] : ''), 64);
$phoneRaw = clean_str(isset($body['phone']) ? $body['phone'] : '', 40);
$phone = preg_replace('/[\s\-()]/', '', $phoneRaw);

if ($orderId === '' || $phone === '') {
    fail('Indica el número de pedido y el teléfono.', 422);
}
if (!preg_match('/^[a-f0-9-]{8,64}$/i', $orderId)) {
    fail('No encontramos un pedido con esos datos.', 404);
}

$order = fetch_one(
    'SELECT id, phone, items, total, status, payment_status, payment_method, created_at, status_updated_at, paid_at
     FROM orders WHERE id = ? LIMIT 1',
    [$orderId]
);

$storedPhone = $order ? preg_replace('/[\s\-()]/', '', (string) $order['phone']) : '';
if (!$order || $storedPhone === '' || !hash_equals($storedPhone, $phone)) {
    // Respuesta genérica para no revelar si el pedido existe.
    fail('No encontramos un pedido con esos datos.', 404);
}

$items = json_col(isset($order['items']) ? $order['items'] : null);
$summary = [];
foreach ($items as $item) {
    if (!is_array($item)) continue;
    $name = isset($item['name']) ? (string) $item['name'] : '';
    $qty = isset($item['quantity']) ? (int) $item['quantity'] : 0;
    $variant = (isset($item['variant']) && is_array($item['variant'])) ? $item['variant'] : [];
    $label = isset($variant['label']) ? (string) $variant['label'] : '';
    if ($name === '' || $qty < 1) continue;
    $summary[] = ['name' => $name, 'variant' => $label, 'quantity' => $qty];
}

json_out([
    'ok' => true,
    'order' => [
        'id' => $order['id'],
        'status' => $order['status'],
        'payment_status' => $order['payment_status'],
        'payment_method' => $order['payment_method'],
        'total' => (float) $order['total'],
        'created_at' => iso_dt(isset($order['created_at']) ? $order['created_at'] : null),
        'status_updated_at' => iso_dt(isset($order['status_updated_at']) ? $order['status_updated_at'] : null),
        'paid_at' => iso_dt(isset($order['paid_at']) ? $order['paid_at'] : null),
        'items' => $summary,
    ],
]);
