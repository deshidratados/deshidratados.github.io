<?php
// GET /api/health.php
//
// Comprobación rápida del stack: PHP vivo y base de datos accesible.
// Útil para monitoreo y para validar el despliegue en ETECSA.

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('GET');

$dbOk = false;
$dbError = null;
try {
    fetch_value('SELECT 1');
    $dbOk = true;
} catch (Throwable $e) {
    $dbError = 'Base de datos no disponible.';
}

json_out([
    'ok'      => $dbOk,
    'php'     => PHP_VERSION,
    'time'    => gmdate('c'),
    'database' => $dbOk ? 'ok' : 'error',
    'error'   => $dbError,
], $dbOk ? 200 : 503);
