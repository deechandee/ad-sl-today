<?php
declare(strict_types=1);

require __DIR__ . '/private/bootstrap.php';

try {
    $request = Request::capture();
    send_cors_headers();
    if ($request->method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
    dispatch($request);
} catch (HttpError $e) {
    respond($e->payload, $e->getCode() ?: 500);
} catch (PDOException $e) {
    error_log('[adsl] database error: ' . $e->getMessage());
    $duplicate = ($e->errorInfo[1] ?? 0) === 1062;
    respond(['message' => $duplicate ? 'Duplicate value' : 'Database error'], $duplicate ? 409 : 500);
} catch (Throwable $e) {
    error_log('[adsl] ' . $e);
    respond(['message' => 'Internal server error'], 500);
}
