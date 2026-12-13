<?php
// /api/admin/presentations.php
// GET / POST / PATCH / DELETE. Borrar una presentación deja las variantes
// con presentation_id NULL (ON DELETE SET NULL).

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

$method = strtoupper($_SERVER['REQUEST_METHOD']);

if ($method === 'GET') {
    $out = [];
    foreach (fetch_all('SELECT * FROM presentations ORDER BY sort_order, name') as $row) {
        $out[] = presentation_out($row);
    }
    json_out(['presentations' => $out]);
}

if ($method === 'POST') {
    $body = body_json();
    $name = clean_str(isset($body['name']) ? $body['name'] : '', 160);
    if ($name === '') {
        fail('La presentación necesita un nombre.', 422);
    }
    $slug = slugify(isset($body['slug']) ? $body['slug'] : $name);
    if ($slug === '') {
        fail('No se pudo generar la etiqueta de la presentación.', 422);
    }
    $data = [
        'id'         => uuid_v4(),
        'slug'       => $slug,
        'name'       => $name,
        'sort_order' => clean_int(isset($body['sort_order']) ? $body['sort_order'] : 99, 99),
    ];
    insert_row('presentations', $data);
    $row = fetch_one('SELECT * FROM presentations WHERE id = ?', [$data['id']]);
    json_out(presentation_out($row), 201);
}

if ($method === 'PATCH') {
    $body = body_json();
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : clean_str(isset($body['id']) ? $body['id'] : '', 36);
    if ($id === '' || !fetch_value('SELECT id FROM presentations WHERE id = ?', [$id])) {
        fail('Presentación no encontrada.', 404);
    }
    $data = [];
    if (array_key_exists('name', $body)) {
        $name = clean_str($body['name'], 160);
        if ($name === '') {
            fail('La presentación necesita un nombre.', 422);
        }
        $data['name'] = $name;
    }
    if (array_key_exists('slug', $body)) {
        $slug = slugify($body['slug']);
        if ($slug === '') {
            fail('Etiqueta de presentación inválida.', 422);
        }
        $data['slug'] = $slug;
    }
    if (array_key_exists('sort_order', $body)) {
        $data['sort_order'] = clean_int($body['sort_order'], 99);
    }
    if (!$data) {
        fail('No hay cambios que guardar.', 422);
    }
    update_row('presentations', $data, 'id = ?', [$id]);
    json_out(presentation_out(fetch_one('SELECT * FROM presentations WHERE id = ?', [$id])));
}

if ($method === 'DELETE') {
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : '';
    if ($id === '') {
        fail('Falta el id de la presentación.', 422);
    }
    $st = db()->prepare('DELETE FROM presentations WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) {
        fail('Presentación no encontrada.', 404);
    }
    json_out(['ok' => true]);
}

fail('Método no permitido.', 405);
