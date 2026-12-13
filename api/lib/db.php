<?php
// Acceso a MariaDB: PDO único, helpers de escritura y conversión de fechas.

declare(strict_types=1);

function db()
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = cfg('db', []);
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        isset($db['host']) ? $db['host'] : '127.0.0.1',
        isset($db['port']) ? (int) $db['port'] : 3306,
        isset($db['name']) ? $db['name'] : '',
        isset($db['charset']) ? $db['charset'] : 'utf8mb4'
    );

    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 5,
    ]);

    // Todas las fechas de la API se guardan y comparan en UTC.
    $pdo->exec("SET time_zone = '+00:00'");
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");

    return $pdo;
}

function fetch_all($sql, array $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function fetch_one($sql, array $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function fetch_value($sql, array $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $value = $st->fetchColumn();
    return $value === false ? null : $value;
}

/**
 * Inserta una fila a partir de un array columna => valor.
 * Las columnas deben venir de una lista blanca del endpoint.
 */
function insert_row($table, array $data)
{
    if (!$data) {
        fail('No hay datos para insertar.', 400);
    }
    $cols = array_keys($data);
    $place = array_fill(0, count($cols), '?');
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`, `', $cols) . '`) VALUES (' . implode(', ', $place) . ')';
    $st = db()->prepare($sql);
    $st->execute(array_values($data));
    return isset($data['id']) ? $data['id'] : null;
}

/**
 * Actualiza una fila. $where es una condición con placeholders.
 */
function update_row($table, array $data, $where, array $whereParams = [])
{
    if (!$data) {
        fail('No hay datos para actualizar.', 400);
    }
    $sets = [];
    foreach (array_keys($data) as $col) {
        $sets[] = '`' . $col . '` = ?';
    }
    $sql = 'UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE ' . $where;
    $st = db()->prepare($sql);
    $st->execute(array_merge(array_values($data), $whereParams));
    return $st->rowCount();
}

function uuid_v4()
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

/**
 * MariaDB devuelve DATETIME como "Y-m-d H:i:s" en UTC.
 * La API lo expone como ISO 8601 terminado en Z.
 */
function iso_dt($value)
{
    if ($value === null || $value === '') {
        return null;
    }
    return str_replace(' ', 'T', substr((string) $value, 0, 19)) . 'Z';
}

/**
 * Convierte una fecha ISO recibida del navegador a DATETIME UTC.
 */
function to_db_dt($value)
{
    if ($value === null || $value === '') {
        return null;
    }
    try {
        $date = new DateTimeImmutable((string) $value);
    } catch (Exception $e) {
        fail('Fecha inválida.', 422);
    }
    return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

/**
 * Decodifica una columna JSON. Siempre devuelve un array.
 */
function json_col($value)
{
    if (is_array($value)) {
        return $value;
    }
    if ($value === null || $value === '') {
        return [];
    }
    $decoded = json_decode((string) $value, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Decodifica una columna JSON que puede ser nula (p. ej. payment_detail).
 */
function json_col_or_null($value)
{
    if ($value === null || $value === '') {
        return null;
    }
    $decoded = json_decode((string) $value, true);
    return $decoded === null ? null : $decoded;
}
