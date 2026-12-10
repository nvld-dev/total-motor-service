<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Rupiah;
use App\Repositories\PriceRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

final class PriceService
{
    private const PAGE_SIZE = 10;
    public const TYPES = ['beli' => 'Harga Beli', 'jual' => 'Harga Jual'];
    public const STATUSES = ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'];

    public function __construct(private readonly PDO $pdo, private readonly PriceRepository $repository)
    {
    }

    public function listing(bool $history, array $input): array
    {
        $filters = ['q' => self::text($input['q'] ?? null, 100)];
        if ($history) {
            $filters += [
                'jenis' => self::option($input['jenis'] ?? '', self::TYPES),
                'sku' => ($input['sku'] ?? '') === '' ? '' : $this->id($input['sku']),
                'awal' => self::filterDate($input['awal'] ?? ''),
                'akhir' => self::filterDate($input['akhir'] ?? ''),
            ];
            if ($filters['awal'] !== '' && $filters['akhir'] !== '' && $filters['awal'] > $filters['akhir']) {
                throw new PriceProblem(422, 'Tanggal akhir harus sama dengan atau sesudah tanggal mulai.');
            }
        } else {
            $filters += [
                'kategori' => self::text($input['kategori'] ?? null, 50),
                'status' => self::option($input['status'] ?? '', self::STATUSES),
            ];
        }

        return $this->snapshot(function () use ($history, $input, $filters): array {
            $month = new DateTimeImmutable('first day of this month midnight');
            $summary = $history ? [] : $this->repository->summary(
                $month->format('Y-m-d H:i:s'), $month->modify('+1 month')->format('Y-m-d H:i:s'),
            );
            $categories = $history ? [] : $this->repository->categories();
            $count = $this->repository->count($history, $filters);
            $lastPage = max(1, intdiv($count + self::PAGE_SIZE - 1, self::PAGE_SIZE));
            $page = min($lastPage, CustomerService::positiveId($input['page'] ?? null) ?? 1);
            $offset = ($page - 1) * self::PAGE_SIZE;
            $records = $this->repository->page($history, $filters, self::PAGE_SIZE, $offset);
            return compact('history', 'filters', 'summary', 'categories', 'count', 'lastPage', 'page', 'offset', 'records');
        });
    }

    public function detail(int $id, bool $edit): array
    {
        return $this->snapshot(function () use ($id, $edit): array {
            $part = $this->repository->part($id) ?? throw self::missing();
            if ($edit) {
                self::requireActive($part);
            }
            return $part + [
                'version' => self::version($part),
                'lastChange' => $edit ? null : $this->repository->latestChange($id),
            ];
        });
    }

    public function historyRecord(int $id): array
    {
        return $this->repository->historyRecord($id) ?? throw new PriceProblem(404, 'Riwayat harga tidak ditemukan.');
    }

    public function validate(array $input): array
    {
        if (array_diff(array_keys($input), ['version', 'harga_jual', 'keterangan', 'confirmed_cost']) !== []) {
            throw new PriceProblem(422, 'Permintaan hanya dapat mengubah harga jual.');
        }
        $version = $input['version'] ?? null;
        if (!is_string($version) || !preg_match('/\A[a-f0-9]{64}\z/', $version)) {
            throw new PriceProblem(422, 'Buka kembali formulir untuk memuat harga jual saat ini.');
        }
        $price = Rupiah::wholeDecimal($input['harga_jual'] ?? null);
        $note = $input['keterangan'] ?? '';
        $confirmedCost = $input['confirmed_cost'] ?? null;
        $errors = [];
        if ($price === null) {
            $errors['harga_jual'] = 'Masukkan harga jual antara Rp0 dan Rp9.999.999.999.999.';
        }
        if (!is_string($note) || mb_strlen(trim($note)) > 1000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $note)) {
            $errors['keterangan'] = 'Gunakan maksimal 1.000 karakter untuk keterangan.';
        }
        if ($confirmedCost !== null && (!is_string($confirmedCost) || !preg_match('/\A[0-9]{1,13}\.[0-9]{2}\z/', $confirmedCost))) {
            $errors['confirmed_cost'] = 'Buka kembali formulir untuk memeriksa harga beli terbaru.';
        }
        if ($errors !== []) {
            throw new PriceProblem(422, 'Periksa kembali isian harga jual.', $errors);
        }
        $note = trim($note);
        return ['version' => $version, 'price' => $price, 'note' => $note === '' ? null : $note, 'confirmedCost' => $confirmedCost];
    }

    public function update(int $id, int $user, array $data): ?int
    {
        $this->pdo->beginTransaction();
        try {
            // The sparepart row is also the first lock taken by receiving and FIFO.
            if (!$this->repository->lockPart($id)) {
                throw self::missing();
            }
            $part = $this->repository->part($id);
            self::requireActive($part);
            if (!hash_equals(self::version($part), $data['version'])) {
                throw new PriceProblem(409, 'Harga jual sudah berubah. Tutup dan buka kembali formulir untuk memuat harga terbaru.');
            }

            $historyId = null;
            $old = $part['harga_jual'];
            $new = $data['price'];
            $cost = $part['biaya_tersedia'];
            if ($new !== $old) {
                if ($cost !== null && (int) str_replace('.', '', $new) < (int) str_replace('.', '', $cost)
                    && $data['confirmedCost'] !== $cost) {
                    throw new PriceProblem(422, 'Konfirmasi harga di bawah harga beli terbaru.',
                        ['confirmed_cost' => 'Periksa harga beli terbaru (' . Rupiah::formatDecimal($cost) . ') sebelum melanjutkan.']);
                }
                $historyId = $this->repository->updateSale($id, $user, $old, $new, $data['note'], date('Y-m-d H:i:s'));
            }
            $this->pdo->commit();
            return $historyId;
        } catch (Throwable $error) {
            $this->rollback();
            throw $error;
        }
    }

    public function id(mixed $value): int
    {
        return CustomerService::positiveId($value) ?? throw new PriceProblem(400, 'ID tidak valid.');
    }

    private static function version(array $part): string
    {
        return hash('sha256', $part['id_sparepart'] . ':' . $part['harga_jual'] . ':' . $part['sale_revision']);
    }

    private static function missing(): PriceProblem
    {
        return new PriceProblem(404, 'Suku cadang tidak ditemukan.');
    }

    private static function requireActive(array $part): void
    {
        if (!$part['is_active']) {
            throw new PriceProblem(409, 'Harga jual hanya dapat diubah untuk suku cadang aktif.');
        }
    }

    private function rollback(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    private function snapshot(callable $read): array
    {
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $result = $read();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            $this->rollback();
            throw $error;
        }
    }

    private static function text(mixed $value, int $limit): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $limit) : '';
    }

    private static function option(mixed $value, array $choices): string
    {
        return is_string($value) && isset($choices[$value]) ? $value : '';
    }

    private static function filterDate(mixed $value): string
    {
        if ($value === '') {
            return '';
        }
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $value)
            || !($date = DateTimeImmutable::createFromFormat('!Y-m-d', $value)) || $date->format('Y-m-d') !== $value) {
            throw new PriceProblem(422, 'Gunakan tanggal yang valid.');
        }
        return $value;
    }
}
