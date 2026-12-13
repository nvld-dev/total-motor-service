<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Repositories\ExpenseRepository;
use App\Services\Csrf;
use App\Services\CustomerService;
use App\Services\ExpenseProblem;
use App\Services\ExpenseService;
use App\Services\Session;
use JsonException;
use stdClass;

final class ExpenseController
{
    private const RECEIPTS = 'expense_receipts';

    public function __construct(
        private readonly string $appName,
        private readonly string $environment,
        private readonly Csrf $csrf,
        private readonly Session $session,
    ) {
    }

    public function index(array $account): void
    {
        $this->respond(function () use ($account): void {
            $this->listing($account, $_GET);
        });
    }

    public function search(array $account): void
    {
        $this->respond(function () use ($account): void {
            $this->listing($account, WebResponse::expectsJson() ? $this->body() : $_POST);
        });
    }

    private function listing(array $account, array $input): void
    {
        $listing = $this->service()->listing($input);
        $listing['token'] = $this->csrf->token();
        if (WebResponse::expectsJson()) {
            WebResponse::json([
                'html' => View::capture('pages/expenses-data', $listing),
                'summary' => $listing['summary'],
            ]);
            return;
        }
        View::render('layouts/base', [
            'title' => 'Pengeluaran',
            'appName' => $this->appName,
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan',
                'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'active' => 'pengeluaran',
            'page' => 'pages/expenses',
            'script' => '/assets/js/expenses.js',
            'pageData' => compact('listing'),
            'accountName' => $account['nama'],
            'csrfToken' => $listing['token'],
        ]);
    }

    public function form(array $account): void
    {
        $this->respond(function () use ($account): void {
            $id = isset($_GET['id']) ? $this->id() : null;
            $record = $id === null ? null : $this->service()->detail($id);
            $key = bin2hex(random_bytes(16));
            $entries = $this->session->get(self::RECEIPTS) ?? [];
            $entries[$key] = ['record' => $id, 'user' => (int) $account['id_user'], 'version' => $record['version'] ?? null];
            $this->session->put(self::RECEIPTS, array_slice($entries, -64, null, true));
            $this->session->persistAndClose();
            WebResponse::json(['request_key' => $key, 'record' => $record, 'today' => date('Y-m-d')]);
        });
    }

    public function create(array $account): void
    {
        $this->respond(fn () => $this->save($account, null));
    }

    public function update(array $account): void
    {
        $this->respond(fn () => $this->save($account, $this->id()));
    }

    private function save(array $account, ?int $id): void
    {
        $input = $this->body();
        $user = (int) $account['id_user'];
        $key = $input['request_key'] ?? null;
        unset($input['request_key']);
        $service = $this->service();
        $data = $service->validate($input, $id !== null);
        $entries = $this->session->get(self::RECEIPTS) ?? [];
        $entry = is_string($key) ? ($entries[$key] ?? null) : null;
        if ($entry === null || $entry['user'] !== $user || $entry['record'] !== $id || $entry['version'] !== $data['version']) {
            throw new ExpenseProblem(409, 'Kunci formulir tidak tersedia. Periksa daftar sebelum membuka formulir baru.');
        }
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        $replay = isset($entry['fingerprint']);
        if ($replay) {
            if (!hash_equals($entry['fingerprint'], $fingerprint)) {
                throw new ExpenseProblem(409, 'Formulir sudah dipakai dengan isian berbeda. Periksa daftar pengeluaran.');
            }
            $savedId = $entry['result'];
        } else {
            // Hold the PHP session lock through database commit and receipt persistence.
            $savedId = $service->save($id, $user, $data);
            $entries[$key] += ['fingerprint' => $fingerprint, 'result' => $savedId];
            $this->session->put(self::RECEIPTS, $entries);
        }
        $this->session->persistAndClose();
        WebResponse::json([
            'id' => $savedId, 'replay' => $replay,
            'message' => $id === null ? 'Pengeluaran berhasil ditambahkan.' : 'Perubahan pengeluaran berhasil disimpan.',
        ], $id === null && !$replay ? 201 : 200);
    }

    private function id(): int
    {
        return CustomerService::positiveId($_GET['id'] ?? null) ?? throw new ExpenseProblem(400, 'ID pengeluaran tidak valid.');
    }

    private function service(): ExpenseService
    {
        $pdo = Database::connect(Database::settings($this->environment));
        return new ExpenseService($pdo, new ExpenseRepository($pdo));
    }

    private function body(): array
    {
        if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0])) !== 'application/json') {
            throw new ExpenseProblem(415, 'Gunakan format JSON untuk permintaan ini.');
        }
        $raw = file_get_contents('php://input', false, null, 0, 524289);
        if ($raw === false || strlen($raw) > 524288) {
            throw new ExpenseProblem(413, 'Data pengeluaran terlalu panjang.');
        }
        try {
            $data = json_decode($raw, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ExpenseProblem(400, 'Data pengeluaran tidak dapat dibaca.');
        }
        if (!$data instanceof stdClass) {
            throw new ExpenseProblem(400, 'Data pengeluaran tidak valid.');
        }
        return (array) $data;
    }

    private function respond(callable $action): void
    {
        try {
            $action();
        } catch (ExpenseProblem $error) {
            if (WebResponse::expectsJson()) {
                WebResponse::json(['message' => $error->getMessage(), 'errors' => $error->errors], $error->status);
            } else {
                WebResponse::problem($error->status, $error->getMessage());
            }
        }
    }
}
