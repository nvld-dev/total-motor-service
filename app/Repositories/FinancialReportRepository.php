<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\FinancialBucket;
use PDO;
use PDOStatement;

final class FinancialReportRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function recognition(string $start, string $end, ?FinancialBucket $bucket = null): array
    {
        [$sql, $params] = $this->recognizedEntries($start, $end, ['selesai', 'batal']);
        [$column, $group] = self::bucketColumns($bucket, 'tanggal_pengakuan');
        return $this->query("SELECT $column status_transaksi, jenis, COUNT(*) AS jumlah_transaksi,
            SUM(subtotal_jasa) AS subtotal_jasa, SUM(subtotal_sparepart) AS subtotal_sparepart,
            SUM(diskon) AS diskon, SUM(total) AS total, SUM(hpp) AS hpp,
            SUM(pembayaran_sebelum_batal) AS pembayaran_sebelum_batal, SUM(refund_disepakati) AS refund_disepakati,
            SUM(dana_ditahan) AS dana_ditahan FROM ($sql) pengakuan
            GROUP BY $group status_transaksi, jenis ORDER BY $group status_transaksi, jenis", $params)->fetchAll();
    }

    public function cashSources(string $start, string $end, ?FinancialBucket $bucket = null): array
    {
        [$column, $group] = self::bucketColumns($bucket, 'tanggal');
        return $this->query(<<<SQL
            SELECT $column jenis AS sumber, metode, SUM(jumlah) AS nominal FROM pembayaran
            WHERE tanggal >= ? AND tanggal < ? GROUP BY $group jenis, metode
            UNION ALL
            SELECT $column 'pembelian', metode_pembayaran, SUM(jumlah * harga_beli) FROM persediaan
            WHERE sumber_mutasi = 'pembelian' AND tanggal >= ? AND tanggal < ? GROUP BY $group metode_pembayaran
            SQL, [$start, $end, $start, $end])->fetchAll();
    }

    public function positions(string $end, bool $currentDay): array
    {
        [$sql, $params] = $this->positionEntries($end, $currentDay);
        return $this->query("SELECT status_transaksi, COUNT(*) AS jumlah_transaksi,
            SUM(total) AS total, SUM(pembayaran) AS pembayaran, SUM(refund_aktual) AS refund_aktual,
            SUM(refund_disepakati) AS refund_disepakati, SUM(sisa_refund) AS sisa_refund,
            SUM(sisa_tagihan) AS sisa_tagihan, COUNT(CASE WHEN sisa_refund > 0 THEN 1 END) AS jumlah_refund_tertunda,
            COUNT(CASE WHEN sisa_tagihan > 0 THEN 1 END) AS jumlah_bersaldo,
            COALESCE(SUM(CASE WHEN sisa_tagihan > 0 THEN sisa_tagihan END), 0.00) AS saldo_positif,
            SUM(anomali_ledger) AS jumlah_anomali_ledger FROM ($sql) posisi
            GROUP BY status_transaksi", $params)->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    }

    public function inventoryPosition(string $end): array
    {
        $sql = $this->stockEntries();
        return $this->query("SELECT COUNT(DISTINCT CASE WHEN jumlah_unit <> 0 THEN id_sparepart END) AS jumlah_sku,
            COALESCE(SUM(jumlah_unit), 0) AS jumlah_unit, COALESCE(SUM(nilai), 0.00) AS nilai
            FROM ($sql) posisi", [$end, $end])->fetch();
    }

    public function inventoryMovements(string $start, string $end, ?FinancialBucket $bucket = null): array
    {
        $sql = $this->movementEntries();
        [$column, $group] = self::bucketColumns($bucket, 'tanggal');
        return $this->query("SELECT $column jenis, sumber_mutasi, COUNT(*) AS jumlah_mutasi, SUM(jumlah_unit) AS jumlah_unit,
            SUM(nilai) AS nilai FROM ($sql) mutasi GROUP BY $group jenis, sumber_mutasi ORDER BY $group jenis, sumber_mutasi",
            [$start, $end])->fetchAll();
    }

    private static function bucketColumns(?FinancialBucket $bucket, string $date): array
    {
        return $bucket === null ? ['', ''] : [$bucket->sqlDate($date) . ' AS bucket,', 'bucket,'];
    }

    public function detail(string $detail, string $start, string $end, bool $currentDay, array $filters, int $page, int $size): array
    {
        [$sql, $params, $order] = match ($detail) {
            'pendapatan', 'pembatalan' => [
                ...$this->recognizedEntries($start, $end, [$detail === 'pendapatan' ? 'selesai' : 'batal']),
                'tanggal_pengakuan DESC, id_transaksi DESC',
            ],
            'transaksi', 'piutang', 'proses', 'refund' => $this->positionDetail($detail, $start, $end, $currentDay, $filters),
            'arus_kas' => [$this->cashEntries(), [$start, $end, $start, $end, $start, $end],
                'tanggal DESC, sumber, id_sumber DESC'],
            'pengeluaran' => ['SELECT id_pengeluaran, tanggal, kategori, nama_pengeluaran, jumlah AS nominal, metode
                FROM pengeluaran WHERE tanggal >= ? AND tanggal < ?', [$start, $end], 'tanggal DESC, id_pengeluaran DESC'],
            'mutasi' => [$this->movementEntries(), [$start, $end], 'tanggal DESC, id_persediaan DESC'],
            'stok', 'batch' => $this->stockDetail($detail, $end),
        };

        $count = (int) $this->query("SELECT COUNT(*) FROM ($sql) rekaman", $params)->fetchColumn();
        $lastPage = max(1, intdiv($count + $size - 1, $size));
        $page = min($page, $lastPage);
        $rows = $this->query("SELECT * FROM ($sql) rekaman ORDER BY $order LIMIT ? OFFSET ?",
            [...$params, $size, ($page - 1) * $size])->fetchAll();
        return ['jumlah_rekaman' => $count, 'page' => $page, 'last_page' => $lastPage, 'per_page' => $size, 'rekaman' => $rows];
    }

    private function recognizedEntries(string $start, string $end, array $statuses): array
    {
        $events = [];
        $params = [];
        foreach ($statuses as $status) {
            $date = $status === 'selesai' ? 'tanggal_selesai' : 'tanggal_batal';
            $events[] = "SELECT t.id_transaksi, t.no_nota, t.jenis, t.status_transaksi, t.tanggal, t.tanggal_batal,
                t.diskon, t.total, t.refund_disepakati, t.$date AS tanggal_pengakuan FROM transaksi t
                WHERE status_transaksi = ? AND t.$date >= ? AND t.$date < ?";
            array_push($params, $status, $start, $end);
        }
        $events = implode(' UNION ALL ', $events);
        $sql = <<<SQL
            WITH peristiwa AS ($events),
            item AS (
                SELECT t.id_transaksi,
                    SUM(CASE WHEN d.tipe = 'jasa' THEN d.subtotal ELSE 0 END) AS subtotal_jasa,
                    SUM(CASE WHEN d.tipe = 'sparepart' THEN d.subtotal ELSE 0 END) AS subtotal_sparepart
                FROM peristiwa t JOIN transaksi_detail d USING (id_transaksi) GROUP BY t.id_transaksi
            ), fifo AS (
                SELECT t.id_transaksi, SUM(CASE m.jenis WHEN 'keluar' THEN a.subtotal_hpp
                    WHEN 'pengembalian' THEN -a.subtotal_hpp END) AS hpp
                FROM peristiwa t JOIN transaksi_detail d USING (id_transaksi)
                JOIN persediaan m ON m.id_detail = d.id_detail AND m.tanggal <= t.tanggal_pengakuan
                JOIN alokasi_stok a USING (id_persediaan)
                WHERE m.sumber_mutasi IN ('transaksi', 'pengembalian') GROUP BY t.id_transaksi
            ), pembayaran_batal AS (
                SELECT t.id_transaksi, SUM(p.jumlah) AS pembayaran
                FROM peristiwa t JOIN pembayaran p USING (id_transaksi)
                WHERE t.status_transaksi = 'batal' AND p.jenis = 'pembayaran' AND p.tanggal <= t.tanggal_batal
                GROUP BY t.id_transaksi
            )
            SELECT t.id_transaksi, t.no_nota, t.jenis, t.status_transaksi, t.tanggal, t.tanggal_pengakuan,
                COALESCE(i.subtotal_jasa, 0.00) AS subtotal_jasa, COALESCE(i.subtotal_sparepart, 0.00) AS subtotal_sparepart,
                t.diskon, t.total, COALESCE(f.hpp, 0.00) AS hpp,
                COALESCE(p.pembayaran, 0.00) AS pembayaran_sebelum_batal, t.refund_disepakati,
                COALESCE(p.pembayaran, 0.00) - t.refund_disepakati AS dana_ditahan
            FROM peristiwa t LEFT JOIN item i USING (id_transaksi)
            LEFT JOIN fifo f USING (id_transaksi) LEFT JOIN pembayaran_batal p USING (id_transaksi)
            SQL;
        return [$sql, $params];
    }

    private function positionEntries(string $end, bool $currentDay, ?string $start = null, array $filters = []): array
    {
        $conditions = ['t.tanggal < b.akhir'];
        $params = [$end];
        if ($start !== null) {
            $conditions[] = 't.tanggal >= ?';
            $params[] = $start;
        }
        if (isset($filters['jenis_transaksi'])) {
            $conditions[] = 't.jenis = ?';
            $params[] = $filters['jenis_transaksi'];
        }
        $where = implode(' AND ', $conditions);
        $processBill = $currentDay ? 't.total' : 'NULL';
        $sql = <<<SQL
            WITH batas AS (SELECT CAST(? AS DATETIME) AS akhir),
            riwayat AS (
                SELECT t.id_transaksi, t.no_nota, t.jenis, t.tanggal, t.nama_pelanggan, b.akhir,
                    CASE WHEN t.tanggal_selesai < b.akhir THEN 'selesai' WHEN t.tanggal_batal < b.akhir THEN 'batal'
                        ELSE 'proses' END AS status_transaksi,
                    CASE WHEN t.tanggal_selesai < b.akhir THEN t.tanggal_selesai END AS tanggal_selesai,
                    CASE WHEN t.tanggal_batal < b.akhir THEN t.tanggal_batal END AS tanggal_batal,
                    CASE WHEN t.tanggal_selesai < b.akhir OR t.tanggal_batal < b.akhir THEN t.total
                        ELSE $processBill END AS total,
                    CASE WHEN t.tanggal_batal < b.akhir THEN t.refund_disepakati ELSE 0.00 END AS refund_disepakati
                FROM transaksi t CROSS JOIN batas b WHERE $where
            ), ledger AS (
                SELECT t.id_transaksi,
                    SUM(CASE WHEN p.jenis = 'pembayaran' AND (t.tanggal_batal IS NULL OR p.tanggal <= t.tanggal_batal)
                        THEN p.jumlah END) AS pembayaran,
                    SUM(CASE WHEN p.jenis = 'refund' AND p.tanggal >= t.tanggal_batal THEN p.jumlah END) AS refund_aktual,
                    COUNT(CASE WHEN p.tanggal < t.tanggal
                        OR (p.jenis = 'refund' AND (t.tanggal_batal IS NULL OR p.tanggal < t.tanggal_batal))
                        OR (p.jenis = 'pembayaran' AND p.tanggal > t.tanggal_batal) THEN 1 END) AS baris_anomali
                FROM riwayat t JOIN pembayaran p ON p.id_transaksi = t.id_transaksi AND p.tanggal < t.akhir
                GROUP BY t.id_transaksi
            )
            SELECT t.id_transaksi, t.no_nota, t.jenis, t.tanggal, t.nama_pelanggan,
                t.status_transaksi, t.tanggal_selesai, t.tanggal_batal, t.total,
                COALESCE(l.pembayaran, 0.00) AS pembayaran,
                CASE WHEN t.status_transaksi <> 'batal' THEN t.total - COALESCE(l.pembayaran, 0.00) END AS sisa_tagihan,
                t.refund_disepakati, COALESCE(l.refund_aktual, 0.00) AS refund_aktual,
                t.refund_disepakati - COALESCE(l.refund_aktual, 0.00) AS sisa_refund,
                (COALESCE(l.baris_anomali, 0) > 0 OR COALESCE(l.pembayaran, 0.00) > COALESCE(t.total, l.pembayaran, 0.00)
                    OR COALESCE(l.pembayaran, 0.00) < t.refund_disepakati
                    OR COALESCE(l.refund_aktual, 0.00) > t.refund_disepakati) AS anomali_ledger
            FROM riwayat t LEFT JOIN ledger l USING (id_transaksi)
            SQL;
        return [$sql, $params];
    }

    private function positionDetail(string $detail, string $start, string $end, bool $currentDay, array $filters): array
    {
        [$sql, $params] = $this->positionEntries($end, $currentDay, $detail === 'transaksi' ? $start : null, $filters);
        $condition = match ($detail) {
            'piutang' => "status_transaksi = 'selesai' AND (sisa_tagihan <> 0 OR anomali_ledger = 1)",
            'proses' => "status_transaksi = 'proses'",
            'refund' => "status_transaksi = 'batal'",
            default => '1 = 1',
        };
        if (isset($filters['status_transaksi'])) {
            $condition .= ' AND status_transaksi = ?';
            $params[] = $filters['status_transaksi'];
        }
        $order = match ($detail) {
            'piutang' => 'tanggal_selesai',
            'refund' => 'tanggal_batal',
            default => 'tanggal',
        };
        return ["SELECT * FROM ($sql) posisi WHERE $condition", $params, "$order DESC, id_transaksi DESC"];
    }

    private function cashEntries(): string
    {
        return <<<'SQL'
            SELECT p.id_pembayaran AS id_sumber, p.tanggal, p.jenis AS sumber, p.metode, p.jumlah AS nominal,
                CASE WHEN p.jenis = 'pembayaran' THEN 'masuk' ELSE 'keluar' END AS arah, t.no_nota AS referensi
            FROM pembayaran p JOIN transaksi t USING (id_transaksi) WHERE p.tanggal >= ? AND p.tanggal < ?
            UNION ALL
            SELECT m.id_persediaan, m.tanggal, 'pembelian', m.metode_pembayaran, m.jumlah * m.harga_beli, 'keluar', s.kode_sparepart
            FROM persediaan m JOIN sparepart s USING (id_sparepart)
            WHERE m.sumber_mutasi = 'pembelian' AND m.tanggal >= ? AND m.tanggal < ?
            UNION ALL
            SELECT id_pengeluaran, tanggal, 'pengeluaran', metode, jumlah, 'keluar', nama_pengeluaran
            FROM pengeluaran WHERE tanggal >= ? AND tanggal < ?
            SQL;
    }

    private function movementEntries(): string
    {
        return <<<'SQL'
            WITH mutasi AS (
                SELECT id_persediaan, id_sparepart, id_detail, tanggal, jenis, sumber_mutasi, metode_pembayaran, jumlah, harga_beli
                FROM persediaan WHERE tanggal >= ? AND tanggal < ?
            ),
            biaya_keluar AS (
                SELECT m.id_persediaan, SUM(a.subtotal_hpp) AS biaya
                FROM mutasi m JOIN alokasi_stok a USING (id_persediaan)
                WHERE m.jenis IN ('keluar', 'pengembalian') GROUP BY m.id_persediaan
            )
            SELECT m.id_persediaan, m.id_sparepart, m.id_detail, m.tanggal, m.jenis, m.sumber_mutasi, m.metode_pembayaran,
                m.jumlah AS jumlah_unit, CASE WHEN m.jenis = 'masuk' THEN m.jumlah * m.harga_beli
                    ELSE COALESCE(b.biaya, 0.00) END AS nilai
            FROM mutasi m LEFT JOIN biaya_keluar b USING (id_persediaan)
            SQL;
    }

    private function stockEntries(): string
    {
        return <<<'SQL'
            WITH saldo_batch AS (
                SELECT id_batch, SUM(CASE m.jenis WHEN 'keluar' THEN -a.jumlah
                    WHEN 'pengembalian' THEN a.jumlah END) AS perubahan
                FROM persediaan m JOIN alokasi_stok a USING (id_persediaan)
                WHERE m.tanggal < ? AND m.jenis IN ('keluar', 'pengembalian') GROUP BY id_batch
            )
            SELECT b.id_batch, m.id_sparepart, b.tanggal_masuk, b.harga_modal,
                b.jumlah_awal + COALESCE(s.perubahan, 0) AS jumlah_unit,
                (b.jumlah_awal + COALESCE(s.perubahan, 0)) * b.harga_modal AS nilai
            FROM batch_stok b JOIN persediaan m USING (id_persediaan) LEFT JOIN saldo_batch s USING (id_batch)
            WHERE b.tanggal_masuk < ?
            SQL;
    }

    private function stockDetail(string $detail, string $end): array
    {
        $stock = $this->stockEntries();
        $source = "FROM ($stock) posisi JOIN sparepart s USING (id_sparepart)";
        $labels = 'id_sparepart, s.kode_sparepart, s.nama_sparepart, s.satuan, s.is_active AS status_master_terkini';
        if ($detail === 'batch') {
            return ["SELECT $labels, posisi.id_batch, posisi.tanggal_masuk, posisi.harga_modal, posisi.jumlah_unit, posisi.nilai
                $source WHERE posisi.jumlah_unit <> 0", [$end, $end], 'tanggal_masuk, id_batch'];
        }
        return ["SELECT $labels, SUM(posisi.jumlah_unit) AS jumlah_unit, SUM(posisi.nilai) AS nilai $source
            GROUP BY id_sparepart, s.kode_sparepart, s.nama_sparepart, s.satuan, s.is_active
            HAVING SUM(posisi.jumlah_unit) <> 0 OR SUM(posisi.nilai) <> 0", [$end, $end], 'kode_sparepart, id_sparepart'];
    }

    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $index => $value) {
            $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();
        return $statement;
    }
}
