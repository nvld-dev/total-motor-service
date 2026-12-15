<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\CustomerRepository;
use App\Repositories\ExpenseRepository;
use App\Repositories\InventoryRepository;
use App\Repositories\ServiceItemRepository;
use App\Repositories\SparepartRepository;
use App\Repositories\VehicleRepository;
use App\Services\CustomerService;
use App\Services\DashboardService;
use App\Services\ExpenseService;
use App\Services\FinancialReportService;
use App\Services\InventoryService;
use App\Services\ReminderService;
use App\Services\ServiceHistoryService;
use App\Services\ServiceItemService;
use App\Services\SparepartService;
use App\Services\TransactionService;
use App\Services\VehicleService;

require __DIR__ . '/financial-reports.php';

const AUDIT_WARMUP = 2;
const AUDIT_SAMPLES = 20;

function benchmarkPlans(PDO $pdo, array $queries): array
{
    $result = [];
    foreach ($queries as [$sql, $bindings]) {
        if (!preg_match('/\A\s*(?:SELECT|WITH)\b/i', $sql)) {
            continue;
        }
        $explain = $pdo->prepare('EXPLAIN ' . $sql);
        foreach ($bindings as $index => [$value, $type]) {
            $explain->bindValue($index, $value, $type);
        }
        $explain->execute();
        $result[] = array_map(static fn (array $row): array => array_intersect_key($row,
            array_flip(['select_type', 'table', 'type', 'key', 'rows', 'Extra'])), $explain->fetchAll());
    }
    return $result;
}

function benchmarkSamples(PDO $pdo, array $cases): array
{
    $queried = [];
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ReportProbe::class, [static function (string $sql, array $bindings) use (&$queried): void {
        $queried[hash('sha256', $sql)] = [$sql, $bindings];
    }]]);
    $results = [];
    foreach ($cases as $label => $read) {
        for ($i = 0; $i < AUDIT_WARMUP; $i++) {
            $read();
        }
        $queried = $duration = $selects = $memory = [];
        for ($i = 0; $i < AUDIT_SAMPLES; $i++) {
            $status = static fn (): int => (int) $pdo->query("SHOW SESSION STATUS LIKE 'Com_select'")->fetchColumn(1);
            $selectBefore = $status();
            $memoryBefore = memory_get_usage();
            memory_reset_peak_usage();
            $start = hrtime(true);
            $output = $read();
            $duration[] = (hrtime(true) - $start) / 1e6;
            $memory[] = (int) ceil((memory_get_peak_usage() - $memoryBefore) / 1024);
            $selects[] = $status() - $selectBefore;
            unset($output);
        }
        sort($duration, SORT_NUMERIC);
        $middle = intdiv(AUDIT_SAMPLES, 2);
        $plans = array_values($queried);
        $results[$label] = ['median_ms' => round(($duration[$middle - 1] + $duration[$middle]) / 2, 3),
            'p95_ms' => round($duration[(int) ceil(0.95 * AUDIT_SAMPLES) - 1], 3),
            'select_min' => min($selects), 'select_max' => max($selects), 'peak_delta_kib' => max($memory),
            'plans' => benchmarkPlans($pdo, $plans)];
    }
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PDOStatement::class]);
    return $results;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$tag = $argv[1] ?? '';
if ($config['environment'] !== 'test' || !preg_match('/\A[a-f0-9]{24}\z/', $tag)) {
    throw new RuntimeException('Benchmark memerlukan skema test dan tag runner autentikasi.');
}
$pdo = Database::connect(Database::settingsForLocalTools('test'));
equalReport($pdo->query('SELECT DATABASE()')->fetchColumn(), 'total_motor_service_2_test', 'Isolasi benchmark');
$account = $pdo->prepare('SELECT id_user FROM users WHERE username = ? AND is_active = 1');
$account->execute(["auth-$tag-active"]);
$user = $account->fetchColumn() ?: throw new RuntimeException('Administrator dummy tidak ada.');
$baseline = checksumReport($pdo);
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
$dash = new DashboardService($pdo);
$report = new FinancialReportService($pdo);
$customerRepository = new CustomerRepository($pdo);
$customers = new CustomerService($pdo, $customerRepository);
$vehicles = new VehicleService($pdo, new VehicleRepository($pdo), $customerRepository);
$partsList = new SparepartService($pdo, new SparepartRepository($pdo));
$services = new ServiceItemService($pdo, new ServiceItemRepository($pdo));
$transactions = new TransactionService($pdo);
$inventory = new InventoryService($pdo, new InventoryRepository($pdo));
$history = new ServiceHistoryService($pdo);
$reminders = new ReminderService($pdo);
$expenses = new ExpenseService($pdo, new ExpenseRepository($pdo));
$daily = ['awal' => '2024-02-01', 'akhir' => '2024-02-29'];
$long = ['awal' => '2025-01-01', 'akhir' => '2026-01-01'];
$search = ['q' => 'Dummy', 'page' => 2];

