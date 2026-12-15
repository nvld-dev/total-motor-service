<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\TransactionAuditRepository;
use App\Services\ReminderService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/transaction-fixture.php';
require __DIR__ . '/financial-reconciliation.php';
[$operation, $tag] = array_slice($argv, 1, 2) + ['', ''];
$settings = Database::settingsForLocalTools($config['environment']);
if ($config['environment'] !== 'test' || $settings['schema'] !== 'total_motor_service_2_test' || !preg_match('/\A[a-f0-9]{24}\z/', $tag)) {
    throw new RuntimeException('Fixture integrasi keuangan memerlukan skema uji dan tag acak.');
}
$pdo = Database::connect($settings);
$fixture = new TransactionFixture($pdo, $tag);
$args = json_decode((string) fgets(STDIN), true, 8, JSON_THROW_ON_ERROR);

try {
    $result = match ($operation) {
        'setup' => $fixture->financialMaster(),
        'checksum' => financialChecksums($pdo),
        'reconcile' => reconcileFinance($pdo, ...$args),
        'eligible' => (new ReminderService($pdo))->eligibleReminder(
            $args[0],
            new DateTimeImmutable($args[1], new DateTimeZone('Asia/Jakarta')),
        ),
        'cleanup' => (static function () use ($fixture): void {
            $fixture->query('DELETE FROM pengeluaran WHERE id_user IN (?, ?)', [$fixture->user, $fixture->other]);
            $fixture->cleanup();
        })(),
        'batches' => $fixture->query('SELECT b.jumlah_awal, b.jumlah_sisa, b.harga_modal
            FROM batch_stok b JOIN persediaan p USING (id_persediaan) WHERE p.id_user = ? AND p.id_sparepart = ?
            ORDER BY b.tanggal_masuk, b.id_batch', [$fixture->user, $args[0]])->fetchAll(PDO::FETCH_NUM),
        'clock' => (static function () use ($pdo, $fixture, $args): bool {
            // Lifecycle routes use the server clock. Move only timestamps on rows already created through those routes.
            $pdo->beginTransaction();
            try {
                foreach ($args['transactions'] ?? [] as [$id, $date, $finished, $cancelled]) {
                    $updated = $fixture->query('UPDATE transaksi SET tanggal = ?, tanggal_selesai = ?, tanggal_batal = ?
                        WHERE id_user = ? AND id_transaksi = ?', [$date, $finished, $cancelled, $fixture->user, $id]);
                    if ($updated->rowCount() !== 1) {
                        throw new RuntimeException('Tanggal transaksi fixture tidak berubah.');
                    }
                    $fixture->query('UPDATE jadwal_servis j JOIN transaksi t USING (id_transaksi)
                        SET j.tanggal_servis_berikutnya = DATE_ADD(DATE(t.tanggal_selesai), INTERVAL j.interval_bulan MONTH)
                        WHERE t.id_user = ? AND id_transaksi = ?', [$fixture->user, $id]);
                    $fixture->query("UPDATE idempotency_keys i JOIN jadwal_servis j USING (id_transaksi)
                        SET i.result = JSON_SET(i.result, '$.tanggal_selesai', ?,
                            '$.jadwal.tanggal_servis_berikutnya', CAST(j.tanggal_servis_berikutnya AS CHAR))
                        WHERE i.id_user = ? AND id_transaksi = ? AND i.operation = 'transaksi.selesai'",
                        [$finished, $fixture->user, $id]);
                }
                foreach (['payments' => ['pembayaran', 'id_pembayaran'], 'movements' => ['persediaan', 'id_persediaan']] as $group => [$table, $key]) {
                    foreach ($args[$group] ?? [] as [$id, $date]) {
                        $updated = $fixture->query("UPDATE $table SET tanggal = ? WHERE id_user = ? AND $key = ?", [$date, $fixture->user, $id]);
                        if ($updated->rowCount() !== 1) {
                            throw new RuntimeException('Tanggal kejadian fixture tidak berubah.');
                        }
                    }
                }
                $pdo->commit();
                return true;
            } finally {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        })(),
        'probe' => (static function () use ($pdo, $fixture, $args): array {
            [$service, $movement, $cancelled, $expense] = $args;
            $audit = new TransactionAuditRepository($pdo);
            $before = $audit->discrepancies();
            $pdo->beginTransaction();
            try {
                $fixture->query('UPDATE transaksi SET subtotal = subtotal + 1, total = total + 1, status_pembayaran = ?
                    WHERE id_transaksi = ? AND id_user = ?', ['belum_bayar', $service, $fixture->user]);
                $fixture->query('UPDATE pengeluaran SET nama_pengeluaran = ? WHERE id_pengeluaran = ? AND id_user = ?', [' ', $expense, $fixture->user]);
                $fixture->query('UPDATE persediaan SET tanggal = DATE_ADD(tanggal, INTERVAL 1 DAY)
                    WHERE id_persediaan = ? AND id_user = ?', [$movement, $fixture->user]);
                $fixture->query('UPDATE transaksi SET refund_disepakati = refund_disepakati - 1
                    WHERE id_transaksi = ? AND id_user = ?', [$cancelled, $fixture->user]);
                $bad = $audit->discrepancies();
            } finally {
                $pdo->rollBack();
            }
            return ['before' => $before, 'bad' => $bad, 'after' => $audit->discrepancies()];
        })(),
        default => throw new RuntimeException('Operasi fixture tidak dikenal.'),
    };
    echo json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . ' (' . basename($error->getFile()) . ':' . $error->getLine() . ')' . PHP_EOL);
    exit(1);
}
