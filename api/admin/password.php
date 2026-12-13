<?php
// POST /api/admin/password.php
// { current_password, new_password }
//
// Cambia la contraseña de la cuenta que tiene la sesión abierta.
// Exige la contraseña actual y rota el identificador de sesión al terminar.

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

require_method('POST');

$body = body_json();
$current = isset($body['current_password']) ? $body['current_password'] : '';
$new = isset($body['new_password']) ? $body['new_password'] : '';

if (!is_scalar($current) || (string) $current === '') {
    fail('Escribe tu contraseña actual.', 422);
}
if (!is_scalar($new) || (string) $new === '') {
    fail('Escribe la nueva contraseña.', 422);
}

$current = (string) $current;
$new = (string) $new;

if (mb_strlen($new, 'UTF-8') < 8) {
    fail('La nueva contraseña debe tener al menos 8 caracteres.', 422);
}
// bcrypt trabaja con un máximo de 72 bytes: más allá se truncaría.
if (strlen($new) > 72) {
    fail('La nueva contraseña no puede superar los 72 caracteres.', 422);
}
if ($new === $current) {
    fail('La nueva contraseña debe ser distinta de la actual.', 422);
}

$row = fetch_one(
    'SELECT password_hash FROM admin_users WHERE id = ? AND active = 1',
    [$ADMIN['id']]
);
if (!$row || !password_verify($current, $row['password_hash'])) {
    fail('La contraseña actual no es correcta.', 403);
}

update_row('admin_users', [
    'password_hash' => password_hash($new, PASSWORD_BCRYPT),
], 'id = ?', [$ADMIN['id']]);

// El ID de sesión anterior deja de valer; la sesión y el CSRF se conservan.
session_regenerate_id(true);

json_out(['ok' => true]);
