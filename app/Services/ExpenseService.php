<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Rupiah;
use App\Repositories\ExpenseRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

final class ExpenseService
{
    public const METHODS = ['tunai' => 'Tunai', 'transfer' => 'Transfer'];
    private const PAGE_SIZE = 10;
    private const FIELDS = ['tanggal', 'kategori', 'nama_pengeluaran', 'jumlah', 'metode', 'keterangan'];

    public function __construct(private readonly PDO $pdo, private readonly ExpenseRepository $repository)
    {
    }

    public function listing(array $input): array
    {
        $filters = [
            'q' => is_string($input['q'] ?? null) ? mb_substr(trim($input['q']), 0, 100) : '',
            'kategori' => is_string($input['kategori'] ?? null) ? mb_substr($input['kategori'], 0, 50) : '',
            'metode' => self::method($input['metode'] ?? null) ?? '',
            'awal' => self::filterDate($input['awal'] ?? ''),
            'akhir' => self::filterDate($input['akhir'] ?? ''),
        ];
        if ($filters['awal'] !== '' && $filters['akhir'] !== '' && $filters['awal'] > $filters['akhir']) {
            throw new ExpenseProblem(422, 'Tanggal akhir harus sama dengan atau sesudah tanggal mulai.');
        }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        return $this->transaction(function () use ($filters, $input): array {
            $month = new DateTimeImmutable('first day of this month midnight');
            $summary = $this->repository->summary(
                $month->format('Y-m-d H:i:s'), $month->modify('+1 month')->format('Y-m-d H:i:s'),
            );
            $categories = $this->repository->categories();
            $count = $this->repository->count($filters);
            $lastPage = max(1, intdiv($count + self::PAGE_SIZE - 1, self::PAGE_SIZE));
            $page = min($lastPage, CustomerService::positiveId($input['page'] ?? null) ?? 1);
            $offset = ($page - 1) * self::PAGE_SIZE;
            $records = $this->repository->page($filters, self::PAGE_SIZE, $offset);
            return compact('filters', 'summary', 'categories', 'count', 'lastPage', 'page', 'offset', 'records');
        });
    }

    public function detail(int $id): array
    {
        $record = $this->repository->find($id) ?? throw self::missing();
        return $record + ['version' => self::version($record)];
    }

    public function validate(array $input, bool $editing): array
    {
        if (array_diff(array_keys($input), [...self::FIELDS, ...($editing ? ['version'] : [])]) !== []) {
            throw new ExpenseProblem(422, 'Permintaan memuat atribut di luar formulir pengeluaran.');
        }
        $errors = [];
        $date = $input['tanggal'] ?? null;
        if (!self::validDate($date)) {
            $errors['tanggal'] = 'Gunakan tanggal yang valid sampai hari ini (WIB).';
        }
        $name = self::requiredText($input['nama_pengeluaran'] ?? null, 100);
        if ($name === null) {
            $errors['nama_pengeluaran'] = 'Isi nama pengeluaran dengan maksimal 100 karakter.';
        }
        $category = self::requiredText($input['kategori'] ?? null, 50);
        if ($category === null) {
            $errors['kategori'] = 'Isi kategori dengan maksimal 50 karakter.';
        }
        $amount = self::decimal($input['jumlah'] ?? null);
        if ($amount === null) {
            $errors['jumlah'] = self::amountError();
        }
        $method = self::method($input['metode'] ?? null);
        if ($method === null) {
            $errors['metode'] = 'Pilih Tunai atau Transfer.';
        }
        $note = $input['keterangan'] ?? '';
        if (!is_string($note) || !mb_check_encoding($note, 'UTF-8')
            || strlen($note) > 65535 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $note)) {
            $errors['keterangan'] = 'Gunakan teks yang valid dengan maksimal 65.535 byte.';
        }
        $version = $input['version'] ?? null;
        if ($editing && (!is_string($version) || !preg_match('/\A[a-f0-9]{64}\z/', $version))) {
            $errors['version'] = 'Buka kembali formulir untuk memuat versi pengeluaran terkini.';
        }
        if ($errors !== []) {
            throw new ExpenseProblem(422, 'Periksa kembali isian pengeluaran.', $errors);
        }
        return [
            'tanggal' => $date, 'kategori' => $category, 'nama_pengeluaran' => $name, 'jumlah' => $amount,
            'metode' => $method, 'keterangan' => trim($note) === '' ? null : trim($note), 'version' => $version,
        ];
    }

    public function save(?int $id, int $administrator, array $data): int
    {
        return $this->transaction(function () use ($id, $administrator, $data): int {
            if (!$this->repository->lockActiveAdministrator($administrator)) {
                throw new ExpenseProblem(401, 'Sesi administrator tidak aktif.');
            }
            $record = $id === null ? null : ($this->repository->lock($id) ?? throw self::missing());
            if ($record !== null && !hash_equals(self::version($record), $data['version'])) {
                throw new ExpenseProblem(409, 'Pengeluaran sudah berubah. Buka kembali formulir untuk memuat data terbaru.');
            }
            if ($data['jumlah'] !== ($record['jumlah'] ?? null)) {
                $amount = Rupiah::wholeDecimal($data['jumlah']);
                if ($amount === null || $amount === '0.00') {
                    throw new ExpenseProblem(422, 'Periksa kembali isian pengeluaran.', ['jumlah' => self::amountError()]);
                }
                $data['jumlah'] = $amount;
            }
            $date = $data['tanggal'];
            $sameDay = $record !== null && substr($record['tanggal'], 0, 10) === $date;
            if (!$sameDay && $date > date('Y-m-d')) {
                throw new ExpenseProblem(422, 'Periksa kembali isian pengeluaran.', [
                    'tanggal' => 'Gunakan tanggal sampai hari ini (WIB).',
                ]);
            }
            $data['tanggal'] = $sameDay ? $record['tanggal'] : $date . ' 00:00:00';
            if ($id === null) {
                return $this->repository->create($administrator, $data);
            }
            $this->repository->update($id, $data);
            return $id;
        });
    }

    private function transaction(callable $operation): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $operation();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private static function version(array $record): string
    {
        $values = [$record['id_pengeluaran'], $record['id_user']];
        foreach (self::FIELDS as $field) {
            $values[] = $record[$field];
        }
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    private static function decimal(mixed $value): ?string
    {
        if ((!is_string($value) && !is_int($value))
            || !preg_match('/\A0*([0-9]{1,13})(?:\.([0-9]{1,2}))?\z/', (string) $value, $parts)) {
            return null;
        }
        return $parts[1] . '.' . str_pad($parts[2] ?? '', 2, '0');
    }

    private static function amountError(): string
    {
        return 'Masukkan nominal positif setelah pembulatan, hingga Rp9.999.999.999.999 untuk nominal baru.';
    }

    private static function requiredText(mixed $value, int $limit): ?string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            return null;
        }
        $value = trim($value);
        return $value !== '' && mb_strlen($value) <= $limit ? $value : null;
    }

    private static function method(mixed $value): ?string
    {
        return is_string($value) && isset(self::METHODS[$value]) ? $value : null;
    }

    private static function validDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $value)
            && ($date = DateTimeImmutable::createFromFormat('!Y-m-d', $value)) !== false
            && $date->format('Y-m-d') === $value;
    }

    private static function filterDate(mixed $value): string
    {
        if ($value !== '' && !self::validDate($value)) {
            throw new ExpenseProblem(422, 'Gunakan tanggal filter yang valid.');
        }
        return $value;
    }

    private static function missing(): ExpenseProblem
    {
        return new ExpenseProblem(404, 'Pengeluaran tidak ditemukan.');
    }
}
