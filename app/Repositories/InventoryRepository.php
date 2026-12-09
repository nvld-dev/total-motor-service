<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\Sparepart;
use PDO;
use PDOStatement;

final class InventoryRepository
{
    private const MOVEMENTS = 'persediaan AS p JOIN sparepart AS s USING (id_sparepart)';
    private const BATCHES = self::MOVEMENTS . ' JOIN batch_stok AS b USING (id_persediaan)';
    private const MOVEMENT_COLUMNS = 'p.*, s.kode_sparepart, s.nama_sparepart, s.satuan, u.nama AS administrator,
        CASE WHEN p.jenis = \'masuk\' THEN p.jumlah * p.harga_beli END AS receipt_value';
    private const BATCH_COLUMNS = 'b.*, p.sumber_mutasi, s.kode_sparepart, s.nama_sparepart, s.satuan,
        b.jumlah_sisa * b.harga_modal AS remaining_value';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function summary(): array
    {
        $limit = Sparepart::LOW_STOCK_MAX;
        return $this->query("SELECT COUNT(*) AS skus, COUNT(CASE WHEN s.is_active = 1 AND s.stok <= $limit THEN 1 END) AS low,
            COALESCE(SUM(b.units), 0) AS units, COALESCE(SUM(b.inventory_value), 0.00) AS inventory_value,
            COUNT(CASE WHEN s.stok <> COALESCE(b.units, 0) THEN 1 END) AS mismatches
            FROM sparepart AS s LEFT JOIN (
                SELECT p.id_sparepart, SUM(b.jumlah_sisa) AS units, SUM(b.jumlah_sisa * b.harga_modal) AS inventory_value
                FROM batch_stok AS b JOIN persediaan AS p USING (id_persediaan) GROUP BY p.id_sparepart
            ) AS b USING (id_sparepart)")->fetch();
    }

    public function count(bool $batches, array $filters): int
    {
        $table = $batches ? self::BATCHES : self::MOVEMENTS;
        [$where, $params] = $this->filters($filters, $batches);
        return (int) $this->query("SELECT COUNT(*) FROM $table $where", $params)->fetchColumn();
    }

    public function page(bool $batches, array $filters, int $size, int $offset): array
    {
        $table = $batches ? self::BATCHES : self::MOVEMENTS . ' JOIN users AS u USING (id_user)';
        $columns = $batches ? self::BATCH_COLUMNS : self::MOVEMENT_COLUMNS;
        $order = $batches ? 'b.tanggal_masuk, b.id_batch' : 'p.tanggal DESC, p.id_persediaan DESC';
        [$where, $params] = $this->filters($filters, $batches);
        return $this->query("SELECT $columns FROM $table $where ORDER BY $order LIMIT ? OFFSET ?", [...$params, $size, $offset])->fetchAll();
    }

    public function movement(int $id): ?array
    {
        return $this->query('SELECT ' . self::MOVEMENT_COLUMNS . ', b.id_batch FROM ' . self::MOVEMENTS
            . ' JOIN users AS u USING (id_user) LEFT JOIN batch_stok AS b USING (id_persediaan) WHERE p.id_persediaan = ?', [$id])
            ->fetch() ?: null;
    }

    public function batch(int $id): ?array
    {
        return $this->query('SELECT ' . self::BATCH_COLUMNS . ' FROM ' . self::BATCHES . ' WHERE b.id_batch = ?', [$id])->fetch() ?: null;
    }

    public function activeParts(string $search, int $limit): array
    {
        [$where, $params] = self::partSearch($search);
        return $this->query("SELECT s.id_sparepart, s.kode_sparepart, s.nama_sparepart, s.satuan, s.stok, s.harga_beli, s.harga_jual,
            EXISTS(SELECT 1 FROM persediaan AS p WHERE p.id_sparepart = s.id_sparepart AND p.jenis = 'masuk') AS has_receipt
            FROM sparepart AS s WHERE s.is_active = 1 $where ORDER BY s.kode_sparepart, s.id_sparepart LIMIT ?", [...$params, $limit])->fetchAll();
    }

    public function lockPart(int $id): ?array
    {
        return $this->query('SELECT stok, is_active, harga_beli FROM sparepart WHERE id_sparepart = ? FOR UPDATE', [$id])
            ->fetch() ?: null;
    }

    public function receiptExists(int $id, int $part, int $user): bool
    {
        return (bool) $this->query("SELECT 1 FROM persediaan
            WHERE id_persediaan = ? AND id_sparepart = ? AND id_user = ? AND jenis = 'masuk'", [$id, $part, $user])->fetchColumn();
    }

    public function remainingUnits(int $part): string
    {
        return (string) $this->query('SELECT COALESCE(SUM(b.jumlah_sisa), 0)
            FROM persediaan AS p JOIN batch_stok AS b USING (id_persediaan) WHERE p.id_sparepart = ?', [$part])->fetchColumn();
    }

    public function hasMovement(int $part): bool
    {
        return (bool) $this->query('SELECT 1 FROM persediaan WHERE id_sparepart = ? LIMIT 1', [$part])->fetchColumn();
    }

    public function latestPurchaseDate(int $part): ?string
    {
        $date = $this->query("SELECT tanggal FROM persediaan WHERE id_sparepart = ? AND jenis = 'masuk' AND sumber_mutasi = 'pembelian'
            ORDER BY tanggal DESC, id_persediaan DESC LIMIT 1", [$part])->fetchColumn();
        return $date === false ? null : $date;
    }

    public function insertReceipt(array $receipt, int $user, string $date): int
    {
        $this->query("INSERT INTO persediaan (id_sparepart, id_user, jenis, jumlah, harga_beli, tanggal, keterangan,
            sumber_mutasi, metode_pembayaran) VALUES (?, ?, 'masuk', ?, ?, ?, ?, ?, ?)", [
            $receipt['id_sparepart'], $user, $receipt['jumlah'], $receipt['harga_beli'], $date, $receipt['keterangan'],
            $receipt['sumber_mutasi'], $receipt['metode_pembayaran'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function insertBatch(int $receipt, string $date, int $quantity, string $price): void
    {
        $this->query('INSERT INTO batch_stok (id_persediaan, tanggal_masuk, jumlah_awal, jumlah_sisa, harga_modal)
            VALUES (?, ?, ?, ?, ?)', [$receipt, $date, $quantity, $quantity, $price]);
    }

    public function updatePart(int $part, int $stock, string $price): void
    {
        $this->query('UPDATE sparepart SET stok = ?, harga_beli = ? WHERE id_sparepart = ?', [$stock, $price, $part]);
    }

    public function insertPurchasePriceHistory(int $part, int $user, string $old, string $new, int $receipt, string $now): void
    {
        $this->query("INSERT INTO riwayat_harga (id_sparepart, id_user, jenis, harga_lama, harga_baru, tanggal, keterangan)
            VALUES (?, ?, 'beli', ?, ?, ?, ?)", [$part, $user, $old, $new, $now, 'Mutasi stok masuk #' . $receipt]);
    }

    private function filters(array $filters, bool $batches): array
    {
        [$search, $params] = self::partSearch($filters['q']);
        $conditions = ['1 = 1' . $search];
        foreach (['jenis', 'sumber_mutasi'] as $field) {
            if ($filters[$field] !== '') {
                $conditions[] = "p.$field = ?";
                $params[] = $filters[$field];
            }
        }
        $date = $batches ? 'b.tanggal_masuk' : 'p.tanggal';
        if ($filters['awal'] !== '') {
            $conditions[] = "$date >= ?";
            $params[] = $filters['awal'] . ' 00:00:00';
        }
        if ($filters['akhir'] !== '') {
            $conditions[] = "$date <= ?";
            $params[] = $filters['akhir'] . ' 23:59:59';
        }
        return ['WHERE ' . implode(' AND ', $conditions), $params];
    }

    private static function partSearch(string $search): array
    {
        if ($search === '') {
            return ['', []];
        }
        $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        return [" AND (s.kode_sparepart LIKE ? ESCAPE '!' OR s.nama_sparepart LIKE ? ESCAPE '!')", [$pattern, $pattern]];
    }

    private function query(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach (array_values($params) as $index => $value) {
            $statement->bindValue($index + 1, $value, match (true) {
                $value === null => PDO::PARAM_NULL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            });
        }
        $statement->execute();
        return $statement;
    }
}
