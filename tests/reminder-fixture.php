<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\CustomerRepository;
use App\Repositories\TransactionAuditRepository;
use App\Repositories\VehicleRepository;
use App\Services\CustomerService;
use App\Services\ReminderService;
use App\Services\ReminderWhatsAppService;
use App\Services\ServiceScheduleService;
use App\Services\TransactionProblem;
use App\Services\VehicleService;
use App\Services\WhatsAppClickToChat;

if (PHP_SAPI !== 'cli' || !isset($fixture, $db, $tag)) {
    http_response_code(404);
    exit;
}

final class ReminderSnapshotStatement extends PDOStatement
{
    protected function __construct(private readonly Closure $beforeEligibility)
    {
    }

    public function execute(?array $params = null): bool
    {
        if (str_contains($this->queryString, 'AND j.tanggal_servis_berikutnya <= ?')) {
            ($this->beforeEligibility)();
        }
        return parent::execute($params);
    }
}

final class ReminderWriteProbeStatement extends PDOStatement
{
    protected function __construct(private readonly string $prefix, private readonly bool $pause)
    {
    }

    public function execute(?array $params = null): bool
    {
        $matches = str_starts_with($this->queryString, $this->prefix);
        if ($matches && !$this->pause) {
            throw new PDOException('Kegagalan penulisan fixture pengingat.');
        }
        $result = parent::execute($params);
        if ($matches) {
            echo "LOCKED\n";
            fflush(STDOUT);
            fgets(STDIN);
        }
        return $result;
    }
}

$prefix = 'TRX-' . $tag . '-Reminder ';
$user = $fixture->user;
$service = new ReminderService($db);
$input = json_decode($argv[4] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
$pauses = [
    'phone' => 'UPDATE pelanggan SET no_whatsapp', 'transfer' => 'UPDATE kendaraan SET id_pelanggan',
    'replace' => 'UPDATE jadwal_servis SET status', 'customer-state' => 'UPDATE pelanggan SET is_active',
    'vehicle-state' => 'UPDATE kendaraan SET is_active', 'confirm' => 'INSERT INTO riwayat_pengingat',
];
if (($input['pause'] ?? false) && isset($pauses[$argv[3]])) {
    $db->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ReminderWriteProbeStatement::class, [$pauses[$argv[3]], true]]);
}
if ($input['announce'] ?? false) {
    echo "READY\n";
    fflush(STDOUT);
}
$now = isset($input['now']) ? new DateTimeImmutable($input['now']) : null;
$insert = static function (string $sql, array $parameters) use ($fixture, $db): int {
    $fixture->query($sql, $parameters);
    return (int) $db->lastInsertId();
};
$makeService = static function (string $key, int $customer, ?int $vehicle, ?string $plate, ?string $completed,
    string $status = 'selesai') use ($insert, $tag, $user): int {
    $created = '2000-01-01 00:00:00';
    return $insert("INSERT INTO transaksi (id_user, id_pelanggan, id_kendaraan, no_nota, jenis, tanggal, tanggal_selesai,
        nama_pelanggan, no_polisi, subtotal, total, status_transaksi, status_pembayaran, tanggal_batal, alasan_batal)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, 'lunas', ?, ?)", [
        $user, $customer, $vehicle, substr($tag, 0, 10) . '-R-' . $key, $vehicle === null ? 'retail' : 'servis',
        $created, $completed, 'Identitas Snapshot', $plate, $status,
        $status === 'batal' ? $created : null, $status === 'batal' ? 'Fixture' : null,
    ]);
};

