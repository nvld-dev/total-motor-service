<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\Sparepart;
use PDO;
use PDOStatement;

final class SparepartRepository
{
    private const MUTATIONS = 'SELECT 1 FROM persediaan WHERE id_sparepart = s.id_sparepart';
    private const SALES = 'SELECT 1 FROM transaksi_detail WHERE id_sparepart = s.id_sparepart';
    private const PRICES = 'SELECT 1 FROM riwayat_harga WHERE id_sparepart = s.id_sparepart';
    private const FLAGS = "EXISTS(" . self::MUTATIONS . " AND jenis = 'masuk') AS has_receipt,
        EXISTS(" . self::MUTATIONS . ") AS has_mutations, EXISTS(" . self::SALES . ") AS has_sales,
        EXISTS(" . self::PRICES . ") AS has_price_history";

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function summary(): array
    {
        $limit = Sparepart::LOW_STOCK_MAX;
        return $this->query(
            "SELECT COUNT(*) AS total,
                    COUNT(CASE WHEN is_active = 1 AND stok = 0 THEN 1 END) AS habis,
                    COUNT(CASE WHEN is_active = 1 AND stok BETWEEN 1 AND $limit THEN 1 END) AS menipis,
                    COUNT(CASE WHEN is_active = 1 AND stok > $limit THEN 1 END) AS tersedia FROM sparepart"
        )->fetch();
    }

    public function categories(): array
    {
        return $this->query(
            "SELECT DISTINCT kategori FROM sparepart WHERE kategori IS NOT NULL AND kategori <> '' ORDER BY kategori"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    public function restock(int $limit): array
    {
        return $this->query('SELECT id_sparepart, nama_sparepart, stok, satuan FROM sparepart
            WHERE is_active = 1 AND stok BETWEEN 0 AND ? ORDER BY stok, id_sparepart LIMIT ?',
            [Sparepart::LOW_STOCK_MAX, $limit])->fetchAll();
    }

    public function count(array $filters): int
    {
        [$where, $parameters] = $this->filters($filters);
        return (int) $this->query("SELECT COUNT(*) FROM sparepart AS s $where", $parameters)->fetchColumn();
    }

    public function page(array $filters, int $limit, int $offset): array
    {
        [$where, $parameters] = $this->filters($filters);
        return $this->query(
            'SELECT s.*, ' . self::FLAGS . " FROM sparepart AS s $where ORDER BY nama_sparepart, id_sparepart LIMIT ? OFFSET ?",
            [...$parameters, $limit, $offset],
        )->fetchAll();
    }

    public function find(int $id, bool $lock = false): ?array
    {
        return $this->query('SELECT * FROM sparepart WHERE id_sparepart = ?' . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch() ?: null;
    }

    public function flags(int $id): array
    {
        return $this->query('SELECT ' . self::FLAGS . ' FROM sparepart AS s WHERE id_sparepart = ?', [$id])->fetch();
    }

    public function history(int $id): array
    {
        return $this->query(
            'SELECT (SELECT COUNT(*) FROM persediaan WHERE id_sparepart = ?) AS mutations,
                    (SELECT COUNT(*) FROM batch_stok AS b JOIN persediaan AS p USING (id_persediaan)
                        WHERE p.id_sparepart = ?) AS batches,
                    (SELECT COUNT(*) FROM riwayat_harga WHERE id_sparepart = ?) AS prices,
                    (SELECT COUNT(*) FROM transaksi_detail WHERE id_sparepart = ?) AS items',
            [$id, $id, $id, $id],
        )->fetch();
    }

    public function hasLegacyCode(string $code, int $exceptId = 0): bool
    {
        // The UNIQUE index handles canonical codes, including concurrent inserts and edits.
        return (bool) $this->query(
            "SELECT EXISTS(SELECT 1 FROM sparepart WHERE id_sparepart <> ?
                AND REGEXP_REPLACE(kode_sparepart, '^[[:space:]]+|[[:space:]]+$', '') = ?)",
            [$exceptId, $code],
        )->fetchColumn();
    }

    public function exactCode(string $code): array
    {
        return $this->query(
            "SELECT id_sparepart, kode_sparepart, nama_sparepart, kategori, harga_jual, stok, satuan, is_active
             FROM sparepart WHERE REGEXP_REPLACE(kode_sparepart, '^[[:space:]]+|[[:space:]]+$', '') = ? LIMIT 2",
            [$code],
        )->fetchAll();
    }

    public function insert(array $data): int
    {
        $this->query(
            'INSERT INTO sparepart (kode_sparepart, nama_sparepart, kategori, satuan, harga_jual, harga_beli, stok, is_active)
             VALUES (?, ?, ?, ?, ?, 0, 0, 1)',
            array_values($data),
        );
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $this->query(
            'UPDATE sparepart SET kode_sparepart = ?, nama_sparepart = ?, kategori = ?, satuan = ? WHERE id_sparepart = ?',
            [...array_values($data), $id],
        );
    }

    public function setActive(int $id, bool $active): void
    {
        $this->query('UPDATE sparepart SET is_active = ? WHERE id_sparepart = ?', [(int) $active, $id]);
    }

    public function delete(int $id): void
    {
        $this->query('DELETE FROM sparepart WHERE id_sparepart = ?', [$id]);
    }

    private function filters(array $filters): array
    {
        ['search' => $search, 'category' => $category, 'stock' => $stock, 'status' => $status] = $filters;
        $conditions = [];
        $parameters = [];
        if ($search !== '') {
            $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $conditions[] = "(s.kode_sparepart LIKE ? ESCAPE '!' OR s.nama_sparepart LIKE ? ESCAPE '!')";
            $parameters = [$pattern, $pattern];
        }
        if ($category !== '') {
            $conditions[] = 's.kategori = ?';
            $parameters[] = $category;
        }
        if ($status !== '') {
            $conditions[] = 's.is_active = ?';
            $parameters[] = (int) ($status === 'aktif');
        }
        $limit = Sparepart::LOW_STOCK_MAX;
        $stockCondition = match ($stock) {
            'habis' => 's.stok = 0',
            'menipis' => "s.stok BETWEEN 1 AND $limit",
            'tersedia' => "s.stok > $limit",
            default => null,
        };
        if ($stockCondition !== null) {
            $conditions[] = $stockCondition;
        }
        return [$conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions), $parameters];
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
