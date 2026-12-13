<?php
// POST /api/orders.php
// Crea un pedido desde el checkout. El total se recalcula en el servidor
// usando el precio actual de cada variante: el navegador no puede inflarlo
// ni rebajarlo. El estado de pago SIEMPRE nace como "pendiente".

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('POST');
require_same_origin();

$body = body_json();

$customerName = clean_str(isset($body['customer_name']) ? $body['customer_name'] : '', 160);
if ($customerName === '') {
    fail('Falta el nombre del cliente.', 422);
}
$phone = clean_str(isset($body['phone']) ? $body['phone'] : '', 40);

$rawItems = isset($body['items']) ? $body['items'] : null;
if (!is_array($rawItems) || count($rawItems) === 0) {
    fail('El pedido no tiene productos.', 422);
}
if (count($rawItems) > 100) {
    fail('El pedido tiene demasiados productos.', 422);
}

$items = [];
$variantIds = [];
foreach ($rawItems as $raw) {
    if (!is_array($raw)) {
        continue;
    }
    $name = clean_str(isset($raw['name']) ? $raw['name'] : '', 160);
    $quantity = clean_int(isset($raw['quantity']) ? $raw['quantity'] : 0, 0);
    if ($name === '' || $quantity < 1) {
        continue;
    }
    $quantity = min($quantity, 999);

    $variant = isset($raw['variant']) && is_array($raw['variant']) ? $raw['variant'] : [];
    $variantId = clean_str(isset($variant['id']) ? $variant['id'] : '', 64);
    $label = clean_str(isset($variant['label']) ? $variant['label'] : '', 160);
    $price = clean_float(isset($variant['price']) ? $variant['price'] : 0, 0);
    if ($price < 0) {
        $price = 0;
    }

    $items[] = [
        'id'       => clean_str(isset($raw['id']) ? $raw['id'] : '', 120),
        'name'     => $name,
        'variant'  => [
            'id'    => $variantId,
            'label' => $label,
            'price' => $price,
        ],
        'quantity' => $quantity,
    ];
    if ($variantId !== '') {
        $variantIds[] = $variantId;
    }
}

if (!$items) {
    fail('Ningún producto del pedido es válido.', 422);
}

// Precio autoritativo: si la variante existe en la base, manda la base.
$priceById = [];
$variantIds = array_values(array_unique($variantIds));
if ($variantIds) {
    $placeholders = implode(', ', array_fill(0, count($variantIds), '?'));
    foreach (fetch_all(
        'SELECT id, price FROM variants WHERE id IN (' . $placeholders . ')',
        $variantIds
    ) as $row) {
        $priceById[$row['id']] = (float) $row['price'];
    }
}

$total = 0.0;
foreach ($items as $index => $item) {
    $variantId = $item['variant']['id'];
    if ($variantId !== '' && array_key_exists($variantId, $priceById)) {
        $items[$index]['variant']['price'] = $priceById[$variantId];
    }
    $total += $items[$index]['variant']['price'] * $item['quantity'];
}
$total = round($total, 2);

if ($total <= 0) {
    fail('El total del pedido no es válido.', 422);
}

$method = clean_str(isset($body['payment_method']) ? $body['payment_method'] : 'whatsapp', 30);
if (!in_array($method, ['whatsapp', 'transfermovil', 'enzona', 'qvapay'], true)) {
    $method = 'whatsapp';
}

$id = uuid_v4();
insert_row('orders', [
    'id'             => $id,
    'customer_name'  => $customerName,
    'phone'          => $phone,
    'items'          => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    'total'          => number_format($total, 2, '.', ''),
    'status'         => 'Nuevo',
    'payment_method' => $method,
    'payment_status' => 'pendiente',
]);

$row = fetch_one('SELECT * FROM orders WHERE id = ?', [$id]);
json_out(['ok' => true, 'order' => order_out($row)], 201);
