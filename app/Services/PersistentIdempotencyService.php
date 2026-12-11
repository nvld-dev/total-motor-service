<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\IdempotencyRepository;
use Closure;
use LogicException;
use PDO;
use PDOException;
use Throwable;

final class PersistentIdempotencyService
{
    private const ATTEMPTS = 3;

    private readonly IdempotencyRepository $repository;

    public function __construct(private readonly PDO $pdo)
    {
        $this->repository = new IdempotencyRepository($pdo);
    }

    public function issue(string $operation, int $user): string
    {
        $this->requireOwnership($operation);
        for ($attempt = 1; ; $attempt++) {
            $key = bin2hex(random_bytes(32));
            try {
                if (!$this->repository->issue(hash('sha256', $key, true), $operation, $user)) {
                    throw new TransactionProblem(401, 'Silakan masuk sebagai administrator aktif.');
                }
                return $key;
            } catch (PDOException $error) {
                if (!in_array((int) ($error->errorInfo[1] ?? 0), [1062, 1205, 1213], true)) {
                    throw $error;
                }
                if ($attempt === self::ATTEMPTS) {
                    throw new TransactionProblem(409, 'Kunci belum dapat diterbitkan. Coba kembali.');
                }
                usleep(random_int(10000, 40000) * $attempt);
            }
        }
    }

    /** The callback owns no transaction and returns id_transaksi plus safe references in hasil. */
    public function execute(string $operation, int $user, mixed $key, array $normalized, Closure $write): array
    {
        $this->requireOwnership($operation);
        if (!is_string($key) || !preg_match('/\A[0-9a-f]{64}\z/', $key)) {
            throw new TransactionProblem(422, 'Kunci idempotensi tidak valid.');
        }
        $keyHash = hash('sha256', $key, true);
        $fingerprint = hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR), true);

        for ($attempt = 1; ; $attempt++) {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $this->pdo->beginTransaction();
            $committing = false;
            try {
                if (!$this->repository->lockActiveUser($user)) {
                    throw new TransactionProblem(401, 'Silakan masuk sebagai administrator aktif.');
                }
                $entry = $this->repository->lock($keyHash, $operation, $user)
                    ?? throw new TransactionProblem(409, 'Kunci tidak berlaku untuk operasi atau administrator ini.');
                $replayed = $entry['fingerprint'] !== null;
                if ($replayed) {
                    if (!hash_equals($entry['fingerprint'], $fingerprint)) {
                        throw new TransactionProblem(409, 'Kunci sudah digunakan dengan isi permintaan yang berbeda.');
                    }
                    $response = ['id_transaksi' => (int) $entry['id_transaksi'],
                        'hasil' => json_decode($entry['result'], true, 512, JSON_THROW_ON_ERROR)];
                } else {
                    $response = $write();
                    $this->repository->complete((string) $entry['id'], $fingerprint, $response['id_transaksi'],
                        json_encode($response['hasil'], JSON_THROW_ON_ERROR));
                }
                $committing = true;
                $this->pdo->commit();
                return $response + ['diulang' => $replayed];
            } catch (Throwable $error) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                $code = $error instanceof PDOException ? (int) ($error->errorInfo[1] ?? 0) : 0;
                if (!$committing && in_array($code, [1205, 1213], true)) {
                    if ($attempt === self::ATTEMPTS) {
                        throw new TransactionProblem(409, 'Data sedang diproses. Ulangi dengan kunci yang sama.');
                    }
                    usleep(random_int(10000, 40000) * $attempt);
                    continue;
                }
                if ($code === 1062) {
                    throw new TransactionProblem(409, 'Data berbenturan dengan rekaman lain. Ulangi dengan kunci yang sama.');
                }
                throw $error;
            }
        }
    }

    private function requireOwnership(string $operation): void
    {
        if ($this->pdo->inTransaction() || !preg_match('/\A[a-z][a-z0-9_.]{0,39}\z/', $operation)) {
            throw new LogicException('Operasi idempotensi memerlukan koneksi di luar transaksi dan nama operasi valid.');
        }
    }
}
