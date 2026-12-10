<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOStatement;

final class PriceRepository
{
    private const PARTS = "sparepart s LEFT JOIN persediaan actual ON actual.id_persediaan = (
        SELECT p.id_persediaan FROM persediaan p WHERE p.id_sparepart = s.id_sparepart AND p.jenis = 'masuk'
        ORDER BY (p.sumber_mutasi = 'pembelian') DESC, p.tanggal DESC, p.id_persediaan DESC LIMIT 1)
        LEFT JOIN batch_stok opening ON opening.id_persediaan = actual.id_persediaan AND actual.sumber_mutasi = 'stok_awal'";
    private const COST = 'COALESCE(opening.harga_modal, actual.harga_beli)';
    private const PART_FIELDS = 's.*, ' . self::COST . ' AS biaya_tersedia, s.harga_jual - ' . self::COST . ' AS selisih';
    private const HISTORY = 'riwayat_harga h JOIN sparepart s USING (id_sparepart) JOIN users u USING (id_user)';
    private const HISTORY_FIELDS = 'h.*, s.kode_sparepart, s.nama_sparepart, u.nama AS administrator,
        h.harga_baru - h.harga_lama AS selisih';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function summary(string $start, string $end): array
    {
        $cost = self::COST;
        return $this->query("SELECT COUNT(CASE WHEN s.is_active = 1 THEN 1 END) AS aktif,
            COUNT($cost) AS tersedia,
            COUNT(CASE WHEN s.harga_jual < $cost THEN 1 END) AS di_bawah,
            (SELECT COUNT(*) FROM riwayat_harga WHERE tanggal >= ? AND tanggal < ?) AS bulan_ini
            FROM " . self::PARTS, [$start, $end])->fetch();
    }

    public function categories(): array
    {
        return $this->query("SELECT DISTINCT kategori FROM sparepart WHERE kategori IS NOT NULL AND kategori <> ''
            ORDER BY kategori", [])->fetchAll(PDO::FETCH_COLUMN);
    }

    public function count(bool $history, array $filters): int
    {
        $table = $history ? self::HISTORY : 'sparepart s';
        [$where, $params] = $this->conditions($history, $filters);
        return (int) $this->query("SELECT COUNT(*) FROM $table WHERE $where", $params)->fetchColumn();
    }

    public function page(bool $history, array $filters, int $limit, int $offset): array
    {
        $table = $history ? self::HISTORY : self::PARTS;
        $fields = $history ? self::HISTORY_FIELDS : self::PART_FIELDS;
        $order = $history ? 'h.tanggal DESC, h.id_riwayat DESC' : 's.kode_sparepart, s.id_sparepart';
        [$where, $params] = $this->conditions($history, $filters);
        return $this->query("SELECT $fields FROM $table WHERE $where ORDER BY $order LIMIT ? OFFSET ?",
            [...$params, $limit, $offset])->fetchAll();
    }

    public function part(int $id): ?array
    {
        $cost = self::COST;
        return $this->query('SELECT ' . self::PART_FIELDS . ",
            (SELECT MAX(id_riwayat) FROM riwayat_harga WHERE id_sparepart = s.id_sparepart AND jenis = 'jual') AS sale_revision,
            ROUND(CAST((s.harga_jual - $cost) * 100 AS DECIMAL(38,18)) / NULLIF(s.harga_jual, 0), 2)
            AS margin FROM " . self::PARTS . ' WHERE s.id_sparepart = ?', [$id])->fetch() ?: null;
    }

    public function lockPart(int $id): bool
    {
        return $this->query('SELECT id_sparepart FROM sparepart WHERE id_sparepart = ? FOR UPDATE', [$id])->fetchColumn() !== false;
    }

    public function latestChange(int $part): ?array
    {
        return $this->query('SELECT ' . self::HISTORY_FIELDS . ' FROM ' . self::HISTORY .
            ' WHERE h.id_sparepart = ? ORDER BY h.tanggal DESC, h.id_riwayat DESC LIMIT 1', [$part])->fetch() ?: null;
    }

    public function historyRecord(int $id): ?array
    {
        return $this->query('SELECT ' . self::HISTORY_FIELDS . ' FROM ' . self::HISTORY .
            ' WHERE h.id_riwayat = ?', [$id])->fetch() ?: null;
    }

    public function updateSale(int $part, int $user, string $old, string $new, ?string $note, string $now): int
    {
        $this->query('UPDATE sparepart SET harga_jual = ? WHERE id_sparepart = ?', [$new, $part]);
        $this->query("INSERT INTO riwayat_harga (id_sparepart, id_user, jenis, harga_lama, harga_baru, tanggal, keterangan)
            VALUES (?, ?, 'jual', ?, ?, ?, ?)", [$part, $user, $old, $new, $now, $note]);
        return (int) $this->pdo->lastInsertId();
    }

    private function conditions(bool $history, array $filters): array
    {
        $conditions = ['1 = 1'];
        $params = [];
        if ($filters['q'] !== '') {
            $pattern = '%' . strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $conditions[] = "(s.kode_sparepart LIKE ? ESCAPE '!' OR s.nama_sparepart LIKE ? ESCAPE '!')";
            array_push($params, $pattern, $pattern);
        }
        $equal = $history ? ['jenis' => 'h.jenis', 'sku' => 'h.id_sparepart'] : ['kategori' => 's.kategori', 'status' => 's.is_active'];
        foreach ($equal as $key => $column) {
            if ($filters[$key] !== '') {
                $conditions[] = "$column = ?";
                $params[] = $key === 'status' ? (int) ($filters[$key] === 'aktif') : $filters[$key];
            }
        }
        if ($history) {
            foreach (['awal' => ['>=', '00:00:00'], 'akhir' => ['<=', '23:59:59']] as $key => [$operator, $time]) {
                if ($filters[$key] !== '') {
                    $conditions[] = "h.tanggal $operator ?";
                    $params[] = $filters[$key] . ' ' . $time;
                }
            }
        }
        return [implode(' AND ', $conditions), $params];
    }

    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $index => $value) {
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
