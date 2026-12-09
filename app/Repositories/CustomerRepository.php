<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class CustomerRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function summary(): array
    {
        return $this->query(
            'SELECT COUNT(*) AS total, COUNT(CASE WHEN is_active = 1 THEN 1 END) AS active,
                    COUNT(CASE WHEN is_active = 0 THEN 1 END) AS inactive FROM pelanggan'
        )->fetch();
    }

    public function count(string $search, string $phone, string $status): int
    {
        [$where, $parameters] = $this->filters($search, $phone, $status);
        return (int) $this->query("SELECT COUNT(*) FROM pelanggan AS p $where", $parameters)->fetchColumn();
    }

    public function page(string $search, string $phone, string $status, int $limit, int $offset): array
    {
        [$where, $parameters] = $this->filters($search, $phone, $status);
        return $this->query(
            'SELECT p.*, (SELECT COUNT(*) FROM kendaraan WHERE id_pelanggan = p.id_pelanggan) AS vehicle_count,
                     EXISTS(SELECT 1 FROM transaksi WHERE id_pelanggan = p.id_pelanggan) AS has_transactions
             FROM pelanggan AS p ' . $where . ' ORDER BY nama_pelanggan, id_pelanggan LIMIT ? OFFSET ?',
            [...$parameters, $limit, $offset],
        )->fetchAll();
    }

    public function find(int $id, bool $lock = false): ?array
    {
        $sql = 'SELECT * FROM pelanggan WHERE id_pelanggan = ?';
        return $this->query($sql . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch() ?: null;
    }

    public function activeOptions(string $search, string $phone, int $exclude, int $limit): array
    {
        [$where, $parameters] = $this->filters($search, $phone, 'aktif');
        return $this->query(
            'SELECT p.id_pelanggan, p.nama_pelanggan, p.no_whatsapp FROM pelanggan AS p '
            . $where . ' AND p.id_pelanggan <> ? ORDER BY p.nama_pelanggan, p.id_pelanggan LIMIT ?',
            [...$parameters, $exclude, $limit],
        )->fetchAll();
    }

    public function vehicles(int $id): array
    {
        return $this->query(
            'SELECT no_polisi, merek, model, tahun, is_active FROM kendaraan WHERE id_pelanggan = ? ORDER BY no_polisi',
            [$id],
        )->fetchAll();
    }

    public function history(int $id): array
    {
        return $this->query(
            "SELECT COUNT(*) AS transactions,
                    COUNT(CASE WHEN jenis = 'servis' AND status_transaksi = 'selesai' THEN 1 END) AS completed_services,
                    (SELECT COUNT(*) FROM transaksi AS asal
                     JOIN jadwal_servis AS j ON j.id_transaksi = asal.id_transaksi
                     JOIN riwayat_pengingat AS r ON r.id_jadwal = j.id_jadwal
                     WHERE asal.id_pelanggan = ?) AS reminders
             FROM transaksi WHERE id_pelanggan = ?",
            [$id, $id],
        )->fetch();
    }

    public function hasReferences(int $id): bool
    {
        return (bool) $this->query(
            'SELECT EXISTS(SELECT 1 FROM kendaraan WHERE id_pelanggan = ?)
                 OR EXISTS(SELECT 1 FROM transaksi WHERE id_pelanggan = ?)',
            [$id, $id],
        )->fetchColumn();
    }

    public function insert(array $data): int
    {
        $this->query('INSERT INTO pelanggan (nama_pelanggan, no_whatsapp, alamat) VALUES (?, ?, ?)', array_values($data));
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $this->query(
            'UPDATE pelanggan SET nama_pelanggan = ?, no_whatsapp = ?, alamat = ? WHERE id_pelanggan = ?',
            [...array_values($data), $id],
        );
    }

    public function setActive(int $id, bool $active): void
    {
        $this->query('UPDATE pelanggan SET is_active = ? WHERE id_pelanggan = ?', [(int) $active, $id]);
    }

    public function delete(int $id): void
    {
        $this->query('DELETE FROM pelanggan WHERE id_pelanggan = ?', [$id]);
    }

    private function filters(string $search, string $phone, string $status): array
    {
        $conditions = [];
        $parameters = [];
        if ($search !== '') {
            $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $matches = ["p.nama_pelanggan LIKE ? ESCAPE '!'", "p.no_whatsapp LIKE ? ESCAPE '!'"];
            $parameters = [$pattern, $pattern];
            if ($phone !== '') {
                $matches[] = "REGEXP_REPLACE(p.no_whatsapp, '[ +().-]', '') LIKE ?";
                $parameters[] = '%' . $phone . '%';
            }
            $conditions[] = '(' . implode(' OR ', $matches) . ')';
        }
        if ($status !== '') {
            $conditions[] = 'p.is_active = ?';
            $parameters[] = (int) ($status === 'aktif');
        }
        return [$conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions), $parameters];
    }

    private function query(string $sql, array $parameters = []): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($parameters as $index => $value) {
            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            };
            $statement->bindValue($index + 1, $value, $type);
        }
        $statement->execute();
        return $statement;
    }
}
