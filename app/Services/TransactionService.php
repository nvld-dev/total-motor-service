<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\CustomerRepository;
use App\Repositories\IdempotencyRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\TransactionRepository;
use App\Repositories\VehicleRepository;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

final class TransactionService
{
    public const CREATE = 'transaksi.buat';
    public const EDIT = 'transaksi.ubah';
    public const USE_STOCK = 'transaksi.pemakaian';
    public const COMPLETE = 'transaksi.selesai';
    public const INCREASE = 'transaksi.koreksi_tambah';
    public const RETURN_STOCK = 'transaksi.koreksi_kembali';

    public const HTTP_OPERATIONS = [self::CREATE, self::EDIT, self::USE_STOCK, self::COMPLETE, PaymentService::RECORD,
        CancellationService::RECORD, RefundService::RECORD, self::INCREASE, self::RETURN_STOCK];

    private readonly TransactionRepository $repository;
    private readonly TransactionDetailService $details;
    private readonly TransactionStockService $stock;
    private readonly PaymentRepository $payments;
    private readonly PaymentService $paymentService;
    private readonly CancellationService $cancellation;
    private readonly RefundService $refunds;
    private readonly PersistentIdempotencyService $idempotency;
    private readonly CustomerRepository $customers;
    private readonly VehicleRepository $vehicles;
    private readonly ServiceScheduleService $schedules;

    public function __construct(private readonly PDO $pdo)
    {
        $this->repository = new TransactionRepository($pdo);
        $this->details = new TransactionDetailService($pdo, $this->repository);
        $this->stock = new TransactionStockService($pdo);
        $this->payments = new PaymentRepository($pdo);
        $this->paymentService = new PaymentService($pdo);
        $this->cancellation = new CancellationService($this->repository, $this->stock, $this->paymentService);
        $this->refunds = new RefundService($pdo);
        $this->idempotency = new PersistentIdempotencyService($pdo);
        $this->customers = new CustomerRepository($pdo);
        $this->vehicles = new VehicleRepository($pdo);
        $this->schedules = new ServiceScheduleService($pdo);
    }

    public function issueKey(string $operation, int $user): string
    {
        TransactionInput::choice($operation, self::HTTP_OPERATIONS, 'operasi');
        return $this->idempotency->issue($operation, $user);
    }

    public function quote(array $input): array
    {
        return $this->details->quote($input);
    }

    public function paymentDetail(int $id): array
    {
        return $this->paymentService->detail($id);
    }

    public function recordPayment(int $user, mixed $key, array $input): array
    {
        return $this->paymentService->record($user, $key, $input);
    }

    public function cancel(int $user, mixed $key, array $input): array
    {
        $payload = $this->cancellation->normalize($key, $input);
        return $this->mutate(CancellationService::RECORD, $user, $key, $input, $payload,
            fn (int $id, array $state): array => $this->cancellation->cancel($user, $state, ...$payload));
    }

    public function recordRefund(int $user, mixed $key, array $input): array
    {
        return $this->refunds->record($user, $key, $input);
    }

    public function operationStatus(array $input, int $user, mixed $key, bool $retire): array
    {
        $operation = TransactionInput::choice($input['operasi'] ?? null, self::HTTP_OPERATIONS, 'operasi');
        return $retire ? $this->idempotency->retire($operation, $user, $key)
            : $this->idempotency->status($operation, $user, $key);
    }

    public function create(int $user, mixed $key, array $input): array
    {
        $kind = TransactionInput::choice($input['jenis'] ?? null, ['servis', 'retail'], 'jenis');
        $customer = isset($input['id_pelanggan']) || $kind === 'servis'
            ? TransactionInput::positiveInt($input['id_pelanggan'] ?? null, 'id_pelanggan') : null;
        if ($kind === 'retail' && isset($input['id_kendaraan'])) {
            throw TransactionInput::invalid('id_kendaraan', 'Transaksi retail tidak memakai kendaraan.');
        }
        $vehicle = $kind === 'servis' ? TransactionInput::positiveInt($input['id_kendaraan'] ?? null, 'id_kendaraan') : null;
        $items = $this->details->normalize($input['items'] ?? null, false);
        $discount = TransactionMoney::discount($input['tipe_diskon'] ?? null, $input['nilai_diskon'] ?? null);

        return $this->idempotency->execute(self::CREATE, $user, $key, [$kind, $customer, $vehicle, $items, $discount],
            function () use ($user, $kind, $customer, $vehicle, $items, $discount): array {
                [$owner, $car] = $this->identities($customer, $vehicle);
                $details = $this->details->resolve($kind, $items);
                $totals = TransactionMoney::totals($details, $discount);
                $record = $this->repository->insert($user, $kind, $owner, $car, date('Y-m-d H:i:s'), $totals);
                $id = $record['id_transaksi'];
                return $this->receipt($id, ['no_nota' => $record['no_nota'], 'id_detail' => $this->details->save($id, $details),
                    'subtotal' => $totals['subtotal'], 'diskon' => $totals['diskon'], 'total' => $totals['total']]);
            });
    }

