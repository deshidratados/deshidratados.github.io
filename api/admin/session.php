<?php
// GET /api/admin/session.php
// Devuelve la sesión actual sin error: así el frontend puede preguntar
// "¿hay alguien dentro?" al arrancar el panel.

declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';

require_method('GET');
require_same_origin();

$admin = current_admin();
json_out([
    'admin' => $admin,
    'csrf'  => $admin ? csrf_token() : null,
]);
