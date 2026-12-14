<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Services\Csrf;
use App\Services\DashboardService;
use App\Services\Session;
use App\Services\TransactionProblem;

final class DashboardController
{
    public function __construct(
        private readonly string $appName,
        private readonly Csrf $csrf,
        private readonly string $environment,
        private readonly Session $session,
    ) {
    }

    public function show(array $account): void
    {
        View::render('layouts/base', [
            'title' => 'Dashboard',
            'appName' => $this->appName,
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'active' => 'dashboard',
            'script' => '/assets/js/dashboard.js',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan', 'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'page' => 'pages/dashboard',
            'accountName' => $account['nama'],
            'csrfToken' => $this->csrf->token(),
        ]);
    }

    public function index(): void
    {
        $this->session->persistAndClose();
        try {
            $pdo = Database::connect(Database::settings($this->environment));
            WebResponse::json((new DashboardService($pdo))->read($_GET));
        } catch (TransactionProblem $error) {
            $message = array_values($error->errors)[0] ?? $error->getMessage();
            WebResponse::json(['message' => $message, 'errors' => $error->errors], $error->status);
        }
    }
}
