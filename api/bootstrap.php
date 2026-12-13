<?php
// ============================================================
// Salud & Vida · Arranque común de la API
//
// Todos los endpoints hacen:
//   require __DIR__ . '/bootstrap.php';          (públicos)
//   require __DIR__ . '/../bootstrap.php';       (admin)
//
// Deja disponibles: configuración, PDO, helpers JSON, sesión y
// serializadores. No imprime nada por sí solo.
// ============================================================

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$configFile = APP_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Falta config/config.php en el servidor.']);
    exit;
}

$GLOBALS['APP_CONFIG'] = require $configFile;

require_once __DIR__ . '/lib/http.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/serializers.php';

// Las fechas se guardan en UTC; esta zona solo afecta a funciones locales
// de PHP (logs, mail…). La API siempre devuelve ISO 8601 con sufijo Z.
date_default_timezone_set('America/Havana');

// Cualquier excepción no controlada se traduce a JSON, nunca a HTML.
set_exception_handler(function ($e) {
    error_log('[api] ' . get_class($e) . ': ' . $e->getMessage());
    if ($e instanceof PDOException) {
        $sqlState = $e->getCode();
        if ($sqlState === '23000') {
            json_out(['error' => 'Ese valor ya existe o rompe una relación entre tablas.'], 409);
        }
    }
    $debug = cfg('env') === 'local' ? $e->getMessage() : null;
    json_out(array_filter([
        'error' => 'Error interno del servidor.',
        'detail' => $debug,
    ]), 500);
});

function cfg($key, $default = null)
{
    $config = isset($GLOBALS['APP_CONFIG']) ? $GLOBALS['APP_CONFIG'] : [];
    return array_key_exists($key, $config) ? $config[$key] : $default;
}
