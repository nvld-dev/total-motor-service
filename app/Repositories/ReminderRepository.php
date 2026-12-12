<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOStatement;

final class ReminderRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function schedule(int $id): ?array
    {
        return $this->query('SELECT j.id_jadwal, j.id_transaksi, j.interval_bulan, j.tanggal_servis_berikutnya,
            j.status, t.id_kendaraan, t.id_pelanggan, t.nama_pelanggan AS nama_pelanggan_historis,
            t.no_polisi AS no_polisi_historis, t.tanggal_selesai
            FROM jadwal_servis j JOIN transaksi t ON t.id_transaksi = j.id_transaksi
            WHERE j.id_jadwal = ?', [$id])->fetch() ?: null;
    }

    public function historySummaries(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $slots = implode(', ', array_fill(0, count($ids), '?'));
        $rows = $this->query("WITH ranked AS (
            SELECT id_jadwal, id_pengingat, tanggal_kirim,
                COUNT(*) OVER (PARTITION BY id_jadwal) AS jumlah,
                ROW_NUMBER() OVER (PARTITION BY id_jadwal ORDER BY tanggal_kirim DESC, id_pengingat DESC) AS urutan
            FROM riwayat_pengingat WHERE id_jadwal IN ({$slots})
        ) SELECT id_jadwal, id_pengingat, tanggal_kirim, jumlah FROM ranked WHERE urutan = 1", $ids)->fetchAll();

        $summaries = [];
        foreach ($rows as $row) {
            $summaries[(int) $row['id_jadwal']] = [
                'jumlah' => (int) $row['jumlah'],
                'terakhir' => ['id_pengingat' => (int) $row['id_pengingat'], 'tanggal_kirim' => $row['tanggal_kirim']],
            ];
        }
        return $summaries;
    }

    public function history(int $id): array
    {
        return $this->query('SELECT id_pengingat, id_jadwal, id_user, no_whatsapp, pesan, tanggal_kirim, keterangan
            FROM riwayat_pengingat WHERE id_jadwal = ?
            ORDER BY tanggal_kirim DESC, id_pengingat DESC', [$id])->fetchAll();
    }

    private function query(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        return $statement;
    }
}
