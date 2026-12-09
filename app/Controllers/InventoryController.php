<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Repositories\InventoryRepository;
use App\Services\Csrf;
use App\Services\InventoryProblem;
use App\Services\InventoryService;
use App\Services\Session;
use JsonException;

final class InventoryController
{
    private const RECEIPTS = 'inventory_receipts';

    public function __construct(
        private readonly string $appName,
        private readonly string $environment,
        private readonly Csrf $csrf,
        private readonly Session $session,
    ) {
    }

    public function index(array $account): void
    {
        $this->renderIndex($account, ($_GET['tab'] ?? '') === 'batch', []);
    }

    public function search(array $account): void
    {
        $this->filter($account, false);
    }

    public function searchBatches(array $account): void
    {
        $this->filter($account, true);
    }

    public function movement(): void
    {
        $this->detail(false);
    }

    public function batch(): void
    {
        $this->detail(true);
    }

    public function parts(): void
    {
        try {
            WebResponse::json($this->service()->activeParts($this->body()['q'] ?? null));
        } catch (InventoryProblem $error) {
            $this->problem($error);
        }
    }

    public function issueKey(): void
    {
        $receipts = $this->session->get(self::RECEIPTS) ?? [];
        $key = bin2hex(random_bytes(16));
        $receipts[$key] = [];
        $this->session->put(self::RECEIPTS, array_slice($receipts, -64, null, true));
        $this->session->persistAndClose();
        WebResponse::json(['request_key' => $key]);
    }

    public function receive(array $account): void
    {
        try {
            $data = $this->body();
            $key = $data['request_key'] ?? null;
            $receipts = $this->session->get(self::RECEIPTS) ?? [];
            if (!is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/', $key) || !isset($receipts[$key])) {
                throw new InventoryProblem(409, 'Kunci formulir tidak tersedia. Periksa riwayat sebelum membuka formulir baru.');
            }
            unset($data['request_key']);
            $service = $this->service();
            $receipt = $service->validateReceipt($data);
            $fingerprint = hash('sha256', json_encode($receipt, JSON_THROW_ON_ERROR));
            $previous = $receipts[$key];
            if (isset($previous['fingerprint']) && !hash_equals($previous['fingerprint'], $fingerprint)) {
                throw new InventoryProblem(409, 'Isi formulir berubah setelah percobaan simpan. Periksa riwayat atau kirim ulang dengan isi yang sama.');
            }
            $result = $service->receive($receipt, (int) $account['id_user'], $previous['id'] ?? null,
                function (int $id) use ($key, $receipts, $fingerprint): void {
                    $receipts[$key] = compact('id', 'fingerprint');
                    $this->session->put(self::RECEIPTS, $receipts);
                    $this->session->persistAndClose();
                });
            WebResponse::json(['id' => $result['id'], 'message' => 'Stok masuk berhasil dicatat.'], $result['created'] ? 201 : 200);
        } catch (InventoryProblem $error) {
            $this->problem($error);
        }
    }

    private function filter(array $account, bool $batches): void
    {
        try {
            $this->renderIndex($account, $batches, WebResponse::expectsJson() ? $this->body() : $_POST);
        } catch (InventoryProblem $error) {
            $this->problem($error);
        }
    }

    private function renderIndex(array $account, bool $batches, array $input): void
    {
        $listing = $this->service()->listing($batches, $input);
        $listing['token'] = $this->csrf->token();
        if (WebResponse::expectsJson()) {
            WebResponse::json(['html' => View::capture('pages/inventory-data', $listing)]);
            return;
        }
        View::render('layouts/base', [
            'title' => 'Persediaan',
            'appName' => $this->appName,
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'active' => 'persediaan',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan',
                'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'page' => 'pages/inventory',
            'script' => '/assets/js/inventory.js',
            'pageData' => compact('listing'),
            'accountName' => $account['nama'],
            'csrfToken' => $listing['token'],
        ]);
    }

    private function detail(bool $batch): void
    {
        try {
            $record = $this->service()->detail($batch, $_GET['id'] ?? null);
            WebResponse::json(['html' => View::capture('pages/inventory-detail', compact('record', 'batch'))]);
        } catch (InventoryProblem $error) {
            $this->problem($error);
        }
    }

    private function service(): InventoryService
    {
        $pdo = Database::connect(Database::settings($this->environment));
        return new InventoryService($pdo, new InventoryRepository($pdo));
    }

    private function body(): array
    {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($type !== 'application/json') {
            throw new InventoryProblem(415, 'Gunakan format JSON untuk permintaan ini.');
        }
        $raw = file_get_contents('php://input', false, null, 0, 32769);
        if ($raw === false || strlen($raw) > 32768) {
            throw new InventoryProblem(413, 'Data persediaan terlalu panjang.');
        }
        try {
            $data = json_decode($raw, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InventoryProblem(400, 'Data persediaan tidak dapat dibaca.');
        }
        if (!$data instanceof \stdClass) {
            throw new InventoryProblem(400, 'Data persediaan tidak valid.');
        }
        return (array) $data;
    }

    private function problem(InventoryProblem $error): void
    {
        WebResponse::json(['message' => $error->getMessage(), 'errors' => $error->errors], $error->status);
    }
}
