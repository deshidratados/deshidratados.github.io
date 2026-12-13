<?php
// /api/admin/orders.php
//
// GET             → últimos 500 pedidos (más recientes primero)
// PATCH ?id=...   → estado, teléfono, estado de pago
// DELETE ?id=...  → borrar pedido

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

$method = strtoupper($_SERVER['REQUEST_METHOD']);

function order_or_404($id)
{
    $row = fetch_one('SELECT * FROM orders WHERE id = ?', [$id]);
    if (!$row) {
        fail('Pedido no encontrado.', 404);
    }
    return $row;
}

if ($method === 'GET') {
    $rows = [];
    foreach (fetch_all('SELECT * FROM orders ORDER BY created_at DESC, id DESC LIMIT 500') as $row) {
        $rows[] = order_out($row);
    }
    json_out(['orders' => $rows]);
}

if ($method === 'PATCH') {
    $body = body_json();
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : clean_str(isset($body['id']) ? $body['id'] : '', 36);
    if ($id === '') {
        fail('Falta el id del pedido.', 422);
    }
    order_or_404($id);

    $data = [];

    if (array_key_exists('status', $body)) {
        $status = clean_str($body['status'], 20);
        if (!in_array($status, ['Nuevo', 'Confirmado', 'Enviado', 'Completado', 'Cancelado'], true)) {
            fail('Estado de pedido inválido.', 422);
        }
        $data['status'] = $status;
        $data['status_updated_at'] = array_key_exists('status_updated_at', $body)
            ? to_db_dt($body['status_updated_at'])
            : to_db_dt(gmdate('c'));
    } elseif (array_key_exists('status_updated_at', $body)) {
        $data['status_updated_at'] = to_db_dt($body['status_updated_at']);
    }

    if (array_key_exists('phone', $body)) {
        $data['phone'] = clean_str($body['phone'], 40);
    }

    if (array_key_exists('payment_status', $body)) {
        $paymentStatus = clean_str($body['payment_status'], 20);
        if (!in_array($paymentStatus, ['pendiente', 'pagado', 'fallido', 'cancelado', 'expirado'], true)) {
            fail('Estado de pago inválido.', 422);
        }
        $data['payment_status'] = $paymentStatus;
        if ($paymentStatus === 'pagado') {
            $data['paid_at'] = array_key_exists('paid_at', $body)
                ? to_db_dt($body['paid_at'])
                : to_db_dt(gmdate('c'));
        } elseif (array_key_exists('paid_at', $body)) {
            $data['paid_at'] = to_db_dt($body['paid_at']);
        }
    } elseif (array_key_exists('paid_at', $body)) {
        $data['paid_at'] = to_db_dt($body['paid_at']);
    }

    foreach (['payment_ref' => 255, 'payment_url' => 1024] as $field => $max) {
        if (array_key_exists($field, $body)) {
            $value = clean_str($body[$field], $max);
            $data[$field] = $value === '' ? null : $value;
        }
    }

    if (array_key_exists('payment_detail', $body)) {
        $data['payment_detail'] = $body['payment_detail'] === null
            ? null
            : json_encode($body['payment_detail'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    if (!$data) {
        fail('No hay cambios que guardar.', 422);
    }

    update_row('orders', $data, 'id = ?', [$id]);
    json_out(order_out(order_or_404($id)));
}

if ($method === 'DELETE') {
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : '';
    if ($id === '') {
        fail('Falta el id del pedido.', 422);
    }
    $st = db()->prepare('DELETE FROM orders WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) {
        fail('Pedido no encontrado.', 404);
    }
    json_out(['ok' => true]);
}

fail('Método no permitido.', 405);
