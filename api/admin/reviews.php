<?php
// /api/admin/reviews.php
// GET (con nombre del producto) / PATCH estado / DELETE

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

$method = strtoupper($_SERVER['REQUEST_METHOD']);

if ($method === 'GET') {
    $rows = [];
    foreach (fetch_all(
        'SELECT r.*, p.name AS product_name
           FROM reviews r
           LEFT JOIN products p ON p.id = r.product_id
          ORDER BY r.created_at DESC, r.id DESC
          LIMIT 200'
    ) as $row) {
        $rows[] = review_out($row);
    }
    json_out(['reviews' => $rows]);
}

if ($method === 'PATCH') {
    $body = body_json();
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : clean_str(isset($body['id']) ? $body['id'] : '', 36);
    if ($id === '') {
        fail('Falta el id de la reseña.', 422);
    }
    $status = clean_str(isset($body['status']) ? $body['status'] : '', 20);
    if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
        fail('Estado de reseña inválido.', 422);
    }
    update_row('reviews', ['status' => $status], 'id = ?', [$id]);
    $row = fetch_one(
        'SELECT r.*, p.name AS product_name
           FROM reviews r LEFT JOIN products p ON p.id = r.product_id
          WHERE r.id = ?',
        [$id]
    );
    if (!$row) {
        fail('Reseña no encontrada.', 404);
    }
    json_out(review_out($row));
}

if ($method === 'DELETE') {
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : '';
    if ($id === '') {
        fail('Falta el id de la reseña.', 422);
    }
    $st = db()->prepare('DELETE FROM reviews WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) {
        fail('Reseña no encontrada.', 404);
    }
    json_out(['ok' => true]);
}

fail('Método no permitido.', 405);
