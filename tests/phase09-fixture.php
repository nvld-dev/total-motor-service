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
    'reminder-clock' => (static function () use ($argv, $db, $fixture, $transaction): string {
        $id = $transaction((int) $argv[4])['id_transaksi'];
        $db->beginTransaction();
        try {
            // Place the completed HTTP fixture inside the live eligibility window, keeping ledger order.
            $shift = (int) $db->query('SELECT DATEDIFF(CURDATE(), DATE_SUB(CURDATE() + INTERVAL 7 DAY, INTERVAL 1 MONTH))')
                ->fetchColumn();
            $fixture->query('UPDATE transaksi SET tanggal = DATE_SUB(tanggal, INTERVAL ? DAY),
                tanggal_selesai = DATE_SUB(tanggal_selesai, INTERVAL ? DAY) WHERE id_transaksi = ?', [$shift, $shift, $id]);
            $fixture->query('UPDATE pembayaran SET tanggal = DATE_SUB(tanggal, INTERVAL ? DAY) WHERE id_transaksi = ?', [$shift, $id]);
            $fixture->query('UPDATE persediaan p JOIN transaksi_detail d USING (id_detail)
                SET p.tanggal = DATE_SUB(p.tanggal, INTERVAL ? DAY) WHERE d.id_transaksi = ?', [$shift, $id]);
            $fixture->query('UPDATE jadwal_servis j JOIN transaksi t USING (id_transaksi)
                SET j.tanggal_servis_berikutnya = DATE_ADD(DATE(t.tanggal_selesai), INTERVAL j.interval_bulan MONTH)
                WHERE id_transaksi = ?', [$id]);
            $target = $fixture->query('SELECT tanggal_servis_berikutnya FROM jadwal_servis WHERE id_transaksi = ?', [$id])->fetchColumn();
            $fixture->query("UPDATE idempotency_keys i JOIN transaksi t USING (id_transaksi)
                SET i.result = JSON_SET(i.result, '$.tanggal_selesai', CAST(t.tanggal_selesai AS CHAR),
                    '$.jadwal.tanggal_servis_berikutnya', ?)
                WHERE id_transaksi = ? AND operation = 'transaksi.selesai'", [$target, $id]);
            $db->commit();
            return $target;
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }
    })(),
    'reminder-audit-probe' => (static function () use ($argv, $db, $fixture, $transaction, $audit): array {
        $source = $transaction((int) $argv[4])['id_transaksi'];
        $other = $transaction((int) $argv[5])['id_transaksi'];
        $receipt = $fixture->query("SELECT id, result->>'$.id_pengingat' AS history FROM idempotency_keys
            WHERE operation = 'pengingat.konfirmasi' AND id_transaksi = ?", [$source])->fetch();
        if (!$receipt) {
            throw new RuntimeException('Tanda terima pengingat fixture tidak tersedia.');
        }
        $before = $audit();
        $db->beginTransaction();
        try {
            $db->exec('SAVEPOINT reminder_valid');
            $fixture->query("UPDATE riwayat_pengingat SET no_whatsapp = 'invalid', pesan = ' ',
                keterangan = REPEAT('é', 501), tanggal_kirim = NOW() + INTERVAL 1 DAY WHERE id_pengingat = ?", [$receipt['history']]);
            $invalid = $audit();
            $db->exec('ROLLBACK TO SAVEPOINT reminder_valid');
            $fixture->query('UPDATE riwayat_pengingat r JOIN jadwal_servis j USING (id_jadwal) JOIN transaksi t USING (id_transaksi)
                SET r.tanggal_kirim = DATE_SUB(t.tanggal_selesai, INTERVAL 1 SECOND) WHERE id_pengingat = ?', [$receipt['history']]);
            $early = $audit();
            $db->exec('ROLLBACK TO SAVEPOINT reminder_valid');
            $receipts = [];
            foreach ([
                "result = JSON_SET(result, '$.id_pengingat', CAST(? AS CHAR))" => $receipt['history'],
                "result = JSON_SET(result, '$.id_pengingat', CAST(? AS SIGNED))" => 2147483647,
                "result = JSON_SET(result, '$.id_jadwal', CAST(? AS SIGNED))" => 2147483647,
                "result = JSON_SET(result, '$.tanggal_kirim', ?)" => '2000-01-01 00:00:00',
                'id_transaksi = ?' => $other,
                'id_user = ?' => $fixture->other,
            ] as $change => $value) {
                $fixture->query("UPDATE idempotency_keys SET {$change} WHERE id = ?", [$value, $receipt['id']]);
                $receipts[] = $audit()['idempotency_reminder_receipt_mismatches'];
                $db->exec('ROLLBACK TO SAVEPOINT reminder_valid');
            }
            $fixture->query('INSERT INTO idempotency_keys (key_hash, operation, id_user, fingerprint, id_transaksi, result, created_at)
                SELECT ?, operation, id_user, fingerprint, id_transaksi, result, created_at FROM idempotency_keys WHERE id = ?',
                [random_bytes(32), $receipt['id']]);
            $duplicate = $audit();
            $db->exec('ROLLBACK TO SAVEPOINT reminder_valid');
            $db->exec('SET SESSION foreign_key_checks = 0');
            try {
                $fixture->query("INSERT INTO riwayat_pengingat (id_jadwal, id_user, no_whatsapp, pesan, tanggal_kirim)
                    SELECT -1, id_user, no_whatsapp, pesan, tanggal_kirim FROM riwayat_pengingat WHERE id_pengingat = ?
                    UNION ALL
                    SELECT id_jadwal, -1, no_whatsapp, pesan, tanggal_kirim FROM riwayat_pengingat WHERE id_pengingat = ?",
                    [$receipt['history'], $receipt['history']]);
                $orphans = $audit();
                $db->exec('ROLLBACK TO SAVEPOINT reminder_valid');
            } finally {
                $db->exec('SET SESSION foreign_key_checks = 1');
            }
        } finally {
            $db->rollBack();
        }
        return compact('before', 'invalid', 'early', 'receipts', 'duplicate', 'orphans') + ['after' => $audit()];
    })(),
    'rename-reminder-admin' => $fixture->query('UPDATE users SET nama = ? WHERE id_user = ?',
        [$argv[4], $fixture->user])->rowCount(),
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
