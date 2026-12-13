<?php
// ============================================================
// Integración con Enzona (Payment API v1.0.0)
//
// Flujo oficial:
//   1. POST {base}/token  (Basic consumer_key:consumer_secret)
//      grant_type=client_credentials&scope=enzona_business_payment
//   2. POST {base}/payment/v1.0.0/payments  (Bearer token)
//      → { transaction_uuid, links: [{ href }] }
//   3. Al volver el cliente, POST {base}/payment/v1.0.0/payments/{uuid}/complete
//
// Credenciales en config/config.php → payments.enzona. Nunca llegan al
// navegador. En hosting sin SSH el archivo se sube una vez por FTPES.
// ============================================================

declare(strict_types=1);

function enzona_config()
{
    $payments = cfg('payments', []);
    $enzona = isset($payments['enzona']) && is_array($payments['enzona'])
        ? $payments['enzona']
        : [];

    return array_merge([
        'enabled'         => false,
        'mock'            => false,
        'env'             => 'sandbox',
        'consumer_key'    => '',
        'consumer_secret' => '',
        'merchant_uuid'   => '',
        'terminal_id'     => '',
        'api_base'        => '',
    ], $enzona);
}

function enzona_configured()
{
    $c = enzona_config();
    return !empty($c['enabled'])
        && $c['consumer_key'] !== ''
        && $c['consumer_secret'] !== ''
        && $c['merchant_uuid'] !== '';
}

// El modo de prueba solo se permite en entornos locales de desarrollo. Así
// una configuración olvidada (env vacío o mal escrito) nunca marca pedidos
// como pagados en el hosting real.
function enzona_mock_enabled()
{
    $c = enzona_config();
    if (empty($c['mock'])) {
        return false;
    }
    $env = strtolower((string) cfg('env', 'production'));
    return in_array($env, ['local', 'development', 'dev', 'testing', 'test'], true);
}

/**
 * URL base del directorio donde viven los endpoints de pago, calculada a
 * partir de la propia petición. Sirve para construir el enlace de la
 * pasarela simulada sin depender de una variable de entorno.
 */
function enzona_payments_base_url()
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? $_SERVER['HTTP_HOST']
        : 'localhost';
    $script = isset($_SERVER['SCRIPT_NAME']) && $_SERVER['SCRIPT_NAME'] !== ''
        ? $_SERVER['SCRIPT_NAME']
        : '/api/payments/enzona-create.php';
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    return $scheme . '://' . $host . $dir;
}

/**
 * Enlace a la pasarela simulada. Solo se usa cuando enzona_mock_enabled().
 */
function enzona_mock_url($orderId, $returnUrl, $cancelUrl, $amountCUP = '')
{
    return enzona_payments_base_url() . '/enzona-mock.php?' . http_build_query([
        'order'  => (string) $orderId,
        'return' => (string) $returnUrl,
        'cancel' => (string) $cancelUrl,
        'amount' => (string) $amountCUP,
    ]);
}

function enzona_api_base()
{
    $c = enzona_config();
    if (!empty($c['api_base'])) {
        return rtrim($c['api_base'], '/');
    }
    return strtolower($c['env']) === 'production'
        ? 'https://api.enzona.net'
        : 'https://apisandbox.enzona.net';
}

/**
 * Petición HTTP JSON con cURL. Devuelve [status, data] o lanza excepción.
 */
function enzona_http($method, $url, array $headers, $body = null)
{
    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('No se pudo iniciar cURL.');
    }

    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($ch, $opts);

    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno !== 0 || $raw === false) {
        throw new RuntimeException('Error de red con Enzona: ' . $error);
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        $data = [];
    }
    return [$status, $data];
}