foreach (['ringan' => [40, 16, 12, 4, 12], 'lebih_besar' => [1024, 64, 128, 36, 400]] as $tier => [$costs, $sales, $parts, $pending, $schedules]) {
    $fixture = new FinancialReportFixture($pdo, (int) $user, $tag, true);
    try {
        $pdo->beginTransaction();
        $fixture->prepare($costs, $sales);
        $fixture->prepareDashboardOperations($today);
        $fixture->prepareInventoryLoad($parts);
        $fixture->prepareAuditLoad($pending, $schedules);
        $pdo->commit();
        $before = checksumReport($pdo);
        $volume = [];
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $volume[$table] = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        }
        $batch = (int) $pdo->query('SELECT MAX(id_batch) FROM batch_stok')->fetchColumn();
        $cases = [
            'dashboard_harian' => static fn () => $dash->read(['periode' => 'kustom'] + $daily, $today),
            'dashboard_bulanan' => static fn () => $dash->read(['periode' => 'kustom'] + $long, $today),
            'laporan_panjang' => static fn () => $report->read($long),
            'pelanggan_cari' => static fn () => $customers->listing($search + ['status' => 'aktif']),
            'kendaraan_cari' => static fn () => $vehicles->listing($search),
            'suku_cadang_cari' => static fn () => $partsList->listing($search),
            'jasa_cari' => static fn () => $services->listing($search),
            'transaksi_selesai' => static fn () => $transactions->page(['status_transaksi' => 'selesai', 'halaman' => 2], true),
            'transaksi_proses' => static fn () => $transactions->page(['status_transaksi' => 'proses', 'q' => 'Dummy laporan'], true),
            'batch_cari' => static fn () => $inventory->listing(true, $search),
            'fifo_detail' => static fn () => $inventory->detail(true, $batch),
            'riwayat_servis' => static fn () => $history->listing($search),
            'pengingat_servis' => static fn () => $reminders->listing(['page' => 2], $today),
            'pengeluaran' => static fn () => $expenses->listing($search + ['kategori' => 'Kapasitas'] + $long),
        ];
        $first = $reminders->listing([], $today);
        $second = $reminders->listing(['page' => 2], $today);
        equalReport([$second['page'], count($second['rows'])], [2, min(10, $first['count'] - 10)], 'Paginasi pengingat');
        equalReport(array_intersect(array_column($first['rows'], 'id_jadwal'), array_column($second['rows'], 'id_jadwal')), [], 'ID halaman pengingat unik');
        $eligible = $first['count'];
        $measurements = benchmarkSamples($pdo, $cases);
        echo 'READY ' . json_encode(compact('tier', 'volume', 'eligible', 'batch', 'measurements')
            + ['php' => PHP_VERSION, 'mysql' => $pdo->query('SELECT VERSION()')->fetchColumn(),
                'warmup' => AUDIT_WARMUP, 'samples' => AUDIT_SAMPLES], JSON_THROW_ON_ERROR) . PHP_EOL;
        fflush(STDOUT);
        if (trim((string) fgets(STDIN)) !== 'continue') {
            throw new RuntimeException('Pengukuran HTTP benchmark terputus.');
        }
        equalReport(checksumReport($pdo), $before, 'Pembacaan benchmark mempertahankan checksum 16 tabel');
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pdo->beginTransaction();
        $fixture->cleanup();
        $pdo->commit();
        equalReport(checksumReport($pdo), $baseline, 'Pembersihan benchmark mempertahankan checksum baseline');
    }
}
