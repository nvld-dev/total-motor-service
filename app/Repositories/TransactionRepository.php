<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOStatement;

final class TransactionRepository
{
    private const LIST_COLUMNS = 'id_transaksi, no_nota, tanggal, jenis, nama_pelanggan, no_polisi, total,
        status_transaksi, status_pembayaran';
    private const RECENT_ORDER = ' ORDER BY tanggal DESC, id_transaksi DESC';
    private const PAGE_SIZE = 20;
    public const SCREEN_PAGE_SIZE = 10;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function insert(int $user, string $kind, ?array $customer, ?array $vehicle, string $date, array $totals): array
    {
        $temporary = 'TMP-' . bin2hex(random_bytes(12));
        $this->query('INSERT INTO transaksi (id_user, jenis, id_pelanggan, id_kendaraan, nama_pelanggan, no_polisi,
            tanggal, no_nota, subtotal, tipe_diskon, nilai_diskon, diskon, total, status_pembayaran)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $user, $kind, $customer['id_pelanggan'] ?? null, $vehicle['id_kendaraan'] ?? null,
            $customer['nama_pelanggan'] ?? null, $vehicle['no_polisi'] ?? null, $date, $temporary,
            ...$this->moneyParams($totals),
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $receipt = 'TMS-' . str_replace('-', '', substr($date, 0, 10)) . '-' . $id;
        $this->query('UPDATE transaksi SET no_nota = ? WHERE id_transaksi = ?', [$receipt, $id]);
        return ['id_transaksi' => $id, 'no_nota' => $receipt];
    }