    public function edit(int $user, mixed $key, array $input): array
    {
        foreach (['jenis', 'id_kendaraan', 'id_pelanggan'] as $field) {
            if (array_key_exists($field, $input)) {
                throw TransactionInput::invalid($field, 'Identitas transaksi ditetapkan saat pertama disimpan.');
            }
        }
        $items = $this->details->normalize($input['items'] ?? null, true);
        $discount = TransactionMoney::discount($input['tipe_diskon'] ?? null, $input['nilai_diskon'] ?? null);
        return $this->mutate(self::EDIT, $user, $key, $input, [$items, $discount],
            function (int $id, array $state) use ($items, $discount): array {
                if ($state['payments'] !== [] || $state['usage'] !== []) {
                    throw new TransactionProblem(409, 'Detail terkunci karena sudah ada pembayaran atau pemakaian stok.');
                }
                $details = $this->details->resolve($state['header']['jenis'], $items, $state['details']);
                $totals = TransactionMoney::totals($details, $discount);
                $ids = $this->details->save($id, $details, $state['details']);
                $this->repository->updateTotals($id, $totals);
                return ['id_detail' => $ids, 'subtotal' => $totals['subtotal'], 'diskon' => $totals['diskon'], 'total' => $totals['total']];
            });
    }

    public function recordUsage(int $user, mixed $key, array $input): array
    {
        $this->confirm($input);
        $lines = [];
        foreach (TransactionInput::entries($input['pemakaian'] ?? null, 'pemakaian') as $line) {
            $id = TransactionInput::positiveInt($line['id_detail'] ?? null, 'id_detail');
            if (isset($lines[$id])) {
                throw TransactionInput::invalid('pemakaian', 'Isi satu jumlah untuk setiap detail.');
            }
            $lines[$id] = ['jumlah' => TransactionInput::positiveInt($line['jumlah'] ?? null, 'jumlah'), 'estimasi' =>
                isset($line['estimasi']) ? TransactionInput::fingerprint($line['estimasi'], 'estimasi') : null];
        }
        ksort($lines, SORT_NUMERIC);
        return $this->mutate(self::USE_STOCK, $user, $key, $input, [$lines],
            function (int $id, array $state) use ($user, $lines): array {
                $this->requireHandover($state['header']);
                $this->stock->availableLines($state['details'], $state['usage']);
                return ['id_mutasi' => $this->stock->allocate($state['details'], $lines, $user)];
            });
    }

    public function complete(int $user, mixed $key, array $input): array
    {
        $this->confirm($input);
        $interval = ServiceScheduleService::interval($input['interval_bulan'] ?? null);
        $confirmed = null;
        if (array_key_exists('pemakaian_akhir', $input)) {
            $confirmed = [];
            $entries = $input['pemakaian_akhir'] === [] ? [] : TransactionInput::entries($input['pemakaian_akhir'], 'pemakaian_akhir');
            foreach ($entries as $entry) {
                $detail = TransactionInput::positiveInt($entry['id_detail'] ?? null, 'id_detail');
                if (isset($confirmed[$detail])) {
                    throw TransactionInput::invalid('pemakaian_akhir', 'Isi satu jumlah akhir untuk setiap detail.');
                }
                $confirmed[$detail] = TransactionInput::positiveInt($entry['jumlah'] ?? null, 'jumlah');
            }
            ksort($confirmed, SORT_NUMERIC);
        }
        // Preserve fingerprints already saved for completions without scheduling.
        $payload = $confirmed === null ? [] : [$confirmed];
        if ($interval !== null) {
            $payload[] = ['interval_bulan' => $interval];
        }
        return $this->mutate(self::COMPLETE, $user, $key, $input, $payload,
            function (int $id, array $state) use ($user, $confirmed, $interval): array {
                $header = $state['header'];
                $this->requireHandover($header);
                TransactionMoney::verifyBill($header, $state['details']);
                $remaining = array_filter($this->stock->availableLines($state['details'], $state['usage']));
                if ($confirmed !== null && $confirmed !== $remaining) {
                    throw TransactionInput::invalid('pemakaian_akhir', 'Pemakaian aktual harus sesuai dengan sisa rencana setiap detail.');
                }
                $vehicle = $interval === null ? null : $this->schedules->lockForCompletion($header);
                $lines = array_map(static fn (int $quantity): array => ['jumlah' => $quantity], $remaining);
                $this->stock->lockDetailsStock($state['details']);
                $movements = $this->stock->allocate($state['details'], $lines, $user);
                $completedAt = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
                $date = $completedAt->format('Y-m-d H:i:s');
                if ($date < $header['tanggal']) {
                    throw new TransactionProblem(409, 'Waktu server lebih awal dari tanggal transaksi.');
                }
                $this->repository->complete($id, $date);
                $result = ['id_mutasi' => $movements, 'tanggal_selesai' => $date];
                if ($interval !== null) {
                    $result['jadwal'] = $this->schedules->createForCompletion($id, $vehicle, $interval, $completedAt);
                }
                return $result;
            });
    }