function enzona_token()
{
    $c = enzona_config();
    $basic = base64_encode($c['consumer_key'] . ':' . $c['consumer_secret']);
    $headers = [
        'Authorization: Basic ' . $basic,
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json',
    ];
    $payload = 'grant_type=client_credentials&scope=enzona_business_payment';

    $bases = [enzona_api_base()];
    // En sandbox el token a veces vive en la base de producción.
    if (strpos($bases[0], 'apisandbox') !== false) {
        $bases[] = 'https://api.enzona.net';
    }

    $last = null;
    foreach ($bases as $base) {
        list($status, $data) = enzona_http('POST', $base . '/token', $headers, $payload);
        if ($status >= 200 && $status < 300 && !empty($data['access_token'])) {
            return (string) $data['access_token'];
        }
        $last = ['status' => $status, 'detail' => $data];
    }

    error_log('[enzona] Token rechazado: ' . json_encode($last, JSON_UNESCAPED_UNICODE));
    throw new RuntimeException('No se pudo obtener el token de Enzona.');
}

/**
 * Convierte el total del pedido a CUP. Los tipos de cambio de la tabla
 * settings son "por 1 USD", igual que en src/data/currency.js.
 */
function enzona_amount_cup($total, $currencyBase, $rateCUP, $rateEUR)
{
    $total = (float) $total;
    $currencyBase = strtoupper((string) $currencyBase);
    $rateCUP = (float) $rateCUP;
    $rateEUR = (float) $rateEUR;

    $totalUsd = $total;
    if ($currencyBase === 'CUP' && $rateCUP > 0) {
        $totalUsd = $total / $rateCUP;
    } elseif ($currencyBase === 'EUR' && $rateEUR > 0) {
        $totalUsd = $total / $rateEUR;
    }

    $amount = $rateCUP > 0 ? round($totalUsd * $rateCUP, 2) : round($total, 2);
    return number_format($amount, 2, '.', '');
}

/**
 * Añade parámetros a una URL que puede llevar hash (#/pago/exito).
 */
function enzona_append_query($url, array $params)
{
    $query = http_build_query($params);
    $hash = '';
    $pos = strpos($url, '#');
    if ($pos !== false) {
        $hash = substr($url, $pos);
        $url = substr($url, 0, $pos);
    }
    $sep = strpos($url, '?') === false ? '?' : '&';
    return $url . $sep . $query . $hash;
}

/**
 * Crea el pago en Enzona y devuelve los datos para redirigir al cliente.
 * Lanza excepción con mensaje apto para el usuario si algo falla.
 */
