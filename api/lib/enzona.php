<?php
// ============================================================
// Integración con Enzona (Payment API v1.0.0)
//
// Flujo oficial:
//   1. POST {base}/token  (Basic consumer_key:consumer_secret)
//      grant_type=client_credentials&scope=enzona_business_payment
//   2. POST {base}/payment/v1.0.0/payments  (Bearer token)
//      → { transaction_uuid, status_code: 1113, links: [...] }
//   3. Al volver el cliente:
//        GET  {base}/payment/v1.0.0/payments/{uuid}
//        POST {base}/payment/v1.0.0/payments/{uuid}/complete
//      Solo se marca pagado si el estado pasa a 1111 (ACEPTADA).
//
// Enzona NO añade parámetros a return_url: el pedido debe ir en esa URL.
// Las credenciales viven en config/config.php → payments.enzona y nunca
// llegan al navegador.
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

    // En algunas VMs/instalaciones PHP no está configurado curl.cainfo; si el
    // bundle del sistema existe, lo usamos para validar TLS correctamente.
    $cainfo = ini_get('curl.cainfo');
    if (!is_string($cainfo) || $cainfo === '' || !is_file($cainfo)) {
        $candidates = [
            dirname(__DIR__, 2) . '/config/cacert.pem',
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/certs/ca-bundle.crt',
            '/etc/ssl/cert.pem',
        ];
        $configured = cfg('ca_bundle');
        if (is_string($configured) && $configured !== '') {
            array_unshift($candidates, $configured);
        }
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && is_file($candidate)) {
                $opts[CURLOPT_CAINFO] = $candidate;
                break;
            }
        }
    }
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
        // Útil en los registros cuando Enzona responde HTML (mantenimiento).
        if (trim((string) $raw) !== '') {
            $data['_raw'] = substr((string) $raw, 0, 500);
        }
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
 * Importe esperado en CUP para un pedido concreto, según los ajustes actuales.
 */
function enzona_order_amount_cup(array $order)
{
    $settings = [];
    foreach (fetch_all('SELECT `key`, `value` FROM settings WHERE `key` IN (?, ?, ?)', [
        'rateCUP', 'rateEUR', 'currencyBase',
    ]) as $row) {
        $settings[$row['key']] = $row['value'];
    }

    return enzona_amount_cup(
        isset($order['total']) ? (float) $order['total'] : 0,
        isset($settings['currencyBase']) ? $settings['currencyBase'] : 'CUP',
        isset($settings['rateCUP']) ? $settings['rateCUP'] : 0,
        isset($settings['rateEUR']) ? $settings['rateEUR'] : 0
    );
}

/**
 * Identificador de operación del comercio: 12 dígitos, como esperan los SDK
 * de Enzona. Se guarda junto al pedido para verificarlo al confirmar.
 */
function enzona_new_merchant_op_id()
{
    return sprintf('%06d%06d', random_int(0, 999999), random_int(0, 999999));
}

/**
 * Añade parámetros a una URL. Si la URL es una ruta del SPA
 * (https://host/#/pago/exito), los parámetros se añaden dentro del hash para
 * que react-router los lea como search params.
 */
function enzona_append_query($url, array $params)
{
    $pos = strpos($url, '#');
    $base = $pos !== false ? substr($url, 0, $pos) : $url;
    $hash = $pos !== false ? substr($url, $pos) : '';
    $target = $pos !== false ? $hash : $url;

    // No duplicar parámetros que ya vengan en el destino (por ejemplo, el
    // número de pedido que el checkout pone en return_url).
    $existing = [];
    $qpos = strpos($target, '?');
    if ($qpos !== false) {
        parse_str(substr($target, $qpos + 1), $existing);
        foreach (array_keys($existing) as $key) {
            unset($params[$key]);
        }
    }
    if (!$params) {
        return $url;
    }

    $query = http_build_query($params);
    if ($pos !== false) {
        $sep = strpos($hash, '?') === false ? '?' : '&';
        return $base . $hash . $sep . $query;
    }
    $sep = strpos($url, '?') === false ? '?' : '&';
    return $url . $sep . $query;
}

/**
 * Decodifica el JSON guardado en orders.payment_detail.
 */
