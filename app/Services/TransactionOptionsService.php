<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\LicensePlate;
use App\Models\Sparepart;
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
        if (array_key_exists('kode_sparepart', $input)) {
            $raw = $input['kode_sparepart'];
            $code = is_string($raw) ? Sparepart::normalizeCode($raw) : '';
            if ($code === '' || mb_strlen($code) > 50 || preg_match('/\p{Cc}/u', $code)) {
                throw new TransactionProblem(422, 'Masukkan kode SKU yang valid, maksimal 50 karakter.');
            }
            $rows = (new SparepartRepository($this->pdo))->exactCode($code);
            if (count($rows) > 1) {
                throw new TransactionProblem(409, 'Kode SKU ambigu. Periksa kode pada data suku cadang.');
            }
            if (!$rows || Sparepart::normalizeCode($rows[0]['kode_sparepart']) !== $code) {
                throw new TransactionProblem(404, 'Kode SKU tidak ditemukan.');
            }
            if (!(int) $rows[0]['is_active']) {
                throw new TransactionProblem(422, 'SKU nonaktif tidak dapat ditambahkan.');
            }
            return ['item' => $rows[0]];
        }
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
        $items = array_map(static fn (array $row): array => array_intersect_key($row, $keys), array_slice($rows, 0, self::LIMIT));
        if ($type === 'kendaraan') {
            foreach ($items as &$item) {
                $item['no_polisi'] = LicensePlate::format($item['no_polisi']);
            }
            unset($item);
        }
        return ['items' => $items, 'more' => count($rows) > self::LIMIT];
    }
}
