<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\ServiceHistoryRepository;
use App\Repositories\TransactionRepository;
use Closure;
use DateTimeImmutable;
use PDO;
use Throwable;

final class ServiceHistoryService
{
    public const PAGE_SIZE = 10;

    private readonly ServiceHistoryRepository $history;
    private readonly PaymentService $payments;
    private readonly ServiceScheduleService $schedules;

    public function __construct(private readonly PDO $pdo)
    {
        $this->history = new ServiceHistoryRepository($pdo);
        $this->payments = new PaymentService($pdo);
        $this->schedules = new ServiceScheduleService($pdo);
    }

    public function listing(array $input): array
    {
        $filter = ['q' => TransactionInput::text($input['q'] ?? '', 'q', 100),
            'page' => TransactionInput::positiveInt($input['page'] ?? 1, 'page')];
        foreach (['dari', 'sampai'] as $field) {
            if (isset($input[$field]) && $input[$field] !== '') {
                $filter[$field] = TransactionInput::date($input[$field], $field);
            }
        }
        if (isset($filter['dari'], $filter['sampai']) && $filter['dari'] > $filter['sampai']) {
            throw TransactionInput::invalid('sampai', 'Tanggal akhir harus sama atau setelah tanggal mulai.');
        }
        if (isset($input['id_kendaraan']) && $input['id_kendaraan'] !== '') {
            $filter['id_kendaraan'] = TransactionInput::positiveInt($input['id_kendaraan'], 'id_kendaraan');
        }

        return $this->read(function () use ($filter): array {
            $month = new DateTimeImmutable('first day of this month midnight');
            $summary = $this->history->summary($month->format('Y-m-d'), $month->modify('+1 month')->format('Y-m-d'));
            $listing = $this->history->page($filter, self::PAGE_SIZE, (int) $summary['selesai']);
            $previews = [];
            foreach ($this->history->itemPreviews(array_column($listing['rows'], 'id_transaksi')) as $item) {
                $id = $item['id_transaksi'];
                $previews[$id]['names'][] = $item['nama_item'];
                $previews[$id]['count'] = (int) $item['jumlah'];
            }
            $listing['rows'] = $this->payments->forListing($listing['rows']);
            $vehicle = isset($filter['id_kendaraan']) ? $this->history->vehicle($filter['id_kendaraan']) : null;
            return $listing + compact('summary', 'filter', 'previews', 'vehicle');
        });
    }

    public function detail(int $id): array
    {
        return $this->read(function () use ($id): array {
            $header = $this->completedService($id);
            $items = (new TransactionRepository($this->pdo))->details($id);
            $payment = $this->payments->presentation($header);
            $schedule = $this->schedules->forTransaction($id);
            return compact('header', 'items', 'payment', 'schedule');
        });
    }

    /** Completed service, current ownership and existing schedules in one read snapshot. */
    public function schedulingContext(int $id): array
    {
        return $this->read(function () use ($id): array {
            $header = $this->completedService($id);
            $fields = ['id_transaksi', 'id_kendaraan', 'tanggal_selesai', 'id_pelanggan', 'nama_pelanggan', 'no_polisi',
                'pelanggan_historis_aktif', 'kendaraan_aktif', 'id_pemilik_sekarang', 'nama_pemilik_sekarang', 'pemilik_sekarang_aktif'];
            return array_intersect_key($header, array_flip($fields)) + [
                'jadwal' => $this->schedules->forHistoryContext($id, (int) $header['id_kendaraan']),
            ];
        });
    }

    private function completedService(int $id): array
    {
        return $this->history->completedService($id) ?? throw new TransactionProblem(404, 'Riwayat servis tidak ditemukan.');
    }

    private function read(Closure $operation): array
    {
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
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
}
