<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\WebResponse;
use App\Services\ReminderService;
use App\Services\Session;
use App\Services\TransactionInput;
use App\Services\TransactionProblem;
use Closure;
use JsonException;

final class ReminderController
{
    public function __construct(private readonly string $environment, private readonly Session $session)
    {
    }

    public function index(): void
    {
        $this->respond(static function (ReminderService $service): array {
            if (array_key_exists('q', $_GET)) {
                throw TransactionInput::invalid('q', 'Kirim kata pencarian melalui badan JSON pada rute pencarian.');
            }
            return $service->listing($_GET);
        });
    }

    public function search(): void
    {
        $this->respond(fn (ReminderService $service): array => $service->listing($this->body()));
    }

    public function detail(): void
    {
        $this->respond(static fn (ReminderService $service): array => $service->detail($_GET['id_jadwal'] ?? null));
    }

    public function history(): void
    {
        $this->respond(static fn (ReminderService $service): array => $service->history($_GET['id_jadwal'] ?? null));
    }

    private function respond(Closure $operation): void
    {
        $this->session->persistAndClose();
        try {
            $service = new ReminderService(Database::connect(Database::settings($this->environment)));
            WebResponse::json($operation($service));
        } catch (TransactionProblem $error) {
            $message = array_values($error->errors)[0] ?? $error->getMessage();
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
