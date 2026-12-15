<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\TransactionRepository;

final class CancellationService
{
    public const RECORD = 'transaksi.batal';

    public function __construct(
        private readonly TransactionRepository $repository,
        private readonly TransactionStockService $stock,
        private readonly PaymentService $payments,
    ) {
    }

    public function normalize(mixed $key, array $input): array
    {
        if (($input['konfirmasi'] ?? null) !== true) {
            throw TransactionInput::invalid('konfirmasi', 'Konfirmasi pembatalan dan jumlah barang yang benar-benar dikembalikan.');
        }
        $reason = TransactionInput::text($input['alasan'] ?? null, 'alasan', 500, true);
        PaymentService::verifyNote($key, $reason, $input, 'alasan pembatalan');
        return [$reason, TransactionMoney::amount($input['refund_disepakati'] ?? null, 'refund_disepakati'),
            self::normalizeReturns($input['alokasi_asal'] ?? [])];
    }

    public static function normalizeReturns(mixed $lines): array
    {
        $returns = [];
        foreach ($lines === [] ? [] : TransactionInput::entries($lines, 'alokasi_asal') as $line) {
            $id = TransactionInput::positiveInt($line['id_alokasi_asal'] ?? null, 'id_alokasi_asal');
            if (isset($returns[$id])) {
                throw TransactionInput::invalid('alokasi_asal', 'Isi satu jumlah untuk setiap alokasi asal.');
            }
            $returns[$id] = TransactionInput::positiveInt($line['jumlah'] ?? null, 'jumlah');
        }
        ksort($returns, SORT_NUMERIC);
        return $returns;
    }

    public function eligibility(array $header, array $details, array $usage, ?string $lastPayment, ?array $ledger = null): ?string
    {
        try {
            $this->validate($header, $details, $usage, $lastPayment, $ledger);
            return null;
        } catch (TransactionProblem $problem) {
            return $problem->getMessage();
        }
    }

    private function validate(array $header, array $details, array $usage, ?string $lastPayment, ?array $ledger = null): int
    {
        if ($header['status_transaksi'] !== 'proses') {
            throw new TransactionProblem(409, 'Pembatalan hanya berlaku untuk transaksi Proses.');
        }
        $now = date('Y-m-d H:i:s');
        if ($header['tanggal'] > $now || ($lastPayment !== null && $lastPayment > $now)) {
            throw new TransactionProblem(409, 'Waktu server lebih awal dari tanggal transaksi atau pembayaran terakhir.');
        }
        $paid = $this->payments->actualPayment($header, $ledger);
        TransactionMoney::verifyBill($header, $details);
        $this->stock->availableLines($details, $usage);
        return $paid;
    }

    public function cancel(int $user, array $state, string $reason, string $agreement, array $returns): array
    {
        $header = $state['header'];
        $id = $header['id_transaksi'];
        $paid = $this->validate($header, $state['details'], $state['usage'],
            $state['payments'][array_key_last($state['payments'])]['tanggal'] ?? null);
        if (TransactionMoney::minor($agreement) > $paid) {
            throw TransactionInput::invalid('refund_disepakati', 'Refund disepakati tidak boleh melebihi pembayaran aktual.');
        }
        $byDetail = [];
        if ($returns !== []) {
            $origins = array_column(self::origins($this->repository->allocationHistory($id)), null, 'id_alokasi');
            foreach ($returns as $origin => $quantity) {
                if (!isset($origins[$origin]) || $quantity > $origins[$origin]['dapat_kembali']) {
                    throw TransactionInput::invalid('alokasi_asal', 'Periksa alokasi asal dan jumlah yang masih dapat dikembalikan.');
                }
                $byDetail[$origins[$origin]['id_detail']][$origin] = $quantity;
            }
        }
        $this->stock->lockDetailsStock(array_intersect_key($state['details'], $byDetail));
        $movements = [];
        foreach ($byDetail as $detail => $origins) {
            $part = $this->stock->partForDetail($state['details'], $detail);
            array_push($movements, ...$this->stock->returnToOrigins($detail, $part, $origins, $user, $reason));
        }
        $date = date('Y-m-d H:i:s');
        $status = PaymentService::statusForPaid(TransactionMoney::decimal($paid), $header['total']);
        $this->repository->cancel($id, $date, $reason, $agreement, $status);
        return ['tanggal_batal' => $date, 'id_mutasi' => $movements];
    }

    public static function origins(array $history): array
    {
        $returned = [];
        foreach ($history as $allocation) {
            if ($allocation['jenis'] === 'pengembalian') {
                $origin = $allocation['id_alokasi_asal'];
                $returned[$origin] = ($returned[$origin] ?? 0) + $allocation['jumlah'];
            }
        }
        $origins = [];
        foreach ($history as $allocation) {
            if ($allocation['jenis'] === 'keluar') {
                $quantity = $returned[$allocation['id_alokasi']] ?? 0;
                $origins[] = $allocation + ['qty_kembali' => $quantity, 'dapat_kembali' => $allocation['jumlah'] - $quantity];
            }
        }
        return $origins;
    }
}
