<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\View;
use App\Services\Csrf;

final class DashboardController
{
    public function __construct(private readonly string $appName, private readonly Csrf $csrf)
    {
    }

    public function show(array $account): void
    {
        View::render('layouts/base', [
            'title' => 'Dashboard',
            'appName' => $this->appName,
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'active' => 'dashboard',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan', 'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'page' => 'pages/dashboard',
            'accountName' => $account['nama'],
            'csrfToken' => $this->csrf->token(),
        ]);
    }
}
