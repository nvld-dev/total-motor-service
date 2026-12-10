<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Rupiah;
use App\Models\Inventory;
use App\Repositories\InventoryRepository;
use LogicException;
use PDO;
use Throwable;

final class FifoService
{
    public function __construct(private readonly PDO $pdo, private readonly InventoryRepository $repository)
    {
    }

    public function estimate(int $part, int $quantity): array
    {
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $sku = $this->repository->partForEstimate($part) ?? throw $this->missingPart();
            $stock = (int) $sku['stok'];
            $this->reconcile($part, $stock);
            $plan = $this->plan($part, $quantity, $stock, false, date('Y-m-d H:i:s'));
            $this->pdo->commit();
            return $plan + ['unit' => $sku['satuan']];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    /** Caller owns a READ COMMITTED transaction and any transaction/detail row locks. */
    public function lockStock(int $part): int
    {
        $this->requireTransaction();
        $sku = $this->repository->lockPart($part) ?? throw $this->missingPart();
        $stock = (int) $sku['stok'];
        $this->reconcile($part, $stock);
        return $stock;
    }

    public function allocate(int $part, int $quantity, int $user, ?string $note, ?int $detail = null, ?string $expected = null): array
    {
        $stock = $this->lockStock($part);
        if ($detail === null && ($note === null || trim($note) === '')) {
            throw new InventoryProblem(422, 'Keterangan pengeluaran wajib diisi.');
        }
        if ($detail !== null) {
            $usage = $this->detailUsage($detail);
            $netAllocated = (int) $usage['allocated'] - (int) $usage['returned'];
            if ((int) $usage['id_sparepart'] !== $part || $quantity > (int) $usage['qty'] - $netAllocated) {
                throw new InventoryProblem(409, 'Jumlah atau suku cadang tidak sesuai dengan sisa pemakaian detail transaksi.');
            }
        }

        $date = $this->movementDate($part);
        $plan = $this->plan($part, $quantity, $stock, true, $date);
        if ($expected !== null && !hash_equals($plan['fingerprint'], $expected)) {
            throw new InventoryProblem(409, 'Rincian FIFO berubah. Periksa estimasi terbaru, lalu konfirmasi kembali.',
                ['estimasi' => 'Rincian FIFO berubah.']);
        }

        $movement = $this->repository->insertAllocationMovement($part, $user, $detail, 'keluar', $quantity, $note, $date);
        foreach ($plan['allocations'] as $line) {
            $this->repository->insertAllocation($movement, $line['id_batch'], null, $line['jumlah'], $line['harga_modal'], $line['subtotal_hpp']);
            $this->repository->updateBatchBalance($line['id_batch'], $line['remaining']);
        }
        $this->updateBalances($part, $plan['stock_after'], $detail);
        return ['id' => $movement] + $plan;
    }

    public function returnToOrigin(int $part, int $origin, int $quantity, int $user, ?string $note, ?int $savedId = null): array
    {
        $stock = $this->lockStock($part);
        $allocation = $this->repository->allocationOrigin($part, $origin)
            ?? throw new InventoryProblem(422, 'Alokasi keluar asal untuk suku cadang ini tidak ditemukan.');
        if ($savedId !== null) {
            $saved = $this->repository->savedReturn($savedId, $origin, $user, $quantity, $note)
                ?? throw new InventoryProblem(409, 'Pengembalian tersimpan tidak sesuai dengan permintaan.');
            return ['id' => $savedId, 'cost' => $saved['subtotal_hpp'], 'created' => false];
        }
        if ($quantity < 1 || $quantity > (int) $allocation['jumlah'] - $this->repository->returnedUnits($origin)
            || $quantity > (int) $allocation['jumlah_awal'] - (int) $allocation['jumlah_sisa'] || $stock + $quantity > Inventory::MAX_STOCK) {
            throw new InventoryProblem(409, 'Jumlah pengembalian melebihi sisa alokasi asal atau kapasitas saldo.');
        }
        $cost = $this->subtotal($allocation['harga_modal'], $quantity);
        $detail = $allocation['id_detail'] === null ? null : (int) $allocation['id_detail'];
        $movement = $this->repository->insertAllocationMovement($part, $user, $detail, 'pengembalian', $quantity, $note, $this->movementDate($part));
        $this->repository->insertAllocation($movement, (int) $allocation['id_batch'], $origin, $quantity, $allocation['harga_modal'], $cost);
        $this->repository->updateBatchBalance((int) $allocation['id_batch'], (int) $allocation['jumlah_sisa'] + $quantity);
        $this->updateBalances($part, $stock + $quantity, $detail);
        return ['id' => $movement, 'cost' => $cost, 'created' => true];
    }

    public function detailUsage(int $detail): array
    {
        return $this->repository->detailUsage($detail) ?? throw new InventoryProblem(422, 'Detail suku cadang tidak ditemukan.');
    }

    public function reconcile(int $part, int $stock): void
    {
        if ((string) $stock !== $this->repository->remainingUnits($part)) {
            throw new InventoryProblem(409, 'Saldo master berbeda dari jumlah sisa batch. Perubahan stok dibatalkan.');
        }
    }

    private function plan(int $part, int $quantity, int $stock, bool $lock, string $date): array
    {
        if ($quantity < 1 || $quantity > $stock) {
            throw new InventoryProblem(422, 'Periksa jumlah stok keluar.',
                ['jumlah' => $quantity < 1 ? 'Masukkan jumlah bilangan bulat positif.' : 'Jumlah keluar melebihi stok tersedia.']);
        }
        $allocations = [];
        $unallocated = $quantity;
        foreach ($this->repository->fifoBatches($part) as $batch) {
            if ($batch['tanggal_masuk'] > $date) {
                break;
            }
            if ($lock) {
                $batch = $this->repository->lockBatch((int) $batch['id_batch'])
                    ?? throw new InventoryProblem(409, 'Batch berubah saat pengeluaran. Periksa kembali estimasi FIFO.');
            }
            $available = (int) $batch['jumlah_sisa'];
            $used = min($available, $unallocated);
            $allocations[] = [
                'id_batch' => (int) $batch['id_batch'], 'tanggal_masuk' => $batch['tanggal_masuk'], 'jumlah' => $used,
                'harga_modal' => $batch['harga_modal'], 'subtotal_hpp' => $this->subtotal($batch['harga_modal'], $used),
                'remaining' => $available - $used,
            ];
            $unallocated -= $used;
            if ($unallocated === 0) {
                break;
            }
        }
        if ($unallocated !== 0) {
            throw new InventoryProblem(409, 'Stok dari batch yang sudah masuk belum mencukupi jumlah keluar.');
        }

        $fingerprint = hash('sha256', json_encode([$part, $quantity, array_map(
            static fn (array $line): array => [$line['id_batch'], $line['jumlah'], $line['harga_modal']], $allocations,
        )], JSON_THROW_ON_ERROR));
        return ['allocations' => $allocations, 'cost' => Rupiah::sumSubtotals(array_column($allocations, 'subtotal_hpp')),
            'stock' => $stock, 'stock_after' => $stock - $quantity, 'fingerprint' => $fingerprint];
    }

    private function updateBalances(int $part, int $stock, ?int $detail): void
    {
        $this->repository->updateStock($part, $stock);
        $this->reconcile($part, $stock);
        if ($detail !== null) {
            $cost = $this->detailUsage($detail)['net_cost'];
            if (str_starts_with($cost, '-') || strlen(explode('.', $cost, 2)[0]) > 13) {
                throw new InventoryProblem(422, 'Total biaya FIFO detail berada di luar kapasitas penyimpanan.');
            }
            $this->repository->updateDetailCost($detail, $cost);
        }
    }

    private function subtotal(string $price, int $quantity): string
    {
        return Rupiah::decimalProduct($price, $quantity) ?? throw new InventoryProblem(422,
            'Subtotal biaya FIFO batch melebihi kapasitas penyimpanan.', ['jumlah' => 'Kurangi jumlah keluar untuk batch ini.']);
    }

    private function movementDate(int $part): string
    {
        $date = date('Y-m-d H:i:s');
        if (($this->repository->latestAllocationMovementDate($part) ?? '') > $date) {
            throw new InventoryProblem(409, 'Waktu pencatatan lebih awal dari mutasi terakhir. Periksa waktu server.');
        }
        return $date;
    }

    private function requireTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new LogicException('Alokasi dan pengembalian FIFO memerlukan transaksi pemanggil.');
        }
    }

    private function missingPart(): InventoryProblem
    {
        return new InventoryProblem(422, 'Periksa suku cadang yang dipilih.', ['id_sparepart' => 'Suku cadang tidak ditemukan.']);
    }
}