    public function correctIncrease(int $user, mixed $key, array $input): array
    {
        [$detail, $reason, $adjustBill] = $this->correctionInput($key, $input);
        $quantity = TransactionInput::positiveInt($input['jumlah'] ?? null, 'jumlah');
        return $this->mutate(self::INCREASE, $user, $key, $input, [$detail, $reason, $adjustBill, $quantity],
            function (int $id, array $state) use ($user, $detail, $reason, $adjustBill, $quantity): array {
                $this->requireCorrection($state, $detail);
                $bill = null;
                if ($adjustBill) {
                    $newQuantity = $state['details'][$detail]['qty'] + $quantity;
                    $bill = $this->adjustQuantity($id, $state, $detail, $newQuantity);
                }
                return ['id_mutasi' => $this->stock->allocate($state['details'], [$detail => ['jumlah' => $quantity]], $user, $reason),
                    'tagihan' => $bill];
            });
    }

    public function correctReturn(int $user, mixed $key, array $input): array
    {
        [$detail, $reason, $adjustBill] = $this->correctionInput($key, $input);
        $origins = CancellationService::normalizeReturns(TransactionInput::entries($input['alokasi_asal'] ?? null, 'alokasi_asal'));
        $quantity = TransactionInput::positiveInt(array_sum($origins), 'jumlah');
        return $this->mutate(self::RETURN_STOCK, $user, $key, $input, [$detail, $reason, $adjustBill, $origins],
            function (int $id, array $state) use ($user, $detail, $reason, $adjustBill, $origins, $quantity): array {
                $part = $this->requireCorrection($state, $detail);
                $movements = $this->stock->returnToOrigins($detail, $part, $origins, $user, $reason);
                $bill = null;
                if ($adjustBill) {
                    $newQuantity = $state['details'][$detail]['qty'] - $quantity;
                    $bill = $this->adjustQuantity($id, $state, $detail, $newQuantity);
                }
                return ['id_mutasi' => $movements, 'tagihan' => $bill];
            });
    }

    public function page(array $input, bool $forScreen = false): array
    {
        $filter = ['q' => TransactionInput::text($input['q'] ?? '', 'q', 100),
            'halaman' => TransactionInput::positiveInt($input['halaman'] ?? 1, 'halaman')];
        foreach (['jenis' => ['servis', 'retail'], 'status_transaksi' => ['proses', 'selesai', 'batal'],
            'status_pembayaran' => ['belum_bayar', 'sebagian', 'lunas']] as $field => $choices) {
            if (isset($input[$field]) && $input[$field] !== '') {
                $filter[$field] = TransactionInput::choice($input[$field], $choices, $field);
            }
        }
        foreach (['dari', 'sampai'] as $field) {
            if (isset($input[$field]) && $input[$field] !== '') {
                $filter[$field] = TransactionInput::date($input[$field], $field);
            }
        }
        if (isset($filter['dari'], $filter['sampai']) && $filter['dari'] > $filter['sampai']) {
            throw TransactionInput::invalid('sampai', 'Tanggal akhir harus sama atau setelah tanggal awal.');
        }
        return $this->read(function () use ($filter, $forScreen): array {
            $page = $this->repository->page($filter, $forScreen);
            if ($forScreen) {
                $rows = $page['transaksi'];
                $totals = $this->payments->totalsForTransactions(array_column($rows, 'id_transaksi'));
                $candidates = array_column(array_filter($rows, static fn (array $row): bool =>
                    $row['status_transaksi'] === 'proses' && (bool) $row['ada_item']), 'id_transaksi');
                $headers = $this->repository->headersForTransactions($candidates);
                $details = $this->repository->detailsForTransactions($candidates);
                $usage = $this->repository->usageForTransactions($candidates);
                $page['transaksi'] = $this->paymentService->forListing($rows, $totals);
                foreach ($page['transaksi'] as &$row) {
                    $id = $row['id_transaksi'];
                    $row['boleh_batal'] = isset($headers[$id]) && $this->cancellation->eligibility($headers[$id],
                        $details[$id], $usage[$id] ?? [], $totals[$id]['tanggal_terakhir'], $totals[$id]) === null;
                }
                unset($row);
                $page['ringkasan'] = $this->repository->summary(date('Y-m-d'));
            }
            return $page;
        });
    }

