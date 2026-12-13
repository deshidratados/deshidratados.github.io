<?php
// /api/admin/stats.php?prev_start=ISO&end=ISO
//
// Devuelve de una vez todo lo que necesita la pantalla de estadísticas:
// pedidos del rango (incluido el periodo anterior), reseñas, suscriptores
// y conteos del catálogo. Evita el paginado que imponía Supabase.

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

require_method('GET');

$end = isset($_GET['end']) && $_GET['end'] !== ''
    ? to_db_dt($_GET['end'])
    : to_db_dt(gmdate('c'));

$prevStart = isset($_GET['prev_start']) && $_GET['prev_start'] !== ''
    ? to_db_dt($_GET['prev_start'])
    : to_db_dt(gmdate('c', time() - 30 * 86400));

$orders = [];
foreach (fetch_all(
    'SELECT * FROM orders WHERE created_at >= ? AND created_at <= ? ORDER BY created_at DESC, id DESC',
    [$prevStart, $end]
) as $row) {
    $orders[] = order_out($row);
}

$reviews = [];
foreach (fetch_all('SELECT id, rating, status, created_at FROM reviews ORDER BY created_at DESC') as $row) {
    $reviews[] = [
        'id'         => $row['id'],
        'rating'     => (int) $row['rating'],
        'status'     => $row['status'],
        'created_at' => iso_dt($row['created_at']),
    ];
}

$subscribers = [];
foreach (fetch_all('SELECT id, created_at FROM subscribers ORDER BY created_at DESC') as $row) {
    $subscribers[] = [
        'id'         => $row['id'],
        'created_at' => iso_dt($row['created_at']),
    ];
}

json_out([
    'orders'      => $orders,
    'reviews'     => $reviews,
    'subscribers' => $subscribers,
    'catalog'     => [
        'products' => (int) fetch_value('SELECT COUNT(*) FROM products'),
        'active'   => (int) fetch_value('SELECT COUNT(*) FROM products WHERE active = 1'),
        'variants' => (int) fetch_value('SELECT COUNT(*) FROM variants'),
    ],
]);
