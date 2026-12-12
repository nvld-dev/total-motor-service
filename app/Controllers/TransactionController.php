<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\WebResponse;
use App\Services\InventoryProblem;
use App\Services\PaymentService;
use App\Services\Session;
use App\Services\TransactionInput;
use App\Services\TransactionProblem;
use App\Services\TransactionService;
use Closure;
use JsonException;

final class TransactionController
{
    public function __construct(private readonly string $environment, private readonly Session $session)
    {
    }

    public function index(): void
    {
        $this->respond(static function (TransactionService $service): array {
            $filters = $_GET;
            unset($filters['q']);
            return $service->page($filters);
        });
    }

    public function search(): void
    {
        $this->respond(fn (TransactionService $service): array => $service->page($this->body()));
    }

    public function detail(): void
    {
        $this->respond(static fn (TransactionService $service): array => $service->detail(
            TransactionInput::positiveInt($_GET['id_transaksi'] ?? null, 'id_transaksi'), ($_GET['tampilan'] ?? null) === '1'));
    }

    public function quote(): void
    {
        $this->respond(static fn (TransactionService $service): array => $service->quote($_GET));
    }

    public function payments(): void
    {
        $this->respond(static fn (TransactionService $service): array => $service->paymentDetail(
            TransactionInput::positiveInt($_GET['id_transaksi'] ?? null, 'id_transaksi')));
    }

    public function recordPayment(array $account): void
    {
        $this->mutate($account, 'recordPayment', 201);
    }

    public function cancel(array $account): void
    {
        $this->mutate($account, 'cancel');
    }

    public function recordRefund(array $account): void
    {
        $this->mutate($account, 'recordRefund', 201);
    }

    public function correctIncrease(array $account): void
    {
        $this->mutate($account, 'correctIncrease');
    }

    public function correctReturn(array $account): void
    {
        $this->mutate($account, 'correctReturn');
    }

    public function issueKey(array $account): void
    {
        $this->respond(function (TransactionService $service) use ($account): array {
            $input = $this->body();
            $operation = TransactionInput::choice($input['operasi'] ?? null, TransactionService::HTTP_OPERATIONS, 'operasi');
            $note = TransactionInput::text($input['keterangan'] ?? '', 'keterangan', 500);
            $key = $service->issueKey($operation, (int) $account['id_user']);
            return ['kunci' => $key] + ($note === '' ? [] : ['sidik_keterangan' => PaymentService::noteFingerprint($key, $note)]);
        }, 201);
    }

    public function keyStatus(array $account): void
    {
        $this->operationStatus($account, false);
    }

    public function retireKey(array $account): void
    {
        $this->operationStatus($account, true);
    }

    private function operationStatus(array $account, bool $retire): void
    {
        $this->respond(fn (TransactionService $service): array => $service->operationStatus(
            $this->body(), (int) $account['id_user'], $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null, $retire));
    }

    public function create(array $account): void
    {
        $this->mutate($account, 'create', 201);
    }

    public function edit(array $account): void
    {
        $this->mutate($account, 'edit');
    }

    public function recordUsage(array $account): void
    {
        $this->mutate($account, 'recordUsage');
    }

    public function complete(array $account): void
    {
        $this->mutate($account, 'complete');
    }

    private function mutate(array $account, string $method, int $status = 200): void
    {
        $this->respond(fn (TransactionService $service): array => $service->$method((int) $account['id_user'],
            $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null, $this->body()), $status);
    }

    private function respond(Closure $operation, int $status = 200): void
    {
        $this->session->persistAndClose();
        try {
            $service = new TransactionService(Database::connect(Database::settings($this->environment)));
            $result = $operation($service);
            WebResponse::json($result, ($result['diulang'] ?? false) ? 200 : $status);
        } catch (TransactionProblem | InventoryProblem $error) {
            WebResponse::json(['message' => $error->getMessage(), 'errors' => $error->errors], $error->status);
        }
    }

    private function body(): array
    {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($type !== 'application/json') {
            throw new TransactionProblem(415, 'Gunakan Content-Type application/json.');
        }
        $raw = file_get_contents('php://input');
        try {
            if ($raw !== false && str_starts_with(ltrim($raw), '{')) {
                return json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            }
        } catch (JsonException) {
            // Gunakan respons yang sama untuk seluruh badan JSON yang tidak valid.
        }
        throw new TransactionProblem(400, 'Badan permintaan harus berupa objek JSON yang valid.');
    }
}
