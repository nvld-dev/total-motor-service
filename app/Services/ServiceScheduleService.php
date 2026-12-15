<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\LicensePlate;
use App\Repositories\CustomerRepository;
use App\Repositories\ServiceScheduleRepository;
use App\Repositories\VehicleRepository;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PDO;

final class ServiceScheduleService
{
    private const TIMEZONE = 'Asia/Jakarta';

    private readonly ServiceScheduleRepository $schedules;

    public function __construct(private readonly PDO $pdo)
    {
        $this->schedules = new ServiceScheduleRepository($pdo);
    }

    public static function interval(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        return $value === null || $value === '' ? null : TransactionInput::positiveInt($value, 'interval_bulan');
    }

    /** Lock the historical customer, then the vehicle, before completion locks stock. */
    public function lockForCompletion(array $header): int
    {
        $this->requireTransaction();
        if ($header['jenis'] !== 'servis') {
            throw TransactionInput::invalid('interval_bulan', 'Jadwal hanya tersedia untuk transaksi servis.');
        }
        $customer = (new CustomerRepository($this->pdo))->find($header['id_pelanggan'], true);
        $vehicle = (new VehicleRepository($this->pdo))->lock($header['id_kendaraan']);
        if ($vehicle === null || (int) $vehicle['id_pelanggan'] !== $header['id_pelanggan']) {
            throw TransactionInput::invalid('interval_bulan', 'Pemilik kendaraan sudah berubah. Kosongkan interval untuk menyelesaikan servis.');
        }
        if (!(bool) $vehicle['is_active'] || !(bool) ($customer['is_active'] ?? false)) {
            throw TransactionInput::invalid('interval_bulan', 'Jadwal memerlukan kendaraan dan pemilik aktif. Kosongkan interval untuk menyelesaikan servis.');
        }
        return $header['id_kendaraan'];
    }

    /** The completion caller holds the vehicle lock and has saved the same completion timestamp. */
    public function createForCompletion(int $transaction, int $vehicle, int $interval, DateTimeImmutable $completedAt): array
    {
        $this->requireTransaction();
        $target = self::nextDate($completedAt, $interval);
        $this->schedules->transitionActive($vehicle, 'digantikan');
        $id = $this->schedules->insert($transaction, $vehicle, $interval, $completedAt->format('Y-m-d H:i:s'), $target);
        return ['id_jadwal' => $id, 'id_transaksi' => $transaction, 'interval_bulan' => $interval,
            'tanggal_servis_berikutnya' => $target, 'status' => 'aktif'];
    }

    public static function nextDate(DateTimeImmutable $completedAt, int $interval): string
    {
        $interval = TransactionInput::positiveInt($interval, 'interval_bulan');
        $date = $completedAt->setTimezone(new DateTimeZone(self::TIMEZONE));
        $monthIndex = (int) $date->format('Y') * 12 + (int) $date->format('n') - 1 + $interval;
        $year = intdiv($monthIndex, 12);
        if ($year > 9999) {
            throw TransactionInput::invalid('interval_bulan', 'Interval menghasilkan tanggal di luar rentang penyimpanan.');
        }
        $first = $date->setDate($year, $monthIndex % 12 + 1, 1);
        return $first->format('Y-m-') . sprintf('%02d', min((int) $date->format('j'), (int) $first->format('t')));
    }

    public function forTransaction(int $transaction): ?array
    {
        return $this->schedules->forTransaction($transaction);
    }

    public function forHistoryContext(int $transaction, int $vehicle): array
    {
        return $this->schedules->forHistoryContext($transaction, $vehicle);
    }

    /** Called by the ownership transfer while it holds the vehicle lock. */
    public function deactivateForTransfer(int $vehicle): void
    {
        $this->requireTransaction();
        $this->schedules->transitionActive($vehicle, 'nonaktif');
    }

    /** Active, eligible schedules from H-7 WIB through all overdue dates, optionally restricted by schedule ID. */
    public function eligibleReminders(?DateTimeImmutable $now = null, int|array|null $scheduleId = null): array
    {
        $eligible = [];
        foreach ($this->eligibleCandidates($now, $scheduleId) as $schedule) {
            $schedule['no_polisi'] = LicensePlate::format($schedule['no_polisi']);
            $schedule['no_polisi_historis'] = LicensePlate::format($schedule['no_polisi_historis']);
            $eligible[] = $schedule;
        }
        return $eligible;
    }

    public function eligibleReminderPreviews(DateTimeImmutable $now): iterable
    {
        foreach ($this->eligibleCandidates($now, preview: true) as $schedule) {
            unset($schedule['no_whatsapp']);
            yield $schedule;
        }
    }

    private function eligibleCandidates(?DateTimeImmutable $now, int|array|null $scheduleId = null, bool $preview = false): iterable
    {
        $zone = new DateTimeZone(self::TIMEZONE);
        $through = ($now ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->modify('+7 days')->format('Y-m-d');
        foreach ($this->schedules->reminderCandidates($through, $scheduleId, $preview) as $schedule) {
            $phone = CustomerService::normalizeWhatsApp($schedule['no_whatsapp']);
            if ($phone !== null) {
                $schedule['no_whatsapp'] = $phone;
                yield $schedule;
            }
        }
    }

    private function requireTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new LogicException('Perubahan jadwal memerlukan transaksi database dari pemanggil.');
        }
    }
}
