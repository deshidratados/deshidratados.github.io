<?php
// GET /api/settings.php?key=legal_envios
//     /api/settings.php?keys=legal_envios,legal_terminos
//
// Solo expone claves públicas (textos legales y datos visibles de la tienda).
// Nunca devuelve ajustes internos como credenciales o remitentes de correo.

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('GET');
require_same_origin();

$allowed = [
    'shopName', 'whatsapp', 'freeShip', 'email', 'instagram', 'hours', 'heroPromo',
    'currencyBase', 'rateCUP', 'rateEUR',
    'legal_envios', 'legal_terminos', 'legal_privacidad', 'legal_cookies',
];

$requested = [];
if (isset($_GET['keys']) && $_GET['keys'] !== '') {
    $requested = array_map('trim', explode(',', (string) $_GET['keys']));
} elseif (isset($_GET['key']) && $_GET['key'] !== '') {
    $requested = [trim((string) $_GET['key'])];
}

$requested = array_values(array_intersect($requested, $allowed));
if (!$requested) {
    json_out(['settings' => []]);
}

$placeholders = implode(', ', array_fill(0, count($requested), '?'));
$rows = [];
foreach (fetch_all(
    'SELECT `key`, `value` FROM settings WHERE `key` IN (' . $placeholders . ')',
    $requested
) as $row) {
    $rows[] = ['key' => $row['key'], 'value' => $row['value']];
}

json_out(['settings' => $rows]);
