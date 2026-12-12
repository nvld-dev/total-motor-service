<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Rupiah;
use App\Repositories\PaymentRepository;
use App\Repositories\TransactionRepository;
use PDO;
use Throwable;

final class PaymentService
{
    public const RECORD = 'transaksi.pembayaran';

    private readonly PaymentRepository $repository;
    private readonly TransactionRepository $transactions;
    private readonly PersistentIdempotencyService $idempotency;

    public function __construct(private readonly PDO $pdo)
    {
        $this->repository = new PaymentRepository($pdo);
        $this->transactions = new TransactionRepository($pdo);
        $this->idempotency = new PersistentIdempotencyService($pdo);
    }

    public function record(int $user, mixed $key, array $input): array
    {
        $id = TransactionInput::positiveInt($input['id_transaksi'] ?? null, 'id_transaksi');
        $method = TransactionInput::choice($input['metode'] ?? null, ['tunai', 'transfer'], 'metode');
        $amount = $this->wholeAmount($input['jumlah'] ?? null, 'jumlah');
        if ($amount === '0.00') {
            throw TransactionInput::invalid('jumlah', 'Nominal pembayaran harus lebih besar dari nol setelah pembulatan.');
        }
        $received = null;
        $change = '0.00';
        if ($method === 'tunai') {
            $received = $this->wholeAmount($input['uang_diterima'] ?? null, 'uang_diterima');
            $difference = TransactionMoney::minor($received) - TransactionMoney::minor($amount);
            if ($difference < 0) {
                throw TransactionInput::invalid('uang_diterima', 'Uang diterima harus minimal sebesar nominal pembayaran.');
            }
            $change = TransactionMoney::decimal($difference);
        } else {
            if (isset($input['uang_diterima'])) {
                throw TransactionInput::invalid('uang_diterima', 'Uang tunai diterima hanya berlaku untuk metode Tunai.');
            }
            if (isset($input['kembalian']) && TransactionMoney::amount($input['kembalian'], 'kembalian') !== '0.00') {
                throw TransactionInput::invalid('kembalian', 'Pembayaran transfer tidak memiliki kembalian.');
            }
        }
        $note = TransactionInput::text($input['keterangan'] ?? '', 'keterangan', 500);
        self::verifyNote($key, $note, $input, 'keterangan pembayaran');
        $reviewedBalance = array_key_exists('sisa_tagihan_dilihat', $input)
            ? TransactionMoney::amount($input['sisa_tagihan_dilihat'], 'sisa_tagihan_dilihat') : null;
        $fingerprint = [$id, $method, $amount, $received, $note];
        if ($reviewedBalance !== null) {
            $fingerprint[] = $reviewedBalance;
        }

        return $this->idempotency->execute(self::RECORD, $user, $key, $fingerprint,
            function () use ($id, $user, $method, $amount, $received, $change, $note, $reviewedBalance): array {
                $header = $this->header($id, true);
                $balance = $this->balance($header);
                if ($reviewedBalance !== null && $reviewedBalance !== $balance['sisa_tagihan']) {
                    throw new TransactionProblem(409, 'Sisa tagihan telah berubah. Tinjau saldo terbaru sebelum menyimpan.');
                }
                if ($balance['alasan'] !== null) {
                    throw new TransactionProblem(409, $balance['alasan']);
                }
                TransactionMoney::verifyBill($header, $this->transactions->details($id));
                if (TransactionMoney::minor($amount) > TransactionMoney::minor($balance['sisa_tagihan'])) {
                    throw TransactionInput::invalid('jumlah', 'Nominal pembayaran melebihi sisa tagihan.');
                }
                $date = date('Y-m-d H:i:s');
                if ($date < $header['tanggal']) {
                    throw new TransactionProblem(409, 'Waktu server lebih awal dari tanggal transaksi.');
                }
                $receipt = ['tanggal' => $date, 'id_user' => $user, 'metode' => $method, 'jumlah' => $amount,
                    'uang_diterima' => $received, 'kembalian' => $change];
                $receipt['id_pembayaran'] = $this->repository->insert($id, $user, $receipt, $note === '' ? null : $note);
                $this->recalculateStatus($header);
                return ['id_transaksi' => $id, 'hasil' => $receipt];
            });
    }

    public static function noteFingerprint(string $key, string $note): string
    {
        return hash_hmac('sha256', $note, $key);
    }

    public static function verifyNote(mixed $key, string $note, array $input, string $label = 'keterangan'): void
    {
        if (array_key_exists('sidik_keterangan', $input)
            && (!is_string($key) || !is_string($input['sidik_keterangan'])
                || !hash_equals(self::noteFingerprint($key, $note), $input['sidik_keterangan']))) {
            throw new TransactionProblem(409, "Isi kembali {$label} yang sama atau periksa hasil operasi.",
                ['kunci' => 'keterangan_berbeda']);
        }
    }

