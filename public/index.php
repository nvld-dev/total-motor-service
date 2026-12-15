<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\CustomerController;
use App\Controllers\DashboardController;
use App\Controllers\ExpenseController;
use App\Controllers\FinancialReportController;
use App\Controllers\InventoryController;
use App\Controllers\PriceController;
use App\Controllers\ReminderController;
use App\Controllers\ServiceItemController;
use App\Controllers\SparepartController;
use App\Controllers\TransactionController;
use App\Controllers\ReceiptController;
use App\Controllers\TransactionPageController;
use App\Controllers\ServiceHistoryController;
use App\Controllers\VehicleController;
use App\Helpers\WebRouter;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\Csrf;
use App\Services\LoginRateLimiter;
use App\Services\Session;

header_remove('X-Powered-By');
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');

$root = dirname(__DIR__);
$config = require $root . '/app/bootstrap.php';
$environment = $config['environment'];
$loadAuthConfig = require $root . '/config/auth.php';
$settings = $loadAuthConfig($environment);
$https = in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true);

$session = new Session(
    $settings['storage'] . '/sessions', $settings['idleTimeout'], $settings['absoluteLifetime'], $https, $environment,
);
$users = new UserRepository($environment);
$limiter = new LoginRateLimiter(
    $settings['storage'] . '/limiter', $settings['loginLimit'], $settings['sourceLimit'], $settings['loginWindow'],
);
$csrf = new Csrf($session);
$authController = new AuthController($config['name'], $session, new AuthService($users, $limiter), $csrf);
$dashboard = new DashboardController($config['name'], $csrf, $environment, $session);
$customers = new CustomerController($config['name'], $environment, $csrf, $session);
$vehicles = new VehicleController($config['name'], $environment, $csrf, $session);
$spareparts = new SparepartController($config['name'], $environment, $csrf, $session);
$serviceItems = new ServiceItemController($config['name'], $environment, $csrf, $session);
$inventory = new InventoryController($config['name'], $environment, $csrf, $session);
$prices = new PriceController($config['name'], $environment, $csrf, $session);
$transactions = new TransactionController($environment, $session);
$transactionPages = new TransactionPageController($config['name'], $environment, $csrf);
$serviceHistory = new ServiceHistoryController($config['name'], $environment, $csrf);
$reminders = new ReminderController($config['name'], $environment, $csrf, $session);
$expenses = new ExpenseController($config['name'], $environment, $csrf, $session);
$financialReports = new FinancialReportController($environment, $session, $config['name'], $csrf);
$receipts = new ReceiptController($config, $environment, $csrf);
$router = new WebRouter($session, new AuthMiddleware($session, $users), new GuestMiddleware(), new CsrfMiddleware($csrf));
$router->dispatch(require $root . '/routes/web.php', $environment, $https);
