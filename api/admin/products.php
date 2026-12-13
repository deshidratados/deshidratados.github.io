<?php
// /api/admin/products.php
//
// GET            → lista de productos (con categoría) y todas las variantes
// GET ?slug=...  → un producto + sus variantes
// GET ?id=...
// POST           → crear producto
// PATCH ?id=...  → editar producto
// DELETE ?id=... → borrar producto (sus variantes caen en cascada)

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

$method = strtoupper($_SERVER['REQUEST_METHOD']);
$pdo = db();

function product_row_or_404($where, array $params)
{
    $row = fetch_one(
        'SELECT p.*, c.label AS category_label
           FROM products p
           LEFT JOIN categories c ON c.id = p.category_id
          WHERE ' . $where . ' LIMIT 1',
        $params
    );
    if (!$row) {
        fail('Producto no encontrado.', 404);
    }
    return $row;
}

function product_with_variants(array $row)
{
    $variants = [];
    foreach (fetch_all(
        'SELECT * FROM variants WHERE product_id = ? ORDER BY CAST(weight AS UNSIGNED), label',
        [$row['id']]
    ) as $variant) {
        $variants[] = variant_out($variant);
    }
    return [
        'product'  => product_out($row),
        'variants' => $variants,
    ];
}

function product_payload(array $body, $isNew)
{
    $data = [];

    if ($isNew || array_key_exists('name', $body)) {
        $name = clean_str(isset($body['name']) ? $body['name'] : '', 160);
        if ($name === '') {
            fail('El nombre del producto es obligatorio.', 422);
        }
        $data['name'] = $name;
    }

    if ($isNew || array_key_exists('slug', $body)) {
        $slugSource = isset($body['slug']) ? $body['slug'] : (isset($data['name']) ? $data['name'] : '');
        $slug = slugify($slugSource);
        if ($slug === '') {
            $slug = slugify(isset($data['name']) ? $data['name'] : '');
        }
        if ($slug === '') {
            fail('La etiqueta (slug) del producto es obligatoria.', 422);
        }
        $data['slug'] = $slug;
    }

    foreach (['description' => 10000, 'origin' => 160, 'image' => 1024] as $field => $max) {
        if (array_key_exists($field, $body)) {
            $value = clean_str($body[$field], $max);
            $data[$field] = $value === '' ? null : $value;
        }
    }
    if (array_key_exists('description', $data) && $data['description'] === null) {
        $data['description'] = '';
    }
    if (array_key_exists('origin', $data) && $data['origin'] === null) {
        $data['origin'] = '';
    }

    if (array_key_exists('badge', $body)) {
        $badge = clean_str($body['badge'], 80);
        $data['badge'] = $badge === '' ? null : $badge;
    }

    if (array_key_exists('category_id', $body)) {
        $categoryId = clean_str($body['category_id'], 36);
        if ($categoryId === '') {
            $data['category_id'] = null;
        } else {
            if (!fetch_value('SELECT id FROM categories WHERE id = ?', [$categoryId])) {
                fail('La categoría indicada no existe.', 422);
            }
            $data['category_id'] = $categoryId;
        }
    }

    if (array_key_exists('images', $body)) {
        $data['images'] = json_encode(clean_images($body['images']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    if (array_key_exists('active', $body)) {
        $data['active'] = clean_bool($body['active']) ? 1 : 0;
    }
    if (array_key_exists('sort_order', $body)) {
        $data['sort_order'] = clean_int($body['sort_order'], 1);
    }

    return $data;
}

if ($method === 'GET') {
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : '';
    $slug = isset($_GET['slug']) ? clean_str($_GET['slug'], 120) : '';

    if ($id !== '') {
        json_out(product_with_variants(product_row_or_404('p.id = ?', [$id])));
    }
    if ($slug !== '') {
        json_out(product_with_variants(product_row_or_404('p.slug = ?', [$slug])));
    }

    $products = [];
    foreach (fetch_all(
        'SELECT p.*, c.label AS category_label
           FROM products p
           LEFT JOIN categories c ON c.id = p.category_id
          ORDER BY p.sort_order, p.name'
    ) as $row) {
        $products[] = product_out($row);
    }

    $variants = [];
    foreach (fetch_all(
        'SELECT * FROM variants ORDER BY product_id, CAST(weight AS UNSIGNED), label'
    ) as $row) {
        $variants[] = variant_out($row);
    }

    json_out(['products' => $products, 'variants' => $variants]);
}

if ($method === 'POST') {
    $body = body_json();
    $data = product_payload($body, true);
    $data['id'] = uuid_v4();
    if (!array_key_exists('description', $data)) {
        $data['description'] = '';
    }
    if (!array_key_exists('origin', $data)) {
        $data['origin'] = '';
    }
    if (!array_key_exists('active', $data)) {
        $data['active'] = 1;
    }
    if (!array_key_exists('sort_order', $data)) {
        $data['sort_order'] = 1;
    }
    if (!array_key_exists('images', $data)) {
        $data['images'] = '[]';
    }

    insert_row('products', $data);
    $row = product_row_or_404('p.id = ?', [$data['id']]);
    json_out(product_with_variants($row), 201);
}

if ($method === 'PATCH') {
    $body = body_json();
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : clean_str(isset($body['id']) ? $body['id'] : '', 36);
    if ($id === '') {
        fail('Falta el id del producto.', 422);
    }
    product_row_or_404('p.id = ?', [$id]);

    $data = product_payload($body, false);
    if (!$data) {
        fail('No hay cambios que guardar.', 422);
    }
    update_row('products', $data, 'id = ?', [$id]);

    $row = product_row_or_404('p.id = ?', [$id]);
    json_out(product_with_variants($row));
}

if ($method === 'DELETE') {
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : '';
    $slug = isset($_GET['slug']) ? clean_str($_GET['slug'], 120) : '';
    if ($id === '' && $slug === '') {
        fail('Falta el id o el slug del producto.', 422);
    }
    $row = $id !== ''
        ? product_row_or_404('p.id = ?', [$id])
        : product_row_or_404('p.slug = ?', [$slug]);

    $st = db()->prepare('DELETE FROM products WHERE id = ?');
    $st->execute([$row['id']]);
    json_out(['ok' => true, 'deleted' => $st->rowCount() > 0]);
}

fail('Método no permitido.', 405);
