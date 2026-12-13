<?php
// /api/admin/settings.php
// GET → todos los ajustes.
// PUT → guarda uno o varios. Acepta:
//        { settings: [{key, value}, ...] }
//        { clave: "valor", ... }

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

$method = strtoupper($_SERVER['REQUEST_METHOD']);

if ($method === 'GET') {
    $rows = [];
    foreach (fetch_all('SELECT `key`, `value` FROM settings ORDER BY `key`') as $row) {
        $rows[] = ['key' => $row['key'], 'value' => $row['value']];
    }
    json_out(['settings' => $rows]);
}

if ($method === 'PUT' || $method === 'POST') {
    $body = body_json();
    $rows = [];

    if (isset($body['settings']) && is_array($body['settings'])) {
        $rows = $body['settings'];
    } else {
        foreach ($body as $key => $value) {
            if (is_scalar($value)) {
                $rows[] = ['key' => $key, 'value' => $value];
            }
        }
    }

    if (!$rows) {
        fail('No hay ajustes que guardar.', 422);
    }

    $pdo = db();
    $st = $pdo->prepare(
        'INSERT INTO settings (`key`, `value`) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
    );

    $pdo->beginTransaction();
    try {
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = clean_str(isset($row['key']) ? $row['key'] : '', 64);
            if ($key === '' || !preg_match('/^[A-Za-z0-9_]{1,64}$/', $key)) {
                fail('Clave de ajuste inválida.', 422);
            }
            $value = isset($row['value']) ? (string) $row['value'] : '';
            if (strlen($value) > 60000) {
                fail('El valor de «' . $key . '» es demasiado largo.', 422);
            }
            $st->execute([$key, $value]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    json_out(['ok' => true]);
}

fail('Método no permitido.', 405);
