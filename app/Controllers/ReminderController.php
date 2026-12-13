<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Services\Csrf;
use App\Services\ReminderService;
use App\Services\ReminderWhatsAppService;
use App\Services\Session;
use App\Services\TransactionInput;
use App\Services\TransactionProblem;
use Closure;
use JsonException;
use PDO;

final class ReminderController
{
    public function __construct(
        private readonly string $appName,
        private readonly string $environment,
        private readonly Csrf $csrf,
        private readonly Session $session,
    ) {
    }

    public function page(array $account): void
    {
        View::render('layouts/base', [
            'title' => 'Pengingat Servis', 'appName' => $this->appName,
            'navigation' => require dirname(__DIR__, 2) . '/config/navigation.php',
            'navigationUrls' => ['dashboard' => '/dashboard', 'pelanggan' => '/pelanggan', 'kendaraan' => '/kendaraan',
                'suku-cadang' => '/suku-cadang', 'jasa-servis' => '/jasa-servis', 'persediaan' => '/persediaan'],
            'active' => 'pengingat', 'page' => 'pages/reminders', 'script' => '/assets/js/reminders.js',
            'accountName' => $account['nama'], 'csrfToken' => $this->csrf->token(),
            'pageData' => ['token' => $this->csrf->token(), 'administrator' => $account['id_user']],
        ]);
    }

    public function index(): void
    {
        $this->read(static function (ReminderService $service): array {
            if (array_key_exists('q', $_GET)) {
                throw TransactionInput::invalid('q', 'Kirim kata pencarian melalui badan JSON pada rute pencarian.');
            }
            return $service->listing($_GET);
        });
    }

    public function search(): void
    {
        $this->read(fn (ReminderService $service): array => $service->listing($this->body()));
    }

    public function detail(): void
    {
        $this->read(static fn (ReminderService $service): array => $service->detail($_GET['id_jadwal'] ?? null));
    }

    public function history(): void
    {
        $this->read(static fn (ReminderService $service): array => $service->history($_GET['id_jadwal'] ?? null));
    }

    public function preview(array $account): void
    {
        $this->whatsapp(fn (ReminderWhatsAppService $service): array => $service->preview($account['id_user'], $this->body()));
    }

    public function openWhatsApp(array $account): void
    {
        $this->whatsapp(fn (ReminderWhatsAppService $service): array => $service->open($account['id_user'], $this->body()));
    }

    public function confirm(array $account): void
    {
        $this->whatsapp(fn (ReminderWhatsAppService $service): array => $service->confirm($account['id_user'],
            $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null, $this->body()));
    }

    public function recovery(array $account): void
    {
        $this->whatsapp(fn (ReminderWhatsAppService $service): array => $service->recovery($account['id_user'],
            $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null, $this->body()));
    }

    private function read(Closure $operation): void
    {
        $this->respond(static fn (PDO $pdo): array => $operation(new ReminderService($pdo)));
    }

    private function whatsapp(Closure $operation): void
    {
        $secret = $this->session->get('reminderSigningKey');
        if ($secret === null) {
            $secret = random_bytes(32);
            $this->session->put('reminderSigningKey', $secret);
        }
        $this->respond(static fn (PDO $pdo): array => $operation(new ReminderWhatsAppService($pdo, $secret)));
    }

    private function respond(Closure $operation): void
    {
        $this->session->persistAndClose();
        try {
            WebResponse::json($operation(Database::connect(Database::settings($this->environment))));
        } catch (TransactionProblem $error) {
            $message = $error->status === 422 ? (array_values($error->errors)[0] ?? $error->getMessage()) : $error->getMessage();
            WebResponse::json(['message' => $message, 'errors' => $error->errors], $error->status);
        }
    }

    private function body(): array
    {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($type !== 'application/json') {
            throw new TransactionProblem(415, 'Gunakan Content-Type application/json.');
        }
        $raw = file_get_contents('php://input', false, null, 0, 8193);
        try {
            if (is_string($raw) && strlen($raw) <= 8192 && str_starts_with(ltrim($raw), '{')) {
                return json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            }
        } catch (JsonException) {
            // Gunakan respons yang sama untuk seluruh badan JSON yang tidak valid.
        }
        throw new TransactionProblem(400, 'Badan permintaan harus berupa objek JSON yang valid dengan maksimal 8192 byte.');
    }
}
