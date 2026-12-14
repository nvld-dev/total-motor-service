<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Services\CustomerService;
use PDO;

final class TransactionAuditRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function summary(): array
    {
        return $this->pdo->query("SELECT COUNT(*) AS transactions,
            COUNT(CASE WHEN jenis = 'servis' THEN 1 END) AS service_transactions,
            COUNT(CASE WHEN jenis = 'retail' THEN 1 END) AS retail_transactions,
            (SELECT COUNT(*) FROM transaksi_detail) AS transaction_details,
            (SELECT COUNT(*) FROM pembayaran) AS payment_rows,
            (SELECT COUNT(*) FROM jadwal_servis) AS schedule_rows,
            (SELECT COUNT(*) FROM riwayat_pengingat) AS reminder_rows,
            (SELECT COUNT(*) FROM idempotency_keys) AS idempotency_rows
            FROM transaksi")->fetch();
    }

    public function discrepancies(): array
    {
        return $this->pdo->query(<<<'SQL'
            WITH bills AS (
                SELECT id_transaksi, SUM(subtotal) AS subtotal FROM transaksi_detail GROUP BY id_transaksi
            ), payments AS (
                SELECT id_transaksi, COUNT(*) AS entries, SUM(IF(jenis = 'pembayaran', jumlah, -jumlah)) AS net,
                    SUM(IF(jenis = 'pembayaran', jumlah, 0)) AS paid, SUM(IF(jenis = 'refund', jumlah, 0)) AS refunded
                FROM pembayaran GROUP BY id_transaksi
            ), stock_usage AS (
                SELECT p.id_detail, SUM(IF(p.jenis = 'keluar', a.jumlah, -a.jumlah)) AS net,
                    COUNT(*) AS allocations
                FROM persediaan p JOIN alokasi_stok a USING (id_persediaan)
                WHERE p.id_detail IS NOT NULL AND p.jenis IN ('keluar', 'pengembalian')
                GROUP BY p.id_detail
            )
            SELECT (
                SELECT COUNT(*) FROM (
                    SELECT no_nota FROM transaksi GROUP BY no_nota HAVING COUNT(*) > 1 OR TRIM(no_nota) = ''
                        OR LEFT(no_nota, 4) = 'TMP-'
                ) invalid_notes
            ) AS receipt_number_mismatches, (
                SELECT COUNT(*) FROM transaksi t
                WHERE (t.id_pelanggan IS NULL) <> (t.nama_pelanggan IS NULL)
                    OR (t.id_pelanggan IS NOT NULL AND TRIM(t.nama_pelanggan) = '')
                    OR (t.jenis = 'servis' AND (t.id_pelanggan IS NULL OR t.id_kendaraan IS NULL
                        OR COALESCE(TRIM(t.no_polisi), '') = ''))
                    OR (t.jenis = 'retail' AND (t.id_kendaraan IS NOT NULL OR t.no_polisi IS NOT NULL))
            ) + (
                SELECT COUNT(*) FROM transaksi_detail d JOIN transaksi t USING (id_transaksi)
                WHERE TRIM(d.nama_item) = '' OR (t.jenis = 'retail' AND d.tipe <> 'sparepart')
            ) AS identity_snapshot_mismatches, (
                SELECT COUNT(*) FROM transaksi t LEFT JOIN bills b USING (id_transaksi)
                WHERE b.id_transaksi IS NULL OR t.subtotal <> b.subtotal OR t.total <> t.subtotal - t.diskon
                    OR t.diskon NOT BETWEEN 0 AND t.subtotal OR t.nilai_diskon < 0
                    OR (t.tipe_diskon IS NULL AND t.nilai_diskon <> 0)
                    OR (t.tipe_diskon = 'nominal' AND t.nilai_diskon > t.subtotal)
                    OR (t.tipe_diskon = 'persen' AND t.nilai_diskon > 100)
                    OR t.diskon <> CASE t.tipe_diskon WHEN 'nominal' THEN ROUND(t.nilai_diskon, 0)
                        WHEN 'persen' THEN ROUND(t.subtotal * t.nilai_diskon / 100, 0) ELSE 0 END
            ) + (
                SELECT COUNT(*) FROM transaksi_detail WHERE subtotal <> qty * harga
            ) AS billing_mismatches, (
                SELECT COUNT(*) FROM transaksi t LEFT JOIN payments p USING (id_transaksi)
                WHERE t.status_transaksi <> 'batal' AND (
                    COALESCE(p.net, 0) NOT BETWEEN 0 AND t.total
                    OR COALESCE(p.paid, 0) > t.total
                    OR (t.total = 0 AND COALESCE(p.entries, 0) <> 0)
                    OR t.status_pembayaran <> CASE WHEN COALESCE(p.net, 0) = t.total THEN 'lunas'
                        WHEN COALESCE(p.net, 0) = 0 THEN 'belum_bayar' ELSE 'sebagian' END)
            ) AS payment_status_mismatches, (
                SELECT COUNT(*) FROM pembayaran p JOIN transaksi t USING (id_transaksi)
                WHERE p.jenis = 'refund' AND t.status_transaksi <> 'batal'
            ) AS refund_without_cancellation, (
                SELECT COUNT(*) FROM pembayaran
                WHERE jumlah <= 0 OR kembalian < 0
                    OR CASE WHEN jenis = 'pembayaran' AND metode = 'tunai'
                        THEN uang_diterima IS NULL OR uang_diterima <> jumlah + kembalian
                        ELSE uang_diterima IS NOT NULL OR kembalian <> 0 END
            ) AS payment_tender_mismatches, (
                SELECT COUNT(*) FROM pembayaran p JOIN transaksi t USING (id_transaksi)
                WHERE p.tanggal < t.tanggal
            ) AS payment_before_transaction, (
                SELECT COUNT(*) FROM transaksi t LEFT JOIN payments p USING (id_transaksi)
                WHERE t.status_transaksi = 'batal' AND (COALESCE(p.paid, 0) > t.total
                    OR COALESCE(p.refunded, 0) > t.refund_disepakati OR t.refund_disepakati > COALESCE(p.paid, 0)
                    OR (t.total = 0 AND COALESCE(p.entries, 0) <> 0)
                    OR t.status_pembayaran <> CASE WHEN COALESCE(p.paid, 0) = t.total THEN 'lunas'
                        WHEN COALESCE(p.paid, 0) = 0 THEN 'belum_bayar' ELSE 'sebagian' END
                    OR EXISTS (SELECT 1 FROM pembayaran r WHERE r.id_transaksi = t.id_transaksi AND (
                        (r.jenis = 'pembayaran' AND r.tanggal > t.tanggal_batal)
                        OR (r.jenis = 'refund' AND r.tanggal < t.tanggal_batal))))
            ) AS cancellation_ledger_mismatches, (
                SELECT COUNT(*) FROM transaksi t
                WHERE (t.status_transaksi = 'selesai' AND (t.tanggal_selesai IS NULL OR t.tanggal_selesai < t.tanggal))
                    OR (t.status_transaksi <> 'selesai' AND t.tanggal_selesai IS NOT NULL)
            ) AS completion_date_mismatches, (
                SELECT COUNT(*) FROM transaksi_detail d JOIN transaksi t USING (id_transaksi)
                LEFT JOIN stock_usage s USING (id_detail)
                WHERE t.status_transaksi = 'selesai' AND d.tipe = 'sparepart' AND COALESCE(s.net, 0) <> d.qty
            ) AS completion_quantity_mismatches, (
                SELECT COUNT(*) FROM transaksi t LEFT JOIN payments p USING (id_transaksi)
                WHERE t.jenis = 'retail' AND t.id_pelanggan IS NULL AND t.status_transaksi <> 'batal'
                    AND (t.status_transaksi = 'selesai' OR EXISTS (
                        SELECT 1 FROM transaksi_detail d JOIN stock_usage s USING (id_detail)
                        WHERE d.id_transaksi = t.id_transaksi AND s.allocations > 0))
                    AND (t.status_pembayaran <> 'lunas' OR COALESCE(p.net, 0) <> t.total
                        OR (t.total = 0 AND COALESCE(p.entries, 0) <> 0))
            ) AS anonymous_handover_mismatches, (
                SELECT COUNT(*) FROM jadwal_servis j JOIN transaksi t USING (id_transaksi)
                WHERE t.jenis <> 'servis' OR t.status_transaksi <> 'selesai' OR t.tanggal_selesai IS NULL
            ) AS invalid_schedule_sources, (
                SELECT COUNT(*) FROM (
                    SELECT id_transaksi FROM jadwal_servis GROUP BY id_transaksi HAVING COUNT(*) > 1
                ) duplicates
            ) AS transactions_with_multiple_schedules, (
                SELECT COUNT(*) FROM jadwal_servis j LEFT JOIN transaksi t USING (id_transaksi)
                WHERE j.interval_bulan <= 0
                    OR j.interval_bulan > (9999 - YEAR(t.tanggal_selesai)) * 12 + 12 - MONTH(t.tanggal_selesai)
            ) AS invalid_schedule_intervals, (
                SELECT COUNT(*) FROM jadwal_servis j JOIN transaksi t USING (id_transaksi)
                WHERE CASE WHEN t.tanggal_selesai IS NOT NULL AND j.interval_bulan
                    BETWEEN 1 AND (9999 - YEAR(t.tanggal_selesai)) * 12 + 12 - MONTH(t.tanggal_selesai)
                    THEN j.tanggal_servis_berikutnya <> DATE_ADD(DATE(t.tanggal_selesai), INTERVAL j.interval_bulan MONTH)
                    ELSE FALSE END
            ) AS schedule_target_mismatches, (
                SELECT COUNT(*) FROM (
                    SELECT t.id_kendaraan FROM jadwal_servis j JOIN transaksi t USING (id_transaksi)
                    WHERE j.status = 'aktif' GROUP BY t.id_kendaraan HAVING COUNT(*) > 1
                ) duplicates
            ) AS vehicles_with_multiple_active_schedules, (
                SELECT COUNT(*) FROM jadwal_servis j JOIN transaksi t USING (id_transaksi)
                LEFT JOIN kendaraan v USING (id_kendaraan)
                WHERE j.status = 'aktif' AND (v.id_kendaraan IS NULL OR NOT (v.id_pelanggan <=> t.id_pelanggan))
            ) AS active_schedule_owner_mismatches, (
                SELECT COUNT(*) FROM idempotency_keys i
                WHERE (i.fingerprint IS NULL) <> (i.id_transaksi IS NULL)
                    OR (i.fingerprint IS NULL) <> (i.result IS NULL)
                    OR (i.operation LIKE 'ditutup.%' AND i.fingerprint IS NOT NULL)
            ) AS idempotency_state_mismatches, (
                SELECT COUNT(*) FROM idempotency_keys i LEFT JOIN jadwal_servis j USING (id_transaksi)
                WHERE i.operation = 'transaksi.selesai' AND i.fingerprint IS NOT NULL
                    AND (j.id_jadwal IS NOT NULL OR JSON_CONTAINS_PATH(i.result, 'one', '$.jadwal'))
                    AND (j.id_jadwal IS NULL OR NOT (
                        (JSON_EXTRACT(i.result, '$.jadwal.id_jadwal') <=> CAST(j.id_jadwal AS JSON))
                        AND (JSON_EXTRACT(i.result, '$.jadwal.id_transaksi') <=> CAST(j.id_transaksi AS JSON))
                        AND (JSON_EXTRACT(i.result, '$.jadwal.interval_bulan') <=> CAST(j.interval_bulan AS JSON))
                        AND (i.result->>'$.jadwal.tanggal_servis_berikutnya' <=> CAST(j.tanggal_servis_berikutnya AS CHAR))
                        AND (i.result->>'$.jadwal.status' <=> 'aktif')
                    ))
            ) AS idempotency_schedule_receipt_mismatches
            SQL)->fetch() + $this->financialSourceDiscrepancies() + $this->orphans() + $this->reminderDiscrepancies();
    }

    private function financialSourceDiscrepancies(): array
    {
        return $this->pdo->query(<<<'SQL'
            SELECT (
                SELECT COUNT(*) FROM persediaan p JOIN transaksi_detail d USING (id_detail)
                JOIN transaksi t ON t.id_transaksi = d.id_transaksi
                WHERE p.tanggal < t.tanggal OR p.tanggal > COALESCE(t.tanggal_selesai, t.tanggal_batal)
            ) AS transaction_stock_date_mismatches, (
                SELECT COUNT(*) FROM pengeluaran e LEFT JOIN users u USING (id_user)
                WHERE u.id_user IS NULL OR e.jumlah <= 0
                    OR NOT REGEXP_LIKE(e.nama_pengeluaran, '[^[:space:]]')
                    OR NOT REGEXP_LIKE(e.kategori, '[^[:space:]]')
            ) AS expense_source_mismatches
            SQL)->fetch();
    }

    private function reminderDiscrepancies(): array
    {
        $checks = $this->pdo->query(<<<'SQL'
            WITH receipts AS (
                SELECT i.result, i.id_transaksi, i.id_user, i.created_at,
                    CASE WHEN JSON_TYPE(JSON_EXTRACT(i.result, '$.id_pengingat')) = 'INTEGER'
                    THEN JSON_VALUE(i.result, '$.id_pengingat' RETURNING SIGNED NULL ON ERROR)
                    END AS history_id
                FROM idempotency_keys i
                WHERE i.operation = 'pengingat.konfirmasi' AND i.fingerprint IS NOT NULL
            )
            SELECT (
                SELECT COUNT(*) FROM riwayat_pengingat r LEFT JOIN jadwal_servis j USING (id_jadwal)
                LEFT JOIN users u ON u.id_user = r.id_user
                WHERE j.id_jadwal IS NULL OR u.id_user IS NULL
            ) AS reminder_orphan_references, (
                SELECT COUNT(*) FROM riwayat_pengingat WHERE NOT REGEXP_LIKE(pesan, '[^[:space:]]')
            ) AS invalid_reminder_messages, (
                SELECT COUNT(*) FROM riwayat_pengingat WHERE CHAR_LENGTH(keterangan) > 500
            ) AS invalid_reminder_notes, (
                SELECT COUNT(*) FROM riwayat_pengingat r JOIN jadwal_servis j USING (id_jadwal)
                JOIN transaksi t USING (id_transaksi)
                WHERE r.tanggal_kirim < t.tanggal_selesai OR r.tanggal_kirim > NOW()
            ) AS invalid_reminder_confirmation_times, (
                SELECT COUNT(*) FROM receipts i LEFT JOIN riwayat_pengingat r ON r.id_pengingat = i.history_id
                LEFT JOIN jadwal_servis j ON j.id_jadwal = r.id_jadwal
                WHERE r.id_pengingat IS NULL OR JSON_LENGTH(i.result) <> 3
                    OR NOT (i.id_transaksi <=> j.id_transaksi)
                    OR i.id_user <> r.id_user
                    OR NOT (JSON_EXTRACT(i.result, '$.id_jadwal') <=> CAST(r.id_jadwal AS JSON))
                    OR NOT (JSON_EXTRACT(i.result, '$.tanggal_kirim') <=> CAST(JSON_QUOTE(CAST(r.tanggal_kirim AS CHAR)) AS JSON))
                    OR r.tanggal_kirim < i.created_at
            ) AS idempotency_reminder_receipt_mismatches, (
                SELECT COUNT(*) FROM (
                    SELECT i.history_id FROM receipts i JOIN riwayat_pengingat r ON r.id_pengingat = i.history_id
                    GROUP BY i.history_id HAVING COUNT(*) > 1
                ) duplicates
            ) AS duplicate_idempotency_reminder_results
            SQL)->fetch();

        // Historical numbers may have a display format. Validate each stored value independently.
        $phones = $this->pdo->query('SELECT no_whatsapp FROM riwayat_pengingat');
        $invalid = 0;
        while (($phone = $phones->fetchColumn()) !== false) {
            $invalid += (int) (CustomerService::normalizeWhatsApp($phone) === null);
        }
        return $checks + ['invalid_reminder_recipients' => $invalid];
    }

    private function orphans(): array
    {
        return $this->pdo->query(<<<'SQL'
            SELECT (
                SELECT COUNT(*) FROM transaksi t LEFT JOIN users u USING (id_user)
                LEFT JOIN pelanggan p USING (id_pelanggan) LEFT JOIN kendaraan k USING (id_kendaraan)
                WHERE u.id_user IS NULL OR (t.id_pelanggan IS NOT NULL AND p.id_pelanggan IS NULL)
                    OR (t.id_kendaraan IS NOT NULL AND k.id_kendaraan IS NULL)
            ) + (
                SELECT COUNT(*) FROM transaksi_detail d LEFT JOIN transaksi t USING (id_transaksi)
                LEFT JOIN sparepart s USING (id_sparepart) LEFT JOIN jasa j USING (id_jasa)
                WHERE t.id_transaksi IS NULL OR (d.id_sparepart IS NOT NULL AND s.id_sparepart IS NULL)
                    OR (d.id_jasa IS NOT NULL AND j.id_jasa IS NULL)
            ) + (
                SELECT COUNT(*) FROM pembayaran p LEFT JOIN transaksi t USING (id_transaksi)
                LEFT JOIN users u ON u.id_user = p.id_user
                WHERE t.id_transaksi IS NULL OR u.id_user IS NULL
            ) + (
                SELECT COUNT(*) FROM jadwal_servis j LEFT JOIN transaksi t USING (id_transaksi) WHERE t.id_transaksi IS NULL
            ) + (
                SELECT COUNT(*) FROM idempotency_keys i LEFT JOIN transaksi t USING (id_transaksi)
                LEFT JOIN users u ON u.id_user = i.id_user
                WHERE (i.id_transaksi IS NOT NULL AND t.id_transaksi IS NULL) OR u.id_user IS NULL
            ) AS transaction_orphan_references
            SQL)->fetch();
    }
}
