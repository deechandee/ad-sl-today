<?php
declare(strict_types=1);

define('ADSL_PRIVATE', __DIR__);
define('ADSL_WEBROOT', dirname(__DIR__, 2));

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
ini_set('display_errors', '0');

require __DIR__ . '/http.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/shape.php';
require __DIR__ . '/uploads.php';
require __DIR__ . '/router.php';

foreach (['auth', 'ads', 'categories', 'ad_levels', 'checkout', 'notifications'] as $routeFile) {
    require __DIR__ . "/routes/$routeFile.php";
}

route('GET', '/health', [], function (Request $req) {
    respond(['status' => 'ok', 'db' => (int) q_val('SELECT 1') === 1]);
});
