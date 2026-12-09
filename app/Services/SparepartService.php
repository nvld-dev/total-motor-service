<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\SparepartRepository;
use PDO;
use PDOException;

final class SparepartService
{
    private const PAGE_SIZE = 10;
    private const MAX_RUPIAH = 9999999999999;
    private const IDENTITY = [
        'kode_sparepart' => [50, 'kode suku cadang'],
        'nama_sparepart' => [100, 'nama suku cadang'],
        'kategori' => [50, 'kategori'],
        'satuan' => [20, 'satuan'],
    ];
    private const DELETE_BLOCKED = 'Suku cadang masih memiliki stok atau riwayat. Gunakan status Nonaktif untuk mempertahankan data.';

    public function __construct(private readonly PDO $pdo, private readonly SparepartRepository $parts)
    {
    }

    public function listing(array $query): array
    {
        $search = mb_substr(self::trim(self::text($query, 'q')), 0, 100);
        $category = mb_substr(self::text($query, 'kategori'), 0, 50);
        $stock = self::text($query, 'stok');
        $stock = in_array($stock, ['habis', 'menipis', 'tersedia'], true) ? $stock : '';
        $status = self::text($query, 'status');
        $status = in_array($status, ['aktif', 'nonaktif'], true) ? $status : '';
        $requestedPage = CustomerService::positiveId($query['page'] ?? null) ?? 1;
        $filters = compact('search', 'category', 'stock', 'status');

        return $this->transaction(function () use ($filters, $requestedPage): array {
            $summary = $this->parts->summary();
            $categories = $this->parts->categories();
            $count = $this->parts->count($filters);
            $lastPage = max(1, intdiv($count + self::PAGE_SIZE - 1, self::PAGE_SIZE));
            $page = min($requestedPage, $lastPage);
            $offset = ($page - 1) * self::PAGE_SIZE;
            $parts = $this->parts->page($filters, self::PAGE_SIZE, $offset);
            return $filters + compact('summary', 'categories', 'count', 'lastPage', 'page', 'offset', 'parts');
        }, true);
    }

    public function detail(int $id): array
    {
        return $this->transaction(function () use ($id): array {
            $part = $this->find($id);
            $flags = $this->parts->flags($id);
            return $part + $flags + [
                'history' => $this->parts->history($id),
                'can_delete' => self::canDelete($part + $flags),
                'delete_reason' => self::DELETE_BLOCKED,
                'version' => self::version($part),
            ];
        }, true);
    }

    public function create(array $input): int
    {
        $data = self::identity($input, true);
        return $this->saveCode($data['kode_sparepart'], 0, fn (): int => $this->parts->insert($data));
    }

    public function update(int $id, array $input): void
    {
        $data = self::identity($input, false);
        $this->transaction(function () use ($id, $input, $data): void {
            $part = $this->requireCurrent($id, $input['version'] ?? null);
            if ($data['satuan'] === self::trim($part['satuan'])) {
                $data['satuan'] = $part['satuan'];
            } else {
                $flags = $this->parts->flags($id);
                if ($flags['has_mutations'] || $flags['has_sales'] || (int) $part['stok'] > 0) {
                    throw new SparepartProblem(422, 'Periksa kembali data suku cadang.', [
                        'satuan' => 'Satuan tidak dapat diubah karena suku cadang memiliki stok atau riwayat kuantitas.',
                    ]);
                }
            }
            $this->saveCode($data['kode_sparepart'], $id, fn () => $this->parts->update($id, $data));
        });
    }

    public function changeStatus(int $id, array $input): void
    {
        self::allowFields($input, ['active', 'version']);
        if (!is_bool($input['active'] ?? null)) {
            throw new SparepartProblem(422, 'Pilih status suku cadang yang valid.');
        }
        $this->transaction(function () use ($id, $input): void {
            $part = $this->requireCurrent($id, $input['version'] ?? null);
            if ((bool) $part['is_active'] !== $input['active']) {
                $this->parts->setActive($id, $input['active']);
            }
        });
    }

