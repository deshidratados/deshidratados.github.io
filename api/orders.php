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

function validate_phone(string $phone): bool
{
    $phone = preg_replace('/[\s\-()]/', '', $phone);
    if (!preg_match('/^\+[1-9]\d{6,14}$/', $phone)) {
        return false;
    }
    // Reglas por prefijo (dígitos nacionales = total - prefijo).
    $rules = [
        '53' => [8, 8],   // Cuba
        '52' => [10, 10], // México
        '34' => [9, 9],   // España
        '502' => [8, 8], '503' => [8, 8], '504' => [8, 8], '505' => [8, 8],
        '506' => [8, 8], '507' => [8, 8], '591' => [8, 8], '598' => [8, 8],
        '593' => [9, 9], '51' => [9, 9], '56' => [9, 9], '351' => [9, 9],
        '33' => [9, 9], '353' => [9, 9], '31' => [9, 9], '32' => [9, 9],
        '41' => [9, 9], '46' => [9, 9], '48' => [9, 9], '212' => [9, 9],
        '971' => [9, 9], '972' => [9, 9], '61' => [9, 9], '27' => [9, 9],
        '57' => [10, 10], '58' => [10, 10], '54' => [10, 10], '30' => [10, 10],
        '91' => [10, 10], '81' => [10, 10], '44' => [10, 10], '86' => [11, 11],
        '595' => [9, 9], '49' => [10, 11], '39' => [9, 10], '55' => [10, 11],
        '64' => [8, 10], '47' => [8, 8],
        '1809' => [7, 7], '1829' => [7, 7], '1849' => [7, 7], // R. Dominicana
        '1' => [10, 10], // US/CA
        '7' => [10, 10], // RU
    ];
    // Probar prefijos más largos primero.
    $prefixes = array_keys($rules);
    usort($prefixes, function ($a, $b) { return strlen((string) $b) - strlen((string) $a); });
    foreach ($prefixes as $prefix) {
        $p = (string) $prefix;
        if (strpos($phone, '+' . $p) === 0) {
            $national = strlen($phone) - 1 - strlen($p);
            $rule = $rules[$prefix];
            return $national >= $rule[0] && $national <= $rule[1];
        }
    }
    // Prefijos no listados: aceptar rango internacional razonable.
    $national = strlen($phone) - 1;
    return $national >= 6 && $national <= 14;
}

$customerName = clean_str(isset($body['customer_name']) ? $body['customer_name'] : '', 160);
if ($customerName === '') {
    fail('Falta el nombre del cliente.', 422);
}
$phone = preg_replace('/[\s\-()]/', '', clean_str(isset($body['phone']) ? $body['phone'] : '', 40));
if (!validate_phone($phone)) {
    fail('El número de teléfono no es válido para el país seleccionado.', 422);
}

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