    public function header(int $id, bool $lock = false): ?array
    {
        return $this->query('SELECT * FROM transaksi WHERE id_transaksi = ?' . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch() ?: null;
    }

    public function details(int $id, bool $lock = false): array
    {
        return $this->query('SELECT * FROM transaksi_detail WHERE id_transaksi = ? ORDER BY id_detail'
            . ($lock ? ' FOR UPDATE' : ''), [$id])->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    }

    public function headersForTransactions(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $slots = implode(', ', array_fill(0, count($ids), '?'));
        return array_column($this->query("SELECT * FROM transaksi WHERE id_transaksi IN ($slots)", $ids)->fetchAll(),
            null, 'id_transaksi');
    }

    public function detailsForTransactions(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $slots = implode(', ', array_fill(0, count($ids), '?'));
        $details = [];
        foreach ($this->query("SELECT * FROM transaksi_detail WHERE id_transaksi IN ($slots) ORDER BY id_detail", $ids) as $row) {
            $id = $row['id_detail'];
            unset($row['id_detail']);
            $details[$row['id_transaksi']][$id] = $row;
        }
        return $details;
    }

    public function insertDetail(int $id, array $line): int
    {
        $this->query('INSERT INTO transaksi_detail (id_transaksi, id_sparepart, id_jasa, tipe, nama_item, qty, harga, subtotal)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$id, $line['id_sparepart'], $line['id_jasa'], $line['tipe'],
            $line['nama_item'], $line['qty'], $line['harga'], $line['subtotal']]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateDetail(int $id, array $line): void
    {
        $this->query('UPDATE transaksi_detail SET qty = ?, subtotal = ? WHERE id_detail = ?', [$line['qty'], $line['subtotal'], $id]);
    }

    public function deleteDetail(int $id): void
    {
        $this->query('DELETE FROM transaksi_detail WHERE id_detail = ?', [$id]);
    }

    public function updateTotals(int $id, array $totals, ?string $paymentStatus = null): void
    {
        $this->query('UPDATE transaksi SET subtotal = ?, tipe_diskon = ?, nilai_diskon = ?, diskon = ?, total = ?,
            status_pembayaran = ? WHERE id_transaksi = ?', [...$this->moneyParams($totals, $paymentStatus), $id]);
    }

    public function complete(int $id, string $date): void
    {
        $this->query("UPDATE transaksi SET status_transaksi = 'selesai', tanggal_selesai = ? WHERE id_transaksi = ?", [$date, $id]);
    }

    public function cancel(int $id, string $date, string $reason, string $agreement, string $paymentStatus): void
    {
        $this->query("UPDATE transaksi SET status_transaksi = 'batal', tanggal_batal = ?, alasan_batal = ?, refund_disepakati = ?,
            status_pembayaran = ? WHERE id_transaksi = ?", [$date, $reason, $agreement, $paymentStatus, $id]);
    }

    public function usage(int $id): array
    {
        return $this->usageForTransactions([$id])[$id] ?? [];
    }

    public function usageForTransactions(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $slots = implode(', ', array_fill(0, count($ids), '?'));
        $rows = $this->query("SELECT m.id_transaksi, m.id_detail,
            SUM(IF(m.jenis = 'keluar', m.allocated, 0)) AS keluar,
            SUM(IF(m.jenis = 'pengembalian', m.allocated, 0)) AS kembali,
            SUM(IF(m.jenis = 'keluar', m.cost, -m.cost)) AS hpp,
            MAX(m.id_persediaan) AS mutasi_terakhir, MIN(m.valid) AS valid
            FROM (
                SELECT d.id_transaksi, p.id_detail, p.id_persediaan, p.jenis,
                    COALESCE(SUM(a.jumlah), 0) AS allocated, COALESCE(SUM(a.subtotal_hpp), 0) AS cost,
                    (p.jumlah = COALESCE(SUM(a.jumlah), 0) AND MIN(COALESCE(
                        d.tipe = 'sparepart' AND p.id_sparepart = d.id_sparepart
                        AND receipt.id_sparepart = d.id_sparepart AND receipt.jenis = 'masuk'
                        AND a.harga_modal = b.harga_modal
                        AND ((p.jenis = 'keluar' AND p.sumber_mutasi = 'transaksi' AND a.id_alokasi_asal IS NULL)
                        OR (p.jenis = 'pengembalian' AND origin.id_alokasi IS NOT NULL AND origin.id_batch = a.id_batch
                            AND origin.harga_modal = a.harga_modal AND original.id_detail = d.id_detail
                            AND original.jenis = 'keluar' AND origin.id_alokasi_asal IS NULL
                            AND origin.jumlah >= (SELECT SUM(r.jumlah) FROM alokasi_stok r WHERE r.id_alokasi_asal = origin.id_alokasi))), 0))) AS valid
                FROM transaksi_detail d JOIN persediaan p USING (id_detail)
                LEFT JOIN alokasi_stok a USING (id_persediaan) LEFT JOIN batch_stok b USING (id_batch)
                LEFT JOIN persediaan receipt ON receipt.id_persediaan = b.id_persediaan
                LEFT JOIN alokasi_stok origin ON origin.id_alokasi = a.id_alokasi_asal
                LEFT JOIN persediaan original ON original.id_persediaan = origin.id_persediaan
                WHERE d.id_transaksi IN ($slots) GROUP BY d.id_transaksi, p.id_persediaan
            ) m GROUP BY m.id_transaksi, m.id_detail ORDER BY m.id_detail", $ids);
        $usage = [];
        foreach ($rows as $row) {
            [$transaction, $detail] = [$row['id_transaksi'], $row['id_detail']];
            unset($row['id_transaksi'], $row['id_detail']);
            $usage[$transaction][$detail] = $row;
        }
        return $usage;
    }

    public function allocationHistory(int $id): array
    {
        return $this->query('SELECT p.id_detail, p.id_persediaan, p.id_user, p.jenis, p.tanggal, p.keterangan,
            a.id_alokasi, a.id_alokasi_asal, a.id_batch, a.jumlah, a.harga_modal, a.subtotal_hpp, b.tanggal_masuk
            FROM transaksi_detail d JOIN persediaan p USING (id_detail) JOIN alokasi_stok a USING (id_persediaan)
            JOIN batch_stok b ON b.id_batch = a.id_batch
            WHERE d.id_transaksi = ? ORDER BY p.id_detail, p.id_persediaan, a.id_alokasi', [$id])->fetchAll();
    }

    public function administrator(int $id): string
    {
        return (string) $this->query('SELECT nama FROM users WHERE id_user = ?', [$id])->fetchColumn();
    }

    public function itemStock(int $id): array
    {
        return $this->query('SELECT DISTINCT s.id_sparepart, s.stok, s.satuan FROM transaksi_detail d
            JOIN sparepart s USING (id_sparepart) WHERE d.id_transaksi = ?', [$id])->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    }

    public function summary(string $today): array
    {
        return $this->query("SELECT COUNT(CASE WHEN tanggal >= ? AND tanggal < DATE_ADD(?, INTERVAL 1 DAY) THEN 1 END) AS hari_ini,
            COUNT(CASE WHEN status_transaksi = 'proses' THEN 1 END) AS proses,
            COUNT(CASE WHEN status_transaksi = 'selesai' THEN 1 END) AS selesai,
            COUNT(CASE WHEN status_transaksi = 'batal' THEN 1 END) AS batal FROM transaksi", [$today, $today])->fetch();
    }

    public function page(array $filter, bool $forScreen = false): array
    {
        $conditions = [];
        $parameters = [];
        foreach (['jenis', 'status_transaksi', 'status_pembayaran'] as $column) {
            if (isset($filter[$column])) {
                $conditions[] = "$column = ?";
                $parameters[] = $filter[$column];
            }
        }
        if ($filter['q'] !== '') {
            $conditions[] = "(no_nota LIKE ? ESCAPE '!' OR nama_pelanggan LIKE ? ESCAPE '!'
                OR REPLACE(no_polisi, ' ', '') LIKE ? ESCAPE '!')";
            $pattern = '%' . strtr($filter['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            array_push($parameters, $pattern, $pattern, str_replace(' ', '', $pattern));
        }
        foreach (['dari' => ['>=', ' 00:00:00'], 'sampai' => ['<=', ' 23:59:59']] as $field => [$operator, $time]) {
            if (isset($filter[$field])) {
                $conditions[] = "tanggal {$operator} ?";
                $parameters[] = $filter[$field] . $time;
            }
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $count = (int) $this->query('SELECT COUNT(*) FROM transaksi' . $where, $parameters)->fetchColumn();
        $limit = $forScreen ? self::SCREEN_PAGE_SIZE : self::PAGE_SIZE;
        $pages = max(1, intdiv($count + $limit - 1, $limit));
        $page = min($pages, $filter['halaman']);
        $flags = $forScreen ? ", EXISTS(SELECT 1 FROM pembayaran p WHERE p.id_transaksi = t.id_transaksi) AS ada_pembayaran,
            EXISTS(SELECT 1 FROM transaksi_detail d JOIN persediaan p USING (id_detail)
                WHERE d.id_transaksi = t.id_transaksi) AS ada_pemakaian,
            EXISTS(SELECT 1 FROM transaksi_detail d WHERE d.id_transaksi = t.id_transaksi) AS ada_item,
            EXISTS(SELECT 1 FROM transaksi_detail d WHERE d.id_transaksi = t.id_transaksi AND d.tipe = 'sparepart'
                AND d.qty > (SELECT COALESCE(SUM(CASE WHEN p.jenis = 'keluar' THEN p.jumlah ELSE -p.jumlah END), 0)
                    FROM persediaan p WHERE p.id_detail = d.id_detail)) AS ada_sisa" : '';
        $rows = $this->query('SELECT ' . self::LIST_COLUMNS . $flags . ' FROM transaksi t' . $where . self::RECENT_ORDER . ' LIMIT ? OFFSET ?',
            [...$parameters, $limit, ($page - 1) * $limit])->fetchAll();
        return ['transaksi' => $rows, 'halaman' => $page, 'jumlah_halaman' => $pages, 'jumlah_hasil' => $count];
    }

    public function recent(int $limit): array
    {
        return $this->query('SELECT ' . self::LIST_COLUMNS . ' FROM transaksi' . self::RECENT_ORDER . ' LIMIT ?', [$limit])->fetchAll();
    }

    private function moneyParams(array $totals, ?string $paymentStatus = null): array
    {
        return [$totals['subtotal'], $totals['tipe_diskon'], $totals['nilai_diskon'], $totals['diskon'], $totals['total'],
            $paymentStatus ?? ($totals['total'] === '0.00' ? 'lunas' : 'belum_bayar')];
    }

    private function query(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($parameters as $index => $value) {
            $type = match (true) {
                is_int($value) => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $statement->bindValue($index + 1, $value, $type);
        }
        $statement->execute();
        return $statement;
    }
}
