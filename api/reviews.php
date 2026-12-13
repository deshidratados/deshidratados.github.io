<?php
// /api/reviews.php
//
// GET  → últimas 50 reseñas (con el nombre del producto)
// POST → nueva reseña pública { author, comment, rating, product_id }
//
// Las reseñas nacen como «pending», pero la tienda muestra todas; el panel
// puede borrarlas. No se exponen correos ni datos privados.

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$method = strtoupper($_SERVER['REQUEST_METHOD']);

if ($method === 'GET') {
    $rows = [];
    foreach (fetch_all(
        'SELECT r.*, p.name AS product_name
           FROM reviews r
           LEFT JOIN products p ON p.id = r.product_id
          ORDER BY r.created_at DESC, r.id DESC
          LIMIT 50'
    ) as $row) {
        $rows[] = review_out($row);
    }
    json_out(['reviews' => $rows]);
}

if ($method === 'POST') {
    require_same_origin();
    $body = body_json();

    $author = clean_str(isset($body['author']) ? $body['author'] : '', 60);
    $comment = clean_str(isset($body['comment']) ? $body['comment'] : '', 2000);
    $rating = clean_int(isset($body['rating']) ? $body['rating'] : 0, 0);

    if ($author === '') {
        fail('Falta tu nombre.', 422);
    }
    if ($comment === '') {
        fail('Escribe tu opinión.', 422);
    }
    if ($rating < 1 || $rating > 5) {
        fail('La calificación debe estar entre 1 y 5.', 422);
    }

    $productId = clean_str(isset($body['product_id']) ? $body['product_id'] : '', 36);
    if ($productId !== '' && !fetch_value('SELECT id FROM products WHERE id = ?', [$productId])) {
        fail('El producto indicado no existe.', 422);
    }

    $id = uuid_v4();
    insert_row('reviews', [
        'id'         => $id,
        'product_id' => $productId !== '' ? $productId : null,
        'author'     => $author,
        'rating'     => $rating,
        'comment'    => $comment,
        'status'     => 'pending',
    ]);

    $row = fetch_one(
        'SELECT r.*, p.name AS product_name
           FROM reviews r LEFT JOIN products p ON p.id = r.product_id
          WHERE r.id = ?',
        [$id]
    );
    json_out(['ok' => true, 'review' => review_out($row)], 201);
}

fail('Método no permitido.', 405);
