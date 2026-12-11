<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\InventoryRepository;
use PDO;

final class TransactionStockService
{
    private readonly InventoryRepository $inventory;
    private readonly FifoService $fifo;

    public function __construct(PDO $pdo)
    {
        $this->inventory = new InventoryRepository($pdo);
        $this->fifo = new FifoService($pdo, $this->inventory);
    }

    public function availableLines(array $details, array $usage): array
    {
        $remaining = [];
        foreach ($details as $id => $line) {
            $movement = $usage[$id] ?? null;
            $used = (int) ($movement['keluar'] ?? 0) - (int) ($movement['kembali'] ?? 0);
            if (($movement['hpp'] ?? '0.00') !== $line['total_hpp']
                || ($movement !== null && ((int) $movement['valid'] !== 1 || $used < 0 || $used > $line['qty']))) {
                throw new TransactionProblem(409, 'Histori alokasi atau HPP detail tidak konsisten.');
            }
            if ($line['tipe'] === 'sparepart') {
                $remaining[$id] = $line['qty'] - $used;
            }
        }
        return $remaining;
    }

    public function allocate(array $details, array $lines, int $user, ?string $reason = null): array
    {
        $parts = [];
        foreach ($lines as $id => $line) {
            $parts[] = $this->partForDetail($details, $id);
        }
        $this->lockParts($parts);
        $movements = [];
        foreach ($lines as $id => $line) {
            $part = (int) $details[$id]['id_sparepart'];
            $result = $this->fifo->allocate($part, $line['jumlah'], $user, $reason, $id, $line['estimasi'] ?? null);
            $movements[] = $result['id'];
        }
        return $movements;
    }

    public function lockDetailsStock(array $details): void
    {
        $this->lockParts(array_filter(array_column($details, 'id_sparepart')));
    }

    public function returnToOrigins(int $detail, int $part, array $origins, int $user, string $reason): array
    {
        $this->fifo->lockStock($part);
        $movements = [];
        foreach ($origins as $id => $quantity) {
            $origin = $this->inventory->allocationOrigin($part, $id);
            if ($origin === null || (int) $origin['id_detail'] !== $detail) {
                throw TransactionInput::invalid('id_alokasi_asal', 'Alokasi asal tidak termasuk detail transaksi ini.');
            }
            $movements[] = $this->fifo->returnToOrigin($part, $id, $quantity, $user, $reason)['id'];
        }
        return $movements;
    }

    public function partForDetail(array $details, int $detail): int
    {
        if (!isset($details[$detail]['id_sparepart'])) {
            throw TransactionInput::invalid('id_detail', 'Pilih detail suku cadang dari transaksi ini.');
        }
        return (int) $details[$detail]['id_sparepart'];
    }

    private function lockParts(array $parts): void
    {
        sort($parts, SORT_NUMERIC);
        foreach (array_unique($parts) as $part) {
            $this->fifo->lockStock((int) $part);
        }
    }
}
