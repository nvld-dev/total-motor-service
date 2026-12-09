<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'test') {
    http_response_code(404);
    exit;
}

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/login') {
    return false;
}

// Simulate the HTTPS parameter set by a TLS-terminating web server.
$_SERVER['HTTPS'] = 'on';
require dirname(__DIR__) . '/public/index.php';
