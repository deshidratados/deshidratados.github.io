<?php
// GET|POST /api/payments/enzona-confirm.php
//   ?transaction_uuid=...&order=...
//   { transaction_uuid, order }
//
// Enzona no usa webhooks: al volver el cliente, cerramos la transacción y
// marcamos el pedido como pagado solo si Enzona lo confirma.

declare(strict_types=1);
require __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/enzona.php';

$method = strtoupper($_SERVER['REQUEST_METHOD']);
if ($method === 'POST') {
    require_same_origin();
    $body = body_json();
    $transactionUuid = clean_str(
        isset($body['transaction_uuid'])
            ? $body['transaction_uuid']
            : (isset($body['transactionUuid']) ? $body['transactionUuid'] : ''),
        255
    );
    $orderId = clean_str(
        isset($body['order']) ? $body['order'] : (isset($body['orderId']) ? $body['orderId'] : ''),
        36
    );
} elseif ($method === 'GET') {
    $transactionUuid = clean_str(
        isset($_GET['transaction_uuid'])
            ? $_GET['transaction_uuid']
            : (isset($_GET['transactionUuid']) ? $_GET['transactionUuid'] : ''),
        255
    );
    $orderId = clean_str(isset($_GET['order']) ? $_GET['order'] : (isset($_GET['orderId']) ? $_GET['orderId'] : ''), 36);
} else {
    fail('Método no permitido.', 405);
}

if ($transactionUuid === '' && $orderId === '') {
    fail('Falta transaction_uuid.', 422);
}

try {
    list($paid, $status, $completeOk, $order) = enzona_confirm_payment($transactionUuid, $orderId);
    $paymentStatus = $order && isset($order['payment_status']) ? (string) $order['payment_status'] : '';
    json_out([
        'ok'         => true,
        'paid'       => (bool) $paid,
        'status'     => $status,
        'completeOk' => (bool) $completeOk,
        'orderId'    => $order ? $order['id'] : ($orderId !== '' ? $orderId : null),
        'paymentStatus' => $paymentStatus,
    ]);
} catch (RuntimeException $e) {
    error_log('[enzona-confirm] ' . $e->getMessage());
    fail($e->getMessage(), 502);
}
