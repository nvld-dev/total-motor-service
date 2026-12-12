<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\CustomerRepository;
use App\Repositories\TransactionRepository;
use App\Repositories\VehicleRepository;
use Closure;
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

    public const HTTP_OPERATIONS = [self::CREATE, self::EDIT, self::USE_STOCK, self::COMPLETE];

    private readonly TransactionRepository $repository;
    private readonly TransactionDetailService $details;
    private readonly TransactionStockService $stock;
    private readonly PersistentIdempotencyService $idempotency;
    private readonly CustomerRepository $customers;
    private readonly VehicleRepository $vehicles;

    public function __construct(private readonly PDO $pdo)
    {
        $this->repository = new TransactionRepository($pdo);
        $this->details = new TransactionDetailService($pdo, $this->repository);
        $this->stock = new TransactionStockService($pdo);
        $this->idempotency = new PersistentIdempotencyService($pdo);
        $this->customers = new CustomerRepository($pdo);
        $this->vehicles = new VehicleRepository($pdo);
    }

    public function issueKey(string $operation, int $user): string
    {
        TransactionInput::choice($operation, [...self::HTTP_OPERATIONS, self::INCREASE, self::RETURN_STOCK], 'operasi');
        return $this->idempotency->issue($operation, $user);
    }

    public function quote(array $input): array
    {
        return $this->details->quote($input);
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
                $this->requireHandover($id, $state['header']);
                $this->stock->availableLines($state['details'], $state['usage']);
                return ['id_mutasi' => $this->stock->allocate($state['details'], $lines, $user)];
            });
    }

    public function complete(int $user, mixed $key, array $input): array
    {
        $this->confirm($input);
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
        return $this->mutate(self::COMPLETE, $user, $key, $input, $confirmed === null ? [] : [$confirmed],
            function (int $id, array $state) use ($user, $confirmed): array {
                $header = $state['header'];
                $this->requireHandover($id, $header);
                $this->validateCompletion($header, $state['details']);
                $remaining = array_filter($this->stock->availableLines($state['details'], $state['usage']));
                if ($confirmed !== null && $confirmed !== $remaining) {
                    throw TransactionInput::invalid('pemakaian_akhir', 'Pemakaian aktual harus sesuai dengan sisa rencana setiap detail.');
                }
                $lines = array_map(static fn (int $quantity): array => ['jumlah' => $quantity], $remaining);
                $this->stock->lockDetailsStock($state['details']);
                $movements = $this->stock->allocate($state['details'], $lines, $user);
                $date = date('Y-m-d H:i:s');
                if ($date < $header['tanggal']) {
                    throw new TransactionProblem(409, 'Waktu server lebih awal dari tanggal transaksi.');
                }
                $this->repository->complete($id, $date);
                return ['id_mutasi' => $movements, 'tanggal_selesai' => $date];
            });
    }

    public function correctIncrease(int $user, mixed $key, array $input): array
    {
        [$detail, $reason, $adjustBill] = $this->correctionInput($input);
        $quantity = TransactionInput::positiveInt($input['jumlah'] ?? null, 'jumlah');
        return $this->mutate(self::INCREASE, $user, $key, $input, [$detail, $reason, $adjustBill, $quantity],
            function (int $id, array $state) use ($user, $detail, $reason, $adjustBill, $quantity): array {
                $this->requireCorrection($id, $state, $detail);
                if ($adjustBill) {
                    $newQuantity = $state['details'][$detail]['qty'] + $quantity;
                    $this->adjustQuantity($id, $state, $detail, $newQuantity);
                }
                return ['id_mutasi' => $this->stock->allocate($state['details'], [$detail => ['jumlah' => $quantity]], $user, $reason)];
            });
    }

    public function correctReturn(int $user, mixed $key, array $input): array
    {
        [$detail, $reason, $adjustBill] = $this->correctionInput($input);
        $origins = [];
        $quantity = 0;
        foreach (TransactionInput::entries($input['alokasi_asal'] ?? null, 'alokasi_asal') as $line) {
            $origin = TransactionInput::positiveInt($line['id_alokasi_asal'] ?? null, 'id_alokasi_asal');
            if (isset($origins[$origin])) {
                throw TransactionInput::invalid('alokasi_asal', 'Isi satu jumlah untuk setiap alokasi asal.');
            }
            $origins[$origin] = TransactionInput::positiveInt($line['jumlah'] ?? null, 'jumlah');
            $quantity += $origins[$origin];
            TransactionInput::positiveInt($quantity, 'jumlah');
        }
        ksort($origins, SORT_NUMERIC);
        return $this->mutate(self::RETURN_STOCK, $user, $key, $input, [$detail, $reason, $adjustBill, $origins],
            function (int $id, array $state) use ($user, $detail, $reason, $adjustBill, $origins, $quantity): array {
                $part = $this->requireCorrection($id, $state, $detail);
                $movements = $this->stock->returnToOrigins($detail, $part, $origins, $user, $reason);
                if ($adjustBill) {
                    $newQuantity = $state['details'][$detail]['qty'] - $quantity;
                    $this->adjustQuantity($id, $state, $detail, $newQuantity);
                }
                return ['id_mutasi' => $movements];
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
            if ($forScreen) {
                $result['alasan_penyerahan'] = $this->handoverProblem($id, $state['header']);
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

    private function requireHandover(int $id, array $header): void
    {
        $problem = $this->handoverProblem($id, $header);
        if ($problem !== null) {
            throw new TransactionProblem(409, $problem);
        }
    }

    private function handoverProblem(int $id, array $header): ?string
    {
        if ($header['jenis'] !== 'retail' || $header['id_pelanggan'] !== null) {
            return null;
        }
        if ($header['total'] === '0.00') {
            return 'Penyerahan retail tanpa pelanggan dengan total Rp0 menunggu keputusan Phase 08.';
        }
        if ($header['status_pembayaran'] !== 'lunas' || !$this->repository->paidExactly($id, $header['total'])) {
            return 'Penyerahan retail tanpa pelanggan memerlukan bukti pelunasan aktual yang sah.';
        }
        return null;
    }

    private function validateCompletion(array $header, array $details): void
    {
        if ($details === []) {
            throw new TransactionProblem(409, 'Transaksi harus memiliki minimal satu item.');
        }
        foreach ($details as $line) {
            if (($header['jenis'] === 'retail' && $line['tipe'] !== 'sparepart')
                || TransactionMoney::line($line['harga'], $line['qty']) !== $line['subtotal']) {
                throw new TransactionProblem(409, 'Detail tersimpan tidak konsisten dengan transaksi.');
            }
        }
        $totals = TransactionMoney::totals($details, $header);
        foreach (['subtotal', 'diskon', 'total'] as $field) {
            if ($totals[$field] !== $header[$field]) {
                throw new TransactionProblem(409, 'Rincian tagihan tersimpan tidak konsisten.');
            }
        }
    }

    private function correctionInput(array $input): array
    {
        $this->confirm($input);
        $adjustBill = $input['sesuaikan_tagihan'] ?? false;
        if (!is_bool($adjustBill)) {
            throw TransactionInput::invalid('sesuaikan_tagihan', 'Gunakan nilai boolean.');
        }
        return [TransactionInput::positiveInt($input['id_detail'] ?? null, 'id_detail'),
            TransactionInput::text($input['alasan'] ?? null, 'alasan', 500, true), $adjustBill];
    }

    private function requireCorrection(int $id, array $state, int $detail): int
    {
        if ($state['payments'] !== [] || !isset($state['usage'][$detail])) {
            throw new TransactionProblem(409, 'Koreksi memerlukan histori pemakaian dan transaksi tanpa catatan pembayaran.');
        }
        $this->requireHandover($id, $state['header']);
        $this->stock->availableLines($state['details'], $state['usage']);
        return $this->stock->partForDetail($state['details'], $detail);
    }

    private function adjustQuantity(int $id, array $state, int $detail, int $quantity): void
    {
        $details = $state['details'];
        $details[$detail] = $this->details->withQuantity($details[$detail], $quantity);
        $totals = TransactionMoney::totals($details, $state['header']);
        $this->repository->updateDetail($detail, $details[$detail]);
        $this->repository->updateTotals($id, $totals);
    }

    private function state(int $id, bool $lock): array
    {
        $header = $this->repository->header($id, $lock) ?? throw new TransactionProblem(404, 'Transaksi tidak ditemukan.');
        return ['header' => $header, 'details' => $this->repository->details($id, $lock),
            'usage' => $this->repository->usage($id), 'payments' => $this->repository->payments($id)];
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
