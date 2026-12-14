<?php
declare(strict_types=1);

/** An error that is turned into a JSON response with the given HTTP status. */
final class HttpError extends RuntimeException
{
    public array $payload;

    public function __construct(int $status, string $message, array $extra = [])
    {
        parent::__construct($message, $status);
        $this->payload = ['message' => $message] + $extra;
    }
}

/** The current HTTP request, already parsed. */
final class Request
{
    public string $method;
    public string $path;
    public array $query;
    public array $body;
    public array $params = [];
    public ?array $user = null;

    public static function capture(): self
    {
        $req = new self();
        $req->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $pos = strpos($uri, '/api/v1');
        $path = $pos === false ? $uri : substr($uri, $pos + strlen('/api/v1'));
        $path = '/' . trim($path, '/');
        $req->path = $path;
        $req->query = $_GET;

        $type = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($type, 'application/json') !== false) {
            $decoded = json_decode((string) file_get_contents('php://input'), true);
            $req->body = is_array($decoded) ? $decoded : [];
        } elseif ($req->method === 'POST') {
            $req->body = $_POST;
        } else {
            $raw = (string) file_get_contents('php://input');
            parse_str($raw, $parsed);
            $req->body = is_array($parsed) ? $parsed : [];
        }
        return $req;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->body);
    }

    /** Trimmed string value of a body field ('' when missing or not a scalar). */
    public function str(string $key): string
    {
        $v = $this->body[$key] ?? '';
        return is_scalar($v) ? trim((string) $v) : '';
    }

    public function token(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        if (!$header && function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strtolower($name) === 'authorization') {
                    $header = $value;
                }
            }
        }
        if ($header && stripos($header, 'Bearer ') === 0) {
            return trim(substr($header, 7));
        }
        $fallback = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? null;
        return $fallback ? trim($fallback) : null;
    }
}

/** Collects field errors and throws Node-compatible "Validation failed" JSON. */
final class Validator
{
    private array $errors = [];

    public function add(string $field, string $message): void
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
    }

    public function check(): void
    {
        if ($this->errors) {
            $list = [];
            foreach ($this->errors as $field => $message) {
                $list[] = ['field' => $field, 'message' => $message];
            }
            throw new HttpError(400, 'Validation failed', ['errors' => $list]);
        }
    }
}

function respond($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function digits_count(string $value): int
{
    return strlen((string) preg_replace('/\D/', '', $value));
}

function is_valid_id($value): bool
{
    return (is_string($value) || is_int($value)) && ctype_digit((string) $value) && (int) $value > 0;
}

function to_bool($value): ?bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value) && ($value === 0 || $value === 1)) {
        return (bool) $value;
    }
    if (is_string($value)) {
        $v = strtolower($value);
        if (in_array($v, ['true', '1'], true)) {
            return true;
        }
        if (in_array($v, ['false', '0'], true)) {
            return false;
        }
    }
    return null;
}

/** "Home & Garden" -> "home-and-garden"; matches the Node slugify. */
function slugify(string $name): string
{
    $s = strtolower(trim($name));
    $s = str_replace('&', 'and', $s);
    $s = (string) preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-');
}
