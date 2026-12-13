<?php
// /api/admin/subscribers.php
//
// GET              → hasta 1000 suscriptores
// GET ?count=1     → solo el número total
// DELETE ?id=...   → quitar uno
// DELETE ?all=1    → vaciar la lista

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

$method = strtoupper($_SERVER['REQUEST_METHOD']);

if ($method === 'GET') {
    if (!empty($_GET['count'])) {
        json_out(['count' => (int) fetch_value('SELECT COUNT(*) FROM subscribers')]);
    }
    $rows = [];
    foreach (fetch_all('SELECT * FROM subscribers ORDER BY created_at DESC, id DESC LIMIT 1000') as $row) {
        $rows[] = subscriber_out($row);
    }
    json_out(['subscribers' => $rows]);
}

if ($method === 'DELETE') {
    if (!empty($_GET['all'])) {
        db()->exec('DELETE FROM subscribers');
        json_out(['ok' => true]);
    }
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : '';
    if ($id === '') {
        fail('Falta el id del suscriptor.', 422);
    }
    $st = db()->prepare('DELETE FROM subscribers WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) {
        fail('Suscriptor no encontrado.', 404);
    }
    json_out(['ok' => true]);
}

fail('Método no permitido.', 405);
