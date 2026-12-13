<?php
// GET /api/catalog.php
// Catálogo público completo: categorías, presentaciones, productos activos,
// variantes y ajustes de la tienda. Una sola petición al arrancar la web.

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('GET');
require_same_origin();

$publicSettings = [
    'shopName', 'whatsapp', 'freeShip',
    'email', 'instagram', 'hours',
    'heroPromo',
    'currencyBase', 'rateCUP', 'rateEUR',
];

$categories = [];
foreach (fetch_all('SELECT * FROM categories ORDER BY sort_order, label') as $row) {
    $categories[] = category_out($row);
}

$presentations = [];
foreach (fetch_all('SELECT * FROM presentations ORDER BY sort_order, name') as $row) {
    $presentations[] = presentation_out($row);
}

$products = [];
foreach (fetch_all(
    'SELECT * FROM products WHERE active = 1 ORDER BY sort_order, name'
) as $row) {
    $products[] = product_out($row);
}

$variants = [];
foreach (fetch_all(
    'SELECT * FROM variants ORDER BY product_id, CAST(weight AS UNSIGNED), label'
) as $row) {
    $variants[] = variant_out($row);
}

$placeholders = implode(', ', array_fill(0, count($publicSettings), '?'));
$settings = [];
foreach (fetch_all(
    'SELECT `key`, `value` FROM settings WHERE `key` IN (' . $placeholders . ')',
    $publicSettings
) as $row) {
    $settings[] = ['key' => $row['key'], 'value' => $row['value']];
}

json_out([
    'categories'    => $categories,
    'presentations' => $presentations,
    'products'      => $products,
    'variants'      => $variants,
    'settings'      => $settings,
]);
