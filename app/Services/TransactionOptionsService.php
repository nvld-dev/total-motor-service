<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\LicensePlate;
use App\Repositories\ServiceItemRepository;
use App\Repositories\SparepartRepository;
use App\Repositories\VehicleRepository;
use PDO;

final class TransactionOptionsService
{
    private const LIMIT = 10;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function search(array $input): array
    {
        $type = TransactionInput::choice($input['tipe'] ?? null, ['kendaraan', 'jasa', 'sparepart'], 'tipe');
        $search = TransactionInput::text($input['q'] ?? '', 'q', 100);
        $limit = self::LIMIT + 1;
        $rows = match ($type) {
            'kendaraan' => (new VehicleRepository($this->pdo))->activeOptions(
                TransactionInput::positiveInt($input['id_pelanggan'] ?? null, 'id_pelanggan'),
                $search, LicensePlate::canonical($search), $limit,
            ),
            'jasa' => (new ServiceItemRepository($this->pdo))->page($search, 'aktif', $limit, 0),
            'sparepart' => (new SparepartRepository($this->pdo))->page(
                ['search' => $search, 'category' => '', 'stock' => '', 'status' => 'aktif'], $limit, 0,
            ),
        };
        $fields = match ($type) {
            'kendaraan' => ['id_kendaraan', 'no_polisi', 'merek', 'model', 'tahun'],
            'jasa' => ['id_jasa', 'nama_jasa', 'harga'],
            'sparepart' => ['id_sparepart', 'kode_sparepart', 'nama_sparepart', 'kategori', 'harga_jual', 'stok', 'satuan'],
        };
        $keys = array_flip($fields);
        return ['items' => array_map(static fn (array $row): array => array_intersect_key($row, $keys),
            array_slice($rows, 0, self::LIMIT)), 'more' => count($rows) > self::LIMIT];
    }
}
