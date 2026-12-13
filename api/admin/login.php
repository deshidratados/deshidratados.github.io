<?php
// POST /api/admin/login.php  { email, password }

declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';

require_method('POST');
require_same_origin();

$body = body_json();
$email = isset($body['email']) ? $body['email'] : '';
$password = isset($body['password']) ? (string) $body['password'] : '';

$admin = login_admin($email, $password);
if (!$admin) {
    fail('Usuario o contraseña incorrectos.', 401);
}

json_out([
    'ok'    => true,
    'admin' => $admin,
    'csrf'  => csrf_token(),
]);