function enzona_create_payment(array $order, $returnUrl, $cancelUrl)
{
    if (!enzona_configured() && !enzona_mock_enabled()) {
        throw new RuntimeException('El pago con Enzona no está configurado.');
    }

    $orderId = (string) $order['id'];
    $total = (float) $order['total'];

    $settings = [];
    foreach (fetch_all('SELECT `key`, `value` FROM settings WHERE `key` IN (?, ?, ?)', [
        'rateCUP', 'rateEUR', 'currencyBase',
    ]) as $row) {
        $settings[$row['key']] = $row['value'];
    }
    $amountCUP = enzona_amount_cup(
        $total,
        isset($settings['currencyBase']) ? $settings['currencyBase'] : 'CUP',
        isset($settings['rateCUP']) ? $settings['rateCUP'] : 0,
        isset($settings['rateEUR']) ? $settings['rateEUR'] : 0
    );

    $invoiceNo = 'SV-' . strtoupper(substr($orderId, 0, 8)) . '-' . substr((string) time(), -6);

    // Modo de prueba local: no llama a Enzona, pero conserva el mismo contrato
    // y pasa por una pasarela simulada. Antes devolvía directamente la URL de
    // éxito, así que el pedido aparecía pagado sin que el cliente viera ningún
    // paso de pago.
    if (enzona_mock_enabled()) {
        $transactionUuid = 'mock-' . $orderId . '-' . time();
        $link = enzona_mock_url($orderId, $returnUrl, $cancelUrl, $amountCUP);

        update_row('orders', [
            'payment_ref' => $transactionUuid,
            'payment_url' => $link,
        ], 'id = ?', [$orderId]);

        return [
            'paymentUrl'     => $link,
            'transactionUuid'=> $transactionUuid,
            'invoiceNo'      => $invoiceNo,
            'amountCUP'      => $amountCUP,
            'mock'           => true,
        ];
    }

    $c = enzona_config();
    $token = enzona_token();
    $apiBase = enzona_api_base();
    $amountStr = $amountCUP;

    $payload = [
        'merchant_uuid' => $c['merchant_uuid'],
        'description'   => 'Pedido Salud & Vida ' . substr($orderId, 0, 8),
        'currency'      => 'CUP',
        'amount'        => [
            'total'   => $amountStr,
            'details' => [
                'shipping' => '0.00',
                'tax'      => '0.00',
                'discount' => '0.00',
                'tip'      => '0.00',
            ],
        ],
        // Una línea consolidada: el importe debe coincidir exactamente.
        'items' => [[
            'name'        => 'Pedido Salud & Vida',
            'description' => 'Pedido ' . substr($orderId, 0, 8),
            'quantity'    => 1,
            'price'       => $amountStr,
            'tax'         => '0.00',
        ]],
        'merchant_op_id'      => $orderId,
        'invoice_number'      => $invoiceNo,
        'return_url'          => $returnUrl,
        'cancel_url'          => $cancelUrl !== '' ? $cancelUrl : $returnUrl,
        'buyer_identity_code' => '',
    ];
    if (!empty($c['terminal_id'])) {
        $payload['terminal_id'] = $c['terminal_id'];
    }

    list($status, $data) = enzona_http(
        'POST',
        $apiBase . '/payment/v1.0.0/payments',
        [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . $token,
        ],
        json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );

    if ($status < 200 || $status >= 300) {
        error_log('[enzona] create-payment ' . $status . ': ' . json_encode($data, JSON_UNESCAPED_UNICODE));
        throw new RuntimeException('Enzona rechazó la creación del pago.');
    }

    $transactionUuid = isset($data['transaction_uuid']) ? (string) $data['transaction_uuid'] : '';
    if ($transactionUuid === '') {
        error_log('[enzona] Sin transaction_uuid: ' . json_encode($data, JSON_UNESCAPED_UNICODE));
        throw new RuntimeException('Enzona no devolvió el identificador de la transacción.');
    }

    $link = '';
    if (!empty($data['links'][0]['href'])) {
        $link = (string) $data['links'][0]['href'];
    } else {
        $link = $apiBase . '/payment/v1.0.0/payments/checkout/' . rawurlencode($transactionUuid);
    }

    update_row('orders', [
        'payment_ref' => $transactionUuid,
        'payment_url' => $link,
    ], 'id = ?', [$orderId]);

    return [
        'paymentUrl'      => $link,
        'transactionUuid' => $transactionUuid,
        'invoiceNo'       => $invoiceNo,
        'amountCUP'       => $amountCUP,
        'mock'            => false,
    ];
}

function enzona_extract_status(array $data)
{
    $candidates = [];
    foreach (['status_denom', 'statusDenom', 'status', 'state'] as $key) {
        if (array_key_exists($key, $data)) {
            $candidates[] = $data[$key];
        }
    }
    if (isset($data['operations']) && is_array($data['operations'])) {
        foreach ($data['operations'] as $op) {
            if (!is_array($op)) {
                continue;
            }
            foreach (['status_denom', 'statusDenom', 'status', 'state'] as $key) {
                if (array_key_exists($key, $op)) {
                    $candidates[] = $op[$key];
                }
            }
        }
    }

    foreach ($candidates as $c) {
        if (is_array($c) && count($c) > 0) {
            return (string) reset($c);
        }
        if (is_string($c) && trim($c) !== '') {
            return trim($c);
        }
        if (is_numeric($c)) {
            return (string) $c;
        }
    }
    return '';
}

function enzona_is_paid_status($status, array $data)
{
    $s = strtolower((string) $status);
    if ($s === '1116' || $s === '1111') {
        return true;
    }
    if (preg_match('/confirm|acept|accepted|complet|pagad|paid|success|aprob/', $s)) {
        return true;
    }
    if (isset($data['operations']) && is_array($data['operations'])) {
        foreach ($data['operations'] as $op) {
            if (!is_array($op)) {
                continue;
            }
            $raw = '';
            foreach (['status_denom', 'statusDenom', 'status', 'state'] as $key) {
                if (array_key_exists($key, $op)) {
                    $raw = $op[$key];
                    break;
                }
            }
            if (is_array($raw)) {
                $raw = count($raw) ? (string) reset($raw) : '';
            }
            if (preg_match('/confirm|acept|accepted|complet|pagad|paid|success|aprob/i', (string) $raw)) {
                return true;
            }
        }
    }
    return false;
}