    public function detail(int $id, bool $forScreen = false): array
    {
        return $this->read(function () use ($id, $forScreen): array {
            $state = $this->state($id, false);
            $details = [];
            foreach ($state['details'] as $key => $line) {
                $out = (int) ($state['usage'][$key]['keluar'] ?? 0);
                $returned = (int) ($state['usage'][$key]['kembali'] ?? 0);
                $details[] = ['id_detail' => $key] + $line + ['qty_keluar' => $out, 'qty_kembali' => $returned,
                    'qty_digunakan' => $out - $returned];
            }
            $result = ['transaksi' => $state['header'], 'items' => $details, 'pembayaran' => $state['payments'],
                'alokasi' => $this->repository->allocationHistory($id), 'versi' => $this->version($state),
                'edit_terkunci' => $state['header']['status_transaksi'] !== 'proses'
                    || $state['payments'] !== [] || $state['usage'] !== []];
            if ($state['header']['jenis'] === 'servis' && $state['header']['status_transaksi'] === 'selesai') {
                $result['jadwal'] = $this->schedules->forTransaction($id);
            }
            if ($forScreen) {
                $result['informasi_pembayaran'] = $this->paymentService->presentation($state['header']);
                $result['ringkasan_refund'] = $this->refunds->summary($state['header']);
                $result['alasan_tidak_bisa_batal'] = $this->cancellation->eligibility($state['header'], $state['details'],
                    $state['usage'], $state['payments'][array_key_last($state['payments'])]['tanggal'] ?? null);
                $result['asal_retur'] = CancellationService::origins($result['alokasi']);
                $result['koreksi_tagihan'] = (new IdempotencyRepository($this->pdo))->billingCorrections($id);
                $result['alasan_penyerahan'] = $this->handoverProblem($state['header']);
                $result['administrator'] = $this->repository->administrator($state['header']['id_user']);
                $result['stok'] = $this->repository->itemStock($id);
            }
            return $result;
        });
    }

    private function mutate(string $operation, int $user, mixed $key, array $input, array $payload, Closure $write): array
    {
        $id = TransactionInput::positiveInt($input['id_transaksi'] ?? null, 'id_transaksi');
        $version = TransactionInput::fingerprint($input['versi'] ?? null, 'versi');
        return $this->idempotency->execute($operation, $user, $key, [$id, $version, ...$payload],
            function () use ($id, $version, $write): array {
                $state = $this->state($id, true);
                if ($state['header']['status_transaksi'] !== 'proses') {
                    throw new TransactionProblem(409, 'Tindakan ini hanya berlaku untuk transaksi Proses.');
                }
                if (!hash_equals($this->version($state), $version)) {
                    throw new TransactionProblem(409, 'Transaksi telah berubah. Muat detail terbaru sebelum melanjutkan.', ['versi' => 'berubah']);
                }
                return $this->receipt($id, $write($id, $state));
            });
    }

    private function identities(?int $customer, ?int $vehicle): array
    {
        $owner = $customer === null ? null : $this->customers->find($customer, true);
        if ($customer !== null && (int) ($owner['is_active'] ?? 0) !== 1) {
            throw TransactionInput::invalid('id_pelanggan', 'Pelanggan tidak ditemukan atau sudah nonaktif.');
        }
        $car = $vehicle === null ? null : $this->vehicles->lock($vehicle);
        if ($vehicle !== null && ((int) ($car['is_active'] ?? 0) !== 1 || (int) $car['id_pelanggan'] !== $customer)) {
            throw TransactionInput::invalid('id_kendaraan', 'Kendaraan harus aktif dan dimiliki pelanggan yang dipilih.');
        }
        return [$owner, $car];
    }