    public function detail(int $id): array
    {
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $result = $this->presentation($this->header($id));
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    /** Read within the caller's snapshot so the header, ledger and actions agree. */
    public function presentation(array $header): array
    {
        $balance = $this->balance($header);
        $id = $header['id_transaksi'];
        return [
            'ringkasan' => array_intersect_key($header, array_flip(['id_transaksi', 'no_nota', 'total', 'status_transaksi']))
                + ['boleh_bayar' => $balance['alasan'] === null] + $balance,
            'riwayat' => $this->repository->history($id, true),
        ];
    }

    public function forListing(array $rows): array
    {
        $totals = $this->repository->totalsForTransactions(array_column($rows, 'id_transaksi'));
        foreach ($rows as &$row) {
            $ledger = $totals[$row['id_transaksi']] ?? ['dibayar' => '0.00', 'jumlah_refund' => 0];
            $balance = $this->balance($row, $ledger);
            $row['boleh_bayar'] = $balance['alasan'] === null;
            $row['status_pembayaran'] = $balance['status_pembayaran'];
        }
        return $rows;
    }

    public function actualPayment(array $header): int
    {
        $balance = $this->balance($header);
        if ($balance['sisa_tagihan'] === null) {
            throw new TransactionProblem(409, $balance['alasan']);
        }
        return TransactionMoney::minor($balance['total_pembayaran']);
    }

    /** Recompute from the ledger in the caller's write transaction with the header already locked. */
    public function recalculateStatus(array $header): void
    {
        $balance = $this->balance($header);
        if ($balance['sisa_tagihan'] === null) {
            throw new TransactionProblem(409, $balance['alasan']);
        }
        if ($balance['status_pembayaran'] !== $header['status_pembayaran']) {
            $this->repository->updateStatus($header['id_transaksi'], $balance['status_pembayaran']);
        }
    }

    public function anonymousHandoverProblem(array $header): ?string
    {
        $balance = $this->balance($header);
        return $balance['sisa_tagihan'] === '0.00'
            ? null : 'Penyerahan retail tanpa pelanggan memerlukan bukti pelunasan aktual yang sah.';
    }

    private function balance(array $header, ?array $ledger = null): array
    {
        $ledger ??= $this->repository->totals($header['id_transaksi']);
        $paid = $ledger['dibayar'];
        $unknown = ['total_pembayaran' => $paid, 'sisa_tagihan' => null, 'status_pembayaran' => null];
        if ($header['status_transaksi'] === 'batal') {
            return array_replace($unknown, ['status_pembayaran' => $header['status_pembayaran'],
                'alasan' => 'Transaksi Batal tidak dapat menerima pembayaran.']);
        }
        if ((int) $ledger['jumlah_refund'] > 0) {
            return $unknown + ['alasan' => 'Transaksi memiliki riwayat refund. Saldo belum dapat diproses pada tahap ini.'];
        }
        $total = $header['total'];
        if (strlen($paid) > strlen($total) || TransactionMoney::minor($paid) > TransactionMoney::minor($total)) {
            return $unknown + ['alasan' => 'Pembayaran tercatat melebihi total transaksi. Periksa riwayat pembayaran.'];
        }
        $remaining = TransactionMoney::minor($total) - TransactionMoney::minor($paid);
        $status = self::statusForPaid($paid, $total);
        $reason = match (true) {
            $remaining === 0 => 'Tagihan sudah lunas.',
            $remaining < 100 => 'Sisa tagihan pecahan kurang dari satu rupiah memerlukan penanganan khusus.',
            default => null,
        };
        return ['total_pembayaran' => $paid, 'sisa_tagihan' => TransactionMoney::decimal($remaining),
            'status_pembayaran' => $status, 'alasan' => $reason];
    }

    public static function statusForPaid(string $paid, string $total): string
    {
        return match (true) {
            $paid === $total => 'lunas',
            $paid === '0.00' => 'belum_bayar',
            default => 'sebagian',
        };
    }

    private function header(int $id, bool $lock = false): array
    {
        return $this->transactions->header($id, $lock) ?? throw new TransactionProblem(404, 'Transaksi tidak ditemukan.');
    }

    private function wholeAmount(mixed $value, string $field): string
    {
        return Rupiah::wholeDecimal($value)
            ?? throw TransactionInput::invalid($field, 'Gunakan nominal nonnegatif hingga 13 digit dan dua angka desimal yang muat setelah pembulatan.');
    }
}
