<?php
declare(strict_types=1);

const ROLE_LEVELS = ['user' => 0, 'moderator' => 1, 'admin_assistant' => 2, 'admin' => 3];
const ALL_ROLES = ['user', 'moderator', 'admin_assistant', 'admin'];

function b64url(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function b64url_decode(string $text): string
{
    return (string) base64_decode(strtr($text, '-_', '+/'), true);
}

function jwt_encode(array $payload): string
{
    $head = b64url((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $body = b64url((string) json_encode($payload));
    $sig = b64url(hash_hmac('sha256', "$head.$body", (string) cfg('jwt_secret'), true));
    return "$head.$body.$sig";
}

function jwt_decode(string $token): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }
    [$head, $body, $sig] = $parts;
    $expected = b64url(hash_hmac('sha256', "$head.$body", (string) cfg('jwt_secret'), true));
    if (!hash_equals($expected, $sig)) {
        return null;
    }
    $payload = json_decode(b64url_decode($body), true);
    if (!is_array($payload) || ($payload['exp'] ?? 0) < time()) {
        return null;
    }
    return $payload;
}

function issue_token(array $user): string
{
    $days = (int) cfg('jwt_expires_days', 7);
    return jwt_encode([
        'userId' => (string) $user['id'],
        'role' => $user['role'],
        'iat' => time(),
        'exp' => time() + $days * 86400,
    ]);
}

/** Middleware: requires a valid JWT and loads the current user (re-checked on every request). */
function authenticate(Request $req): void
{
    $token = $req->token();
    if (!$token) {
        throw new HttpError(401, 'Not authorized, no token provided');
    }
    $payload = jwt_decode($token);
    $user = $payload && is_valid_id($payload['userId'] ?? null)
        ? q_one('SELECT * FROM users WHERE id = ?', [(int) $payload['userId']])
        : null;
    if (!$payload) {
        throw new HttpError(401, 'Not authorized, invalid or expired token');
    }
    if (!$user) {
        throw new HttpError(401, 'Not authorized, user no longer exists');
    }
    if ((int) $user['blocked'] === 1) {
        throw new HttpError(403, 'Your account has been blocked. Please contact support.');
    }
    $req->user = $user;
}

function role_level(?array $user): int
{
    return ROLE_LEVELS[$user['role'] ?? ''] ?? -1;
}

function require_level(Request $req, int $minLevel): void
{
    if (role_level($req->user) < $minLevel) {
        throw new HttpError(403, 'Forbidden: insufficient permissions');
    }
}

function is_moderator(Request $req): void { require_level($req, ROLE_LEVELS['moderator']); }
function is_manager(Request $req): void { require_level($req, ROLE_LEVELS['admin_assistant']); }
function is_admin(Request $req): void { require_level($req, ROLE_LEVELS['admin']); }
