<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Services\Csrf;
use App\Services\ServiceHistoryService;
use App\Services\TransactionInput;
use App\Services\TransactionProblem;
use JsonException;

final class ServiceHistoryController
{
    public function __construct(
        private readonly string $appName,
        private readonly string $environment,
        private readonly Csrf $csrf,
    ) {
    }

    public function index(array $account): void
    {
        try {
            $this->listing($account, $_GET);
        } catch (TransactionProblem $error) {
            $this->problem($error);
        }
    }

    public function search(array $account): void
    {
        try {
            $this->listing($account, WebResponse::expectsJson() ? $this->body() : $_POST);
        } catch (TransactionProblem $error) {
            $this->problem($error);
        }
    }

    public function detail(array $account): void
    {
        try {
            $id = TransactionInput::positiveInt($_GET['id_transaksi'] ?? null, 'id_transaksi');
            $record = $this->service()->detail($id);
            $this->render($account, 'Detail Riwayat Servis', 'service-history-detail', compact('record'));
        } catch (TransactionProblem $error) {
            $this->problem($error);
        }
    }

    private function listing(array $account, array $input): void
    {
        $listing = $this->service()->listing($input) + ['token' => $this->csrf->token()];
        if (WebResponse::expectsJson()) {
            WebResponse::json(['html' => View::capture('pages/service-history-data', $listing)]);
            return;
        }
        $this->render($account, 'Riwayat Servis', 'service-history', compact('listing'), '/assets/js/service-history.js');
    }

    private function render(array $account, string $title, string $page, array $pageData, ?string $script = null): void
    {
        View::render('layouts/base', [
            'title' => $title, 'compactTitle' => 'Riwayat Servis', 'appName' => $this->appName,
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan',
                'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'active' => 'riwayat', 'page' => 'pages/' . $page, 'script' => $script, 'pageData' => $pageData,
            'accountName' => $account['nama'], 'csrfToken' => $this->csrf->token(),
        ]);
    }

    private function service(): ServiceHistoryService
    {
        return new ServiceHistoryService(Database::connect(Database::settings($this->environment)));
    }

    private function body(): array
    {
        $raw = file_get_contents('php://input', false, null, 0, 8193);
        try {
            if (is_string($raw) && strlen($raw) <= 8192 && str_starts_with(ltrim($raw), '{')) {
                return json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            }
        } catch (JsonException) {
            // Use the same response for malformed and oversized input.
        }
        throw new TransactionProblem(400, 'Data pencarian tidak valid.');
    }

    private function problem(TransactionProblem $error): void
    {
        $message = array_values($error->errors)[0] ?? $error->getMessage();
        if (WebResponse::expectsJson()) {
            WebResponse::json(['message' => $message, 'errors' => $error->errors], $error->status);
            return;
        }
        WebResponse::problem($error->status, $message);
    }
}
