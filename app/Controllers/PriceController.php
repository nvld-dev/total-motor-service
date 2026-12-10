<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\WebResponse;
use App\Helpers\View;
use App\Repositories\PriceRepository;
use App\Services\Csrf;
use App\Services\PriceProblem;
use App\Services\PriceService;
use App\Services\Session;
use JsonException;

final class PriceController
{
    private const RECEIPTS = 'sale_price_receipts';

    public function __construct(
        private readonly string $appName,
        private readonly string $environment,
        private readonly Csrf $csrf,
        private readonly Session $session,
    ) {
    }

    public function index(array $account): void
    {
        $this->listing($account, false);
    }

    public function history(array $account): void
    {
        $this->listing($account, true);
    }

    private function listing(array $account, bool $history): void
    {
        $this->respond(function () use ($account, $history): void {
            $input = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
                ? (WebResponse::expectsJson() ? $this->body() : $_POST)
                : $_GET;
            $listing = $this->service()->listing($history, $input);
            $listing['token'] = $this->csrf->token();
            if (WebResponse::expectsJson()) {
                WebResponse::json(['html' => View::capture('pages/prices-data', $listing)]);
                return;
            }
            View::render('layouts/base', [
                'title' => $history ? 'Riwayat Harga' : 'Pengelolaan Harga',
                'appName' => $this->appName,
                'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
                'active' => 'harga',
                'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan',
                    'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
                'page' => 'pages/prices',
                'script' => '/assets/js/prices.js',
                'pageData' => compact('listing'),
                'accountName' => $account['nama'],
                'csrfToken' => $listing['token'],
            ]);
        });
    }

    public function detail(): void
    {
        $this->part(false);
    }

    public function form(): void
    {
        $this->part(true);
    }

    private function part(bool $edit): void
    {
        $this->respond(function () use ($edit): void {
            $service = $this->service();
            $id = $service->id($_GET['id'] ?? null);
            $record = $service->detail($id, $edit);
            $data = ['html' => View::capture('pages/price-detail', compact('record', 'edit'))];
            if ($edit) {
                $key = bin2hex(random_bytes(16));
                $entries = $this->session->get(self::RECEIPTS) ?? [];
                $entries[$key] = ['part' => $id, 'version' => $record['version']];
                $this->session->put(self::RECEIPTS, array_slice($entries, -64, null, true));
                $data += array_intersect_key($record, array_flip(['version', 'harga_jual', 'biaya_tersedia']));
                $data['request_key'] = $key;
            }
            WebResponse::json($data);
        });
    }

    public function historyDetail(): void
    {
        $this->respond(function (): void {
            $service = $this->service();
            $entry = $service->historyRecord($service->id($_GET['id'] ?? null));
            WebResponse::json(['html' => View::capture('pages/price-detail', compact('entry'))]);
        });
    }

    public function update(array $account): void
    {
        $this->respond(function () use ($account): void {
            $service = $this->service();
            $id = $service->id($_GET['id'] ?? null);
            $data = $this->body();
            $key = $data['request_key'] ?? null;
            unset($data['request_key']);
            $update = $service->validate($data);
            // Keep the session lock through database commit and receipt persistence.
            $entries = $this->session->get(self::RECEIPTS) ?? [];
            $entry = is_string($key) ? ($entries[$key] ?? null) : null;
            if ($entry === null || $entry['part'] !== $id || $entry['version'] !== $update['version']) {
                throw new PriceProblem(409, 'Kunci formulir tidak tersedia. Periksa riwayat sebelum membuka formulir baru.');
            }
            $fingerprint = hash('sha256', json_encode($update, JSON_THROW_ON_ERROR));
            if (isset($entry['fingerprint'])) {
                if (!hash_equals($entry['fingerprint'], $fingerprint)) {
                    throw new PriceProblem(409, 'Formulir sudah dipakai. Buka kembali formulir untuk mengubah harga jual.');
                }
                $historyId = $entry['id'];
            } else {
                $historyId = $service->update($id, (int) $account['id_user'], $update);
                $entries[$key] += ['id' => $historyId, 'fingerprint' => $fingerprint];
                $this->session->put(self::RECEIPTS, $entries);
            }
            $this->session->persistAndClose();
            WebResponse::json(['id' => $historyId,
                'message' => $historyId === null ? 'Harga jual tetap sama.' : 'Perubahan harga jual berhasil disimpan.']);
        });
    }

    private function service(): PriceService
    {
        $pdo = Database::connect(Database::settings($this->environment));
        return new PriceService($pdo, new PriceRepository($pdo));
    }

    private function body(): array
    {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($type !== 'application/json') {
            throw new PriceProblem(415, 'Gunakan format JSON untuk permintaan ini.');
        }
        $raw = file_get_contents('php://input', false, null, 0, 32769);
        if ($raw === false || strlen($raw) > 32768) {
            throw new PriceProblem(413, 'Data harga terlalu panjang.');
        }
        try {
            $data = json_decode($raw, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new PriceProblem(400, 'Data harga tidak dapat dibaca.');
        }
        if (!$data instanceof \stdClass) {
            throw new PriceProblem(400, 'Data harga tidak valid.');
        }
        return (array) $data;
    }

    private function respond(callable $action): void
    {
        try {
            $action();
        } catch (PriceProblem $error) {
            if (WebResponse::expectsJson()) {
                WebResponse::json(['message' => $error->getMessage(), 'errors' => $error->errors], $error->status);
            } else {
                WebResponse::problem($error->status, $error->getMessage());
            }
        }
    }
}
