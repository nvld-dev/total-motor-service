<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class DashboardRepository
{
    private const ACTIVE_SERVICES = "jenis = 'servis' AND status_transaksi = 'proses'";

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function activeServices(): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM transaksi WHERE ' . self::ACTIVE_SERVICES);
        $statement->execute();
        return (int) $statement->fetchColumn();
    }

    public function oldestActiveServices(int $limit): array
    {
        $statement = $this->pdo->prepare('SELECT id_transaksi, nama_pelanggan, no_polisi, total, status_transaksi
            FROM transaksi WHERE ' . self::ACTIVE_SERVICES . ' ORDER BY tanggal, id_transaksi LIMIT ?');
        $statement->bindValue(1, $limit, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }
}
