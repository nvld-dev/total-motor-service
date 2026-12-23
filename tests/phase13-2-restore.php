<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\ReminderRepository;
use App\Services\DashboardService;
use App\Services\FinancialReportService;
use App\Services\PersistentIdempotencyService;
use App\Services\ReminderService;
use App\Services\TransactionService;
use function App\Tests\dashboardAmounts;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/financial-reports.php';
require __DIR__ . '/dashboard-audit.php';
require dirname(__DIR__) . '/database/migrate.php';

function drillCounts(PDO $pdo, array $tables): array
{
    $counts = [];
    foreach ($tables as $table) {
        $counts[$table] = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    }
    return $counts;
}

function drillClient(array $settings, string $binary, array $arguments, ?string $input = null): array
{
    $command = [$binary, '--no-defaults', '--protocol=TCP', '--host=' . $settings['host'], '--port=' . $settings['port'],
        '--user=' . $settings['user'], '--default-character-set=utf8mb4', ...$arguments];
    $environment = getenv();
    $environment['MYSQL_PWD'] = $settings['password'];
    $start = hrtime(true);
    $process = proc_open($command, [$input === null ? STDIN : ['file', $input, 'rb'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes, null, $environment, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('Klien MySQL lokal tidak dapat dijalankan.');
    }
    $output = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException("Klien {$binary} gagal pada drill lokal.");
    }
    return [trim($output), round((hrtime(true) - $start) / 1e6, 3)];
}

function drillRead(PDO $pdo, int $schedule): array
{
    $finance = reconcileFinance($pdo, '2023-12-31', '2025-12-31');
    equalReport($finance['differences'], [], 'Selisih metrik finansial');
    equalReport(array_filter($finance['checks']), [], 'Integritas transaksi, ledger, FIFO dan stok ' . json_encode(array_filter($finance['checks'])));
    equalReport($finance['checksum_identical'], true, 'Rekonsiliasi baca-saja');

    $report = new FinancialReportService($pdo);
    $dashboard = new DashboardService($pdo);
    $reminder = new ReminderService($pdo);
    $now = new DateTimeImmutable('2025-12-31 12:00:00', new DateTimeZone('Asia/Jakarta'));
    $periods = [];
    foreach ([['2024-02-01', '2024-02-29'], ['2025-01-01', '2025-12-31']] as [$awal, $akhir]) {
        $reports = $report->read(compact('awal', 'akhir'));
        $data = $dashboard->read(['periode' => 'kustom', 'awal' => $awal, 'akhir' => $akhir], $now);
        $actual = $data['ringkasan_keuangan'];
        $actual['kewajiban_refund'] = $actual['kewajiban_refund']['saldo'];
        $expected = dashboardAmounts($reports['ringkasan']);
        ksort($actual);
        ksort($expected);
        equalReport($actual, $expected, 'Ringkasan Dashboard dan Laporan');
        equalReport($data['kpi']['transaksi_selesai'], $reports['ringkasan']['pendapatan']['jumlah_transaksi'], 'KPI selesai');
        $periods[] = [$reports, $data];
    }
    $history = $reminder->history($schedule);
    equalReport(count($history['rows']), 1, 'Satu histori pengingat fixture');
    $listing = $reminder->listing([], $now);
    equalReport($listing['count'], 1, 'Satu jadwal aktif dan eligible');
    return ['finance' => $finance, 'output_sha256' => hash('sha256', serialize([$periods, $history, $listing]))];
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
set_exception_handler(static function (Throwable $error): never {
    $reason = $error instanceof PDOException ? 'Klien PDO gagal.' : strtok($error->getMessage(), "\n");
    fwrite(STDERR, $reason . PHP_EOL);
    exit(1);
});
$sourceName = 'total_motor_service_2_test';
$settings = Database::settingsForLocalTools('test');
if ($config['environment'] !== 'test' || $settings['schema'] !== $sourceName
    || !in_array($settings['host'], ['127.0.0.1', 'localhost', '::1'], true)) {
    throw new RuntimeException('Drill hanya menerima skema test lokal.');
}
$tag = bin2hex(random_bytes(12));
$target = 'total_motor_service_2_restore_test_' . substr($tag, 0, 12);
$restoreSettings = array_replace($settings, ['schema' => $target]);
$source = Database::connect($settings);
equalReport($source->query('SELECT DATABASE()')->fetchColumn(), $sourceName, 'Skema sumber');
$plan = migrationDefinitions();
migrate($source, $sourceName, $plan, true);
$baseline = financialChecksums($source);
$tables = array_keys($plan[0]);
sort($tables);
equalReport(drillCounts($source, $tables), array_fill_keys($tables, 0), 'Skema test harus kosong sebelum drill');

$directory = dirname(__DIR__) . '/storage/phase13-2-restore-' . $tag;
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Direktori privat drill tidak tersedia.');
}
$dump = $directory . '/fixture.sql';
$user = $schedule = null;
$fixture = null;
$targetCreated = false;
try {
    $seed = require dirname(__DIR__) . '/database/seeders/administrator.php';
    if (!$seed($source, 'restore-' . $tag, bin2hex(random_bytes(18)))) {
        throw new RuntimeException('Administrator dummy tidak dapat dibuat.');
    }
    $user = (int) $source->lastInsertId();
    $fixture = new FinancialReportFixture($source, $user, $tag, true);
    $source->beginTransaction();
    $ids = $fixture->prepare();
    $source->prepare('UPDATE pelanggan JOIN transaksi USING (id_pelanggan) SET pelanggan.no_whatsapp = ? WHERE id_transaksi = ?')
        ->execute(['6281234567840', $ids['service']]);
    $source->prepare("INSERT INTO jadwal_servis (id_transaksi, interval_bulan, tanggal_servis_berikutnya, status)
        VALUES (?, 1, '2024-03-29', 'aktif')")->execute([$ids['service']]);
    $schedule = (int) $source->lastInsertId();
    (new ReminderRepository($source))->insertHistory($schedule, $user, '6281234567840', 'Simulasi restore', '2024-03-25 10:00:00', null);
    $source->commit();
    (new PersistentIdempotencyService($source))->issue(TransactionService::CREATE, $user);
    $expectedRead = drillRead($source, $schedule);
    $counts = drillCounts($source, $tables);
    $checksums = array_values(financialChecksums($source));

    [, $dumpMs] = drillClient($settings, 'mysqldump', ['--single-transaction', '--quick', '--no-tablespaces',
        '--set-gtid-purged=OFF', '--skip-add-drop-table', '--no-create-db', '--hex-blob', '--result-file=' . $dump, $sourceName]);
    $sql = file_get_contents($dump);
    if ($sql === false || !str_contains($sql, '-- Dump completed')
        || preg_match('/^\s*(?:\/\*!\d+\s+)?(?:USE\b|(?:CREATE|DROP|ALTER)\s+(?:DATABASE|SCHEMA)\b)/mi', $sql)) {
        throw new RuntimeException('Dump tidak lengkap atau memuat pengalihan skema.');
    }
    $sha256 = hash('sha256', $sql);
    $bytes = strlen($sql);
    unset($sql);
    equalReport(array_values(financialChecksums($source)), $checksums, 'Sumber tetap sama setelah dump');

    $admin = Database::connect($settings, false);
    $exists = $admin->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
    $exists->execute([$target]);
    equalReport((int) $exists->fetchColumn(), 0, 'Nama target restore belum tersedia');
    $admin->exec("CREATE DATABASE `$target` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
    $targetCreated = true;
    $restored = Database::connect($restoreSettings);
    equalReport($restored->query('SELECT DATABASE()')->fetchColumn(), $target, 'Koneksi PDO target restore');
    equalReport($restored->query('SHOW FULL TABLES')->fetchAll(), [], 'Target restore kosong');
    $targetArgument = '--database=' . $target;
    [$selected] = drillClient($settings, 'mysql', [$targetArgument, '--batch', '--skip-column-names', '--execute=SELECT DATABASE()']);
    equalReport($selected, $target, 'Koneksi klien import target restore');
    equalReport(hash_file('sha256', $dump), $sha256, 'Checksum berkas sebelum import');
    [, $restoreMs] = drillClient($settings, 'mysql', [$targetArgument, '--binary-mode', '--batch'], $dump);

    migrate($restored, $target, $plan, true);
    $schema = $restored->query("SELECT
        (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB') AS tables,
        (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()) AS columns_count,
        (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY') AS fk,
        (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'CHECK' AND ENFORCED = 'YES') AS active_checks")->fetch();
    equalReport(array_map('intval', array_values($schema)), [16, 130, 24, 24], 'Baseline skema pemulihan');
    equalReport(drillCounts($restored, $tables), $counts, 'Jumlah baris semua tabel pemulihan');
    equalReport(array_values(financialChecksums($restored)), $checksums, 'Checksum semua data pemulihan');
    equalReport(drillRead($restored, $schedule), $expectedRead, 'Hasil engine dan histori sebelum dan sesudah restore');
    equalReport(array_values(financialChecksums($restored)), $checksums, 'Hasil pembacaan restore tidak mengubah data');
    equalReport(array_values(financialChecksums($source)), $checksums, 'Sumber tidak berubah saat restore dan rekonsiliasi');
    $result = ['source' => $sourceName, 'target' => $target, 'dump' => basename($directory) . '/fixture.sql', 'sha256' => $sha256,
        'bytes' => $bytes, 'dump_ms' => $dumpMs, 'restore_ms' => $restoreMs, 'schema' => $schema, 'rows' => $counts,
        'checksum_tables' => count($checksums), 'reconciliation' => $expectedRead];
} finally {
    try {
        if ($targetCreated) {
            $restored = null;
            $admin->exec("DROP DATABASE `$target`");
        }
    } finally {
        if ($source->inTransaction()) {
            $source->rollBack();
        }
        if ($user !== null) {
            $source->beginTransaction();
            $source->prepare('DELETE FROM idempotency_keys WHERE id_user = ?')->execute([$user]);
            $source->prepare('DELETE FROM riwayat_pengingat WHERE id_jadwal = ? AND id_user = ?')->execute([$schedule, $user]);
            $source->prepare('DELETE FROM jadwal_servis WHERE id_jadwal = ?')->execute([$schedule]);
            $fixture?->cleanup();
            $source->prepare('DELETE FROM users WHERE id_user = ?')->execute([$user]);
            $source->commit();
        }
        equalReport(financialChecksums($source), $baseline, 'Checksum sumber kembali ke baseline setelah cleanup fixture');
    }
}
echo json_encode($result + ['source_cleanup_verified' => true, 'restore_target_removed' => true],
    JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
