<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class DashboardRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function activeServices(): int
    {
        $statement = $this->pdo->prepare("SELECT COUNT(*) FROM transaksi
            WHERE jenis = 'servis' AND status_transaksi = 'proses'");
        $statement->execute();
        return (int) $statement->fetchColumn();
    }
}
