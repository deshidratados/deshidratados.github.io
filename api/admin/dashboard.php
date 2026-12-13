<?php
// /api/admin/dashboard.php
// Resumen del panel: totales del catálogo y los 3 pedidos más recientes.

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

require_method('GET');

$recent = [];
foreach (fetch_all('SELECT * FROM orders ORDER BY created_at DESC, id DESC LIMIT 3') as $row) {
    $recent[] = order_out($row);
}

json_out([
    'products_total'  => (int) fetch_value('SELECT COUNT(*) FROM products'),
    'products_active' => (int) fetch_value('SELECT COUNT(*) FROM products WHERE active = 1'),
    'recent_orders'   => $recent,
]);
