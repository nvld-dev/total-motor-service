<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Repositories\SparepartRepository;
use App\Services\Csrf;
use App\Services\CustomerService;
use App\Services\Session;
use App\Services\SparepartProblem;
use App\Services\SparepartService;
use JsonException;

final class SparepartController
{
    private const RECEIPTS = 'sparepart_create_receipts';

    public function __construct(
        private readonly string $appName,
        private readonly string $environment,
        private readonly Csrf $csrf,
        private readonly Session $session,
    ) {
    }

    public function index(array $account): void
    {
        $this->renderIndex($account, []);
    }

    public function search(array $account): void
    {
        try {
            $this->renderIndex($account, WebResponse::expectsJson() ? $this->body() : $_POST);
        } catch (SparepartProblem $error) {
            $this->problem($error);
        }
    }

    private function renderIndex(array $account, array $filters): void
    {
        $listing = $this->service()->listing($filters);
        $listing['token'] = $this->csrf->token();
        if (WebResponse::expectsJson()) {
            WebResponse::json(['html' => View::capture('pages/spareparts-data', $listing)]);
            return;
        }
        View::render('layouts/base', [
            'title' => 'Data Suku Cadang',
            'compactTitle' => 'Suku Cadang',
            'appName' => $this->appName,
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'active' => 'suku-cadang',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan', 'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'page' => 'pages/spareparts',
            'script' => '/assets/js/spareparts.js',
            'pageData' => ['listing' => $listing],
            'accountName' => $account['nama'],
            'csrfToken' => $listing['token'],
        ]);
    }

    public function detail(): void
    {
        try {
            $part = $this->service()->detail($this->id());
            $fields = ['kode_sparepart', 'nama_sparepart', 'kategori', 'satuan', 'is_active', 'version', 'can_delete', 'delete_reason'];
            WebResponse::json(array_intersect_key($part, array_flip($fields)) + [
                'html' => View::capture('pages/sparepart-detail', compact('part')),
            ]);
        } catch (SparepartProblem $error) {
            $this->problem($error);
        }
    }

    public function create(): void
    {
        try {
            $data = $this->body();
            $key = $data['request_key'] ?? null;
            if (!is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/', $key)) {
                throw new SparepartProblem(422, 'Buka kembali formulir untuk membuat permintaan baru.');
            }
            ksort($data);
            $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
            // Keep the PHP session locked while saving the row and its receipt.
            $receipts = $this->session->get(self::RECEIPTS) ?? [];
            $receipt = $receipts[$key] ?? null;
            $created = $receipt === null;
            if ($created) {
                $receipt = ['id' => $this->service()->create($data), 'fingerprint' => $fingerprint];
                $receipts[$key] = $receipt;
                $this->session->put(self::RECEIPTS, array_slice($receipts, -64, null, true));
            } elseif (!hash_equals($receipt['fingerprint'], $fingerprint)) {
                throw new SparepartProblem(409, 'Permintaan ini sudah dipakai. Buka kembali formulir untuk membuat permintaan baru.');
            }
            WebResponse::json(['id' => $receipt['id'], 'message' => 'Suku cadang berhasil ditambahkan.'], $created ? 201 : 200);
        } catch (SparepartProblem $error) {
            $this->problem($error);
        }
    }

    public function update(): void
    {
        $this->mutate(static function (SparepartService $service, int $id, array $data): string {
            $service->update($id, $data);
            return 'Perubahan suku cadang berhasil disimpan.';
        });
    }

    public function status(): void
    {
        $this->mutate(static function (SparepartService $service, int $id, array $data): string {
            $service->changeStatus($id, $data);
            return $data['active'] ? 'Suku cadang berhasil diaktifkan.' : 'Suku cadang berhasil dinonaktifkan.';
        });
    }

    public function delete(): void
    {
        $this->mutate(static function (SparepartService $service, int $id, array $data): string {
            $service->delete($id, $data);
            return 'Suku cadang berhasil dihapus.';
        });
    }

    private function mutate(callable $operation): void
    {
        try {
            $id = $this->id();
            $data = $this->body();
            WebResponse::json(['message' => $operation($this->service(), $id, $data)]);
        } catch (SparepartProblem $error) {
            $this->problem($error);
        }
    }

    private function service(): SparepartService
    {
        $pdo = Database::connect(Database::settings($this->environment));
        return new SparepartService($pdo, new SparepartRepository($pdo));
    }

    private function id(): int
    {
        return CustomerService::positiveId($_GET['id'] ?? null) ?? throw new SparepartProblem(400, 'ID suku cadang tidak valid.');
    }

    private function body(): array
    {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($type !== 'application/json') {
            throw new SparepartProblem(415, 'Gunakan format JSON untuk permintaan ini.');
        }
        $raw = file_get_contents('php://input', false, null, 0, 32769);
        if ($raw === false || strlen($raw) > 32768) {
            throw new SparepartProblem(413, 'Data suku cadang terlalu panjang.');
        }
        try {
            $data = json_decode($raw, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new SparepartProblem(400, 'Data suku cadang tidak dapat dibaca.');
        }
        if (!$data instanceof \stdClass) {
            throw new SparepartProblem(400, 'Data suku cadang tidak valid.');
        }
        return (array) $data;
    }

    private function problem(SparepartProblem $error): void
    {
        WebResponse::json(['message' => $error->getMessage(), 'errors' => $error->errors], $error->status);
    }
}
