<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Repositories\CustomerRepository;
use App\Services\Csrf;
use App\Services\CustomerProblem;
use App\Services\CustomerService;
use App\Services\Session;
use JsonException;

final class CustomerController
{
    private const RECEIPTS = 'customerCreateReceipts';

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
        } catch (CustomerProblem $error) {
            $this->problem($error);
        }
    }

    private function renderIndex(array $account, array $filters): void
    {
        $listing = $this->service()->listing($filters);
        $listing['token'] = $this->csrf->token();
        if (WebResponse::expectsJson()) {
            WebResponse::json(['html' => View::capture('pages/customers-data', $listing)]);
            return;
        }
        View::render('layouts/base', [
            'title' => 'Data Pelanggan',
            'compactTitle' => 'Pelanggan',
            'appName' => $this->appName,
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'active' => 'pelanggan',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan', 'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'page' => 'pages/customers',
            'script' => '/assets/js/customers.js',
            'pageData' => ['listing' => $listing],
            'accountName' => $account['nama'],
            'csrfToken' => $listing['token'],
        ]);
    }

    public function detail(): void
    {
        try {
            $customer = $this->service()->detail($this->id());
            $fields = ['nama_pelanggan', 'no_whatsapp', 'alamat', 'is_active', 'version', 'can_delete', 'delete_reason'];
            WebResponse::json(array_intersect_key($customer, array_flip($fields)) + [
                'html' => View::capture('pages/customer-detail', compact('customer')),
            ]);
        } catch (CustomerProblem $error) {
            $this->problem($error);
        }
    }

    public function create(): void
    {
        try {
            $data = $this->body();
            $key = $data['request_key'] ?? null;
            if (!is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/', $key)) {
                throw new CustomerProblem(422, 'Buka kembali formulir untuk membuat permintaan baru.');
            }
            // Sesi tetap terkunci selama penyimpanan dan pencatatan hasil.
            $receipts = $this->session->get(self::RECEIPTS) ?? [];
            $created = !isset($receipts[$key]);
            if ($created) {
                $receipts[$key] = $this->service()->create($data);
                $this->session->put(self::RECEIPTS, array_slice($receipts, -64, null, true));
            }
            WebResponse::json(['id' => $receipts[$key], 'message' => 'Pelanggan berhasil ditambahkan.'], $created ? 201 : 200);
        } catch (CustomerProblem $error) {
            $this->problem($error);
        }
    }

    public function update(): void
    {
        $this->mutate('update', 'Perubahan pelanggan berhasil disimpan.');
    }

    public function status(): void
    {
        try {
            $data = $this->body();
            $this->service()->changeStatus($this->id(), $data);
            WebResponse::json(['message' => $data['active'] ? 'Pelanggan berhasil diaktifkan.' : 'Pelanggan berhasil dinonaktifkan.']);
        } catch (CustomerProblem $error) {
            $this->problem($error);
        }
    }

    public function delete(): void
    {
        $this->mutate('delete', 'Pelanggan berhasil dihapus.');
    }

    private function mutate(string $operation, string $message): void
    {
        try {
            $this->service()->{$operation}($this->id(), $this->body());
            WebResponse::json(['message' => $message]);
        } catch (CustomerProblem $error) {
            $this->problem($error);
        }
    }

    private function service(): CustomerService
    {
        $pdo = Database::connect(Database::settings($this->environment));
        return new CustomerService($pdo, new CustomerRepository($pdo));
    }

    private function id(): int
    {
        return CustomerService::positiveId($_GET['id'] ?? null) ?? throw new CustomerProblem(400, 'ID pelanggan tidak valid.');
    }

    private function body(): array
    {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($type !== 'application/json') {
            throw new CustomerProblem(415, 'Gunakan format JSON untuk menyimpan perubahan.');
        }
        $raw = file_get_contents('php://input', false, null, 0, 524289);
        if ($raw === false || strlen($raw) > 524288) {
            throw new CustomerProblem(413, 'Data pelanggan terlalu panjang.');
        }
        try {
            $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new CustomerProblem(400, 'Data pelanggan tidak dapat dibaca.');
        }
        if (!is_array($data)) {
            throw new CustomerProblem(400, 'Data pelanggan tidak valid.');
        }
        return $data;
    }

    private function problem(CustomerProblem $error): void
    {
        WebResponse::json(['message' => $error->getMessage(), 'errors' => $error->errors], $error->status);
    }
}
