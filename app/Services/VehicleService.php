<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\LicensePlate;
use App\Repositories\CustomerRepository;
use App\Repositories\VehicleRepository;
use PDO;
use PDOException;

final class VehicleService
{
    private const PAGE_SIZE = 10;
    private const OWNER_LIMIT = 20;
    private const DELETE_BLOCKED = 'Kendaraan memiliki riwayat transaksi. Gunakan status Nonaktif untuk mempertahankan riwayat.';
    private const VERSION_FIELDS = ['id_kendaraan', 'id_pelanggan', 'no_polisi', 'merek', 'model', 'tahun', 'is_active'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly VehicleRepository $vehicles,
        private readonly CustomerRepository $customers,
    ) {
    }

    public function listing(array $query): array
    {
        $search = mb_substr(self::oneLine($query['q'] ?? null), 0, 100, 'UTF-8');
        $plate = LicensePlate::canonical($search);
        $status = $query['status'] ?? '';
        $status = in_array($status, ['aktif', 'nonaktif'], true) ? $status : '';
        $requestedPage = CustomerService::positiveId($query['page'] ?? null) ?? 1;

        return $this->transaction(function () use ($search, $plate, $status, $requestedPage): array {
            $summary = $this->vehicles->summary();
            $count = $search === '' && $status === '' ? (int) $summary['total'] : $this->vehicles->count($search, $plate, $status);
            $lastPage = max(1, (int) ceil($count / self::PAGE_SIZE));
            $page = min($requestedPage, $lastPage);
            $offset = ($page - 1) * self::PAGE_SIZE;
            $vehicles = $this->vehicles->page($search, $plate, $status, self::PAGE_SIZE, $offset);
            foreach ($vehicles as &$vehicle) {
                $vehicle['no_polisi'] = LicensePlate::format($vehicle['no_polisi']);
            }
            unset($vehicle);
            return compact('summary', 'count', 'lastPage', 'page', 'offset', 'vehicles', 'search', 'status');
        }, true);
    }

    public function detail(int $id): array
    {
        return $this->transaction(function () use ($id): array {
            $vehicle = $this->vehicles->find($id) ?? throw new VehicleProblem(404, 'Kendaraan sudah tidak tersedia.');
            $version = self::version($vehicle);
            $vehicle['no_polisi'] = LicensePlate::format($vehicle['no_polisi']);
            $history = $this->vehicles->history($id);
            return $vehicle + [
                'history' => $history,
                'schedules' => $this->vehicles->activeSchedules($id),
                'can_delete' => (int) $history['transactions'] === 0,
                'delete_reason' => self::DELETE_BLOCKED,
                'version' => $version,
            ];
        }, true);
    }

    public function ownerOptions(array $query): array
    {
        [$search, $phone] = CustomerService::searchTerms(is_string($query['q'] ?? null) ? $query['q'] : '');
        $exclude = CustomerService::positiveId($query['exclude'] ?? null) ?? 0;
        $rows = $this->customers->activeOptions($search, $phone, $exclude, self::OWNER_LIMIT + 1);
        return ['owners' => array_slice($rows, 0, self::OWNER_LIMIT), 'more' => count($rows) > self::OWNER_LIMIT];
    }

    public function create(array $input): int
    {
        $data = self::validate($input);
        return $this->writePlate(function () use ($input, $data): int {
            $owner = $this->lockActiveOwner($input['id_pelanggan'] ?? null);
            $this->requireUniquePlate($data['no_polisi']);
            return $this->vehicles->insert($owner, $data);
        });
    }

    public function update(int $id, array $input): void
    {
        $data = self::validate($input);
        $this->writePlate(function () use ($id, $input, $data): void {
            $this->checkVersion($this->lockVehicle($id), $input['version'] ?? null);
            $this->requireUniquePlate($data['no_polisi'], $id);
            $this->vehicles->update($id, $data);
        });
    }

    public function transfer(int $id, array $input): void
    {
        $this->transaction(function () use ($id, $input): void {
            // Kunci pelanggan tujuan sebelum kendaraan. Perubahan status pelanggan memakai kunci yang sama.
            $owner = $this->lockActiveOwner($input['id_pelanggan'] ?? null);
            $vehicle = $this->lockVehicle($id);
            $this->checkVersion($vehicle, $input['version'] ?? null);
            if ((int) $vehicle['id_pelanggan'] === $owner) {
                throw self::ownerProblem('Pilih pemilik baru yang berbeda dari pemilik saat ini.');
            }
            $this->vehicles->setOwner($id, $owner);
            (new ServiceScheduleService($this->pdo))->deactivateForTransfer($id);
        });
    }

    public function changeStatus(int $id, array $input): void
    {
        if (!is_bool($input['active'] ?? null)) {
            throw new VehicleProblem(422, 'Pilih status kendaraan yang valid.');
        }
        $this->transaction(function () use ($id, $input): void {
            $vehicle = $this->lockVehicle($id);
            if ((bool) $vehicle['is_active'] === $input['active']) {
                return;
            }
            $this->checkVersion($vehicle, $input['version'] ?? null);
            $this->vehicles->setActive($id, $input['active']);
        });
    }

