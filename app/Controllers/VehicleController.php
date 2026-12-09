<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Repositories\CustomerRepository;
use App\Repositories\VehicleRepository;
use App\Services\Csrf;
use App\Services\CustomerService;
use App\Services\Session;
use App\Services\VehicleProblem;
use App\Services\VehicleService;
use JsonException;

final class VehicleController
{
    private const RECEIPTS = 'vehicleCreateReceipts';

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
        } catch (VehicleProblem $error) {
            $this->problem($error);
        }
    }

    private function renderIndex(array $account, array $filters): void
    {
        $listing = $this->service()->listing($filters) + ['token' => $this->csrf->token()];
        if (WebResponse::expectsJson()) {
            WebResponse::json(['html' => View::capture('pages/vehicles-data', $listing)]);
            return;
        }
        View::render('layouts/base', [
            'title' => 'Data Kendaraan',
            'compactTitle' => 'Kendaraan',
            'appName' => $this->appName,
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'active' => 'kendaraan',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan', 'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'page' => 'pages/vehicles',
            'script' => '/assets/js/vehicles.js',
            'pageData' => ['listing' => $listing, 'maximumYear' => VehicleService::maximumYear()],
            'accountName' => $account['nama'],
            'csrfToken' => $listing['token'],
        ]);
    }

    public function detail(): void
    {
        $this->respond(function (): array {
            $vehicle = $this->service()->detail($this->id());
            $fields = ['id_pelanggan', 'no_polisi', 'merek', 'model', 'tahun', 'is_active', 'owner_name',
                'version', 'can_delete', 'delete_reason'];
            return array_intersect_key($vehicle, array_flip($fields)) + [
                'html' => View::capture('pages/vehicle-detail', compact('vehicle')),
            ];
        });
    }

    public function owners(): void
    {
        $this->respond(fn (): array => $this->service()->ownerOptions($this->body()));
    }

    public function create(): void
    {
        try {
            $data = $this->body();
            $key = $data['request_key'] ?? null;
            if (!is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/', $key)) {
                throw new VehicleProblem(422, 'Buka kembali formulir untuk membuat permintaan baru.');
            }
            // Sesi tetap terkunci sampai hasil tersimpan agar pengulangan satu permintaan memakai ID yang sama.
            $receipts = $this->session->get(self::RECEIPTS) ?? [];
            $created = !isset($receipts[$key]);
            if ($created) {
                $receipts[$key] = $this->service()->create($data);
                $this->session->put(self::RECEIPTS, array_slice($receipts, -64, null, true));
            }
            WebResponse::json(['id' => $receipts[$key], 'message' => 'Kendaraan berhasil ditambahkan.'], $created ? 201 : 200);
        } catch (VehicleProblem $error) {
            $this->problem($error);
        }
    }

    public function update(): void
    {
        $this->mutate('update', 'Perubahan kendaraan berhasil disimpan.');
    }

    public function transfer(): void
    {
        $this->mutate('transfer', 'Pemilik kendaraan berhasil dipindahkan.');
    }

    public function status(): void
    {
        $this->respond(function (): array {
            $data = $this->body();
            $this->service()->changeStatus($this->id(), $data);
            return ['message' => $data['active'] ? 'Kendaraan berhasil diaktifkan.' : 'Kendaraan berhasil dinonaktifkan.'];
        });
    }

    public function delete(): void
    {
        $this->mutate('delete', 'Kendaraan berhasil dihapus.');
    }

    private function mutate(string $operation, string $message): void
    {
        $this->respond(function () use ($operation, $message): array {
            $this->service()->{$operation}($this->id(), $this->body());
            return ['message' => $message];
        });
    }

    private function respond(callable $operation): void
    {
        try {
            WebResponse::json($operation());
        } catch (VehicleProblem $error) {
            $this->problem($error);
        }
    }

    private function service(): VehicleService
    {
        $pdo = Database::connect(Database::settings($this->environment));
        return new VehicleService($pdo, new VehicleRepository($pdo), new CustomerRepository($pdo));
    }

    private function id(): int
    {
        return CustomerService::positiveId($_GET['id'] ?? null) ?? throw new VehicleProblem(400, 'ID kendaraan tidak valid.');
    }

    private function body(): array
    {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($type !== 'application/json') {
            throw new VehicleProblem(415, 'Gunakan format JSON untuk mengirim data.');
        }
        $raw = file_get_contents('php://input', false, null, 0, 16385);
        if ($raw === false || strlen($raw) > 16384) {
            throw new VehicleProblem(413, 'Data kendaraan terlalu panjang.');
        }
        try {
            $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new VehicleProblem(400, 'Data kendaraan tidak dapat dibaca.');
        }
        if (!is_array($data) || !str_starts_with(ltrim($raw), '{')) {
            throw new VehicleProblem(400, 'Data kendaraan tidak valid.');
        }
        return $data;
    }

    private function problem(VehicleProblem $error): void
    {
        WebResponse::json(['message' => $error->getMessage(), 'errors' => $error->errors], $error->status);
    }
}
