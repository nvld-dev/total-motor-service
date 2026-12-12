<?php
declare(strict_types=1);

use App\Repositories\CustomerRepository;
use App\Repositories\TransactionAuditRepository;
use App\Repositories\VehicleRepository;
use App\Services\ServiceScheduleService;
use App\Services\TransactionService;
use App\Services\VehicleService;

if (PHP_SAPI !== 'cli' || !isset($fixture, $db)) {
    http_response_code(404);
    exit;
}

final class ScheduleProbeStatement extends PDOStatement
{
    protected function __construct(private readonly string $sql, private readonly bool $pause)
    {
    }

    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->queryString, $this->sql)) {
            if (!$this->pause) {
                throw new PDOException('Kegagalan jadwal fixture.');
            }
            fwrite(STDOUT, "LOCKED\n");
            fflush(STDOUT);
            if (trim((string) fgets(STDIN)) !== 'continue') {
                throw new RuntimeException('Worker jadwal dihentikan.');
            }
        }
        return parent::execute($params);
    }
}

$schedules = static fn (): array => $fixture->query('SELECT j.*, t.id_kendaraan FROM jadwal_servis j
    JOIN transaksi t USING (id_transaksi) WHERE t.id_user = ? ORDER BY j.id_jadwal', [$fixture->user])->fetchAll();

return match ($argv[3]) {
    'calendar' => array_map(static fn (array $test): string => ServiceScheduleService::nextDate(new DateTimeImmutable($test[0]), $test[1]), [
        ['2026-12-12 10:00:00 +07:00', 3], ['2027-01-31 10:00:00 +07:00', 1], ['2028-01-31 10:00:00 +07:00', 1],
        ['2026-08-31 10:00:00 +07:00', 6], ['2026-11-30 10:00:00 +07:00', 3], ['2028-02-29 10:00:00 +07:00', 12],
        ['2027-01-30 17:30:00Z', 1], ['2026-12-13 16:59:59Z', 1], ['2026-12-13 17:00:00Z', 1],
    ]),
    'rows' => $schedules(),
    'phone' => $fixture->query('UPDATE pelanggan SET no_whatsapp = ? WHERE id_pelanggan = ? AND nama_pelanggan LIKE ?',
        [$argv[5], (int) $argv[4], 'TRX-' . $tag . '-%'])->rowCount(),
    'eligible' => (static function () use ($db, $argv, $schedules): array {
        $ids = array_column($schedules(), 'id_jadwal');
        return array_values(array_filter((new ServiceScheduleService($db))->eligibleReminders(new DateTimeImmutable($argv[4])),
            static fn (array $row): bool => in_array($row['id_jadwal'], $ids, true)));
    })(),
    'audit' => array_intersect_key((new TransactionAuditRepository($db))->discrepancies(), array_flip([
        'invalid_schedule_sources', 'schedule_target_mismatches', 'vehicles_with_multiple_active_schedules', 'active_schedule_owner_mismatches',
    ])),
    'fault', 'fault-transfer', 'pause-completion', 'pause-transfer' => (static function () use ($argv, $db, $fixture): array {
        $input = json_decode((string) fgets(STDIN), true, 32, JSON_THROW_ON_ERROR);
        $sql = $argv[4] === 'insert' ? 'INSERT INTO jadwal_servis' : 'UPDATE jadwal_servis SET status';
        $pause = str_starts_with($argv[3], 'pause-');
        $transfer = str_ends_with($argv[3], '-transfer');
        $db->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ScheduleProbeStatement::class, [$sql, $pause]]);
        try {
            if ($transfer) {
                $vehicles = new VehicleService($db, new VehicleRepository($db), new CustomerRepository($db));
                $vehicles->transfer($input['id'], $input['payload']);
                return ['transferred' => true];
            }
            return (new TransactionService($db))->complete($fixture->user, $input['key'], $input['payload']);
        } catch (PDOException $error) {
            if ($pause || $error->getMessage() !== 'Kegagalan jadwal fixture.') {
                throw $error;
            }
            if ($transfer) {
                return ['rolledBack' => !$db->inTransaction()];
            }
            return ['rolledBack' => !$db->inTransaction(), 'keySaved' => $fixture->keySaved($input['key'])];
        }
    })(),
    default => throw new RuntimeException('Operasi fixture jadwal tidak valid.'),
};
