<?php
// Helpers HTTP: respuestas JSON, lectura del cuerpo, validaciones básicas.

declare(strict_types=1);

function json_out($data, $status = 200)
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail($message, $status = 400, array $extra = [])
{
    json_out(array_merge(['error' => $message], $extra), $status);
}

/**
 * Comprueba el método HTTP. Acepta uno o varios: require_method('GET').
 */
function require_method($allowed)
{
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    $allowed = (array) $allowed;
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        fail('Método no permitido.', 405);
    }
}

/**
 * Lee y decodifica el cuerpo JSON. Devuelve [] si viene vacío.
 */
function body_json()
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        fail('El cuerpo de la petición no es JSON válido.', 400);
    }
    return $data;
}

/**
 * Evita que otro origen haga peticiones con la cookie del panel.
 * Los navegadores no mandan Origin en peticiones GET propias, así que
 * la ausencia de cabecera se acepta.
 */
function require_same_origin()
{
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
    if ($origin === '') {
        return;
    }
    $host = parse_url($origin, PHP_URL_HOST);
    $self = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
    $selfHost = preg_replace('/:\d+$/', '', $self);
    if (!$host || strcasecmp($host, $selfHost) !== 0) {
        fail('Origen no permitido.', 403);
    }
}

function clean_str($value, $max = 255)
{
    $value = is_scalar($value) ? (string) $value : '';
    $value = trim($value);
    return mb_substr($value, 0, $max);
}

function clean_int($value, $default = 0)
{
    if ($value === null || $value === '') {
        return $default;
    }
    return (int) $value;
}

function clean_float($value, $default = 0.0)
{
    if ($value === null || $value === '') {
        return $default;
    }
    $n = (float) $value;
    return is_finite($n) ? $n : $default;
}

function clean_bool($value)
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_string($value)) {
        return in_array(strtolower($value), ['1', 'true', 'yes', 'si', 'sí'], true);
    }
    return (bool) $value;
}

/**
 * Convierte una lista de imágenes (array o JSON) en un array limpio.
 */
function clean_images($value)
{
    if (is_string($value)) {
        $decoded = json_decode($value, true);
        $value = is_array($decoded) ? $decoded : ($value === '' ? [] : [$value]);
    }
    if (!is_array($value)) {
        return [];
    }
    $out = [];
    foreach ($value as $item) {
        if (!is_scalar($item)) {
            continue;
        }
        $item = trim((string) $item);
        if ($item !== '') {
            $out[] = mb_substr($item, 0, 1024);
        }
    }
    return array_values(array_unique($out));
}

function slugify($text, $max = 120)
{
    $text = mb_strtolower(trim((string) $text), 'UTF-8');
    $text = strtr($text, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
        'ä' => 'a', 'ë' => 'e', 'ï' => 'i', 'ö' => 'o', 'ü' => 'u',
        'ñ' => 'n', 'ç' => 'c',
    ]);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim((string) $text, '-');
    return mb_substr($text, 0, $max);
}
