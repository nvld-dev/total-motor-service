<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOStatement;

final class ServiceHistoryRepository
{
    private const ELIGIBLE = "t.jenis = 'servis' AND t.status_transaksi = 'selesai'";

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function summary(string $monthStart, string $nextMonth): array
    {
        return $this->query('SELECT COUNT(*) AS selesai, COUNT(DISTINCT t.id_kendaraan) AS kendaraan,
            COUNT(CASE WHEN t.tanggal_selesai >= ? AND t.tanggal_selesai < ? THEN 1 END) AS bulan_ini
            FROM transaksi t WHERE ' . self::ELIGIBLE, [$monthStart, $nextMonth])->fetch();
    }

    public function page(array $filter, int $pageSize, int $total): array
    {
        $conditions = [self::ELIGIBLE];
        $parameters = [];
        if ($filter['q'] !== '') {
            $conditions[] = "(t.no_nota LIKE ? ESCAPE '!' OR t.nama_pelanggan LIKE ? ESCAPE '!'
                OR REPLACE(t.no_polisi, ' ', '') LIKE ? ESCAPE '!')";
            $pattern = '%' . strtr($filter['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            array_push($parameters, $pattern, $pattern, str_replace(' ', '', $pattern));
        }
        if (isset($filter['id_kendaraan'])) {
            $conditions[] = 't.id_kendaraan = ?';
            $parameters[] = $filter['id_kendaraan'];
        }
        foreach (['dari' => ['>=', ' 00:00:00'], 'sampai' => ['<=', ' 23:59:59']] as $key => [$operator, $time]) {
            if (isset($filter[$key])) {
                $conditions[] = "t.tanggal_selesai {$operator} ?";
                $parameters[] = $filter[$key] . $time;
            }
        }
        $where = implode(' AND ', $conditions);
        $count = count($conditions) === 1 ? $total : (int) $this->query(
            'SELECT COUNT(*) FROM transaksi t WHERE ' . $where, $parameters,
        )->fetchColumn();
        $lastPage = max(1, (int) ceil($count / $pageSize));
        $page = min($filter['page'], $lastPage);
        $offset = ($page - 1) * $pageSize;
        $rows = $count === 0 ? [] : $this->query('SELECT t.id_transaksi, t.id_kendaraan, t.no_nota,
            t.tanggal_selesai, t.nama_pelanggan, t.no_polisi, t.total, t.status_transaksi, v.merek, v.model
            FROM transaksi t LEFT JOIN kendaraan v ON v.id_kendaraan = t.id_kendaraan WHERE ' . $where . '
            ORDER BY t.tanggal_selesai DESC, t.id_transaksi DESC LIMIT ? OFFSET ?',
            [...$parameters, $pageSize, $offset],
        )->fetchAll();
        return compact('rows', 'count', 'page', 'offset', 'lastPage');
    }

    public function itemPreviews(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $slots = implode(', ', array_fill(0, count($ids), '?'));
        return $this->query("WITH ranked AS (
                SELECT id_transaksi, nama_item, ROW_NUMBER() OVER (PARTITION BY id_transaksi ORDER BY id_detail) AS urutan,
                    COUNT(*) OVER (PARTITION BY id_transaksi) AS jumlah
                FROM transaksi_detail WHERE id_transaksi IN ({$slots})
            ) SELECT id_transaksi, nama_item, jumlah FROM ranked WHERE urutan <= 2 ORDER BY id_transaksi, urutan", $ids)->fetchAll();
    }

    public function vehicle(int $id): ?array
    {
        return $this->query('SELECT no_polisi, merek, model FROM kendaraan WHERE id_kendaraan = ?', [$id])->fetch() ?: null;
    }

    public function completedService(int $id): ?array
    {
        return $this->query('SELECT t.id_transaksi, t.id_pelanggan, t.id_kendaraan, t.no_nota, t.tanggal, t.tanggal_selesai,
            t.nama_pelanggan, t.no_polisi, t.subtotal, t.diskon, t.total, t.status_transaksi,
            u.nama AS administrator, v.merek, v.model, v.tahun, v.is_active AS kendaraan_aktif,
            p.is_active AS pelanggan_historis_aktif, o.id_pelanggan AS id_pemilik_sekarang,
            o.nama_pelanggan AS nama_pemilik_sekarang, o.is_active AS pemilik_sekarang_aktif
            FROM transaksi t JOIN users u ON u.id_user = t.id_user
            LEFT JOIN kendaraan v ON v.id_kendaraan = t.id_kendaraan
            LEFT JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
            LEFT JOIN pelanggan o ON o.id_pelanggan = v.id_pelanggan
            WHERE t.id_transaksi = ? AND ' . self::ELIGIBLE, [$id])->fetch() ?: null;
    }

    public function existingSchedules(int $id, int $vehicle): array
    {
        return $this->query("SELECT j.id_jadwal, j.id_transaksi, j.interval_bulan, j.tanggal_servis_berikutnya, j.status
            FROM jadwal_servis j JOIN transaksi t ON t.id_transaksi = j.id_transaksi
            WHERE t.id_kendaraan = ? AND (j.status = 'aktif' OR j.id_transaksi = ?)
            ORDER BY j.tanggal_servis_berikutnya, j.id_jadwal", [$vehicle, $id])->fetchAll();
    }

    private function query(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($parameters as $index => $value) {
            $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();
        return $statement;
    }
}