    private function confirm(array $input): void
    {
        if (($input['konfirmasi'] ?? null) !== true) {
            throw TransactionInput::invalid('konfirmasi', 'Konfirmasi bahwa pekerjaan atau penyerahan barang benar-benar dilakukan.');
        }
    }

    private function requireHandover(array $header): void
    {
        $problem = $this->handoverProblem($header);
        if ($problem !== null) {
            throw new TransactionProblem(409, $problem);
        }
        if ($header['jenis'] === 'retail' && $header['id_pelanggan'] === null && $header['status_pembayaran'] !== 'lunas') {
            $this->paymentService->recalculateStatus($header);
        }
    }

    private function handoverProblem(array $header): ?string
    {
        if ($header['jenis'] !== 'retail' || $header['id_pelanggan'] !== null) {
            return null;
        }
        return $this->paymentService->anonymousHandoverProblem($header);
    }

    private function correctionInput(mixed $key, array $input): array
    {
        $this->confirm($input);
        $adjustBill = $input['sesuaikan_tagihan'] ?? false;
        if (!is_bool($adjustBill)) {
            throw TransactionInput::invalid('sesuaikan_tagihan', 'Gunakan nilai boolean.');
        }
        $reason = TransactionInput::text($input['alasan'] ?? null, 'alasan', 500, true);
        PaymentService::verifyNote($key, $reason, $input, 'alasan koreksi');
        return [TransactionInput::positiveInt($input['id_detail'] ?? null, 'id_detail'), $reason, $adjustBill];
    }

    private function requireCorrection(array $state, int $detail): int
    {
        if (!isset($state['usage'][$detail])) {
            throw new TransactionProblem(409, 'Koreksi memerlukan histori pemakaian pada detail suku cadang.');
        }
        $this->paymentService->actualPayment($state['header']);
        TransactionMoney::verifyBill($state['header'], $state['details']);
        $this->requireHandover($state['header']);
        $this->stock->availableLines($state['details'], $state['usage']);
        return $this->stock->partForDetail($state['details'], $detail);
    }

    private function adjustQuantity(int $id, array $state, int $detail, int $quantity): array
    {
        if ($quantity < 1) {
            throw TransactionInput::invalid('sesuaikan_tagihan', 'Qty tagihan minimal satu. Retur fisik dapat dicatat dengan mempertahankan tagihan.');
        }
        $details = $state['details'];
        $details[$detail] = $this->details->withQuantity($details[$detail], $quantity);
        $totals = TransactionMoney::totals($details, $state['header']);
        $paid = $this->paymentService->actualPayment($state['header']);
        $total = TransactionMoney::minor($totals['total']);
        if ($total < $paid) {
            throw new TransactionProblem(409, 'Koreksi membuat total tagihan lebih kecil dari pembayaran aktual.');
        }
        if ($state['header']['jenis'] === 'retail' && $state['header']['id_pelanggan'] === null && $paid < $total) {
            throw new TransactionProblem(409, 'Koreksi tagihan retail anonim setelah pemakaian harus tetap terlunasi.');
        }
        $this->repository->updateDetail($detail, $details[$detail]);
        $this->repository->updateTotals($id, $totals, PaymentService::statusForPaid(TransactionMoney::decimal($paid), $totals['total']));
        $billFields = array_flip(['subtotal', 'diskon', 'total']);
        return ['id_detail' => $detail, 'harga' => $details[$detail]['harga'],
            'sebelum' => ['qty' => $state['details'][$detail]['qty'], 'subtotal_item' => $state['details'][$detail]['subtotal']]
                + array_intersect_key($state['header'], $billFields),
            'sesudah' => ['qty' => $quantity, 'subtotal_item' => $details[$detail]['subtotal']] + array_intersect_key($totals, $billFields)];
    }

    private function state(int $id, bool $lock): array
    {
        $header = $this->repository->header($id, $lock) ?? throw new TransactionProblem(404, 'Transaksi tidak ditemukan.');
        return ['header' => $header, 'details' => $this->repository->details($id, $lock),
            'usage' => $this->repository->usage($id), 'payments' => $this->payments->history($id)];
    }

    private function version(array $state): string
    {
        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
    }

    private function receipt(int $id, array $result): array
    {
        return ['id_transaksi' => $id, 'hasil' => $result];
    }

    private function read(Closure $operation): array
    {
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $result = $operation();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }
}
