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
    private const MOVEMENT_COLUMNS = 'p.*, s.kode_sparepart, s.nama_sparepart, s.satuan, s.harga_jual, u.nama AS administrator,
        CASE WHEN p.jenis = \'masuk\' THEN p.jumlah * p.harga_beli END AS receipt_value';
    private const BATCH_COLUMNS = 'b.*, p.sumber_mutasi, s.kode_sparepart, s.nama_sparepart, s.satuan, s.harga_jual,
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

    public function allocationDiscrepancies(): array
    {
        return $this->query("SELECT (
                SELECT COUNT(*) FROM batch_stok AS b LEFT JOIN (
                    SELECT a.id_batch, SUM(CASE p.jenis WHEN 'keluar' THEN -a.jumlah WHEN 'pengembalian' THEN a.jumlah END) AS delta
                    FROM alokasi_stok AS a JOIN persediaan AS p USING (id_persediaan) GROUP BY a.id_batch
                ) AS history USING (id_batch) WHERE b.jumlah_sisa <> b.jumlah_awal + COALESCE(history.delta, 0)
            ) AS batch_mismatches, (
                SELECT COUNT(*) FROM persediaan AS p LEFT JOIN (
                    SELECT id_persediaan, SUM(jumlah) AS units FROM alokasi_stok GROUP BY id_persediaan
                ) AS history USING (id_persediaan)
                WHERE COALESCE(history.units, 0) <> CASE WHEN p.jenis = 'masuk' THEN 0 ELSE p.jumlah END
            ) AS movement_mismatches")->fetch();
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

    public function allocations(int $id, bool $batch): array
    {
        $column = $batch ? 'a.id_batch' : 'a.id_persediaan';
        $order = $batch ? 'p.tanggal, p.id_persediaan, a.id_alokasi' : 'b.tanggal_masuk, b.id_batch, a.id_alokasi';
        return $this->query("SELECT a.*, b.tanggal_masuk, p.jenis, p.tanggal, p.sumber_mutasi
            FROM alokasi_stok AS a JOIN batch_stok AS b USING (id_batch) JOIN persediaan AS p ON p.id_persediaan = a.id_persediaan
            WHERE $column = ? ORDER BY $order", [$id])->fetchAll();
    }

    public function partsForIssue(string $search, int $limit): array
    {
        [$where, $params] = self::partSearch($search);
        return $this->query("SELECT s.id_sparepart, s.kode_sparepart, s.nama_sparepart, s.satuan, s.stok, s.is_active
            FROM sparepart AS s WHERE (s.is_active = 1 OR s.stok > 0) $where
            ORDER BY s.kode_sparepart, s.id_sparepart LIMIT ?", [...$params, $limit])->fetchAll();
    }

    public function partForEstimate(int $id): ?array
    {
        return $this->query('SELECT stok, satuan FROM sparepart WHERE id_sparepart = ?', [$id])->fetch() ?: null;
    }

    public function fifoBatches(int $part): array
    {
        return $this->query('SELECT b.id_batch, b.tanggal_masuk, b.jumlah_sisa, b.harga_modal
            FROM ' . self::BATCHES . ' WHERE p.id_sparepart = ? AND b.jumlah_sisa > 0
            ORDER BY b.tanggal_masuk, b.id_batch', [$part])->fetchAll();
    }

    public function lockBatch(int $id): ?array
    {
        return $this->query('SELECT id_batch, tanggal_masuk, jumlah_sisa, harga_modal
            FROM batch_stok WHERE id_batch = ? AND jumlah_sisa > 0 FOR UPDATE', [$id])->fetch() ?: null;
    }

    public function receiptWouldReorderFifo(int $part, string $date): bool
    {
        // An inserted batch has a higher ID than every existing batch, including at the same timestamp.
        return (bool) $this->query("SELECT 1 FROM persediaan AS p JOIN alokasi_stok AS a USING (id_persediaan)
            JOIN batch_stok AS b USING (id_batch)
            WHERE p.id_sparepart = ? AND p.jenis = 'keluar' AND p.tanggal >= ? AND b.tanggal_masuk > ? LIMIT 1",
            [$part, $date, $date])->fetchColumn();
    }

    public function latestAllocationMovementDate(int $part): ?string
    {
        return $this->query("SELECT MAX(tanggal) FROM persediaan WHERE id_sparepart = ? AND jenis <> 'masuk'", [$part])->fetchColumn();
    }

    public function insertAllocationMovement(int $part, int $user, ?int $detail, string $type, int $quantity, ?string $note, string $date): int
    {
        $source = match (true) {
            $type === 'pengembalian' => 'pengembalian',
            $detail !== null => 'transaksi',
            default => 'pengeluaran_manual',
        };
        $this->query('INSERT INTO persediaan (id_sparepart, id_user, id_detail, jenis, jumlah, tanggal, keterangan, sumber_mutasi)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$part, $user, $detail, $type, $quantity, $date, $note, $source]);
        return (int) $this->pdo->lastInsertId();
    }

    public function insertAllocation(int $movement, int $batch, ?int $origin, int $quantity, string $cost, string $subtotal): void
    {
        $this->query('INSERT INTO alokasi_stok (id_persediaan, id_batch, id_alokasi_asal, jumlah, harga_modal, subtotal_hpp)
            VALUES (?, ?, ?, ?, ?, ?)', [$movement, $batch, $origin, $quantity, $cost, $subtotal]);
    }

    public function updateBatchBalance(int $batch, int $quantity): void
    {
        $this->query('UPDATE batch_stok SET jumlah_sisa = ? WHERE id_batch = ?', [$quantity, $batch]);
    }

    public function updateStock(int $part, int $quantity): void
    {
        $this->query('UPDATE sparepart SET stok = ? WHERE id_sparepart = ?', [$quantity, $part]);
    }

    public function allocationOrigin(int $part, int $origin): ?array
    {
        return $this->query("SELECT a.id_batch, a.jumlah, a.harga_modal, p.id_detail, b.jumlah_awal, b.jumlah_sisa
            FROM alokasi_stok AS a JOIN persediaan AS p USING (id_persediaan)
            JOIN batch_stok AS b USING (id_batch) JOIN persediaan AS receipt ON receipt.id_persediaan = b.id_persediaan
            WHERE a.id_alokasi = ? AND p.id_sparepart = ? AND receipt.id_sparepart = p.id_sparepart
                AND receipt.jenis = 'masuk' AND p.jenis = 'keluar' AND a.id_alokasi_asal IS NULL
                AND a.harga_modal = b.harga_modal FOR UPDATE OF a, b", [$origin, $part])->fetch() ?: null;
    }

    public function returnedUnits(int $origin): int
    {
        return (int) $this->query('SELECT COALESCE(SUM(jumlah), 0) FROM alokasi_stok WHERE id_alokasi_asal = ?', [$origin])->fetchColumn();
    }

    public function savedReturn(int $movement, int $origin, int $user, int $quantity, ?string $note): ?array
    {
        return $this->query("SELECT a.subtotal_hpp FROM alokasi_stok AS a JOIN persediaan AS p USING (id_persediaan)
            WHERE a.id_persediaan = ? AND a.id_alokasi_asal = ? AND p.id_user = ? AND p.jenis = 'pengembalian'
                AND a.jumlah = ? AND BINARY p.keterangan <=> BINARY ?", [$movement, $origin, $user, $quantity, $note])->fetch() ?: null;
    }

    public function detailUsage(int $detail): ?array
    {
        return $this->query("SELECT d.id_sparepart, d.qty,
            COALESCE(SUM(CASE WHEN p.jenis = 'keluar' THEN a.jumlah ELSE 0 END), 0) AS allocated,
            COALESCE(SUM(CASE WHEN p.jenis = 'pengembalian' THEN a.jumlah ELSE 0 END), 0) AS returned,
            COALESCE(SUM(CASE p.jenis WHEN 'keluar' THEN a.subtotal_hpp WHEN 'pengembalian' THEN -a.subtotal_hpp END), 0.00) AS net_cost
            FROM transaksi_detail AS d LEFT JOIN persediaan AS p USING (id_detail) LEFT JOIN alokasi_stok AS a USING (id_persediaan)
            WHERE d.id_detail = ? AND d.tipe = 'sparepart' GROUP BY d.id_detail", [$detail])->fetch() ?: null;
    }

    public function updateDetailCost(int $detail, string $cost): void
    {
        $this->query('UPDATE transaksi_detail SET total_hpp = ? WHERE id_detail = ?', [$cost, $detail]);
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

    public function movementExists(int $id, int $part, int $user, string $type, ?string $source = null): bool
    {
        return (bool) $this->query('SELECT 1 FROM persediaan
            WHERE id_persediaan = ? AND id_sparepart = ? AND id_user = ? AND jenis = ? AND (? IS NULL OR sumber_mutasi = ?)',
            [$id, $part, $user, $type, $source, $source])->fetchColumn();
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
