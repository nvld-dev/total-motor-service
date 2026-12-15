<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class PaymentRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function totals(int $id): array
    {
        $statement = $this->pdo->prepare("SELECT
            COALESCE(SUM(CASE WHEN jenis = 'pembayaran' THEN jumlah END), 0.00) AS dibayar,
            COALESCE(SUM(CASE WHEN jenis = 'refund' THEN jumlah END), 0.00) AS dikembalikan,
            COUNT(CASE WHEN jenis = 'refund' THEN 1 END) AS jumlah_refund
            FROM pembayaran WHERE id_transaksi = ?");
        $statement->execute([$id]);
        return $statement->fetch();
    }

    public function totalsForTransactions(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $statement = $this->pdo->prepare("SELECT id_transaksi,
            COALESCE(SUM(CASE WHEN jenis = 'pembayaran' THEN jumlah END), 0.00) AS dibayar,
            COUNT(CASE WHEN jenis = 'refund' THEN 1 END) AS jumlah_refund,
            MAX(tanggal) AS tanggal_terakhir
            FROM pembayaran WHERE id_transaksi IN ($placeholders) GROUP BY id_transaksi");
        $statement->execute($ids);
        return array_column($statement->fetchAll(), null, 'id_transaksi')
            + array_fill_keys($ids, ['dibayar' => '0.00', 'jumlah_refund' => 0, 'tanggal_terakhir' => null]);
    }

    public function history(int $id, bool $includeAdministrator = false): array
    {
        $administrator = $includeAdministrator ? ', u.nama AS administrator' : '';
        $join = $includeAdministrator ? ' JOIN users u ON u.id_user = p.id_user' : '';
        $statement = $this->pdo->prepare("SELECT p.id_pembayaran, p.id_user, p.jenis, p.tanggal, p.metode, p.jumlah,
            p.uang_diterima, p.kembalian, p.keterangan{$administrator}
            FROM pembayaran p{$join} WHERE p.id_transaksi = ? ORDER BY p.tanggal, p.id_pembayaran");
        $statement->execute([$id]);
        return $statement->fetchAll();
    }

    public function insert(int $id, int $user, array $payment, ?string $note, string $kind = 'pembayaran'): int
    {
        $statement = $this->pdo->prepare("INSERT INTO pembayaran (id_transaksi, id_user, jenis, tanggal, metode,
            jumlah, uang_diterima, kembalian, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $statement->execute([$id, $user, $kind, $payment['tanggal'], $payment['metode'], $payment['jumlah'],
            $payment['uang_diterima'], $payment['kembalian'], $note]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateStatus(int $id, string $status): void
    {
        $statement = $this->pdo->prepare('UPDATE transaksi SET status_pembayaran = ? WHERE id_transaksi = ?');
        $statement->execute([$status, $id]);
    }
}
