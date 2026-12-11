<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOStatement;

final class VehicleRepository
{
    private const FROM_OWNER = 'FROM kendaraan AS v JOIN pelanggan AS p ON p.id_pelanggan = v.id_pelanggan';
    private const CANONICAL_PLATE = "UPPER(REGEXP_REPLACE(v.no_polisi, '[[:space:]]+', ''))";
    private const PLATE_LOCK = "CONCAT('tms2:kendaraan:', SHA1(DATABASE()))";

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function summary(): array
    {
        return $this->query(
            'SELECT COUNT(*) AS total, COUNT(CASE WHEN is_active = 1 THEN 1 END) AS active,
                    COUNT(CASE WHEN is_active = 0 THEN 1 END) AS inactive FROM kendaraan'
        )->fetch();
    }

    public function count(string $search, string $plate, string $status): int
    {
        [$where, $parameters] = $this->filters($search, $plate, $status);
        return (int) $this->query('SELECT COUNT(*) ' . self::FROM_OWNER . $where, $parameters)->fetchColumn();
    }

    public function page(string $search, string $plate, string $status, int $limit, int $offset): array
    {
        [$where, $parameters] = $this->filters($search, $plate, $status);
        return $this->query(
            'SELECT v.*, p.nama_pelanggan AS owner_name,
                    EXISTS(SELECT 1 FROM transaksi WHERE id_kendaraan = v.id_kendaraan) AS has_transactions '
            . self::FROM_OWNER . $where . ' ORDER BY v.no_polisi, v.id_kendaraan LIMIT ? OFFSET ?',
            [...$parameters, $limit, $offset],
        )->fetchAll();
    }

    public function find(int $id): ?array
    {
        return $this->query(
            'SELECT v.*, p.nama_pelanggan AS owner_name, p.no_whatsapp AS owner_phone, p.is_active AS owner_active '
            . self::FROM_OWNER . ' WHERE v.id_kendaraan = ?',
            [$id],
        )->fetch() ?: null;
    }

    public function lock(int $id): ?array
    {
        return $this->query('SELECT * FROM kendaraan WHERE id_kendaraan = ? FOR UPDATE', [$id])->fetch() ?: null;
    }

    public function activeOptions(int $owner, string $search, string $plate, int $limit): array
    {
        $pattern = self::contains($search);
        return $this->query('SELECT v.id_kendaraan, v.no_polisi, v.merek, v.model, v.tahun ' . self::FROM_OWNER
            . " WHERE v.id_pelanggan = ? AND v.is_active = 1 AND p.is_active = 1 AND ("
            . self::CANONICAL_PLATE . " LIKE ? ESCAPE '!' OR v.merek LIKE ? ESCAPE '!' OR v.model LIKE ? ESCAPE '!')
            ORDER BY v.no_polisi, v.id_kendaraan LIMIT ?", [$owner, self::contains($plate), $pattern, $pattern, $limit])->fetchAll();
    }

    public function history(int $id): array
    {
        return $this->query(
            "SELECT COUNT(*) AS transactions,
                    COUNT(CASE WHEN jenis = 'servis' AND status_transaksi = 'selesai' THEN 1 END) AS completed_services
             FROM transaksi WHERE id_kendaraan = ?",
            [$id],
        )->fetch();
    }

    public function activeSchedules(int $id): array
    {
        return $this->query(
            "SELECT j.tanggal_servis_berikutnya FROM jadwal_servis AS j
             JOIN transaksi AS t ON t.id_transaksi = j.id_transaksi
             WHERE t.id_kendaraan = ? AND j.status = 'aktif'
             ORDER BY j.tanggal_servis_berikutnya, j.id_jadwal",
            [$id],
        )->fetchAll();
    }

    public function plateExists(string $plate, int $except = 0): bool
    {
        // Periksa juga nomor lama yang tersimpan dengan spasi sebelum modul ini tersedia.
        return (bool) $this->query(
            'SELECT EXISTS(SELECT 1 FROM kendaraan AS v WHERE v.id_kendaraan <> ? AND ' . self::CANONICAL_PLATE . ' = ?)',
            [$except, $plate],
        )->fetchColumn();
    }

    public function acquirePlateWriteLock(): bool
    {
        return (int) $this->query('SELECT GET_LOCK(' . self::PLATE_LOCK . ', 5)')->fetchColumn() === 1;
    }

    public function releasePlateWriteLock(): void
    {
        $this->query('DO RELEASE_LOCK(' . self::PLATE_LOCK . ')');
    }

    public function plateRecords(): array
    {
        return $this->query('SELECT id_kendaraan, no_polisi FROM kendaraan ORDER BY id_kendaraan')->fetchAll();
    }

    public function plateConflictIds(): array
    {
        return $this->query(
            'SELECT id_kendaraan FROM (
                SELECT v.id_kendaraan, COUNT(*) OVER (PARTITION BY ' . self::CANONICAL_PLATE . ') AS total
                FROM kendaraan AS v
             ) AS grouped WHERE total > 1 ORDER BY id_kendaraan'
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    public function hasTransactions(int $id): bool
    {
        return (bool) $this->query('SELECT EXISTS(SELECT 1 FROM transaksi WHERE id_kendaraan = ?)', [$id])->fetchColumn();
    }

    public function insert(int $owner, array $data): int
    {
        $this->query(
            'INSERT INTO kendaraan (id_pelanggan, no_polisi, merek, model, tahun) VALUES (?, ?, ?, ?, ?)',
            [$owner, $data['no_polisi'], $data['merek'], $data['model'], $data['tahun']],
        );
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $this->query(
            'UPDATE kendaraan SET no_polisi = ?, merek = ?, model = ?, tahun = ? WHERE id_kendaraan = ?',
            [$data['no_polisi'], $data['merek'], $data['model'], $data['tahun'], $id],
        );
    }

    public function setOwner(int $id, int $owner): void
    {
        $this->query('UPDATE kendaraan SET id_pelanggan = ? WHERE id_kendaraan = ?', [$owner, $id]);
    }

    public function deactivateSchedules(int $id): void
    {
        $this->query(
            "UPDATE jadwal_servis AS j JOIN transaksi AS t ON t.id_transaksi = j.id_transaksi
             SET j.status = 'nonaktif' WHERE t.id_kendaraan = ? AND j.status = 'aktif'",
            [$id],
        );
    }

    public function setActive(int $id, bool $active): void
    {
        $this->query('UPDATE kendaraan SET is_active = ? WHERE id_kendaraan = ?', [(int) $active, $id]);
    }

    public function delete(int $id): void
    {
        $this->query('DELETE FROM kendaraan WHERE id_kendaraan = ?', [$id]);
    }

    private static function contains(string $value): string
    {
        return '%' . strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }

    private function filters(string $search, string $plate, string $status): array
    {
        $conditions = [];
        $parameters = [];
        if ($search !== '') {
            $pattern = self::contains($search);
            $conditions[] = '(' . self::CANONICAL_PLATE . " LIKE ? ESCAPE '!' OR v.merek LIKE ? ESCAPE '!'
                OR v.model LIKE ? ESCAPE '!' OR p.nama_pelanggan LIKE ? ESCAPE '!')";
            $parameters = [self::contains($plate), $pattern, $pattern, $pattern];
        }
        if ($status !== '') {
            $conditions[] = 'v.is_active = ?';
            $parameters[] = (int) ($status === 'aktif');
        }
        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $parameters];
    }

    private function query(string $sql, array $parameters = []): PDOStatement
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
