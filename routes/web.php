<?php
declare(strict_types=1);

use App\Controllers\ShowcaseController;
use App\Helpers\WebResponse;

$home = static function (?array $account): void {
    WebResponse::redirect($account === null ? '/login' : '/dashboard');
};
$showcase = static function () use ($config): void {
    ShowcaseController::show($config);
};

return [
    '/' => [
        'access' => 'optional',
        'methods' => ['GET' => $home, 'HEAD' => $home],
    ],
    '/login' => [
        'access' => 'guest',
        'methods' => ['GET' => $authController->show(...), 'HEAD' => $authController->show(...), 'POST' => $authController->login(...)],
        'csrfFailure' => $authController->csrfFailure(...),
    ],
    '/dashboard' => [
        'methods' => ['GET' => $dashboard->show(...), 'HEAD' => $dashboard->show(...)],
    ],
    '/logout' => [
        'methods' => ['POST' => $authController->logout(...)],
    ],
    '/dev/ui' => [
        'environment' => 'local',
        'access' => 'public',
        'methods' => ['GET' => $showcase, 'HEAD' => $showcase],
    ],
];
