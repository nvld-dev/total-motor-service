<?php
declare(strict_types=1);

use App\Repositories\InventoryAuditRepository;
use App\Repositories\InventoryRepository;
use App\Repositories\TransactionAuditRepository;
use App\Services\ServiceHistoryService;
use App\Services\ServiceScheduleService;

if (PHP_SAPI !== 'cli' || !isset($fixture, $db)) {
    http_response_code(404);
    exit;
}

$audit = static fn (): array => (new TransactionAuditRepository($db))->discrepancies()
    + (new InventoryRepository($db))->allocationDiscrepancies()
    + (new InventoryAuditRepository($db))->discrepancies();

// Only the fixture owner's transaction, vehicle and schedule may be used in the probes.
$transaction = static function (int $id) use ($fixture): array {
    $row = $fixture->query('SELECT * FROM transaksi WHERE id_transaksi = ? AND id_user = ?', [$id, $fixture->user])->fetch();
    return $row ?: throw new RuntimeException('Transaksi probe bukan bagian dari fixture.');
};

$eligible = static function (string $at, int $source) use ($db): array {
    $rows = (new ServiceScheduleService($db))->eligibleReminders(new DateTimeImmutable($at));
    return array_values(array_filter($rows, static fn (array $row): bool => $row['id_transaksi'] === $source));
};

return match ($argv[3]) {
    'audit' => $audit(),
    'history' => (new ServiceHistoryService($db))->detail($transaction((int) $argv[4])['id_transaksi']),
    'batch' => $fixture->query('SELECT b.id_batch FROM batch_stok b JOIN persediaan p USING (id_persediaan)
        WHERE p.id_persediaan = ? AND p.id_user = ?', [(int) $argv[4], $fixture->user])->fetchColumn(),
    'reminder-probe' => (static function () use ($argv, $db, $fixture, $tag, $transaction, $eligible, $audit): array {
        $source = $transaction((int) $argv[4]);
        $at = $argv[5];
        $owner = $fixture->query('SELECT id_pelanggan FROM pelanggan WHERE id_pelanggan = ? AND nama_pelanggan LIKE ?',
            [(int) $argv[6], 'TRX-' . $tag . '-%'])->fetchColumn();
        if (!$owner || $owner === $source['id_pelanggan']) {
            throw new RuntimeException('Pemilik alternatif fixture tidak tersedia.');
        }

        $db->beginTransaction();
        try {
            $results = [];
            foreach (['digantikan', 'nonaktif', 'selesai', 'aktif'] as $status) {
                $fixture->query('UPDATE jadwal_servis SET status = ? WHERE id_transaksi = ?', [$status, $source['id_transaksi']]);
                $results[$status] = $eligible($at, $source['id_transaksi']);
            }
            $fixture->query('UPDATE kendaraan SET id_pelanggan = ? WHERE id_kendaraan = ?', [$owner, $source['id_kendaraan']]);
            $results['differentOwner'] = $eligible($at, $source['id_transaksi']);
            $results['ownerMismatchCount'] = $audit()['active_schedule_owner_mismatches'];
            return $results;
        } finally {
            $db->rollBack();
        }
    })(),
    'audit-probe' => (static function () use ($argv, $db, $fixture, $transaction, $audit): array {
        [$old, $active, $blank, $draft, $canceled, $retail] = array_map(
            static fn (string $id): int => $transaction((int) $id)['id_transaksi'], array_slice($argv, 4, 6),
        );
        $before = $audit();
        $db->beginTransaction();
        try {
            $insert = static fn (int $id, int $interval): PDOStatement => $fixture->query(
                "INSERT INTO jadwal_servis (id_transaksi, interval_bulan, tanggal_servis_berikutnya, status)
                VALUES (?, ?, '2028-02-29', 'nonaktif')", [$id, $interval],
            );
            $constraints = [];
            foreach (['unique' => [$old, 1], 'foreignKey' => [-1, 1], 'check' => [$blank, 0]] as $name => $args) {
                try {
                    $insert(...$args);
                    $constraints[$name] = 0;
                } catch (PDOException $error) {
                    $constraints[$name] = (int) $error->errorInfo[1];
                }
            }
            $db->exec('SAVEPOINT orphan_probe');
            $db->exec('SET SESSION foreign_key_checks = 0');
            try {
                $insert(-1, 1);
                $orphan = $audit();
            } finally {
                $db->exec('ROLLBACK TO SAVEPOINT orphan_probe');
                $db->exec('SET SESSION foreign_key_checks = 1');
            }
            $db->exec('SAVEPOINT calendar_probe');
            $fixture->query("UPDATE transaksi SET tanggal_selesai = '2028-01-31 12:00:00' WHERE id_transaksi = ?", [$old]);
            $fixture->query("UPDATE jadwal_servis SET tanggal_servis_berikutnya = '2028-02-29' WHERE id_transaksi = ?", [$old]);
            $fixture->query("UPDATE idempotency_keys SET result = JSON_SET(result,
                '$.tanggal_selesai', '2028-01-31 12:00:00', '$.jadwal.tanggal_servis_berikutnya', '2028-02-29')
                WHERE id_transaksi = ? AND operation = 'transaksi.selesai'", [$old]);
            $clamped = $audit();
            $db->exec('ROLLBACK TO SAVEPOINT calendar_probe');

            $fixture->query("UPDATE jadwal_servis SET status = 'aktif', tanggal_servis_berikutnya =
                DATE_ADD(tanggal_servis_berikutnya, INTERVAL 1 DAY) WHERE id_transaksi = ?", [$old]);
            $fixture->query('UPDATE jadwal_servis SET interval_bulan = 2147483647 WHERE id_transaksi = ?', [$active]);
            $calendar = $audit();

            foreach ([$draft, $canceled, $retail] as $id) {
                $insert($id, 1);
            }
            $sources = $audit();

            $fixture->query("UPDATE jadwal_servis SET status = 'digantikan', tanggal_servis_berikutnya =
                DATE_SUB(tanggal_servis_berikutnya, INTERVAL 1 DAY) WHERE id_transaksi = ?", [$old]);
            $fixture->query('UPDATE jadwal_servis SET interval_bulan = 1 WHERE id_transaksi = ?', [$active]);
            $receiptsBefore = $audit();
            $fixture->query("UPDATE idempotency_keys SET result = JSON_SET(result, '$.jadwal.id_jadwal', -1)
                WHERE id_transaksi = ? AND operation = 'transaksi.selesai' AND id_user = ?", [$old, $fixture->user]);
            $fixture->query("UPDATE idempotency_keys SET operation = 'ditutup.transaksi.buat'
                WHERE id_transaksi = ? AND operation = 'transaksi.buat' AND id_user = ?", [$old, $fixture->user]);
            $idempotency = $audit();
        } finally {
            $db->rollBack();
        }
        return ['before' => $before, 'constraints' => $constraints, 'orphan' => $orphan, 'clamped' => $clamped, 'calendar' => $calendar,
            'sources' => $sources, 'receiptsBefore' => $receiptsBefore, 'idempotency' => $idempotency, 'after' => $audit()];
    })(),
    default => throw new RuntimeException('Operasi fixture integrasi Phase 09 tidak valid.'),
};
