<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class IdempotencyRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function issue(string $key, string $operation, int $user): bool
    {
        $statement = $this->pdo->prepare('INSERT INTO idempotency_keys (key_hash, operation, id_user, created_at)
            SELECT ?, ?, id_user, NOW() FROM users WHERE id_user = ? AND is_active = 1');
        $statement->execute([$key, $operation, $user]);
        return $statement->rowCount() === 1;
    }

    public function lockActiveUser(int $user): bool
    {
        $statement = $this->pdo->prepare('SELECT id_user FROM users WHERE id_user = ? AND is_active = 1 FOR SHARE');
        $statement->execute([$user]);
        return $statement->fetchColumn() !== false;
    }

    public function lock(string $key, string $operation, int $user): ?array
    {
        return $this->find($key, $operation, $user, true);
    }

    public function find(string $key, string $operation, int $user, bool $lock = false): ?array
    {
        $statement = $this->pdo->prepare('SELECT id, fingerprint, id_transaksi, result FROM idempotency_keys
            WHERE key_hash = ? AND operation = ? AND id_user = ?' . ($lock ? ' FOR UPDATE' : ''));
        $statement->execute([$key, $operation, $user]);
        return $statement->fetch() ?: null;
    }

    public function complete(string $id, string $fingerprint, int $transaction, string $result): void
    {
        $statement = $this->pdo->prepare('UPDATE idempotency_keys SET fingerprint = ?, id_transaksi = ?, result = ? WHERE id = ?');
        $statement->execute([$fingerprint, $transaction, $result, $id]);
    }

    public function retire(string $id, string $operation): void
    {
        $statement = $this->pdo->prepare('UPDATE idempotency_keys SET operation = ? WHERE id = ? AND fingerprint IS NULL');
        $statement->execute([$operation, $id]);
    }
}
