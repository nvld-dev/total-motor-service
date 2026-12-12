<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Rupiah;
use App\Repositories\PaymentRepository;
use App\Repositories\TransactionRepository;
use PDO;

final class RefundService
{
    public const RECORD = 'transaksi.refund';

    private readonly PaymentRepository $payments;
    private readonly TransactionRepository $transactions;
    private readonly PersistentIdempotencyService $idempotency;

    public function __construct(PDO $pdo)
    {
        $this->payments = new PaymentRepository($pdo);
        $this->transactions = new TransactionRepository($pdo);
        $this->idempotency = new PersistentIdempotencyService($pdo);
    }

    public function summary(array $header): ?array
    {
        if ($header['status_transaksi'] !== 'batal') {
            return null;
        }
        $ledger = $this->payments->totals($header['id_transaksi']);
        $paid = $ledger['dibayar'];
        $actual = $ledger['dikembalikan'];
        $agreement = $header['refund_disepakati'];
        $summary = ['total_pembayaran' => $paid, 'refund_disepakati' => $agreement, 'refund_aktual' => $actual];
        // Aggregate ledger totals can be wider than a single DECIMAL(15,2) row.
        if (strlen($paid) > 16 || strlen($actual) > 16
            || TransactionMoney::minor($paid) > TransactionMoney::minor($header['total'])
            || TransactionMoney::minor($agreement) > TransactionMoney::minor($paid)
            || TransactionMoney::minor($actual) > TransactionMoney::minor($agreement)) {
            return $summary + ['sisa_refund' => null, 'dana_ditahan' => null, 'kas_bersih' => null, 'status' => 'Perlu pemeriksaan',
                'boleh_refund' => false, 'alasan' => 'Pembayaran atau refund historis tidak konsisten dengan kesepakatan.'];
        }
        $remaining = TransactionMoney::minor($agreement) - TransactionMoney::minor($actual);
        $status = match (true) {
            $agreement === '0.00' => 'Tanpa kewajiban',
            $remaining === 0 => 'Tuntas',
            $actual === '0.00' => 'Belum dibayarkan',
            default => 'Dibayar sebagian',
        };
        return $summary + ['sisa_refund' => TransactionMoney::decimal($remaining), 'status' => $status,
            'dana_ditahan' => TransactionMoney::decimal(TransactionMoney::minor($paid) - TransactionMoney::minor($agreement)),
            'kas_bersih' => TransactionMoney::decimal(TransactionMoney::minor($paid) - TransactionMoney::minor($actual)),
            'boleh_refund' => $remaining >= 100, 'alasan' => match (true) {
                $remaining === 0 => null,
                $remaining < 100 => 'Sisa refund kurang dari satu rupiah memerlukan kebijakan penyelesaian pecahan.',
                default => null,
            }];
    }

    public function record(int $user, mixed $key, array $input): array
    {
        $id = TransactionInput::positiveInt($input['id_transaksi'] ?? null, 'id_transaksi');
        $method = TransactionInput::choice($input['metode'] ?? null, ['tunai', 'transfer'], 'metode');
        $amount = Rupiah::wholeDecimal($input['jumlah'] ?? null);
        if ($amount === null || $amount === '0.00') {
            throw TransactionInput::invalid('jumlah', 'Nominal refund harus lebih besar dari nol setelah pembulatan dan muat dalam batas Rupiah.');
        }
        if (($input['konfirmasi'] ?? null) !== true) {
            throw TransactionInput::invalid('konfirmasi', 'Konfirmasi bahwa uang benar-benar sudah dikembalikan.');
        }
        foreach (['uang_diterima', 'kembalian'] as $field) {
            if (array_key_exists($field, $input)) {
                throw TransactionInput::invalid($field, 'Kolom ini hanya berlaku untuk pembayaran reguler.');
            }
        }
        $note = TransactionInput::text($input['keterangan'] ?? '', 'keterangan', 500);
        PaymentService::verifyNote($key, $note, $input);
        $reviewed = isset($input['sisa_refund_dilihat'])
            ? TransactionMoney::amount($input['sisa_refund_dilihat'], 'sisa_refund_dilihat') : null;
        return $this->idempotency->execute(self::RECORD, $user, $key, [$id, $method, $amount, $note, $reviewed],
            function () use ($id, $user, $method, $amount, $note, $reviewed): array {
                $header = $this->transactions->header($id, true) ?? throw new TransactionProblem(404, 'Transaksi tidak ditemukan.');
                $summary = $this->summary($header);
                if ($summary === null) {
                    throw new TransactionProblem(409, 'Refund hanya berlaku untuk transaksi Batal.');
                }
                if ($reviewed !== null && $reviewed !== $summary['sisa_refund']) {
                    throw new TransactionProblem(409, 'Kewajiban refund telah berubah. Tinjau saldo terbaru.', ['sisa_refund' => 'berubah']);
                }
                if (!$summary['boleh_refund']) {
                    throw new TransactionProblem(409, $summary['alasan'] ?? 'Transaksi tidak memiliki kewajiban refund tersisa.');
                }
                if (TransactionMoney::minor($amount) > TransactionMoney::minor($summary['sisa_refund'])) {
                    throw TransactionInput::invalid('jumlah', 'Nominal melebihi sisa refund disepakati.');
                }
                $date = date('Y-m-d H:i:s');
                if ($date < $header['tanggal_batal']) {
                    throw new TransactionProblem(409, 'Waktu server lebih awal dari tanggal pembatalan.');
                }
                $refund = ['tanggal' => $date, 'metode' => $method, 'jumlah' => $amount, 'uang_diterima' => null, 'kembalian' => '0.00'];
                $payment = $this->payments->insert($id, $user, $refund, $note === '' ? null : $note, 'refund');
                return ['id_transaksi' => $id, 'hasil' => ['id_pembayaran' => $payment] + $refund];
            });
    }
}
