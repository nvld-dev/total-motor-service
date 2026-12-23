<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\Environment;
use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Services\Csrf;
use App\Services\ReceiptService;
use App\Services\TransactionInput;
use App\Services\TransactionProblem;

final class ReceiptController
{
    public function __construct(
        private readonly array $config,
        private readonly string $environment,
        private readonly Csrf $csrf,
    ) {
    }

    public function show(array $account): void
    {
        header('Cache-Control: no-store');
        try {
            $id = TransactionInput::positiveInt($_GET['id_transaksi'] ?? null, 'id_transaksi');
            $pdo = Database::connect(Database::settings($this->environment));
            $receipt = (new ReceiptService($pdo))->detail($id);
        } catch (TransactionProblem $error) {
            WebResponse::problem($error->status, $error->getMessage());
            return;
        }

        View::render('layouts/base', [
            'title' => 'Preview Nota', 'appName' => $this->config['name'],
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan',
                'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'active' => 'transaksi', 'page' => 'pages/receipt', 'script' => '/assets/js/receipt.js',
            'stylesheet' => '/assets/css/receipt.css',
            'pageData' => [
                'receipt' => $receipt,
                'workshopName' => $this->config['name'],
                'workshopAddress' => trim(Environment::get('WORKSHOP_ADDRESS') ?? ''),
                'workshopWhatsApp' => trim(Environment::get('WORKSHOP_WHATSAPP') ?? ''),
            ],
            'accountName' => $account['nama'], 'csrfToken' => $this->csrf->token(),
        ]);
    }
}
