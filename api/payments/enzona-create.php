<?php
// POST /api/payments/enzona-create.php
// { order_id, return_url, cancel_url }
//
// Crea el pago en Enzona y devuelve el enlace al que redirigir al cliente.
// Las credenciales viven en config/config.php y nunca salen al navegador.

declare(strict_types=1);
require __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/enzona.php';

require_method('POST');
require_same_origin();

$body = body_json();
$orderId = clean_str(
    isset($body['order_id']) ? $body['order_id'] : (isset($body['orderId']) ? $body['orderId'] : ''),
    36
);
if ($orderId === '') {
    fail('Falta el pedido.', 422);
}

$order = fetch_one('SELECT * FROM orders WHERE id = ?', [$orderId]);
if (!$order) {
    fail('Pedido no encontrado.', 404);
}
if ($order['payment_status'] === 'pagado') {
    fail('Este pedido ya está pagado.', 409);
}

$returnUrl = clean_str(isset($body['return_url']) ? $body['return_url'] : '', 1024);
$cancelUrl = clean_str(isset($body['cancel_url']) ? $body['cancel_url'] : '', 1024);

// Solo aceptamos URLs http(s) para no convertir la respuesta en un redirect
// a esquemas peligrosos (javascript:, data:).
foreach ([$returnUrl, $cancelUrl] as $url) {
    if ($url !== '' && !preg_match('#^https?://#i', $url)) {
        fail('La URL de retorno no es válida.', 422);
    }
}
// Enzona rechaza URLs con IP loopback (127.0.0.1) como return/cancel_url.
// En pruebas locales normalizamos a localhost (mismo destino para el navegador).
foreach (['returnUrl', 'cancelUrl'] as $k) {
    if ($$k !== '') {
        $$k = preg_replace('#^(https?://)127\.0\.0\.1([/:]|\z)#i', '$1localhost$2', $$k);
    }
}
if ($returnUrl === '') {
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    $host = preg_replace('/^127\.0\.0\.1(?=[:\z])/', 'localhost', $host);
    $returnUrl = 'https://' . $host . '/#/pago/exito';
}

try {
    $result = enzona_create_payment($order, $returnUrl, $cancelUrl);
    json_out($result);
} catch (RuntimeException $e) {
    error_log('[enzona-create] order=' . $orderId . ' ' . $e->getMessage());
    fail($e->getMessage(), 502);
}
