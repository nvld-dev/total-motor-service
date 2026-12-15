<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Services\Csrf;
use App\Services\TransactionInput;
use App\Services\TransactionOptionsService;
use App\Services\TransactionProblem;
use App\Services\TransactionService;
use JsonException;
use PDO;

final class TransactionPageController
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
            $this->listing($account, array_intersect_key($_GET, ['jenis' => true, 'status_transaksi' => true]));
        } catch (TransactionProblem $error) {
            $this->problem($error);
        }
    }

    public function filter(array $account): void
    {
        try {
            $this->listing($account, WebResponse::expectsJson() ? $this->body() : $_POST);
        } catch (TransactionProblem $error) {
            $this->problem($error);
        }
    }

    public function create(array $account): void
    {
        $this->render($account, 'Transaksi Servis Baru', 'transaction-pos', ['record' => null, 'kind' => 'servis']);
    }

    public function choose(array $account): void
    {
        $this->render($account, 'Transaksi Baru', 'transaction-types', [], 'transaksi-baru');
    }

    public function createRetail(array $account): void
    {
        $this->render($account, 'Transaksi Retail Baru', 'transaction-pos', ['record' => null, 'kind' => 'retail']);
    }

    public function detail(array $account): void
    {
        $this->record($account, null);
    }

    public function edit(array $account): void
    {
        $this->record($account, 'servis');
    }

    public function editRetail(array $account): void
    {
        $this->record($account, 'retail');
    }

    public function options(): void
    {
        try {
            WebResponse::json((new TransactionOptionsService($this->connect()))->search($this->body()));
        } catch (TransactionProblem $error) {
            $this->problem($error);
        }
    }

    private function record(array $account, ?string $kind): void
    {
        try {
            $id = TransactionInput::positiveInt($_GET['id_transaksi'] ?? null, 'id_transaksi');
            $record = (new TransactionService($this->connect()))->detail($id, true);
            if ($kind !== null && $record['transaksi']['jenis'] !== $kind) {
                WebResponse::redirect('/transaksi/detail?id_transaksi=' . $id);
                return;
            }
            if ($kind !== null && !$record['edit_terkunci']) {
                $this->render($account, 'Edit Transaksi ' . ucfirst($kind), 'transaction-pos', compact('record', 'kind'));
                return;
            }
            if ($kind !== null && !WebResponse::expectsJson()) {
                http_response_code(409);
            }
            $this->render($account, 'Detail Transaksi', 'transaction-detail', compact('record'));
        } catch (TransactionProblem $error) {
            $this->problem($error);
        }
    }

    private function listing(array $account, array $filter): void
    {
        $filter['halaman'] = $filter['page'] ?? 1;
        $listing = (new TransactionService($this->connect()))->page($filter, true)
            + ['filter' => $filter, 'token' => $this->csrf->token()];
        if (WebResponse::expectsJson()) {
            WebResponse::json(['html' => View::capture('pages/transactions-data', $listing)]);
            return;
        }
        $this->render($account, 'Transaksi', 'transactions', compact('listing'));
    }

    private function render(array $account, string $title, string $page, array $pageData, string $active = 'transaksi'): void
    {
        View::render('layouts/base', [
            'title' => $title, 'compactTitle' => 'Transaksi', 'appName' => $this->appName,
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan',
                'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'active' => $active, 'page' => 'pages/' . $page, 'script' => '/assets/js/transactions.js',
            'pageData' => $pageData + ['accountId' => (int) $account['id_user']],
            'accountName' => $account['nama'], 'csrfToken' => $this->csrf->token(),
        ]);
    }

    private function connect(): PDO
    {
        return Database::connect(Database::settings($this->environment));
    }

    private function body(): array
    {
        $raw = file_get_contents('php://input', false, null, 0, 8193);
        try {
            if (is_string($raw) && strlen($raw) <= 8192 && str_starts_with(ltrim($raw), '{')) {
                return json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            }
        } catch (JsonException) {
            // Report malformed and oversized input in the same format.
        }
        throw new TransactionProblem(400, 'Data pencarian tidak valid.');
    }

    private function problem(TransactionProblem $error): void
    {
        if (WebResponse::expectsJson()) {
            WebResponse::json(['message' => $error->getMessage(), 'errors' => $error->errors], $error->status);
            return;
        }
        WebResponse::problem($error->status, $error->getMessage());
    }
}