    public function delete(int $id, array $input): void
    {
        self::allowFields($input, ['confirmed', 'version']);
        if (($input['confirmed'] ?? null) !== true) {
            throw new SparepartProblem(422, 'Konfirmasi penghapusan suku cadang terlebih dahulu.');
        }
        try {
            $this->transaction(function () use ($id, $input): void {
                $part = $this->requireCurrent($id, $input['version'] ?? null);
                // A child insert must acquire an FK lock on the same parent row.
                if (!self::canDelete($part + $this->parts->flags($id))) {
                    throw new SparepartProblem(409, self::DELETE_BLOCKED);
                }
                $this->parts->delete($id);
            });
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1451) {
                throw new SparepartProblem(409, self::DELETE_BLOCKED);
            }
            throw $error;
        }
    }

    public static function canDelete(array $part): bool
    {
        return (int) $part['stok'] === 0 && !$part['has_mutations'] && !$part['has_sales'] && !$part['has_price_history'];
    }

    private static function identity(array $input, bool $create): array
    {
        $operationFields = $create ? ['harga_jual', 'request_key'] : ['version'];
        self::allowFields($input, [...array_keys(self::IDENTITY), ...$operationFields]);
        $data = [];
        $errors = [];
        foreach (self::IDENTITY as $field => [$limit, $label]) {
            $raw = $input[$field] ?? '';
            $value = is_string($raw) ? self::trim($raw) : '';
            if ($field === 'kode_sparepart') {
                $value = mb_strtoupper($value);
            }
            if (!is_string($raw) || mb_strlen($value) > $limit || preg_match('/\p{Cc}/u', $value) !== 0) {
                $errors[$field] = "Gunakan maksimal $limit karakter untuk $label tanpa karakter kontrol.";
            } elseif ($value === '' && $field !== 'kategori') {
                $errors[$field] = "Masukkan $label.";
            }
            $data[$field] = $value === '' ? null : $value;
        }
        if ($create) {
            $data['harga_jual'] = self::price($input['harga_jual'] ?? null);
            if ($data['harga_jual'] === null) {
                $errors['harga_jual'] = 'Masukkan harga jual awal antara Rp0 dan Rp9.999.999.999.999.';
            }
        }
        if ($errors !== []) {
            throw new SparepartProblem(422, 'Periksa kembali data suku cadang.', $errors);
        }
        return $data;
    }

    private static function price(mixed $value): ?string
    {
        if ((!is_string($value) && !is_int($value))
            || !preg_match('/\A0*([0-9]{1,13})(?:\.([0-9]{1,2}))?\z/', (string) $value, $matches)) {
            return null;
        }
        $amount = (int) $matches[1] + (int) (($matches[2][0] ?? '0') >= '5');
        return $amount <= self::MAX_RUPIAH ? $amount . '.00' : null;
    }

    private static function allowFields(array $input, array $allowed): void
    {
        if (array_diff_key($input, array_flip($allowed)) !== []) {
            throw new SparepartProblem(422, 'Permintaan memuat atribut yang tidak dapat diubah melalui master suku cadang.');
        }
    }

    private static function text(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? $input[$key] : '';
    }

    private static function trim(string $value): string
    {
        return preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $value) ?? '';
    }

    private function saveCode(string $code, int $exceptId, callable $save): mixed
    {
        try {
            if (!$this->parts->hasLegacyCode($code, $exceptId)) {
                return $save();
            }
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                throw $error;
            }
        }
        throw new SparepartProblem(422, 'Periksa kembali data suku cadang.', [
            'kode_sparepart' => 'Kode suku cadang sudah digunakan.',
        ]);
    }

    private function find(int $id, bool $lock = false): array
    {
        return $this->parts->find($id, $lock) ?? throw new SparepartProblem(404, 'Suku cadang sudah tidak tersedia.');
    }

    private function requireCurrent(int $id, mixed $version): array
    {
        $part = $this->find($id, true);
        if (!is_string($version) || !hash_equals(self::version($part), $version)) {
            throw new SparepartProblem(409, 'Data suku cadang telah berubah. Buka kembali tindakan untuk memuat data terbaru.');
        }
        return $part;
    }

    private static function version(array $part): string
    {
        return hash('sha256', json_encode($part, JSON_THROW_ON_ERROR));
    }

    private function transaction(callable $operation, bool $readOnly = false): mixed
    {
        if ($readOnly) {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        }
        $this->pdo->beginTransaction();
        try {
            $result = $operation();
            $this->pdo->commit();
            return $result;
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }
}
