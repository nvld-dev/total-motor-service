<?php
declare(strict_types=1);

namespace App\Repositories;

use LogicException;
use PDO;
use PDOStatement;

final class ServiceScheduleRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function forTransaction(int $transaction): ?array
    {
        return $this->query('SELECT id_jadwal, id_transaksi, interval_bulan, tanggal_servis_berikutnya, status
            FROM jadwal_servis WHERE id_transaksi = ?', [$transaction])->fetch() ?: null;
    }

    public function forHistoryContext(int $transaction, int $vehicle): array
    {
        return $this->query("SELECT j.id_jadwal, j.id_transaksi, j.interval_bulan, j.tanggal_servis_berikutnya, j.status
            FROM jadwal_servis j JOIN transaksi t ON t.id_transaksi = j.id_transaksi
            WHERE t.id_kendaraan = ? AND (j.status = 'aktif' OR j.id_transaksi = ?)
            ORDER BY j.tanggal_servis_berikutnya, j.id_jadwal", [$vehicle, $transaction])->fetchAll();
    }

    /** The caller holds the vehicle lock. Lock only schedule rows reached through its source transactions. */
    public function transitionActive(int $vehicle, string $status): void
    {
        $ids = $this->query("SELECT j.id_jadwal FROM transaksi t
            STRAIGHT_JOIN jadwal_servis j ON j.id_transaksi = t.id_transaksi
            WHERE t.id_kendaraan = ? AND j.status = 'aktif' FOR UPDATE OF j", [$vehicle])->fetchAll(PDO::FETCH_COLUMN);
        if ($ids === []) {
            return;
        }
        $slots = implode(', ', array_fill(0, count($ids), '?'));
        $this->query("UPDATE jadwal_servis SET status = ? WHERE id_jadwal IN ({$slots})", [$status, ...$ids]);
    }

    public function insert(int $transaction, int $vehicle, int $interval, string $completedAt, string $target): int
    {
        $statement = $this->query("INSERT INTO jadwal_servis (id_transaksi, interval_bulan, tanggal_servis_berikutnya, status)
            SELECT id_transaksi, ?, ?, 'aktif' FROM transaksi
            WHERE id_transaksi = ? AND id_kendaraan = ? AND jenis = 'servis'
                AND status_transaksi = 'selesai' AND tanggal_selesai = ?", [$interval, $target, $transaction, $vehicle, $completedAt]);
        if ($statement->rowCount() !== 1) {
            throw new LogicException('Jadwal memerlukan transaksi servis yang baru diselesaikan.');
        }
        return (int) $this->pdo->lastInsertId();
    }

    public function reminderCandidates(string $through, int|array|null $scheduleId = null, bool $preview = false): iterable
    {
        if ($scheduleId === []) {
            return;
        }
        $ids = (array) $scheduleId;
        $slots = implode(', ', array_fill(0, count($ids), '?'));
        $scheduleCondition = $ids === [] ? '' : " AND j.id_jadwal IN ($slots)";
        $columns = $preview ? 'j.id_jadwal, j.tanggal_servis_berikutnya, p.nama_pelanggan AS nama_pemilik_sekarang,
            p.no_whatsapp, v.no_polisi, v.merek, v.model' : "j.id_jadwal, j.id_transaksi, t.id_kendaraan, t.id_pelanggan,
            t.nama_pelanggan, t.no_polisi AS no_polisi_historis, p.is_active AS pelanggan_historis_aktif,
            v.id_pelanggan AS id_pemilik_sekarang, p.nama_pelanggan AS nama_pemilik_sekarang,
            p.no_whatsapp, v.no_polisi, v.merek, v.model, v.is_active AS kendaraan_aktif,
            p.is_active AS pemilik_sekarang_aktif, t.tanggal_selesai,
            (SELECT MAX(s.tanggal_selesai) FROM transaksi s WHERE s.id_kendaraan = t.id_kendaraan
                AND s.jenis = 'servis' AND s.status_transaksi = 'selesai') AS tanggal_servis_terakhir,
            j.interval_bulan, j.tanggal_servis_berikutnya, j.status";
        yield from $this->query("SELECT $columns
            FROM jadwal_servis j JOIN transaksi t ON t.id_transaksi = j.id_transaksi
            JOIN kendaraan v ON v.id_kendaraan = t.id_kendaraan
            JOIN pelanggan p ON p.id_pelanggan = v.id_pelanggan AND p.id_pelanggan = t.id_pelanggan
            WHERE j.status = 'aktif' AND j.tanggal_servis_berikutnya <= ?
                AND t.jenis = 'servis' AND t.status_transaksi = 'selesai' AND v.is_active = 1 AND p.is_active = 1
                $scheduleCondition ORDER BY j.tanggal_servis_berikutnya, j.id_jadwal", [$through, ...$ids]);
    }

    private function query(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        return $statement;
    }
}
