<?php
declare(strict_types=1);

/** Reads a value from private/config.php (written by install.php). */
function cfg(string $key, $default = null)
{
    static $config = null;
    if ($config === null) {
        $file = __DIR__ . '/config.php';
        if (!is_file($file)) {
            throw new HttpError(503, 'The site is not installed yet. Open /install.php first.');
        }
        $config = require $file;
    }
    return $config[$key] ?? $default;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . cfg('db_host', 'localhost')
            . (cfg('db_port') ? ';port=' . cfg('db_port') : '')
            . ';dbname=' . cfg('db_name') . ';charset=utf8mb4';
        $pdo = new PDO($dsn, (string) cfg('db_user'), (string) cfg('db_pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $i = 1;
    foreach ($params as $value) {
        if (is_int($value) || is_bool($value)) {
            $st->bindValue($i, (int) $value, PDO::PARAM_INT);
        } elseif ($value === null) {
            $st->bindValue($i, null, PDO::PARAM_NULL);
        } else {
            $st->bindValue($i, (string) $value, PDO::PARAM_STR);
        }
        $i++;
    }
    $st->execute();
    return $st;
}

function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function q_val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function placeholders(array $items): string
{
    return implode(',', array_fill(0, count($items), '?'));
}

/** Current UTC time as a DATETIME(3) string. */
function db_now(): string
{
    $t = microtime(true);
    return gmdate('Y-m-d H:i:s', (int) $t) . '.' . sprintf('%03d', (int) (($t - floor($t)) * 1000));
}

/** DATETIME(3) string -> ISO-8601 UTC string like JavaScript's toISOString(). */
function iso(?string $dt): ?string
{
    if ($dt === null || $dt === '') {
        return null;
    }
    $dt = str_replace(' ', 'T', $dt);
    if (!str_contains($dt, '.')) {
        $dt .= '.000';
    }
    return substr($dt . '000', 0, 23) . 'Z';
}

/** Parses a DATETIME string (UTC) into a unix timestamp. */
function ts(?string $dt): ?int
{
    if ($dt === null || $dt === '') {
        return null;
    }
    $t = strtotime(substr($dt, 0, 19) . ' UTC');
    return $t === false ? null : $t;
}

/** Updates the given columns of one row, always bumping updated_at. */
function update_row(string $table, int $id, array $fields): void
{
    $fields['updated_at'] = db_now();
    $sets = [];
    $params = [];
    foreach ($fields as $column => $value) {
        $sets[] = "`$column` = ?";
        $params[] = $value;
    }
    $params[] = $id;
    q("UPDATE `$table` SET " . implode(', ', $sets) . ' WHERE id = ?', $params);
}
