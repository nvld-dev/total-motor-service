<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Services\Csrf;
use App\Services\FinancialReportService;
use App\Services\Session;
use App\Services\TransactionProblem;
use DateTimeImmutable;
use DateTimeZone;

final class FinancialReportController
{
    public function __construct(
        private readonly string $environment,
        private readonly Session $session,
        private readonly string $appName,
        private readonly Csrf $csrf,
    ) {
    }

    public function page(array $account): void
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
        View::render('layouts/base', [
            'title' => 'Laporan',
            'appName' => $this->appName,
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan',
                'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'active' => 'laporan',
            'page' => 'pages/financial-reports',
            'script' => '/assets/js/financial-reports.js',
            'pageData' => ['awal' => $today->format('Y-m-01'), 'akhir' => $today->format('Y-m-d')],
            'accountName' => $account['nama'],
            'csrfToken' => $this->csrf->token(),
        ]);
    }

    public function index(): void
    {
        $this->session->persistAndClose();
        try {
            $pdo = Database::connect(Database::settings($this->environment));
            WebResponse::json((new FinancialReportService($pdo))->read($_GET));
        } catch (TransactionProblem $error) {
            $message = array_values($error->errors)[0] ?? $error->getMessage();
            WebResponse::json(['message' => $message, 'errors' => $error->errors], $error->status);
        }
    }
}
