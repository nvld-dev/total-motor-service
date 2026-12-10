<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class InventoryAuditRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function discrepancies(): array
    {
        return $this->stockChecks() + $this->priceChecks();
    }

    private function stockChecks(): array
    {
        return $this->pdo->query(<<<'SQL'
            WITH net_batch_cost AS (
                SELECT a.id_batch, SUM(CASE p.jenis WHEN 'keluar' THEN a.subtotal_hpp
                    WHEN 'pengembalian' THEN -a.subtotal_hpp END) AS net_cost
                FROM alokasi_stok a JOIN persediaan p USING (id_persediaan) GROUP BY a.id_batch
            ), net_detail AS (
                SELECT p.id_detail,
                    SUM(CASE p.jenis WHEN 'keluar' THEN a.jumlah ELSE -a.jumlah END) AS net_units,
                    SUM(CASE p.jenis WHEN 'keluar' THEN a.subtotal_hpp ELSE -a.subtotal_hpp END) AS net_cost
                FROM persediaan p JOIN alokasi_stok a USING (id_persediaan)
                WHERE p.id_detail IS NOT NULL AND p.jenis IN ('keluar', 'pengembalian') GROUP BY p.id_detail
            ), first_movement AS (
                SELECT id_sparepart, MIN(id_persediaan) AS first_id FROM persediaan GROUP BY id_sparepart
            )
            SELECT (
                SELECT COUNT(*) FROM batch_stok WHERE jumlah_sisa < 0 OR jumlah_sisa > jumlah_awal
            ) AS batch_bounds_mismatches, (
                SELECT COUNT(*) FROM persediaan p LEFT JOIN batch_stok b USING (id_persediaan)
                JOIN first_movement f USING (id_sparepart)
                WHERE (p.jenis = 'masuk' AND (b.id_batch IS NULL OR b.jumlah_awal <> p.jumlah
                    OR NOT (b.harga_modal <=> p.harga_beli) OR b.tanggal_masuk <> p.tanggal))
                    OR (p.jenis <> 'masuk' AND b.id_batch IS NOT NULL)
                    OR (p.sumber_mutasi = 'stok_awal' AND p.id_persediaan <> f.first_id)
            ) AS receipt_mismatches, (
                SELECT COUNT(*) FROM alokasi_stok a
                JOIN persediaan p ON p.id_persediaan = a.id_persediaan
                JOIN batch_stok b USING (id_batch)
                JOIN persediaan receipt ON receipt.id_persediaan = b.id_persediaan
                WHERE a.harga_modal <> b.harga_modal OR p.id_sparepart <> receipt.id_sparepart
                    OR receipt.jenis <> 'masuk' OR p.jenis = 'masuk' OR b.tanggal_masuk > p.tanggal
                    OR (p.jenis = 'keluar' AND a.id_alokasi_asal IS NOT NULL)
            ) AS allocation_mismatches, (
                SELECT COUNT(*) FROM alokasi_stok WHERE subtotal_hpp <> jumlah * harga_modal
            ) AS subtotal_mismatches, (
                SELECT COUNT(*) FROM alokasi_stok a JOIN persediaan p ON p.id_persediaan = a.id_persediaan
                LEFT JOIN alokasi_stok origin ON origin.id_alokasi = a.id_alokasi_asal
                LEFT JOIN persediaan issued ON issued.id_persediaan = origin.id_persediaan
                WHERE p.jenis = 'pengembalian' AND (issued.id_persediaan IS NULL OR issued.jenis <> 'keluar'
                    OR origin.id_alokasi_asal IS NOT NULL OR origin.id_batch <> a.id_batch
                    OR origin.harga_modal <> a.harga_modal OR issued.id_sparepart <> p.id_sparepart
                    OR NOT (issued.id_detail <=> p.id_detail) OR issued.tanggal > p.tanggal)
            ) AS return_origin_mismatches, (
                SELECT COUNT(*) FROM alokasi_stok a JOIN (
                    SELECT id_alokasi_asal, SUM(jumlah) AS units FROM alokasi_stok
                    WHERE id_alokasi_asal IS NOT NULL GROUP BY id_alokasi_asal
                ) returned ON returned.id_alokasi_asal = a.id_alokasi WHERE returned.units > a.jumlah
            ) AS return_quantity_mismatches, (
                SELECT COUNT(*) FROM batch_stok b JOIN persediaan p USING (id_persediaan)
                LEFT JOIN net_batch_cost costs USING (id_batch)
                WHERE b.jumlah_sisa * b.harga_modal <> p.jumlah * p.harga_beli - COALESCE(costs.net_cost, 0)
            ) AS valuation_mismatches, (
                SELECT COUNT(*) FROM transaksi_detail d JOIN net_detail n USING (id_detail)
                WHERE d.tipe <> 'sparepart' OR n.net_units NOT BETWEEN 0 AND d.qty OR d.total_hpp <> n.net_cost
            ) + (
                SELECT COUNT(*) FROM transaksi_detail d LEFT JOIN net_detail n USING (id_detail)
                WHERE n.id_detail IS NULL AND d.total_hpp <> 0
            ) + (
                SELECT COUNT(*) FROM persediaan p JOIN transaksi_detail d USING (id_detail)
                WHERE NOT (d.id_sparepart <=> p.id_sparepart)
            ) AS detail_mismatches, (
                SELECT COUNT(*) FROM persediaan p LEFT JOIN sparepart s USING (id_sparepart)
                LEFT JOIN users u USING (id_user) LEFT JOIN transaksi_detail d USING (id_detail)
                LEFT JOIN transaksi t ON t.id_transaksi = d.id_transaksi
                WHERE s.id_sparepart IS NULL OR u.id_user IS NULL
                    OR (p.id_detail IS NOT NULL AND (d.id_detail IS NULL OR t.id_transaksi IS NULL))
            ) + (
                SELECT COUNT(*) FROM batch_stok b LEFT JOIN persediaan p USING (id_persediaan) WHERE p.id_persediaan IS NULL
            ) + (
                SELECT COUNT(*) FROM alokasi_stok a LEFT JOIN persediaan p USING (id_persediaan)
                LEFT JOIN batch_stok b USING (id_batch) LEFT JOIN alokasi_stok origin ON origin.id_alokasi = a.id_alokasi_asal
                WHERE p.id_persediaan IS NULL OR b.id_batch IS NULL OR (a.id_alokasi_asal IS NOT NULL AND origin.id_alokasi IS NULL)
            ) + (
                SELECT COUNT(*) FROM riwayat_harga h LEFT JOIN sparepart s USING (id_sparepart) LEFT JOIN users u USING (id_user)
                WHERE s.id_sparepart IS NULL OR u.id_user IS NULL
            ) AS orphan_references
            SQL)->fetch();
    }

    private function priceChecks(): array
    {
        return $this->pdo->query(<<<'SQL'
            WITH receipts AS (
                SELECT id_persediaan, id_sparepart, id_user, sumber_mutasi, tanggal, harga_beli,
                    MAX(CASE WHEN sumber_mutasi = 'pembelian' THEN tanggal END) OVER (
                    PARTITION BY id_sparepart ORDER BY id_persediaan ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
                ) AS latest_purchase_date
                FROM persediaan WHERE jenis = 'masuk'
            ), master_cost_events AS (
                SELECT r.*, COALESCE(LAG(harga_beli) OVER (PARTITION BY id_sparepart ORDER BY id_persediaan), 0.00) AS previous_cost,
                    ROW_NUMBER() OVER (PARTITION BY id_sparepart ORDER BY id_persediaan DESC) AS newest
                FROM receipts r WHERE (sumber_mutasi = 'stok_awal' AND latest_purchase_date IS NULL)
                    OR (sumber_mutasi = 'pembelian' AND tanggal = latest_purchase_date)
            ), expected_buy_changes AS (
                SELECT * FROM master_cost_events WHERE harga_beli <> previous_cost
            ), price_chain AS (
                SELECT id_sparepart, jenis, harga_lama, harga_baru,
                    LAG(harga_baru) OVER (PARTITION BY id_sparepart, jenis ORDER BY id_riwayat) AS previous_price,
                    ROW_NUMBER() OVER (PARTITION BY id_sparepart, jenis ORDER BY id_riwayat DESC) AS newest
                FROM riwayat_harga
            )
            SELECT (
                SELECT COUNT(*) FROM sparepart s LEFT JOIN master_cost_events r ON r.id_sparepart = s.id_sparepart AND r.newest = 1
                WHERE s.harga_beli <> COALESCE(r.harga_beli, 0.00)
            ) AS latest_purchase_mismatches, (
                SELECT COUNT(*) FROM price_chain h JOIN sparepart s USING (id_sparepart)
                WHERE h.harga_lama = h.harga_baru OR (h.previous_price IS NOT NULL AND h.harga_lama <> h.previous_price)
                    OR (h.newest = 1 AND h.harga_baru <> CASE h.jenis WHEN 'beli' THEN s.harga_beli ELSE s.harga_jual END)
            ) AS price_chain_mismatches, (
                SELECT COUNT(*) FROM expected_buy_changes r WHERE (
                    SELECT COUNT(*) FROM riwayat_harga h WHERE h.jenis = 'beli' AND h.id_sparepart = r.id_sparepart
                        AND h.id_user = r.id_user AND h.harga_lama = r.previous_cost AND h.harga_baru = r.harga_beli
                        AND BINARY h.keterangan = BINARY CONCAT('Mutasi stok masuk #', r.id_persediaan)
                ) <> 1
            ) + (
                SELECT COUNT(*) FROM riwayat_harga h WHERE h.jenis = 'beli' AND NOT EXISTS (
                    SELECT 1 FROM expected_buy_changes r WHERE h.id_sparepart = r.id_sparepart AND h.id_user = r.id_user
                        AND h.harga_lama = r.previous_cost AND h.harga_baru = r.harga_beli
                        AND BINARY h.keterangan = BINARY CONCAT('Mutasi stok masuk #', r.id_persediaan)
                )
            ) AS purchase_history_mismatches
            SQL)->fetch();
    }
}
