<?php
declare(strict_types=1);

use App\Helpers\ErrorHandler;
use App\Helpers\Environment;

ini_set('display_errors', '0');

$root = dirname(__DIR__);
$config = require $root . '/config/app.php';
date_default_timezone_set($config['timezone']);

require_once __DIR__ . '/autoload.php';
ErrorHandler::register($root . '/storage/logs/app.log');

$config['environment'] = Environment::get('APP_ENV') ?? 'production';
if (!in_array($config['environment'], ['local', 'test', 'production'], true)) {
    throw new RuntimeException('APP_ENV tidak valid.');
}

return $config;
