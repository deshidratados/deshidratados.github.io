<?php
// /api/admin/variants.php
//
// PUT  { product_id, variants:[{weight,label,price,presentation_id,images}] }
//      Reemplaza TODOS los precios del producto (lo que hace el formulario).
// GET ?product_id=...  → variantes del producto.

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

$method = strtoupper($_SERVER['REQUEST_METHOD']);

if ($method === 'GET') {
    $productId = isset($_GET['product_id']) ? clean_str($_GET['product_id'], 36) : '';
    if ($productId === '') {
        fail('Falta product_id.', 422);
    }
    $variants = [];
    foreach (fetch_all(
        'SELECT * FROM variants WHERE product_id = ? ORDER BY CAST(weight AS UNSIGNED), label',
        [$productId]
    ) as $row) {
        $variants[] = variant_out($row);
    }
    json_out(['variants' => $variants]);
}

if ($method !== 'PUT' && $method !== 'POST') {
    fail('Método no permitido.', 405);
}

$body = body_json();
$productId = clean_str(isset($body['product_id']) ? $body['product_id'] : '', 36);
if ($productId === '' || !fetch_value('SELECT id FROM products WHERE id = ?', [$productId])) {
    fail('El producto indicado no existe.', 422);
}

$rawVariants = isset($body['variants']) ? $body['variants'] : null;
if (!is_array($rawVariants)) {
    fail('Falta la lista de precios.', 422);
}

$clean = [];
foreach ($rawVariants as $raw) {
    if (!is_array($raw)) {
        continue;
    }
    $weight = clean_str(isset($raw['weight']) ? $raw['weight'] : '', 20);
    $price = clean_float(isset($raw['price']) ? $raw['price'] : 0, 0);
    if ($weight === '' || $price <= 0) {
        continue;
    }
    $label = clean_str(isset($raw['label']) ? $raw['label'] : '', 160);
    if ($label === '') {
        $label = $weight . ' g';
    }
    $presentationId = clean_str(isset($raw['presentation_id']) ? $raw['presentation_id'] : '', 36);
    if ($presentationId !== '' && !fetch_value('SELECT id FROM presentations WHERE id = ?', [$presentationId])) {
        fail('La presentación indicada no existe.', 422);
    }
    $clean[] = [
        'id'              => uuid_v4(),
        'product_id'      => $productId,
        'weight'          => $weight,
        'label'           => $label,
        'price'           => number_format($price, 2, '.', ''),
        'presentation_id' => $presentationId !== '' ? $presentationId : null,
        'images'          => json_encode(clean_images(isset($raw['images']) ? $raw['images'] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ];
}

if (!$clean) {
    fail('Cada precio necesita cantidad y precio mayores que cero.', 422);
}

$pdo = db();
$pdo->beginTransaction();
try {
    $st = $pdo->prepare('DELETE FROM variants WHERE product_id = ?');
    $st->execute([$productId]);
    foreach ($clean as $variant) {
        insert_row('variants', $variant);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

$out = [];
foreach (fetch_all(
    'SELECT * FROM variants WHERE product_id = ? ORDER BY CAST(weight AS UNSIGNED), label',
    [$productId]
) as $row) {
    $out[] = variant_out($row);
}
json_out(['variants' => $out]);
