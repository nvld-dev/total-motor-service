<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';

$checks = [
    'PHP CLI 8.3.x (' . PHP_VERSION . ', ' . (PHP_ZTS ? 'ZTS' : 'NTS') . ')' => PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 3,
    'PDO' => extension_loaded('pdo'),
    'Driver PDO MySQL' => extension_loaded('pdo') && in_array('mysql', PDO::getAvailableDrivers(), true),
    'Ekstensi mbstring' => extension_loaded('mbstring'),
    'Zona waktu Asia/Jakarta' => date_default_timezone_get() === 'Asia/Jakarta',
    'Bahasa id dan mata uang IDR' => $config['locale'] === 'id' && $config['currency'] === 'IDR',
    'APP_ENV (' . $config['environment'] . ')' => in_array($config['environment'], ['local', 'test', 'production'], true),
    'Autoload App\\Helpers\\ErrorHandler' => class_exists(App\Helpers\ErrorHandler::class, false),
    'Direktori log dapat ditulis' => is_writable(dirname(__DIR__) . '/storage/logs'),
];

foreach ($checks as $name => $ok) {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
}

exit(in_array(false, $checks, true) ? 1 : 0);
