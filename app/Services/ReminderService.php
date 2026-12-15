<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\LicensePlate;
use App\Repositories\ReminderRepository;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

final class ReminderService
{
    public const PAGE_SIZE = 10;

    private const EMPTY_HISTORY = ['jumlah' => 0, 'terakhir' => null];
    private const UPCOMING = 'akan_jatuh_tempo';
    private const TODAY = 'jatuh_tempo_hari_ini';
    private const OVERDUE = 'lewat_jatuh_tempo';

    private readonly ReminderRepository $reminders;
    private readonly ServiceScheduleService $schedules;

    public function __construct(private readonly PDO $pdo)
    {
        $this->reminders = new ReminderRepository($pdo);
        $this->schedules = new ServiceScheduleService($pdo);
    }

    public function listing(array $input, ?DateTimeImmutable $now = null): array
    {
        $input += ['q' => '', 'klasifikasi' => '', 'page' => 1];
        $search = TransactionInput::text($input['q'], 'q', 100);
        $classification = TransactionInput::choice($input['klasifikasi'],
            ['', self::UPCOMING, self::TODAY, self::OVERDUE], 'klasifikasi');
        $requestedPage = TransactionInput::positiveInt($input['page'], 'page');
        $today = self::today($now);
        $plate = LicensePlate::canonical($search);

        return $this->read(function () use ($search, $plate, $classification, $requestedPage, $today): array {
            $summary = [self::UPCOMING => 0, self::TODAY => 0, self::OVERDUE => 0];
            $date = $today->format('Y-m-d');
            $matches = [];
            // Count and filter the eligible previews in due date and schedule ID order.
            foreach ($this->schedules->eligibleReminderPreviews($today) as $schedule) {
                $category = self::classification($schedule['tanggal_servis_berikutnya'] <=> $date);
                $summary[$category]++;
                if (($classification === '' || $classification === $category) && self::matches($schedule, $search, $plate)) {
                    $matches[] = (int) $schedule['id_jadwal'];
                }
            }

            $count = count($matches);
            $pageSize = self::PAGE_SIZE;
            $lastPage = max(1, (int) ceil($count / $pageSize));
            $page = min($requestedPage, $lastPage);
            $offset = ($page - 1) * $pageSize;
            $ids = array_slice($matches, $offset, $pageSize);
            $summaries = $this->reminders->historySummaries($ids);
            $rows = [];
            foreach ($this->schedules->eligibleReminders($today, $ids) as $schedule) {
                $row = self::candidate($schedule, $today);
                $row['riwayat'] = $summaries[$row['id_jadwal']] ?? self::EMPTY_HISTORY;
                $rows[] = $row;
            }

            return compact('rows', 'summary', 'count', 'page', 'lastPage', 'pageSize', 'offset') + ['tanggal_acuan' => $date];
        });
    }

    public function detail(mixed $scheduleId, ?DateTimeImmutable $now = null): array
    {
        $id = TransactionInput::positiveInt($scheduleId, 'id_jadwal');
        $today = self::today($now);
        return $this->read(function () use ($id, $today): array {
            $schedule = $this->schedule($id);
            $schedule['no_polisi_historis'] = $schedule['no_polisi_historis'] === null
                ? null : LicensePlate::format($schedule['no_polisi_historis']);
            $schedule['no_polisi'] = $schedule['no_polisi'] === null ? null : LicensePlate::format($schedule['no_polisi']);
            $schedule['no_whatsapp'] = CustomerService::normalizeWhatsApp($schedule['no_whatsapp'] ?? '');
            return [
                'tanggal_acuan' => $today->format('Y-m-d'),
                'jadwal' => $schedule,
                'pengingat' => $this->eligibleReminder($id, $today),
                'riwayat' => $this->reminders->historySummaries([$id])[$id] ?? self::EMPTY_HISTORY,
            ];
        });
    }