    public function delete(int $id, array $input): void
    {
        if (($input['confirmed'] ?? null) !== true) {
            throw new VehicleProblem(422, 'Konfirmasi penghapusan kendaraan terlebih dahulu.');
        }
        $this->transaction(function () use ($id, $input): void {
            $this->checkVersion($this->lockVehicle($id), $input['version'] ?? null);
            if ($this->vehicles->hasTransactions($id)) {
                throw new VehicleProblem(409, self::DELETE_BLOCKED);
            }
            $this->vehicles->delete($id);
        });
    }

    public static function maximumYear(): int
    {
        return min(2155, (int) date('Y') + 1);
    }

    private static function validate(array $input): array
    {
        $plate = $input['no_polisi'] ?? null;
        $data = ['no_polisi' => LicensePlate::format(is_string($plate) ? $plate : '')];
        $errors = [];
        if ($data['no_polisi'] === '') {
            $errors['no_polisi'] = 'Masukkan nomor polisi.';
        } elseif (!LicensePlate::isValid($data['no_polisi'])) {
            $errors['no_polisi'] = 'Gunakan maksimal ' . LicensePlate::MAX_LENGTH . ' karakter tanpa karakter kontrol.';
        }
        foreach ([
            'merek' => 'merek kendaraan',
            'model' => 'model kendaraan',
        ] as $field => $label) {
            $data[$field] = self::oneLine($input[$field] ?? null);
            if ($data[$field] === '') {
                $errors[$field] = 'Masukkan ' . $label . '.';
            } elseif (mb_strlen($data[$field], 'UTF-8') > 50 || preg_match('/\p{C}/u', $data[$field]) !== 0) {
                $errors[$field] = 'Gunakan maksimal 50 karakter tanpa karakter kontrol.';
            }
        }
        $raw = $input['tahun'] ?? '';
        $year = is_int($raw) || is_string($raw) ? trim((string) $raw) : null;
        $maxYear = self::maximumYear();
        if ($year !== '' && ($year === null || !preg_match('/\A[0-9]{4}\z/', $year) || (int) $year < 1901 || (int) $year > $maxYear)) {
            $errors['tahun'] = "Masukkan tahun antara 1901 dan $maxYear.";
        }
        if ($errors !== []) {
            throw new VehicleProblem(422, 'Periksa kembali data kendaraan.', $errors);
        }
        $data['tahun'] = $year === '' ? null : (int) $year;
        return $data;
    }

    private static function oneLine(mixed $value): string
    {
        return is_string($value) ? trim(preg_replace('/[\p{Z}\x09-\x0D\x{0085}]+/u', ' ', $value) ?? '', ' ') : '';
    }

    private function lockActiveOwner(mixed $value): int
    {
        $id = CustomerService::positiveId($value);
        if ($id === null) {
            throw self::ownerProblem('Pilih pelanggan aktif sebagai pemilik.');
        }
        $owner = $this->customers->find($id, true);
        if ($owner === null || !$owner['is_active']) {
            throw self::ownerProblem('Pelanggan tidak aktif atau sudah tidak tersedia. Pilih pelanggan lain.');
        }
        return $id;
    }

    private function lockVehicle(int $id): array
    {
        return $this->vehicles->lock($id) ?? throw new VehicleProblem(404, 'Kendaraan sudah tidak tersedia.');
    }

    private function requireUniquePlate(string $plate, int $except = 0): void
    {
        if ($this->vehicles->plateExists(LicensePlate::canonical($plate), $except)) {
            throw self::duplicatePlate();
        }
    }

    private static function ownerProblem(string $message): VehicleProblem
    {
        return new VehicleProblem(422, 'Periksa kembali pemilik kendaraan.', ['id_pelanggan' => $message]);
    }

    private static function duplicatePlate(): VehicleProblem
    {
        return new VehicleProblem(422, 'Periksa kembali data kendaraan.', ['no_polisi' => 'Nomor polisi sudah digunakan kendaraan lain.']);
    }

    private static function version(array $vehicle): string
    {
        $fields = array_map(static fn (string $field): mixed => $vehicle[$field], self::VERSION_FIELDS);
        return hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
    }

    private function checkVersion(array $vehicle, mixed $version): void
    {
        if (!is_string($version) || !hash_equals(self::version($vehicle), $version)) {
            throw new VehicleProblem(409, 'Data kendaraan telah berubah. Buka kembali tindakan untuk memuat data terbaru.');
        }
    }

    private function writePlate(callable $operation): mixed
    {
        // Ambil kunci sebelum membuka snapshot dan lepas setelah commit atau rollback.
        if (!$this->vehicles->acquirePlateWriteLock()) {
            throw new VehicleProblem(409, 'Nomor polisi sedang diperbarui. Buka kembali tindakan dan coba lagi.');
        }
        try {
            return $this->transaction($operation);
        } finally {
            $this->vehicles->releasePlateWriteLock();
        }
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
        } catch (PDOException $error) {
            throw match ((int) ($error->errorInfo[1] ?? 0)) {
                1062 => self::duplicatePlate(),
                1451 => new VehicleProblem(409, self::DELETE_BLOCKED),
                1205, 1213 => new VehicleProblem(409, 'Data sedang diperbarui. Buka kembali tindakan dan coba lagi.'),
                default => $error,
            };
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }
}