function enzona_detail(array $order)
{
    $raw = isset($order['payment_detail']) ? $order['payment_detail'] : null;
    if (is_array($raw)) {
        return $raw;
    }
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * JSON de payment_detail conservando los datos de la petición original.
 */
function enzona_detail_json(array $order, array $state, array $statusData, array $extra = [])
{
    $detail = enzona_detail($order);
    $detail['state'] = $state;
    $detail['last_status'] = $statusData;
    foreach ($extra as $key => $value) {
        $detail[$key] = $value;
    }
    return json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function enzona_mark_paid(array $order, array $state, array $statusData, array $extra = [])
{
    if ($order['payment_status'] === 'pagado') {
        return $order;
    }
    $extra['result'] = 'paid';
    $paidAt = !empty($statusData['updated_at']) ? to_db_dt($statusData['updated_at']) : to_db_dt(gmdate('c'));
    update_row('orders', [
        'payment_status' => 'pagado',
        'paid_at'        => $paidAt,
        'payment_detail' => enzona_detail_json($order, $state, $statusData, $extra),
    ], 'id = ?', [$order['id']]);
    $order['payment_status'] = 'pagado';
    return $order;
}

function enzona_mark_failed(array $order, array $state, array $statusData)
{
    if ($order['payment_status'] !== 'pendiente') {
        return $order;
    }
    update_row('orders', [
        'payment_status' => 'fallido',
        'payment_detail' => enzona_detail_json($order, $state, $statusData, ['result' => 'failed']),
    ], 'id = ?', [$order['id']]);
    $order['payment_status'] = 'fallido';
    return $order;
}

function enzona_save_status(array $order, array $state, array $statusData, array $extra = [])
{
    update_row('orders', [
        'payment_detail' => enzona_detail_json($order, $state, $statusData, $extra),
    ], 'id = ?', [$order['id']]);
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
    $amountCUP = enzona_order_amount_cup($order);
    $invoiceNo = 'SV-' . strtoupper(substr($orderId, 0, 8)) . '-' . substr((string) time(), -6);

    // Modo de prueba local: no llama a Enzona, pero conserva el mismo contrato
    // y pasa por una pasarela simulada. Así el pedido nunca aparece pagado
    // sin que el cliente vea un paso de pago.
    if (enzona_mock_enabled()) {
        $transactionUuid = 'mock-' . $orderId . '-' . time();
        $link = enzona_mock_url($orderId, $returnUrl, $cancelUrl, $amountCUP);

        update_row('orders', [
            'payment_ref' => $transactionUuid,
            'payment_url' => $link,
        ], 'id = ?', [$orderId]);

        return [
            'paymentUrl'      => $link,
            'transactionUuid' => $transactionUuid,
            'invoiceNo'       => $invoiceNo,
            'amountCUP'       => $amountCUP,
            'mock'            => true,
        ];
    }

    $c = enzona_config();
    $token = enzona_token();
    $apiBase = enzona_api_base();
    $merchantOpId = enzona_new_merchant_op_id();
    $currency = 'CUP';

    $amountNum = number_format(round((float) $amountCUP, 2), 2, '.', '');
    // Enzona espera un entero (el ejemplo usa 1212). Evitamos valores muy
    // grandes (p. ej. concatenar UUID+tiempo) porque pueden ser rechazados.
    $invoiceNumeric = (int) substr((string) time(), -6) * 1000 + random_int(100, 999);
    if ($invoiceNumeric <= 0) {
        $invoiceNumeric = random_int(1000, 2147483647);
    }

    $payload = [
        'merchant_uuid'  => $c['merchant_uuid'],
        'merchant_op_id' => (int) $merchantOpId,
        'amount'         => [
            'total'   => $amountNum,
            'details' => [
                'shipping' => '0.00',
                'discount' => '0.00',
                'tax'      => '0.00',
                'tip'      => '0.00',
            ],
        ],
        'description'    => 'Pedido Salud y Vida ' . substr($orderId, 0, 8),
        'return_url'     => $returnUrl,
        'currency'       => $currency,
        // Una línea consolidada: Enzona exige que la suma de las líneas
        // coincida con el total del desglose.
        'items' => [[
            'quantity'    => 1,
            'price'       => $amountNum,
            'name'        => 'Pedido Salud y Vida',
            'description' => 'Pedido ' . substr($orderId, 0, 8),
            'tax'         => '0.00',
        ]],
        'invoice_number' => $invoiceNumeric,
        'cancel_url'     => $cancelUrl !== '' ? $cancelUrl : $returnUrl,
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
        json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)
    );

    if ($status < 200 || $status >= 300) {
        $detail = '';
        if (is_array($data)) {
            foreach (['message', 'description', 'detail', 'error_description', 'error'] as $k) {
                if (isset($data[$k]) && is_scalar($data[$k]) && trim((string) $data[$k]) !== '') {
                    $detail = (string) $data[$k];
                    break;
                }
            }
            if ($detail === '' && isset($data['fault']) && is_array($data['fault'])) {
                foreach (['message', 'description'] as $k) {
                    if (isset($data['fault'][$k]) && is_scalar($data['fault'][$k])) {
                        $detail = trim((string) $data['fault'][$k]);
                        break;
                    }
                }
            }
        }
        error_log('[enzona] create-payment ' . $status . ': ' . json_encode($data, JSON_UNESCAPED_UNICODE));
        $msg = 'Enzona rechazó la creación del pago (HTTP ' . $status . ')';
        if ($detail !== '') {
            $msg .= ': ' . mb_substr($detail, 0, 180);
        }
        throw new RuntimeException($msg);
    }

    $transactionUuid = isset($data['transaction_uuid']) ? (string) $data['transaction_uuid'] : '';
    if ($transactionUuid === '') {
        error_log('[enzona] Sin transaction_uuid: ' . json_encode($data, JSON_UNESCAPED_UNICODE));
        throw new RuntimeException('Enzona no devolvió el identificador de la transacción.');
    }

    // El enlace de pago es el que tiene rel=confirm (no confiar en la
    // posición dentro del array).
    $link = '';
    if (isset($data['links']) && is_array($data['links'])) {
        foreach ($data['links'] as $item) {
            if (!is_array($item) || empty($item['href'])) {
                continue;
            }
            if (isset($item['rel']) && strcasecmp((string) $item['rel'], 'confirm') === 0) {
                $link = (string) $item['href'];
                break;
            }
            if ($link === '') {
                $link = (string) $item['href'];
            }
        }
    }
    if ($link === '') {
        $link = $apiBase . '/payment/v1.0.0/payments/checkout/' . rawurlencode($transactionUuid);
    }

    // Guardamos el importe y la operación esperados para verificarlos cuando
    // el cliente vuelva. Sin esto no se puede detectar un pago manipulado.
    $detail = enzona_detail($order);
    unset($detail['last_status'], $detail['state'], $detail['complete_ok'], $detail['verification_error'], $detail['result']);
    $detail['request'] = [
        'merchant_op_id'  => $merchantOpId,
        'amount'          => $amountCUP,
        'currency'        => $currency,
        'invoice_number'  => $invoiceNo,
        'env'             => (string) $c['env'],
        'created_at'      => gmdate('c'),
    ];

    update_row('orders', [
        'payment_ref'    => $transactionUuid,
        'payment_url'    => $link,
        'payment_detail' => json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ], 'id = ?', [$orderId]);

    return [
        'paymentUrl'      => $link,
        'transactionUuid' => $transactionUuid,
        'invoiceNo'       => $invoiceNo,
        'amountCUP'       => $amountCUP,
        'mock'            => false,
    ];
}

// ------------------------------------------------------------
// Estados de Enzona (Payment API v1.0.0)
//   1111 aceptada · 1112 fallida · 1113 pendiente · 1114 reversada
//   1115 reembolsada · 1116 confirmada por el comprador · 1117 cancelada
//   1118 activada · 1119 desactivada
// Solo 1111 implica que el dinero se cobró y el pedido puede marcarse pagado.
// ------------------------------------------------------------

function enzona_status_code(array $data)
{
    foreach (['status_code', 'statusCode'] as $key) {
        if (array_key_exists($key, $data) && is_numeric($data[$key])) {
            return (int) $data[$key];
        }
    }
    if (isset($data['operations']) && is_array($data['operations'])) {
        foreach ($data['operations'] as $op) {
            if (is_array($op)) {
                $code = enzona_status_code($op);
                if ($code !== null) {
                    return $code;
                }
            }
        }
    }
    return null;
}

function enzona_status_text(array $data)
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

function enzona_extract_status(array $data)
{
    $code = enzona_status_code($data);
    if ($code !== null) {
        return (string) $code;
    }
    return enzona_status_text($data);
}

/**
 * Clasifica la respuesta de Enzona.
 * Devuelve code/text y si el pago está pagado (1111), confirmado (1116) o
 * fallido/cancelado (1112, 1114, 1115, 1117).
 */
function enzona_payment_state(array $data)
{
    $code = enzona_status_code($data);
    $text = enzona_status_text($data);

    if ($code !== null) {
        $paid = ($code === 1111);
        $confirmed = ($code === 1116);
        $failed = in_array($code, [1112, 1114, 1115, 1117], true);
    } else {
        // Respaldo por texto: solo si la respuesta no trae status_code.
        $paid = (bool) preg_match('/aceptad|accepted|completad|completed|pagad|paid|aprobad|success/i', $text);
        $confirmed = !$paid && (bool) preg_match('/confirm/i', $text);
        $failed = (bool) preg_match('/cancel|fail|fallid|expirad|rechaz|deneg|revers|refund|devuelt/i', $text);
    }

    return [
        'code'      => $code,
        'text'      => $text,
        'paid'      => $paid,
        'confirmed' => $confirmed,
        'failed'    => $failed,
    ];
}

function enzona_state_label(array $state)
{
    if ($state['code'] !== null) {
        return (string) $state['code'];
    }
    return (string) $state['text'];
}

/**
 * Comprueba que el pago devuelto por Enzona corresponde al pedido: moneda,
 * importe total y merchant_op_id. Devuelve '' si todo coincide o el motivo
 * del rechazo.
 */
function enzona_verify_order(array $order, array $data)
{
    $detail = enzona_detail($order);
    $request = isset($detail['request']) && is_array($detail['request']) ? $detail['request'] : [];

    $expectedAmount = isset($request['amount']) ? (string) $request['amount'] : '';
    if ($expectedAmount === '') {
        $expectedAmount = enzona_order_amount_cup($order);
    }
    $expectedCurrency = isset($request['currency']) && $request['currency'] !== ''
        ? strtoupper((string) $request['currency'])
        : 'CUP';
    $expectedOp = isset($request['merchant_op_id']) ? (string) $request['merchant_op_id'] : '';

    $currency = isset($data['currency']) ? strtoupper((string) $data['currency']) : '';
    if ($currency !== '' && $currency !== $expectedCurrency) {
        return 'La moneda del pago no coincide con la del pedido.';
    }

    $gotAmount = '';
    if (isset($data['amount']) && is_array($data['amount']) && isset($data['amount']['total'])) {
        $gotAmount = (string) $data['amount']['total'];
    }
    if ($gotAmount !== '' && $expectedAmount !== '') {
        $normalized = number_format((float) $gotAmount, 2, '.', '');
        $expected = number_format((float) $expectedAmount, 2, '.', '');
        if ($normalized !== $expected) {
            return 'El importe del pago no coincide con el del pedido.';
        }
    }

    $gotOp = '';
    foreach (['merchant_op_id', 'merchantOpId'] as $key) {
        if (isset($data[$key]) && (string) $data[$key] !== '') {
            $gotOp = (string) $data[$key];
            break;
        }
    }
    if ($expectedOp !== '' && $gotOp !== '') {
        $normExpected = preg_replace('/\D/', '', $expectedOp);
        $normGot = preg_replace('/\D/', '', $gotOp);
        if ($normExpected !== '' && $normGot !== '' && !hash_equals($normExpected, $normGot)) {
            return 'La operación del pago no coincide con la del pedido.';
        }
    }

    return '';
}

/**
 * Consulta el estado de un pago (solo GET, nunca modifica la transacción).
 *
 * El gateway de producción (api.enzona.net) devuelve a veces 401
 * "Invalid Credentials" de forma intermitente aunque el token sea válido.
 * En ese caso consultamos el estado en el gateway de respaldo de Enzona,
 * que sirve los mismos datos de este comercio. El origen se devuelve para
 * que el llamador valide importe/moneda/operación antes de marcar pagado.
 *
 * Devuelve [httpStatus, data, source].
 */
function enzona_get_payment_status($transactionUuid, $token, $apiBase)
{
    $uuidPath = rawurlencode((string) $transactionUuid);
    $headers = [
        'Accept: application/json',
        'Authorization: Bearer ' . $token,
    ];

    list($status, $data) = enzona_http(
        'GET',
        $apiBase . '/payment/v1.0.0/payments/' . $uuidPath,
        $headers,
        null
    );

    if ($status === 401) {
        // Reintentar con un token recién emitido antes de usar el respaldo.
        $token = enzona_token();
        $headers['Authorization'] = 'Bearer ' . $token;
        list($status, $data) = enzona_http(
            'GET',
            $apiBase . '/payment/v1.0.0/payments/' . $uuidPath,
            $headers,
            null
        );
        if ($status === 401 && strpos($apiBase, 'apisandbox.enzona.net') === false) {
            list($fbStatus, $fbData) = enzona_http(
                'GET',
                'https://apisandbox.enzona.net/payment/v1.0.0/payments/' . $uuidPath,
                $headers,
                null
            );
            if ($fbStatus >= 200 && $fbStatus < 300) {
                return [$fbStatus, $fbData, 'https://apisandbox.enzona.net'];
            }
            error_log('[enzona] get-payment-fallback ' . $fbStatus . ': ' . json_encode($fbData, JSON_UNESCAPED_UNICODE));
        }
    }

    return [$status, $data, $apiBase];
}

/**
 * Cierra/consulta una transacción y marca el pedido si Enzona confirma.
 * Devuelve [paid, status, completeOk, order|null].
 */
function enzona_confirm_payment($transactionUuid, $orderId = '')
{
    $transactionUuid = trim((string) $transactionUuid);
    $orderId = trim((string) $orderId);

    // El pedido se busca por su id (que viaja en return_url) o, si no, por el
    // UUID guardado. Cuando llegan ambos, el UUID válido es siempre el del
    // pedido: nunca se acepta un UUID ajeno para cobrar otro pedido.
    $order = null;
    if ($orderId !== '') {
        $order = fetch_one('SELECT * FROM orders WHERE id = ?', [$orderId]);
    }
    if (!$order && $transactionUuid !== '') {
        $order = fetch_one('SELECT * FROM orders WHERE payment_ref = ?', [$transactionUuid]);
    }
    if (!$order) {
        return [false, '', false, null];
    }

    $transactionUuid = isset($order['payment_ref']) ? (string) $order['payment_ref'] : '';
    if ($transactionUuid === '') {
        return [false, '', false, $order];
    }

    // Idempotencia: si ya está pagado, no repetimos llamadas a Enzona.
    if ($order['payment_status'] === 'pagado') {
        return [true, 'pagado', true, $order];
    }

    if (enzona_mock_enabled() && strpos($transactionUuid, 'mock-') === 0) {
        // Solo aceptamos el identificador que quedó guardado en el pedido.
        // Así no basta con inventar un «mock-…» para marcar un pedido pagado.
        if (hash_equals((string) $order['payment_ref'], $transactionUuid)) {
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
    $authHeaders = [
        'Accept: application/json',
        'Authorization: Bearer ' . $token,
    ];

    // 1) Consultar el estado real. El retorno del navegador no prueba nada.
    list($getStatus, $statusData, $statusSource) = enzona_get_payment_status($transactionUuid, $token, $apiBase);

    if ($getStatus < 200 || $getStatus >= 300) {
        error_log('[enzona] get-payment-retry ' . $getStatus . ': ' . json_encode($statusData, JSON_UNESCAPED_UNICODE));
        return [false, 'http_' . $getStatus, false, $order];
    }

    $state = enzona_payment_state($statusData);
    $usedFallback = ($statusSource !== $apiBase);

    if ($state['paid']) {
        // Si la confirmación vino del gateway de respaldo, validamos también
        // importe, moneda y merchant_op_id antes de marcar el pedido pagado.
        $paidExtra = [];
        if ($usedFallback) {
            $mismatch = enzona_verify_order($order, $statusData);
            if ($mismatch !== '') {
                error_log('[enzona] Verificación fallida pedido ' . $order['id'] . ': ' . $mismatch);
                enzona_save_status($order, $state, $statusData, [
                    'verification_error' => $mismatch,
                    'verified_via'       => $statusSource,
                ]);
                return [false, 'mismatch', false, $order];
            }
            $paidExtra['verified_via'] = $statusSource;
        }
        $order = enzona_mark_paid($order, $state, $statusData, $paidExtra);
        return [true, enzona_state_label($state), false, $order];
    }

    if ($state['failed']) {
        $order = enzona_mark_failed($order, $state, $statusData);
        return [false, enzona_state_label($state), false, $order];
    }

    if (!$state['confirmed']) {
        // Pendiente (1113) o estado desconocido: no se cobra ni se marca pagado.
        enzona_save_status($order, $state, $statusData);
        return [false, enzona_state_label($state), false, $order];
    }

    // 2) El comprador ya confirmó (1116). Verificar que el pago es de este
    // pedido antes de cerrarlo: complete es lo que cobra de verdad.
    $mismatch = enzona_verify_order($order, $statusData);
    if ($mismatch !== '') {
        error_log('[enzona] Verificación fallida pedido ' . $order['id'] . ': ' . $mismatch);
        enzona_save_status($order, $state, $statusData, ['verification_error' => $mismatch]);
        return [false, 'mismatch', false, $order];
    }

    // 3) Cerrar la transacción (cobra al comprador).
    list($completeStatus, $completeData) = enzona_http(
        'POST',
        $apiBase . '/payment/v1.0.0/payments/' . $uuidPath . '/complete',
        [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . $token,
        ],
        '{}'
    );

    $completeOk = $completeStatus >= 200 && $completeStatus < 300;

    if ($completeOk) {
        $finalState = enzona_payment_state($completeData);
        if ($finalState['paid']) {
            $order = enzona_mark_paid($order, $finalState, $completeData);
            return [true, enzona_state_label($finalState), true, $order];
        }
        if ($finalState['failed']) {
            $order = enzona_mark_failed($order, $finalState, $completeData);
            return [false, enzona_state_label($finalState), true, $order];
        }
    } else {
        error_log('[enzona] complete ' . $completeStatus . ': ' . json_encode($completeData, JSON_UNESCAPED_UNICODE));
    }

    // 4) El cierre no devolvió 1111: confirmar el estado real antes de
    // decidir. Si se cobró pero la respuesta se perdió, aquí se detecta.
    list($checkStatus, $checkData, $checkSource) = enzona_get_payment_status($transactionUuid, $token, $apiBase);

    if ($checkStatus >= 200 && $checkStatus < 300) {
        $checkState = enzona_payment_state($checkData);
        if ($checkState['paid']) {
            $paidExtra = [];
            if ($checkSource !== $apiBase) {
                $mismatch = enzona_verify_order($order, $checkData);
                if ($mismatch !== '') {
                    error_log('[enzona] Verificación fallida pedido ' . $order['id'] . ': ' . $mismatch);
                    enzona_save_status($order, $checkState, $checkData, [
                        'verification_error' => $mismatch,
                        'verified_via'       => $checkSource,
                    ]);
                    return [false, 'mismatch', $completeOk, $order];
                }
                $paidExtra['verified_via'] = $checkSource;
            }
            $order = enzona_mark_paid($order, $checkState, $checkData, $paidExtra);
            return [true, enzona_state_label($checkState), $completeOk, $order];
        }
        if ($checkState['failed']) {
            $order = enzona_mark_failed($order, $checkState, $checkData);
            return [false, enzona_state_label($checkState), $completeOk, $order];
        }
        enzona_save_status($order, $checkState, $checkData, ['complete_ok' => $completeOk]);
        return [false, enzona_state_label($checkState), $completeOk, $order];
    }

    enzona_save_status($order, $state, $statusData, ['complete_ok' => $completeOk]);
    return [false, enzona_state_label($state), $completeOk, $order];
}
