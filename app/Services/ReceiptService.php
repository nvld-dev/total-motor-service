<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\TransactionRepository;
use PDO;
use Throwable;

final class ReceiptService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function canPrint(string $status): bool
    {
        return in_array($status, ['selesai', 'batal'], true);
    }

    public function detail(int $id): array
    {
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $repository = new TransactionRepository($this->pdo);
            $header = $repository->header($id) ?? throw new TransactionProblem(404, 'Transaksi tidak ditemukan.');
            if (!self::canPrint($header['status_transaksi'])) {
                throw new TransactionProblem(409, 'Nota tersedia setelah transaksi Selesai atau Batal.');
            }
            $payment = (new PaymentService($this->pdo))->presentation($header);
            $receipt = [
                'transaksi' => array_intersect_key($header, array_flip([
                    'id_transaksi', 'no_nota', 'jenis', 'tanggal', 'tanggal_selesai', 'tanggal_batal',
                    'nama_pelanggan', 'no_polisi', 'subtotal', 'diskon', 'total', 'status_transaksi',
                ])),
                'administrator' => $repository->administrator($header['id_user']),
                'items' => array_map(static fn (array $item): array => array_intersect_key($item, array_flip([
                    'tipe', 'nama_item', 'qty', 'harga', 'subtotal',
                ])), $repository->details($id)),
                'ringkasan' => $payment['ringkasan'],
                'riwayat' => array_map(static fn (array $entry): array => array_intersect_key($entry, array_flip([
                    'jenis', 'tanggal', 'metode', 'jumlah', 'uang_diterima', 'kembalian',
                ])), $payment['riwayat']),
                'refund' => (new RefundService($this->pdo))->summary($header),
            ];
            $this->pdo->commit();
            return $receipt;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }
}