function enzona_is_failed_status($status)
{
    return (bool) preg_match('/cancel|fail|fallid|expir|rechaz|deneg/i', (string) $status);
}

/**
 * Cierra/consulta una transacción y marca el pedido si Enzona confirma.
 * Devuelve [paid, status, completeOk, order|null].
 */
function enzona_confirm_payment($transactionUuid, $orderId = '')
{
    $transactionUuid = trim((string) $transactionUuid);
    $orderId = trim((string) $orderId);

    $order = null;
    if ($transactionUuid !== '') {
        $order = fetch_one('SELECT * FROM orders WHERE payment_ref = ?', [$transactionUuid]);
    }
    if (!$order && $orderId !== '') {
        $order = fetch_one('SELECT * FROM orders WHERE id = ?', [$orderId]);
        if ($order && $transactionUuid === '') {
            $transactionUuid = (string) $order['payment_ref'];
        }
    }

    if ($transactionUuid === '') {
        return [false, '', false, $order];
    }

    // Idempotencia: si ya está pagado, no repetimos llamadas a Enzona.
    if ($order && $order['payment_status'] === 'pagado') {
        return [true, 'pagado', true, $order];
    }

    if (enzona_mock_enabled() && strpos($transactionUuid, 'mock-') === 0) {
        // Solo aceptamos el identificador que quedó guardado en el pedido.
        // Así no basta con inventar un «mock-…» para marcar un pedido pagado.
        if ($order && hash_equals((string) $order['payment_ref'], $transactionUuid)) {
            update_row('orders', [
                'payment_status' => 'pagado',
                'paid_at'        => to_db_dt(gmdate('c')),
                'payment_detail' => json_encode(['mock' => true], JSON_UNESCAPED_UNICODE),
            ], 'id = ?', [$order['id']]);
            $order['payment_status'] = 'pagado';
            return [true, 'mock', true, $order];
        }
        return [false, 'mock-invalid', false, $order];
    }

    if (!enzona_configured()) {
        throw new RuntimeException('El pago con Enzona no está configurado.');
    }

    $token = enzona_token();
    $apiBase = enzona_api_base();
    $uuidPath = rawurlencode($transactionUuid);
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json',
        'Authorization: Bearer ' . $token,
    ];

    $completeOk = false;
    $statusData = [];

    list($status, $statusData) = enzona_http(
        'POST',
        $apiBase . '/payment/v1.0.0/payments/' . $uuidPath . '/complete',
        $headers,
        '{}'
    );
    $completeOk = $status >= 200 && $status < 300;

    if (!$completeOk) {
        list($status, $statusData) = enzona_http(
            'GET',
            $apiBase . '/payment/v1.0.0/payments/' . $uuidPath,
            ['Accept: application/json', 'Authorization: Bearer ' . $token],
            null
        );
    }

    $statusName = enzona_extract_status($statusData);
    $paid = enzona_is_paid_status($statusName, $statusData)
        || ($completeOk && !enzona_is_failed_status($statusName));

    if ($order) {
        if ($paid && $order['payment_status'] !== 'pagado') {
            update_row('orders', [
                'payment_status' => 'pagado',
                'paid_at'        => to_db_dt(gmdate('c')),
                'payment_detail' => json_encode($statusData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ], 'id = ?', [$order['id']]);
            $order['payment_status'] = 'pagado';
        } elseif ($order['payment_status'] === 'pendiente' && enzona_is_failed_status($statusName)) {
            update_row('orders', [
                'payment_status' => 'fallido',
                'payment_detail' => json_encode($statusData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ], 'id = ?', [$order['id']]);
            $order['payment_status'] = 'fallido';
        } elseif (!empty($statusData)) {
            update_row('orders', [
                'payment_detail' => json_encode($statusData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ], 'id = ?', [$order['id']]);
        }
    }

    return [$paid, $statusName, $completeOk, $order];
}
