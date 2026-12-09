<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Rupiah;
use App\Repositories\ServiceItemRepository;
use PDO;
use PDOException;

final class ServiceItemService
{
    private const PAGE_SIZE = 10;
    private const DELETE_BLOCKED = 'Jasa servis masih digunakan pada transaksi. Gunakan status Nonaktif untuk mempertahankan riwayat.';

    public function __construct(private readonly PDO $pdo, private readonly ServiceItemRepository $items)
    {
    }

    public function listing(array $query): array
    {
        $search = mb_substr(self::normalizeName($query['q'] ?? null), 0, 100);
        $status = $query['status'] ?? '';
        $status = in_array($status, ['aktif', 'nonaktif'], true) ? $status : '';
        $requestedPage = CustomerService::positiveId($query['page'] ?? null) ?? 1;

        return $this->transaction(function () use ($search, $status, $requestedPage): array {
            $summary = $this->items->summary();
            $count = $this->items->count($search, $status);
            $lastPage = max(1, intdiv($count + self::PAGE_SIZE - 1, self::PAGE_SIZE));
            $page = min($requestedPage, $lastPage);
            $offset = ($page - 1) * self::PAGE_SIZE;
            $items = $this->items->page($search, $status, self::PAGE_SIZE, $offset);
            return compact('search', 'status', 'summary', 'count', 'lastPage', 'page', 'offset', 'items');
        }, true);
    }

    public function detail(int $id): array
    {
        return $this->transaction(function () use ($id): array {
            $item = $this->find($id);
            $transactions = $this->items->transactionCount($id);
            return $item + [
                'transactions' => $transactions,
                'can_delete' => $transactions === 0,
                'delete_reason' => self::DELETE_BLOCKED,
                'version' => self::version($item),
            ];
        }, true);
    }

    public function create(array $input): int
    {
        self::allowFields($input, ['nama_jasa', 'harga', 'request_key']);
        [$name, $price] = self::validate($input);
        return $this->items->insert($name, $price);
    }

    public function update(int $id, array $input): void
    {
        self::allowFields($input, ['nama_jasa', 'harga', 'version']);
        $this->transaction(function () use ($id, $input): void {
            $item = $this->requireCurrent($id, $input['version'] ?? null);
            [$name, $price] = self::validate($input, $item['harga']);
            $this->items->update($id, $name, $price);
        });
    }

    public function changeStatus(int $id, array $input): void
    {
        self::allowFields($input, ['active', 'version']);
        if (!is_bool($input['active'] ?? null)) {
            throw new ServiceItemProblem(422, 'Pilih status jasa servis yang valid.');
        }
        $this->transaction(function () use ($id, $input): void {
            $this->requireCurrent($id, $input['version'] ?? null);
            $this->items->setActive($id, $input['active']);
        });
    }

    public function delete(int $id, array $input): void
    {
        self::allowFields($input, ['confirmed', 'version']);
        if (($input['confirmed'] ?? null) !== true) {
            throw new ServiceItemProblem(422, 'Konfirmasi penghapusan jasa servis terlebih dahulu.');
        }
        try {
            $this->transaction(function () use ($id, $input): void {
                $this->requireCurrent($id, $input['version'] ?? null);
                // InnoDB serializes new FK references against this parent lock.
                if ($this->items->hasReferences($id)) {
                    throw new ServiceItemProblem(409, self::DELETE_BLOCKED);
                }
                $this->items->delete($id);
            });
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1451) {
                throw new ServiceItemProblem(409, self::DELETE_BLOCKED);
            }
            throw $error;
        }
    }

    private static function validate(array $input, ?string $storedPrice = null): array
    {
        $name = self::normalizeName($input['nama_jasa'] ?? null);
        $rawPrice = $input['harga'] ?? null;
        // A name-only edit can retain a legacy price with fractional rupiah.
        $price = $rawPrice !== null && $rawPrice === $storedPrice ? $storedPrice : Rupiah::wholeDecimal($rawPrice);
        $errors = [];
        if ($name === '') {
            $errors['nama_jasa'] = 'Masukkan nama jasa servis.';
        } elseif (mb_strlen($name) > 100 || preg_match('/\p{Cc}/u', $name) !== 0) {
            $errors['nama_jasa'] = 'Gunakan maksimal 100 karakter untuk nama jasa servis tanpa karakter kontrol.';
        }
        if ($price === null) {
            $errors['harga'] = 'Masukkan harga antara Rp0 dan Rp9.999.999.999.999 setelah pembulatan.';
        }
        if ($errors !== []) {
            throw new ServiceItemProblem(422, 'Periksa kembali data jasa servis.', $errors);
        }
        return [$name, $price];
    }

    private static function normalizeName(mixed $value): string
    {
        return is_string($value) ? trim(preg_replace('/[\p{Z}\t\r\n]+/u', ' ', $value) ?? '') : '';
    }

    private static function allowFields(array $input, array $allowed): void
    {
        if (array_diff_key($input, array_flip($allowed)) !== []) {
            throw new ServiceItemProblem(422, 'Permintaan memuat atribut yang tidak dapat diubah melalui master jasa servis.');
        }
    }

    private function find(int $id, bool $lock = false): array
    {
        return $this->items->find($id, $lock) ?? throw new ServiceItemProblem(404, 'Jasa servis sudah tidak tersedia.');
    }

    private function requireCurrent(int $id, mixed $version): array
    {
        $item = $this->find($id, true);
        if (!is_string($version) || !hash_equals(self::version($item), $version)) {
            throw new ServiceItemProblem(409, 'Data jasa servis telah berubah. Buka kembali tindakan untuk memuat data terbaru.');
        }
        return $item;
    }

    private static function version(array $item): string
    {
        return hash('sha256', json_encode($item, JSON_THROW_ON_ERROR));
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
