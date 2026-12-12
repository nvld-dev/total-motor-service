<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\LicensePlate;
use App\Repositories\CustomerRepository;
use PDO;
use PDOException;

final class CustomerService
{
    private const PAGE_SIZE = 10;
    private const DELETE_BLOCKED = 'Pelanggan memiliki kendaraan atau riwayat transaksi. Gunakan status Nonaktif untuk mempertahankan riwayat.';

    public function __construct(private readonly PDO $pdo, private readonly CustomerRepository $customers)
    {
    }

    public function listing(array $query): array
    {
        [$search, $phone] = self::searchTerms(self::input($query, 'q'));
        $status = self::input($query, 'status');
        $status = in_array($status, ['aktif', 'nonaktif'], true) ? $status : '';
        $requestedPage = self::positiveId($query['page'] ?? null) ?? 1;

        return $this->transaction(function () use ($search, $phone, $status, $requestedPage): array {
            $summary = $this->customers->summary();
            $count = $search === '' && $status === '' ? (int) $summary['total'] : $this->customers->count($search, $phone, $status);
            $lastPage = max(1, (int) ceil($count / self::PAGE_SIZE));
            $page = min($requestedPage, $lastPage);
            $offset = ($page - 1) * self::PAGE_SIZE;
            $customers = $this->customers->page($search, $phone, $status, self::PAGE_SIZE, $offset);
            return compact('summary', 'count', 'lastPage', 'page', 'offset', 'customers', 'search', 'status');
        }, true);
    }

    public function detail(int $id): array
    {
        return $this->transaction(function () use ($id): array {
            $customer = $this->find($id);
            $vehicles = $this->customers->vehicles($id);
            foreach ($vehicles as &$vehicle) {
                $vehicle['no_polisi'] = LicensePlate::format($vehicle['no_polisi']);
            }
            unset($vehicle);
            $history = $this->customers->history($id);
            return $customer + [
                'vehicles' => $vehicles,
                'history' => $history,
                'can_delete' => $vehicles === [] && (int) $history['transactions'] === 0,
                'delete_reason' => self::DELETE_BLOCKED,
                'version' => self::version($customer),
            ];
        }, true);
    }

    public function create(array $input): int
    {
        return $this->customers->insert(self::validate($input));
    }

    public function update(int $id, array $input): void
    {
        $this->transaction(function () use ($id, $input): void {
            $this->requireCurrent($id, $input['version'] ?? null);
            $this->customers->update($id, self::validate($input));
        });
    }

    public function changeStatus(int $id, array $input): void
    {
        if (!is_bool($input['active'] ?? null)) {
            throw new CustomerProblem(422, 'Pilih status pelanggan yang valid.');
        }
        $this->transaction(function () use ($id, $input): void {
            $customer = $this->find($id, true);
            if ((bool) $customer['is_active'] === $input['active']) {
                return;
            }
            $this->checkVersion($customer, $input['version'] ?? null);
            $this->customers->setActive($id, $input['active']);
        });
    }

    public function delete(int $id, array $input): void
    {
        if (($input['confirmed'] ?? null) !== true) {
            throw new CustomerProblem(422, 'Konfirmasi penghapusan pelanggan terlebih dahulu.');
        }
        try {
            $this->transaction(function () use ($id, $input): void {
                $this->requireCurrent($id, $input['version'] ?? null);
                if ($this->customers->hasReferences($id)) {
                    throw new CustomerProblem(409, self::DELETE_BLOCKED);
                }
                $this->customers->delete($id);
            });
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1451) {
                throw new CustomerProblem(409, self::DELETE_BLOCKED);
            }
            throw $error;
        }
    }

    public static function positiveId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 1 && $value <= 2147483647 ? $value : null;
        }
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $value) || (int) $value > 2147483647) {
            return null;
        }
        return (int) $value;
    }

    public static function searchTerms(string $query): array
    {
        $search = self::oneLine($query) ?? '';
        $search = preg_match('/\A.{0,100}/us', $search, $matches) ? $matches[0] : '';
        $phone = self::phoneDigits($search);
        return [$search, preg_replace('/\A(?:0|62)(?=8)/', '', $phone ?? '') ?? ''];
    }

    private static function validate(array $input): array
    {
        $name = self::oneLine(self::input($input, 'nama_pelanggan'));
        $phone = self::oneLine(self::input($input, 'no_whatsapp'));
        $address = self::input($input, 'alamat');
        $address = trim(str_replace(["\r\n", "\r"], "\n", $address), " \n\t");
        $errors = [];

        if ($name === '') {
            $errors['nama_pelanggan'] = 'Masukkan nama pelanggan.';
        } elseif ($name === null || !preg_match('/\A[^\p{Cc}]{1,100}\z/u', $name)) {
            $errors['nama_pelanggan'] = 'Gunakan maksimal 100 karakter tanpa karakter kontrol.';
        }
        $normalizedPhone = self::normalizeWhatsApp($phone ?? '');
        if ($phone === '') {
            $errors['no_whatsapp'] = 'Masukkan nomor WhatsApp.';
        } elseif ($normalizedPhone === null) {
            $errors['no_whatsapp'] = 'Masukkan nomor seluler Indonesia yang valid dengan awalan 08, 62, atau +62.';
        }
        if ((isset($input['alamat']) && !is_string($input['alamat']))
            || strlen($address) > 65535 || preg_match('/(?![\n\t])\p{Cc}/u', $address) !== 0
        ) {
            $errors['alamat'] = 'Alamat memuat karakter yang tidak valid atau terlalu panjang.';
        }
        if ($errors !== []) {
            throw new CustomerProblem(422, 'Periksa kembali data pelanggan.', $errors);
        }
        return ['nama_pelanggan' => $name, 'no_whatsapp' => $normalizedPhone, 'alamat' => $address === '' ? null : $address];
    }

    public static function normalizeWhatsApp(string $phone): ?string
    {
        $digits = self::phoneDigits($phone);
        $normalized = $digits === null ? '' : (preg_replace('/\A0/', '62', $digits) ?? '');
        return preg_match('/\A628[1-9][0-9]{7,10}\z/', $normalized) ? $normalized : null;
    }

    private static function input(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? $input[$key] : '';
    }

    private static function oneLine(string $value): ?string
    {
        $value = preg_replace('/[\p{Z}\t\r\n]+/u', ' ', $value);
        return $value === null ? null : trim($value, ' ');
    }

    private static function phoneDigits(string $value): ?string
    {
        if (!preg_match('/\A(?:\+(?=62))?[0-9 ().-]+\z/', $value)) {
            return null;
        }
        return str_replace(['+', ' ', '(', ')', '.', '-'], '', $value);
    }

    private function find(int $id, bool $lock = false): array
    {
        return $this->customers->find($id, $lock) ?? throw new CustomerProblem(404, 'Pelanggan sudah tidak tersedia.');
    }

    private function requireCurrent(int $id, mixed $version): void
    {
        $this->checkVersion($this->find($id, true), $version);
    }

    private function checkVersion(array $customer, mixed $version): void
    {
        if (!is_string($version) || !hash_equals(self::version($customer), $version)) {
            throw new CustomerProblem(409, 'Data pelanggan telah berubah. Buka kembali tindakan untuk memuat data terbaru.');
        }
    }

    private static function version(array $customer): string
    {
        return hash('sha256', json_encode($customer, JSON_THROW_ON_ERROR));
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
