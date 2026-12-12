<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'test') {
    http_response_code(404);
    return;
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$public = dirname(__DIR__) . '/public';
if ($path === '/assets/icons/favicon.svg') {
    return false;
}

$delay = in_array($path, ['/api/transaksi', '/api/transaksi/pembayaran'], true)
    && ($_SERVER['HTTP_X_FIXTURE_HOLD_RESPONSE'] ?? '') === '1';
if ($delay) {
    ob_start();
}
require $public . '/index.php';
if ($delay) {
    usleep(10000000);
    ob_end_flush();
}
