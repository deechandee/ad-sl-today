<?php
declare(strict_types=1);

$GLOBALS['adsl_routes'] = [];

/** Registers a route. Path params like ":id" match one URL segment. Routes match in registration order. */
function route(string $method, string $pattern, array $middleware, callable $handler): void
{
    $regex = '#^' . preg_replace('#:([a-zA-Z]+)#', '(?P<$1>[^/]+)', $pattern) . '$#';
    $GLOBALS['adsl_routes'][] = [$method, $regex, $middleware, $handler];
}

function dispatch(Request $req): void
{
    $pathMatched = false;
    foreach ($GLOBALS['adsl_routes'] as [$method, $regex, $middleware, $handler]) {
        if (!preg_match($regex, $req->path, $m)) {
            continue;
        }
        $pathMatched = true;
        if ($method !== $req->method) {
            continue;
        }
        foreach ($m as $key => $value) {
            if (is_string($key)) {
                $req->params[$key] = $value;
            }
        }
        foreach ($middleware as $mw) {
            $mw($req);
        }
        $handler($req);
        return;
    }
    throw new HttpError(404, "Route not found: {$req->method} /api/v1{$req->path}");
}

function send_cors_headers(): void
{
    $allowed = trim((string) cfg('cors_origin', ''));
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($allowed === '' || $origin === '') {
        return;
    }
    $list = array_map('trim', explode(',', $allowed));
    if ($allowed === '*' || in_array($origin, $list, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Auth-Token');
        header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
    }
}
