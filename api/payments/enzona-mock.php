<?php
// GET /api/payments/enzona-mock.php?order=...&return=...&cancel=...
//
// Pasarela simulada para el modo de prueba local (payments.enzona.mock=true).
// No forma parte de Enzona y nunca debe existir en producción: si el modo mock
// está desactivado, responde 404.

declare(strict_types=1);
require __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/enzona.php';

function mock_escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function mock_scheme_host()
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? $_SERVER['HTTP_HOST']
        : 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host;
}

function mock_same_host($url)
{
    $host = parse_url($url, PHP_URL_HOST);
    $self = isset($_SERVER['HTTP_HOST']) ? preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']) : '';
    return $host && $self && strcasecmp($host, $self) === 0;
}

function mock_html_error($status, $title, $detail)
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="es"><meta charset="utf-8">'
        . '<title>' . mock_escape($title) . '</title>'
        . '<body style="font-family:system-ui,sans-serif;max-width:620px;margin:60px auto;padding:0 20px;color:#2a1f14">'
        . '<h1>' . mock_escape($title) . '</h1><p>' . mock_escape($detail) . '</p>'
        . '<p><a href="/">Volver a la tienda</a></p></body></html>';
    exit;
}

if (!enzona_mock_enabled()) {
    mock_html_error(404, 'No encontrado', 'Esta página solo existe en el modo de prueba local.');
}

$orderId = clean_str(isset($_GET['order']) ? $_GET['order'] : '', 36);
$order = $orderId !== '' ? fetch_one('SELECT * FROM orders WHERE id = ?', [$orderId]) : null;
if (!$order) {
    mock_html_error(404, 'Pedido no encontrado', 'El pedido indicado no existe.');
}
if (($order['payment_method'] ?? '') !== 'enzona') {
    mock_html_error(404, 'Pedido no válido', 'Este pedido no se creó para pagar con Enzona.');
}

$returnUrl = clean_str(isset($_GET['return']) ? $_GET['return'] : '', 1024);
$cancelUrl = clean_str(isset($_GET['cancel']) ? $_GET['cancel'] : '', 1024);

// Solo aceptamos retornos al mismo host: la pasarela simulada no debe servir
// como redirección abierta hacia otro sitio.
if ($returnUrl === '' || !preg_match('#^https?://#i', $returnUrl) || !mock_same_host($returnUrl)) {
    $returnUrl = mock_scheme_host() . '/#/pago/exito';
}
if ($cancelUrl === '' || !preg_match('#^https?://#i', $cancelUrl) || !mock_same_host($cancelUrl)) {
    $cancelUrl = mock_scheme_host() . '/#/pago/cancelado';
}

$transactionUuid = (string) ($order['payment_ref'] ?? '');
if ($transactionUuid === '') {
    $transactionUuid = 'mock-' . $order['id'] . '-' . time();
    update_row('orders', ['payment_ref' => $transactionUuid], 'id = ?', [$order['id']]);
}

$items = json_decode((string) ($order['items'] ?? '[]'), true);
$itemCount = 0;
if (is_array($items)) {
    foreach ($items as $item) {
        $itemCount += isset($item['quantity']) ? (int) $item['quantity'] : 0;
    }
}

$amount = number_format((float) ($order['total'] ?? 0), 2, '.', ',');
$payUrl = enzona_append_query($returnUrl, [
    'transaction_uuid' => $transactionUuid,
    'order'            => $order['id'],
]);
$cancelTarget = enzona_append_query($cancelUrl, ['order' => $order['id']]);
$alreadyPaid = ($order['payment_status'] ?? '') === 'pagado';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?><!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Pago simulado · Salud &amp; Vida</title>
</head>
<body style="margin:0;background:#f6f3ee;font-family:system-ui,-apple-system,'Segoe UI',sans-serif;color:#2a1f14">
  <main style="max-width:560px;margin:48px auto;padding:0 20px">
    <div style="background:#fff;border:1px solid #e7e2dc;border-radius:16px;padding:32px;box-shadow:0 10px 30px rgba(42,31,20,.06)">
      <div style="display:inline-block;background:#fff4d6;color:#7a5800;border:1px solid #f0d58a;border-radius:999px;padding:6px 12px;font-size:12px;font-weight:700;letter-spacing:.04em">
        MODO DE PRUEBA · NO ES ENZONA
      </div>
      <h1 style="font-size:26px;margin:18px 0 8px">Pasarela de pago simulada</h1>
      <p style="color:#5D6850;line-height:1.6;margin:0 0 20px">
        Esta pantalla sustituye a Enzona solo en el entorno local de pruebas.
        Al continuar, el pedido se marcará como pagado para validar el flujo completo.
      </p>

      <div style="background:#f8f6f2;border-radius:12px;padding:16px 18px;margin-bottom:22px">
        <p style="margin:0 0 6px;font-size:13px;color:#5D6850">Pedido</p>
        <p style="margin:0 0 12px;font-family:ui-monospace,monospace;font-size:13px;word-break:break-all"><?= mock_escape($order['id']) ?></p>
        <p style="margin:0;font-size:15px">
          <?= $itemCount ?> artículo<?= $itemCount === 1 ? '' : 's' ?> ·
          <strong><?= mock_escape($amount) ?></strong> (moneda base)
        </p>
      </div>

      <?php if ($alreadyPaid): ?>
        <p style="color:#3f6b12;font-weight:600">Este pedido ya está marcado como pagado.</p>
        <p><a href="<?= mock_escape($payUrl) ?>" style="display:inline-block;background:#7CB121;color:#fff;padding:12px 22px;border-radius:9px;text-decoration:none;font-weight:600">Ver resultado</a></p>
      <?php else: ?>
        <p><a href="<?= mock_escape($payUrl) ?>" style="display:inline-block;background:#7CB121;color:#fff;padding:13px 24px;border-radius:9px;text-decoration:none;font-weight:600">Simular pago aprobado</a></p>
        <p style="margin:14px 0 0"><a href="<?= mock_escape($cancelTarget) ?>" style="color:#8a3b2e;font-size:14px">Cancelar el pago</a></p>
      <?php endif; ?>

      <p style="color:#8a8578;font-size:12px;line-height:1.5;margin:24px 0 0;border-top:1px solid #eee;padding-top:16px">
        Esta página solo se muestra cuando <code>mock=true</code> y el entorno no es producción.
        En el hosting real se sustituye por la pasarela de Enzona.
      </p>
    </div>
  </main>
</body>
</html>
