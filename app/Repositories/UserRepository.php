<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Helpers\Database;
use PDO;

final class UserRepository
{
    private ?PDO $pdo = null;

    public function __construct(private readonly string $environment)
    {
    }

    public function credentials(string $username): ?array
    {
        return $this->find('SELECT id_user, password, is_active FROM users WHERE username = ?', $username);
    }

    public function activeAccount(int $id): ?array
    {
        return $this->find('SELECT id_user, nama FROM users WHERE id_user = ? AND is_active = 1', $id);
    }

    private function find(string $sql, string|int $parameter): ?array
    {
        $this->pdo ??= Database::connect(Database::settings($this->environment));
        $statement = $this->pdo->prepare($sql);
        $statement->execute([$parameter]);
        $user = $statement->fetch();
        return $user === false ? null : $user;
    }
}
