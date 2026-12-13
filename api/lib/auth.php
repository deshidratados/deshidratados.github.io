<?php
// Sesiones del panel y CSRF. Sustituye a Supabase Auth.

declare(strict_types=1);

function session_start_app()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    session_name('saludvida_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token()
{
    session_start_app();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/**
 * Devuelve la cuenta de administrador de la sesión, o null.
 */
function current_admin()
{
    session_start_app();
    if (empty($_SESSION['admin_id'])) {
        return null;
    }

    $row = fetch_one(
        'SELECT id, email, name, active, last_login_at FROM admin_users WHERE id = ? AND active = 1',
        [$_SESSION['admin_id']]
    );
    if (!$row) {
        $_SESSION = [];
        return null;
    }
    $row['active'] = (bool) $row['active'];
    $row['last_login_at'] = iso_dt($row['last_login_at']);
    return $row;
}

function require_admin()
{
    require_same_origin();
    $admin = current_admin();
    if (!$admin) {
        fail('Sesión requerida. Vuelve a entrar en el panel.', 401);
    }
    return $admin;
}

/**
 * Exige el token CSRF en métodos que escriben.
 */
function require_csrf()
{
    if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }
    session_start_app();
    $sent = isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '';
    $saved = isset($_SESSION['csrf']) ? $_SESSION['csrf'] : '';
    if ($sent === '' || $saved === '' || !hash_equals($saved, $sent)) {
        fail('Token de seguridad inválido. Recarga el panel.', 403);
    }
}

/**
 * Inicia sesión. Devuelve la cuenta o null si las credenciales fallan.
 */
function login_admin($email, $password)
{
    $email = mb_strtolower(trim((string) $email));
    if ($email === '' || $password === '') {
        return null;
    }

    $row = fetch_one(
        'SELECT id, email, name, password_hash, active FROM admin_users WHERE email_norm = ? LIMIT 1',
        [$email]
    );
    if (!$row || !(bool) $row['active'] || !password_verify($password, $row['password_hash'])) {
        return null;
    }

    // Rehash si el coste de bcrypt cambió en el servidor.
    if (password_needs_rehash($row['password_hash'], PASSWORD_BCRYPT)) {
        update_row('admin_users', [
            'password_hash' => password_hash($password, PASSWORD_BCRYPT),
        ], 'id = ?', [$row['id']]);
    }

    session_start_app();
    session_regenerate_id(true);
    $_SESSION = [
        'admin_id' => $row['id'],
        'csrf'     => bin2hex(random_bytes(32)),
    ];

    update_row('admin_users', ['last_login_at' => to_db_dt(gmdate('c'))], 'id = ?', [$row['id']]);

    return [
        'id'   => $row['id'],
        'email' => $row['email'],
        'name' => $row['name'],
        'active' => true,
    ];
}

function logout_admin()
{
    session_start_app();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
