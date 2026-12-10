<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Rupiah;
use App\Models\Inventory;
use App\Repositories\InventoryRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

final class InventoryService
{
    private const PAGE_SIZE = 10;
    private const RECEIPT_FIELDS = ['id_sparepart', 'sumber_mutasi', 'jumlah', 'harga_beli', 'metode_pembayaran', 'tanggal', 'keterangan'];
    private readonly FifoService $fifo;

    public function __construct(private readonly PDO $pdo, private readonly InventoryRepository $repository)
    {
        $this->fifo = new FifoService($pdo, $repository);
    }

    public function listing(bool $batches, array $input): array
    {
        $filters = [
            'q' => self::searchText($input['q'] ?? null),
            'jenis' => $batches ? '' : self::option($input['jenis'] ?? '', Inventory::TYPES),
            'sumber_mutasi' => self::option($input['sumber_mutasi'] ?? '', Inventory::SOURCES),
            'awal' => self::filterDate($input['awal'] ?? ''),
            'akhir' => self::filterDate($input['akhir'] ?? ''),
        ];
        if ($filters['awal'] !== '' && $filters['akhir'] !== '' && $filters['awal'] > $filters['akhir']) {
            throw new InventoryProblem(422, 'Tanggal akhir harus sama dengan atau sesudah tanggal mulai.');
        }

        // Read the global KPIs and the filtered page from the same snapshot.
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $summary = $this->repository->summary();
            $count = $this->repository->count($batches, $filters);
            $lastPage = max(1, intdiv($count + self::PAGE_SIZE - 1, self::PAGE_SIZE));
            $page = min($lastPage, CustomerService::positiveId($input['page'] ?? null) ?? 1);
            $offset = ($page - 1) * self::PAGE_SIZE;
            $records = $this->repository->page($batches, $filters, self::PAGE_SIZE, $offset);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        return compact('summary', 'count', 'lastPage', 'page', 'offset', 'records', 'batches', 'filters');
    }

