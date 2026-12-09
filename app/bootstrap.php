<?php
declare(strict_types=1);

use App\Helpers\ErrorHandler;

ini_set('display_errors', '0');

$root = dirname(__DIR__);
$config = require $root . '/config/app.php';
date_default_timezone_set($config['timezone']);

require_once __DIR__ . '/autoload.php';
ErrorHandler::register($root . '/storage/logs/app.log');

$environment = getenv('APP_ENV');
if ($environment === false && is_file($root . '/.env')) {
    $fileConfig = @parse_ini_file($root . '/.env', false, INI_SCANNER_RAW);
    if ($fileConfig === false) {
        throw new RuntimeException('Konfigurasi .env tidak dapat dibaca.');
    }
    $environment = $fileConfig['APP_ENV'] ?? false;
}

$config['environment'] = $environment === false ? 'production' : $environment;
if (!in_array($config['environment'], ['local', 'test', 'production'], true)) {
    throw new RuntimeException('APP_ENV tidak valid.');
}

return $config;