return match ($argv[3]) {
    'setup' => (static function () use ($fixture, $db, $insert, $makeService, $prefix, $user, $tag): array {
        $db->beginTransaction();
        $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
        $cases = [
            'h8' => 8, 'h7' => 7, 'h1' => 1, 'today' => 0, 'overdue' => -1, 'old' => -4000,
            'replaced' => 0, 'inactive' => 0, 'finished' => 0, 'customerOff' => 0, 'vehicleOff' => 0,
            'differentOwner' => 0, 'invalidPhone' => 0, 'process' => 0, 'canceled' => 0, 'retail' => 0,
        ];
        for ($index = 1; $index <= 10; $index++) {
            $cases['page' . $index] = -2;
        }
        $digits = (string) (hexdec(substr($tag, 0, 4)) % 10000);
        $letters = chr(65 + hexdec(substr($tag, 4, 2)) % 26) . chr(65 + hexdec(substr($tag, 6, 2)) % 26);
        $basePlate = 'BM' . $digits . $letters;
        $otherOwner = $insert('INSERT INTO pelanggan (nama_pelanggan, no_whatsapp) VALUES (?, ?)',
            [$prefix . 'Pemilik Baru', '6281300000008']);
        $records = [];
        foreach ($cases as $key => $days) {
            $plate = $basePlate . chr(65 + count($records));
            $customer = $insert('INSERT INTO pelanggan (nama_pelanggan, no_whatsapp, is_active) VALUES (?, ?, ?)',
                [$prefix . $key, $key === 'invalidPhone' ? 'invalid' : '0812-0000-0001', (int) ($key !== 'customerOff')]);
            $vehicle = $key === 'retail' ? null : $insert('INSERT INTO kendaraan
                (id_pelanggan, no_polisi, merek, model, is_active) VALUES (?, ?, ?, ?, ?)',
                [$key === 'differentOwner' ? $otherOwner : $customer, $plate, 'Merek Fixture',
                    $key === 'today' ? 'Model %_!' : 'Model ' . $key, (int) ($key !== 'vehicleOff')]);
            $target = $today->modify(sprintf('%+d days', $days));
            $status = match ($key) {
                'process' => 'proses',
                'canceled' => 'batal',
                default => 'selesai',
            };
            $completed = $status === 'selesai' ? $target->modify('-1 month')->format('Y-m-d 10:00:00') : null;
            $transaction = $makeService($key, $customer, $vehicle, $vehicle === null ? null : $plate, $completed, $status);
            $scheduleStatus = match ($key) {
                'replaced' => 'digantikan',
                'inactive' => 'nonaktif',
                'finished' => 'selesai',
                default => 'aktif',
            };
            $id = $insert('INSERT INTO jadwal_servis (id_transaksi, interval_bulan, tanggal_servis_berikutnya, status)
                VALUES (?, 1, ?, ?)', [$transaction, $target->format('Y-m-d'), $scheduleStatus]);
            $records[$key] = compact('id', 'customer', 'vehicle', 'plate', 'transaction', 'completed');
        }
        $record = $records['today'];
        $lastCompleted = $today->modify('-1 day')->format('Y-m-d 12:00:00');
        $withoutInterval = $makeService('later', $record['customer'], $record['vehicle'], $record['plate'], $lastCompleted);
        $latest = [];
        foreach (['older', 'first-tie', 'last-tie'] as $entry) {
            $latest[$entry] = $insert('INSERT INTO riwayat_pengingat
                (id_jadwal, id_user, no_whatsapp, pesan, tanggal_kirim, keterangan) VALUES (?, ?, ?, ?, ?, ?)',
                [$record['id'], $user, '0812 0000 0000', 'Snapshot ' . $entry,
                    $today->modify($entry === 'older' ? '-3 days' : '-2 days')->format('Y-m-d 09:00:00'), 'Konfirmasi manual fixture']);
        }
        $db->commit();
        return compact('records', 'otherOwner', 'prefix', 'lastCompleted', 'withoutInterval', 'latest', 'user')
            + ['day' => $today->format('Y-m-d')];
    })(),
    'listing' => $service->listing($input['filter'] ?? [], $now),
    'eligible' => $service->eligibleReminder($input['id'], $now),
    'revoke-admin' => $fixture->query('UPDATE users SET is_active = 0 WHERE id_user = ?', [$user])->rowCount(),
    'name' => $fixture->query('UPDATE pelanggan SET nama_pelanggan = ? WHERE id_pelanggan = ? AND nama_pelanggan LIKE ?',
        [$prefix . $input['name'], $input['customer'], $prefix . '%'])->rowCount(),
    'phone' => (static function () use ($db, $fixture, $input, $prefix): int {
        $db->beginTransaction();
        $affected = $fixture->query('UPDATE pelanggan SET no_whatsapp = ?, nama_pelanggan = COALESCE(?, nama_pelanggan)
            WHERE id_pelanggan = ? AND nama_pelanggan LIKE ?',
            [$input['phone'], ($input['numberOnly'] ?? false) ? null : $prefix . 'Nama Terkini', $input['customer'], $prefix . '%'])->rowCount();
        $db->commit();
        return $affected;
    })(),
    'replace' => (static function () use ($db, $makeService, $input, $fixture, $user): array {
        $db->beginTransaction();
        $completed = new DateTimeImmutable($input['completed'], new DateTimeZone('Asia/Jakarta'));
        $schedules = new ServiceScheduleService($db);
        $transaction = $makeService('rep-' . dechex($input['id']), $input['customer'], $input['vehicle'], $input['plate'], $input['completed']);
        $vehicle = $schedules->lockForCompletion([
            'jenis' => 'servis', 'id_pelanggan' => $input['customer'], 'id_kendaraan' => $input['vehicle'],
        ]);
        $result = $schedules->createForCompletion($transaction, $vehicle, 1, $completed);
        $fixture->query('INSERT INTO riwayat_pengingat (id_jadwal, id_user, no_whatsapp, pesan, tanggal_kirim)
            VALUES (?, ?, ?, ?, NOW())', [$result['id_jadwal'], $user, '6281300000007', 'Snapshot jadwal pengganti']);
        $db->commit();
        return $result;
    })(),
    'transfer' => (static function () use ($db, $input): array {
        $vehicles = new VehicleService($db, new VehicleRepository($db), new CustomerRepository($db));
        $vehicle = $vehicles->detail($input['vehicle']);
        $vehicles->transfer($input['vehicle'], ['id_pelanggan' => $input['owner'], 'version' => $vehicle['version']]);
        if (!($input['keepActive'] ?? false)) {
            $vehicle = $vehicles->detail($input['vehicle']);
            $vehicles->changeStatus($input['vehicle'], ['active' => false, 'version' => $vehicle['version']]);
        }
        return $vehicles->detail($input['vehicle']);
    })(),
    'customer-state' => (static function () use ($db, $input): void {
        $customers = new CustomerService($db, new CustomerRepository($db));
        $current = $customers->detail($input['customer']);
        $customers->changeStatus($input['customer'], ['active' => $input['active'], 'version' => $current['version']]);
    })(),
    'vehicle-state' => (static function () use ($db, $input): void {
        $vehicles = new VehicleService($db, new VehicleRepository($db), new CustomerRepository($db));
        $current = $vehicles->detail($input['vehicle']);
        $vehicles->changeStatus($input['vehicle'], ['active' => $input['active'], 'version' => $current['version']]);
    })(),
    'wib' => $db->query('SELECT NOW()')->fetchColumn(),
    'vehicle-identity' => (static function () use ($db, $input): void {
        $vehicles = new VehicleService($db, new VehicleRepository($db), new CustomerRepository($db));
        $current = $vehicles->detail($input['vehicle']);
        $vehicles->update($input['vehicle'], $input['fields'] + $current);
    })(),
    'confirm' => (static function () use ($db, $input, $user): array {
        $flow = new ReminderWhatsAppService($db, random_bytes(32));
        $payload = ['id_jadwal' => $input['id']];
        $preview = $flow->preview($user, $payload);
        $opened = $flow->open($user, $payload + ['konteks' => $preview['konteks']]);
        return $flow->confirm($user, $opened['kunci'], $payload + ['konteks' => $opened['konteks'], 'dikirim' => true]);
    })(),
    'audit-reminders' => array_filter((new TransactionAuditRepository($db))->discrepancies(),
        static fn (string $name): bool => str_contains($name, 'reminder'), ARRAY_FILTER_USE_KEY),
    'receipt' => (static function () use ($fixture, $input): array {
        $receipt = $fixture->query('SELECT operation, id_user, id_transaksi, fingerprint, result FROM idempotency_keys
            WHERE key_hash = ?', [hash('sha256', $input['key'], true)])->fetch();
        return [
            'operation' => $receipt['operation'], 'user' => $receipt['id_user'], 'transaction' => $receipt['id_transaksi'],
            'fingerprintMatches' => hash_equals($receipt['fingerprint'], hash('sha256', json_encode(
                [$input['id'], $input['context'], trim($input['note'])], JSON_THROW_ON_ERROR,
            ), true)),
            'result' => json_decode($receipt['result'], true, flags: JSON_THROW_ON_ERROR),
        ];
    })(),
    'expired-context' => (static function () use ($db, $input, $user): array {
        $flow = new ReminderWhatsAppService($db, random_bytes(32));
        $id = $input['id'];
        $preview = $flow->preview($user, ['id_jadwal' => $id]);
        $opened = $flow->open($user, ['id_jadwal' => $id, 'konteks' => $preview['konteks']]);
        // Sign the expired payload with the same fixture secret to exercise expiration independently of tampering.
        $sign = new ReflectionMethod($flow, 'signature');
        $statuses = [];
        foreach (['preview', 'konfirmasi'] as $phase) {
            $token = $sign->invoke($flow, $preview['pengingat'], $preview['pesan'], $user, time() - 1, $opened['kunci'], $phase);
            try {
                $payload = ['id_jadwal' => $id, 'konteks' => $token];
                if ($phase === 'preview') {
                    $flow->open($user, $payload);
                } else {
                    $flow->confirm($user, $opened['kunci'], $payload + ['dikirim' => true]);
                }
                throw new RuntimeException('Konteks kedaluwarsa seharusnya ditolak.');
            } catch (TransactionProblem $error) {
                $statuses[$phase] = $error->status;
            }
        }
        return $statuses;
    })(),
    'click-to-chat' => (static function () use ($input): array {
        try {
            return ['url' => WhatsAppClickToChat::url($input['phone'], str_repeat($input['message'], $input['repeats'] ?? 1))];
        } catch (TransactionProblem $error) {
            return ['status' => $error->status];
        }
    })(),
    'rollback-confirmation' => (static function () use ($db, $service, $input, $user): array {
        $flow = new ReminderWhatsAppService($db, random_bytes(32));
        $id = $input['id'];
        $preview = $flow->preview($user, ['id_jadwal' => $id]);
        $opened = $flow->open($user, ['id_jadwal' => $id, 'konteks' => $preview['konteks']]);
        $payload = ['id_jadwal' => $id, 'konteks' => $opened['konteks'], 'dikirim' => true];
        $counts = [];
        foreach (['INSERT INTO riwayat_pengingat', 'UPDATE idempotency_keys SET fingerprint'] as $sql) {
            $db->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ReminderWriteProbeStatement::class, [$sql, false]]);
            try {
                $flow->confirm($user, $opened['kunci'], $payload);
                throw new RuntimeException('Penulisan fixture seharusnya gagal.');
            } catch (PDOException $error) {
                if ($error->getMessage() !== 'Kegagalan penulisan fixture pengingat.') {
                    throw $error;
                }
            } finally {
                $db->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PDOStatement::class]);
            }
            $counts[] = [count($service->history($id)['rows']), $flow->recovery($user, $opened['kunci'], [])['status']];
        }
        return ['rollback' => $counts, 'result' => $flow->confirm($user, $opened['kunci'], $payload)];
    })(),
    'snapshot' => (static function () use ($db, $input, $user, $service): array {
        $writer = Database::connect(Database::settingsForLocalTools('test'));
        $beforeEligibility = static function () use ($writer, $input, $user): void {
            $writer->beginTransaction();
            $writer->prepare('UPDATE pelanggan SET no_whatsapp = ? WHERE id_pelanggan = ?')
                ->execute(['6281200000099', $input['customer']]);
            $writer->prepare('INSERT INTO riwayat_pengingat (id_jadwal, id_user, no_whatsapp, pesan, tanggal_kirim)
                VALUES (?, ?, ?, ?, ?)')
                ->execute([$input['id'], $user, '6281200000099', 'Snapshot commit bersamaan', $input['day'] . ' 09:00:00']);
            $writer->commit();
        };
        $db->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ReminderSnapshotStatement::class, [$beforeEligibility]]);
        $before = $service->detail($input['id']);
        $db->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PDOStatement::class]);
        return ['before' => $before, 'after' => $service->detail($input['id'])];
    })(),
    'cleanup' => (static function () use ($fixture, $user): void {
        $fixture->cleanup();
        $fixture->query('UPDATE users SET is_active = 1 WHERE id_user = ?', [$user]);
    })(),
    default => throw new RuntimeException('Operasi fixture pengingat tidak valid.'),
};