    /** Read counts and the first eligible schedules on the caller's snapshot. */
    public function eligibleOverview(DateTimeImmutable $now, int $limit): array
    {
        $today = self::today($now);
        $date = $today->format('Y-m-d');
        $counts = [self::UPCOMING => 0, self::TODAY => 0, self::OVERDUE => 0];
        $rows = [];
        foreach ($this->schedules->eligibleReminderPreviews($today) as $schedule) {
            $target = $schedule['tanggal_servis_berikutnya'];
            $classification = self::classification($target <=> $date);
            $counts[$classification]++;
            if (count($rows) < $limit) {
                $schedule['id_jadwal'] = (int) $schedule['id_jadwal'];
                $schedule['no_polisi'] = LicensePlate::format($schedule['no_polisi']);
                $schedule['selisih_hari'] = self::daysUntil($today, $target);
                $schedule['klasifikasi'] = $classification;
                $rows[] = $schedule;
            }
        }
        return compact('counts', 'rows');
    }

    public function history(mixed $scheduleId): array
    {
        $id = TransactionInput::positiveInt($scheduleId, 'id_jadwal');
        return $this->read(function () use ($id): array {
            $this->schedule($id);
            return ['id_jadwal' => $id, 'rows' => $this->reminders->history($id)];
        });
    }

    /** Reads current eligibility and preview inputs with no history or side effects. */
    public function eligibleReminder(mixed $scheduleId, ?DateTimeImmutable $now = null): ?array
    {
        $id = TransactionInput::positiveInt($scheduleId, 'id_jadwal');
        $today = self::today($now);
        $row = $this->schedules->eligibleReminders($today, $id)[0] ?? null;
        return $row === null ? null : self::candidate($row, $today);
    }

    private function schedule(int $id): array
    {
        return $this->reminders->schedule($id) ?? throw new TransactionProblem(404, 'Jadwal servis tidak ditemukan.');
    }

    private static function today(?DateTimeImmutable $now): DateTimeImmutable
    {
        $zone = new DateTimeZone('Asia/Jakarta');
        return ($now ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->setTime(0, 0);
    }

    private static function matches(array $candidate, string $search, string $plate): bool
    {
        return $search === ''
            || mb_stripos($candidate['nama_pemilik_sekarang'], $search, 0, 'UTF-8') !== false
            || mb_stripos($candidate['merek'] . ' ' . $candidate['model'], $search, 0, 'UTF-8') !== false
            || ($plate !== '' && str_contains(LicensePlate::canonical($candidate['no_polisi']), $plate));
    }

    private static function candidate(array $row, DateTimeImmutable $today): array
    {
        $days = self::daysUntil($today, $row['tanggal_servis_berikutnya']);
        return [
            'id_jadwal' => (int) $row['id_jadwal'],
            'id_transaksi' => (int) $row['id_transaksi'],
            'id_pelanggan' => (int) $row['id_pelanggan'],
            'nama_pelanggan_historis' => $row['nama_pelanggan'],
            'no_polisi_historis' => $row['no_polisi_historis'],
            'id_pemilik_sekarang' => (int) $row['id_pemilik_sekarang'],
            'nama_pemilik_sekarang' => $row['nama_pemilik_sekarang'],
            'no_whatsapp' => $row['no_whatsapp'],
            'id_kendaraan' => (int) $row['id_kendaraan'],
            'no_polisi' => $row['no_polisi'],
            'merek' => $row['merek'],
            'model' => $row['model'],
            'tanggal_selesai' => $row['tanggal_selesai'],
            'tanggal_servis_terakhir' => $row['tanggal_servis_terakhir'],
            'interval_bulan' => (int) $row['interval_bulan'],
            'tanggal_servis_berikutnya' => $row['tanggal_servis_berikutnya'],
            'selisih_hari' => $days,
            'klasifikasi' => self::classification($days <=> 0),
            'status' => $row['status'],
        ];
    }

    private static function daysUntil(DateTimeImmutable $today, string $target): int
    {
        return (int) $today->diff(new DateTimeImmutable($target, $today->getTimezone()))->format('%r%a');
    }

    private static function classification(int $direction): string
    {
        return match ($direction) {
            1 => self::UPCOMING,
            0 => self::TODAY,
            -1 => self::OVERDUE,
        };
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
