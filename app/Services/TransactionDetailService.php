<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\ServiceItemRepository;
use App\Repositories\SparepartRepository;
use App\Repositories\TransactionRepository;
use PDO;

final class TransactionDetailService
{
    private readonly SparepartRepository $parts;
    private readonly ServiceItemRepository $services;

    public function __construct(PDO $pdo, private readonly TransactionRepository $repository)
    {
        $this->parts = new SparepartRepository($pdo);
        $this->services = new ServiceItemRepository($pdo);
    }

    public function quote(array $input): array
    {
        $reference = $this->reference($input);
        return $reference + $this->master($reference, false);
    }

    public function normalize(mixed $items, bool $editing): array
    {
        $normalized = [];
        $existing = [];
        foreach (TransactionInput::entries($items, 'items') as $item) {
            $quantity = TransactionInput::positiveInt($item['qty'] ?? null, 'qty');
            if (isset($item['id_detail'])) {
                $id = TransactionInput::positiveInt($item['id_detail'], 'id_detail');
                if (!$editing || isset($existing[$id])) {
                    throw TransactionInput::invalid('id_detail', 'Detail lama hanya boleh muncul sekali dalam perubahan transaksi.');
                }
                $existing[$id] = true;
                $normalized[] = ['id_detail' => $id, 'qty' => $quantity];
                continue;
            }
            $normalized[] = $this->reference($item) + ['qty' => $quantity,
                'harga_dilihat' => TransactionMoney::amount($item['harga_dilihat'] ?? null, 'harga_dilihat')];
        }
        return $normalized;
    }

    public function resolve(string $kind, array $items, array $saved = []): array
    {
        $references = ['sparepart' => [], 'jasa' => []];
        foreach ($items as $item) {
            if (!isset($item['id_detail'])) {
                $this->requireType($kind, $item['tipe']);
                $references[$item['tipe']][$item['id_sparepart'] ?? $item['id_jasa']] = $item;
            }
        }
        $masters = [];
        foreach ($references as $type => $byId) {
            ksort($byId, SORT_NUMERIC);
            foreach ($byId as $id => $reference) {
                $masters[$type][$id] = $this->master($reference, true);
            }
        }

        $details = [];
        foreach ($items as $index => $item) {
            if (isset($item['id_detail'])) {
                $id = $item['id_detail'];
                $line = $saved[$id] ?? throw TransactionInput::invalid('id_detail', 'Detail tidak termasuk transaksi ini.');
                $line['id_detail'] = $id;
            } else {
                $line = $masters[$item['tipe']][$item['id_sparepart'] ?? $item['id_jasa']];
                if ($line['harga'] !== $item['harga_dilihat']) {
                    throw new TransactionProblem(409, 'Harga item berubah. Periksa dan konfirmasi harga terbaru.', [
                        'item_berubah' => ['indeks' => $index, 'tipe' => $item['tipe'], 'id_sparepart' => $item['id_sparepart'],
                            'id_jasa' => $item['id_jasa'], 'harga_dilihat' => $item['harga_dilihat']] + $line,
                    ]);
                }
                $line += $item;
            }
            $this->requireType($kind, $line['tipe']);
            $details[] = $this->withQuantity($line, $item['qty']);
        }
        return $details;
    }

    public function withQuantity(array $line, int $quantity): array
    {
        $line['qty'] = TransactionInput::positiveInt($quantity, 'qty');
        $line['subtotal'] = TransactionMoney::line($line['harga'], $quantity);
        return $line;
    }

    public function save(int $transaction, array $details, array $saved = []): array
    {
        $retained = array_column($details, 'id_detail');
        foreach (array_diff(array_keys($saved), $retained) as $id) {
            $this->repository->deleteDetail($id);
        }
        $ids = [];
        foreach ($details as $line) {
            $id = $line['id_detail'] ?? null;
            if ($id === null) {
                $id = $this->repository->insertDetail($transaction, $line);
            } elseif ($saved[$id]['qty'] !== $line['qty']) {
                $this->repository->updateDetail($id, $line);
            }
            $ids[] = $id;
        }
        return $ids;
    }

    private function reference(array $item): array
    {
        $type = TransactionInput::choice($item['tipe'] ?? null, ['sparepart', 'jasa'], 'tipe');
        $required = $type === 'sparepart' ? 'id_sparepart' : 'id_jasa';
        $other = $type === 'sparepart' ? 'id_jasa' : 'id_sparepart';
        if (isset($item[$other])) {
            throw TransactionInput::invalid($other, 'Referensi tidak sesuai dengan tipe item.');
        }
        $reference = ['tipe' => $type, 'id_sparepart' => null, 'id_jasa' => null];
        $reference[$required] = TransactionInput::positiveInt($item[$required] ?? null, $required);
        return $reference;
    }

    private function master(array $reference, bool $lock): array
    {
        $part = $reference['tipe'] === 'sparepart';
        $id = $reference['id_sparepart'] ?? $reference['id_jasa'];
        $row = $part ? $this->parts->find($id, $lock) : $this->services->find($id, $lock);
        if ($row === null || (int) $row['is_active'] !== 1) {
            throw TransactionInput::invalid($part ? 'id_sparepart' : 'id_jasa', 'Item tidak ditemukan atau sudah nonaktif.');
        }
        return ['nama_item' => $row[$part ? 'nama_sparepart' : 'nama_jasa'], 'harga' => $row[$part ? 'harga_jual' : 'harga']];
    }

    private function requireType(string $kind, string $type): void
    {
        if ($kind === 'retail' && $type !== 'sparepart') {
            throw TransactionInput::invalid('tipe', 'Transaksi retail hanya dapat memuat suku cadang.');
        }
    }
}
