<?php
// /api/admin/categories.php
// GET / POST / PATCH / DELETE. Borrar una categoría no borra productos:
// su category_id queda NULL (ON DELETE SET NULL).

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

$method = strtoupper($_SERVER['REQUEST_METHOD']);

if ($method === 'GET') {
    $out = [];
    foreach (fetch_all('SELECT * FROM categories ORDER BY sort_order, label') as $row) {
        $out[] = category_out($row);
    }
    json_out(['categories' => $out]);
}

if ($method === 'POST') {
    $body = body_json();
    $label = clean_str(isset($body['label']) ? $body['label'] : '', 160);
    if ($label === '') {
        fail('La categoría necesita un nombre.', 422);
    }
    $slug = slugify(isset($body['slug']) ? $body['slug'] : $label);
    if ($slug === '') {
        fail('No se pudo generar la etiqueta de la categoría.', 422);
    }
    $data = [
        'id'         => uuid_v4(),
        'slug'       => $slug,
        'label'      => $label,
        'sort_order' => clean_int(isset($body['sort_order']) ? $body['sort_order'] : 99, 99),
    ];
    insert_row('categories', $data);
    $row = fetch_one('SELECT * FROM categories WHERE id = ?', [$data['id']]);
    json_out(category_out($row), 201);
}

if ($method === 'PATCH') {
    $body = body_json();
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : clean_str(isset($body['id']) ? $body['id'] : '', 36);
    if ($id === '' || !fetch_value('SELECT id FROM categories WHERE id = ?', [$id])) {
        fail('Categoría no encontrada.', 404);
    }
    $data = [];
    if (array_key_exists('label', $body)) {
        $label = clean_str($body['label'], 160);
        if ($label === '') {
            fail('La categoría necesita un nombre.', 422);
        }
        $data['label'] = $label;
    }
    if (array_key_exists('slug', $body)) {
        $slug = slugify($body['slug']);
        if ($slug === '') {
            fail('Etiqueta de categoría inválida.', 422);
        }
        $data['slug'] = $slug;
    }
    if (array_key_exists('sort_order', $body)) {
        $data['sort_order'] = clean_int($body['sort_order'], 99);
    }
    if (!$data) {
        fail('No hay cambios que guardar.', 422);
    }
    update_row('categories', $data, 'id = ?', [$id]);
    json_out(category_out(fetch_one('SELECT * FROM categories WHERE id = ?', [$id])));
}

if ($method === 'DELETE') {
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : '';
    if ($id === '') {
        fail('Falta el id de la categoría.', 422);
    }
    $st = db()->prepare('DELETE FROM categories WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) {
        fail('Categoría no encontrada.', 404);
    }
    json_out(['ok' => true]);
}

fail('Método no permitido.', 405);