    public function detail(bool $batch, mixed $input): array
    {
        $id = CustomerService::positiveId($input) ?? throw new InventoryProblem(400, 'ID persediaan tidak valid.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $record = ($batch ? $this->repository->batch($id) : $this->repository->movement($id))
                ?? throw new InventoryProblem(404, $batch ? 'Batch tidak ditemukan.' : 'Mutasi tidak ditemukan.');
            $allocations = ($batch || $record['jenis'] !== 'masuk') ? $this->repository->allocations($id, $batch) : [];
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        return $record + compact('allocations');
    }

    public function parts(mixed $input, bool $forIssue): array
    {
        $search = self::searchText($input);
        $parts = $forIssue ? $this->repository->partsForIssue($search, 11) : $this->repository->activeParts($search, 11);
        $more = count($parts) > 10;
        $parts = array_slice($parts, 0, 10);
        if ($forIssue) {
            return compact('parts', 'more');
        }
        foreach ($parts as &$part) {
            $part['harga_beli'] = $part['has_receipt'] ? Rupiah::formatDecimal($part['harga_beli']) : 'Belum tersedia';
            $part['harga_jual'] = Rupiah::formatDecimal($part['harga_jual']);
            unset($part['has_receipt']);
        }
        return compact('parts', 'more');
    }

    public function validateReceipt(array $input): array
    {
        if (array_diff(array_keys($input), self::RECEIPT_FIELDS)) {
            throw new InventoryProblem(422, 'Permintaan memuat atribut di luar formulir penerimaan.');
        }
        $errors = [];
        $part = CustomerService::positiveId($input['id_sparepart'] ?? null);
        if ($part === null) {
            $errors['id_sparepart'] = 'Pilih suku cadang yang tersedia.';
        }
        $source = $input['sumber_mutasi'] ?? null;
        if (!in_array($source, ['stok_awal', 'pembelian'], true)) {
            $errors['sumber_mutasi'] = 'Pilih Stok Awal atau Pembelian.';
        }
        $quantity = self::quantity($input['jumlah'] ?? null);
        if ($quantity === null) {
            $errors['jumlah'] = 'Masukkan jumlah bilangan bulat positif hingga 2.147.483.647.';
        }
        $price = Rupiah::wholeDecimal($input['harga_beli'] ?? null);
        if ($price === null) {
            $errors['harga_beli'] = 'Masukkan harga modal antara Rp0 dan Rp9.999.999.999.999.';
        } elseif (!isset($errors['jumlah']) && !Rupiah::wholeProductFits($price, $quantity)) {
            $errors['harga_beli'] = 'Total penerimaan melebihi Rp9.999.999.999.999.';
        }

        $payment = $input['metode_pembayaran'] ?? '';
        if (($source === 'pembelian' && !in_array($payment, ['tunai', 'transfer'], true))
            || ($source === 'stok_awal' && $payment !== '')) {
            $errors['metode_pembayaran'] = $source === 'pembelian'
                ? 'Pilih Tunai atau Transfer.' : 'Kosongkan metode pembayaran untuk stok awal.';
        }
        $rawDate = $input['tanggal'] ?? '';
        $date = self::receiptDate($rawDate);
        if ($rawDate !== '' && ($date === null || $date > date('Y-m-d H:i:s'))) {
            $errors['tanggal'] = 'Gunakan tanggal dan waktu WIB yang valid hingga waktu sekarang.';
        }
        $note = $input['keterangan'] ?? '';
        if (!is_string($note)) {
            $errors['keterangan'] = 'Gunakan teks untuk keterangan.';
        }
        if ($errors !== []) {
            throw new InventoryProblem(422, 'Periksa kembali data stok masuk.', $errors);
        }
        return [
            'id_sparepart' => $part, 'sumber_mutasi' => $source, 'jumlah' => $quantity, 'harga_beli' => $price,
            'metode_pembayaran' => $payment === '' ? null : $payment, 'tanggal' => $date,
            'keterangan' => trim($note) === '' ? null : trim($note),
        ];
    }

    public function estimateIssue(array $input): array
    {
        $request = $this->validateIssue($input, true);
        return $this->fifo->estimate($request['id_sparepart'], $request['jumlah']);
    }

    public function validateIssue(array $input, bool $estimate = false): array
    {
        $fields = $estimate ? ['id_sparepart', 'jumlah'] : ['id_sparepart', 'jumlah', 'keterangan', 'estimasi'];
        if (array_diff(array_keys($input), $fields)) {
            throw new InventoryProblem(422, 'Permintaan memuat atribut di luar formulir pengeluaran.');
        }
        $errors = [];
        $part = CustomerService::positiveId($input['id_sparepart'] ?? null);
        if ($part === null) {
            $errors['id_sparepart'] = 'Pilih suku cadang yang tersedia.';
        }
        $quantity = self::quantity($input['jumlah'] ?? null);
        if ($quantity === null) {
            $errors['jumlah'] = 'Masukkan jumlah bilangan bulat positif hingga 2.147.483.647.';
        }
        $note = $input['keterangan'] ?? '';
        $expected = $input['estimasi'] ?? '';
        if (!$estimate) {
            if (!is_string($note) || trim($note) === '' || strlen($note) > 65535) {
                $errors['keterangan'] = 'Isi keterangan pengeluaran yang valid.';
            }
            if (!is_string($expected) || !preg_match('/\A[a-f0-9]{64}\z/', $expected)) {
                $errors['estimasi'] = 'Muat dan periksa estimasi FIFO sebelum menyimpan.';
            }
        }
        if ($errors !== []) {
            throw new InventoryProblem(422, 'Periksa kembali data stok keluar.', $errors);
        }
        $request = ['id_sparepart' => $part, 'jumlah' => $quantity];
        return $estimate ? $request : $request + ['keterangan' => trim($note), 'estimasi' => $expected];
    }

    public function issue(array $issue, int $user, ?int $savedId, callable $persistIssue): array
    {
        $id = $issue['id_sparepart'];
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $this->pdo->beginTransaction();
        try {
            if ($savedId !== null) {
                // A retry can reach MySQL while the original request is still committing.
                $this->repository->lockPart($id);
                if ($this->repository->movementExists($savedId, $id, $user, 'keluar', 'pengeluaran_manual')) {
                    $this->pdo->commit();
                    return ['id' => $savedId, 'created' => false];
                }
            }
            $result = $this->fifo->allocate($id, $issue['jumlah'], $user, $issue['keterangan'], expected: $issue['estimasi']);
            $persistIssue($result['id']);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        return ['id' => $result['id'], 'created' => true];
    }

    public function receive(array $receipt, int $user, ?int $savedId, callable $persistReceipt): array
    {
        $id = $receipt['id_sparepart'];
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->beginTransaction();
        try {
            // Every stock writer must take the same SKU lock before reading or writing its movements and batches.
            $part = $this->repository->lockPart($id);
            if ($part === null) {
                throw new InventoryProblem(422, 'Periksa kembali data stok masuk.', ['id_sparepart' => 'Suku cadang tidak ditemukan.']);
            }
            if ($savedId !== null && $this->repository->movementExists($savedId, $id, $user, 'masuk')) {
                $this->pdo->commit();
                return ['id' => $savedId, 'created' => false];
            }
            if (!(bool) $part['is_active']) {
                throw new InventoryProblem(422, 'Periksa kembali data stok masuk.', ['id_sparepart' => 'Suku cadang sudah nonaktif.']);
            }
            $this->fifo->reconcile($id, (int) $part['stok']);
            if ($receipt['sumber_mutasi'] === 'stok_awal' && $this->repository->hasMovement($id)) {
                throw new InventoryProblem(409, 'Stok awal hanya tersedia sebelum mutasi pertama suku cadang.');
            }
            $stock = (int) $part['stok'] + $receipt['jumlah'];
            if ($stock > Inventory::MAX_STOCK) {
                throw new InventoryProblem(422, 'Periksa kembali data stok masuk.', ['jumlah' => 'Saldo setelah penerimaan melebihi kapasitas.']);
            }

            $now = date('Y-m-d H:i:s');
            $date = $receipt['tanggal'] ?? $now;
            if ($this->repository->receiptWouldReorderFifo($id, $date)) {
                throw new InventoryProblem(409, 'Tanggal penerimaan akan mengubah urutan FIFO pengeluaran yang sudah dicatat.',
                    ['tanggal' => 'Gunakan tanggal yang tidak mendahului batch yang sudah dipakai pada waktu tersebut.']);
            }
            $latestPurchase = $this->repository->latestPurchaseDate($id);
            $newPrice = $latestPurchase === null || $date >= $latestPurchase ? $receipt['harga_beli'] : $part['harga_beli'];

            $movement = $this->repository->insertReceipt($receipt, $user, $date);
            $this->repository->insertBatch($movement, $date, $receipt['jumlah'], $receipt['harga_beli']);
            $this->repository->updatePart($id, $stock, $newPrice);
            $this->fifo->reconcile($id, $stock);
            if ($newPrice !== $part['harga_beli']) {
                $this->repository->insertPurchasePriceHistory($id, $user, $part['harga_beli'], $newPrice, $movement, $now);
            }
            // Record the tentative ID before commit. A retry waits for the SKU lock, then verifies it in MySQL.
            $persistReceipt($movement);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        return ['id' => $movement, 'created' => true];
    }

    private static function quantity(mixed $value): ?int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/\A0*([1-9][0-9]{0,9})\z/', (string) $value, $digits)) {
            return null;
        }
        $quantity = (int) $digits[1];
        return $quantity <= Inventory::MAX_STOCK ? $quantity : null;
    }

    private static function searchText(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, 100, 'UTF-8') : '';
    }

    private static function option(mixed $value, array $choices): string
    {
        if ($value === '' || (is_string($value) && isset($choices[$value]))) {
            return $value;
        }
        throw new InventoryProblem(422, 'Pilihan filter persediaan tidak valid.');
    }

    private static function filterDate(mixed $value): string
    {
        if ($value === '') {
            return '';
        }
        if (!is_string($value) || !preg_match('/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})\z/', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InventoryProblem(422, 'Tanggal filter tidak valid.');
        }
        return $value;
    }

    private static function receiptDate(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}(?::[0-9]{2})?\z/', $value)) {
            return null;
        }
        $input = strlen($value) === 16 ? $value . ':00' : $value;
        $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $input);
        return $time !== false && $time->format('Y-m-d\TH:i:s') === $input ? $time->format('Y-m-d H:i:s') : null;
    }
}
