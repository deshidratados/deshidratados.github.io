<?php
// POST /api/subscribe.php
// Alta pública al boletín desde el pie de la tienda. Un correo repetido
// (sin distinguir mayúsculas/espacios) no genera error: la tienda responde
// igual para no revelar si ya estaba en la lista.

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('POST');
require_same_origin();

$body = body_json();
$email = mb_strtolower(clean_str(isset($body['email']) ? $body['email'] : '', 320));
$source = clean_str(isset($body['source']) ? $body['source'] : 'footer', 40);

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fail('Ese correo no parece válido.', 422);
}

$exists = fetch_value('SELECT id FROM subscribers WHERE email_norm = ? LIMIT 1', [$email]);
if (!$exists) {
    insert_row('subscribers', [
        'id'     => uuid_v4(),
        'email'  => $email,
        'source' => $source !== '' ? $source : 'footer',
    ]);
}

json_out(['ok' => true]);
