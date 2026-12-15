<?php
declare(strict_types=1);

namespace App\Tests;

use App\Helpers\Database;
use App\Helpers\ReadSnapshot;
use App\Helpers\Rupiah;
use App\Services\DashboardService;
use App\Services\FinancialReportService;
use App\Services\ReminderService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once __DIR__ . '/financial-reconciliation.php';

function dashboardAmounts(array $report): array
{
    return [
        'pendapatan' => $report['pendapatan']['total'],
        'hpp_selesai' => $report['laba_rugi']['hpp_selesai'],
        'laba_kotor' => $report['laba_rugi']['laba_kotor'],
        'laba_bersih' => $report['laba_rugi']['laba_bersih'],
        'pengeluaran_operasional' => $report['pengeluaran']['nominal'],
        'kas_masuk' => $report['arus_kas']['kas_masuk'],
        'kas_keluar' => $report['arus_kas']['kas_keluar'],
        'arus_kas_bersih' => $report['arus_kas']['arus_kas_bersih'],
        'piutang' => $report['piutang']['piutang'],
        'kewajiban_refund' => $report['piutang']['refund']['kewajiban'],
        'persediaan' => $report['persediaan']['stok'],
    ];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
if ($config['environment'] !== 'local') {
    throw new RuntimeException('Audit Dashboard pengembangan memakai APP_ENV=local.');
}
$pdo = Database::connect(Database::settingsForLocalTools('local'));
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'total_motor_service_2') {
    throw new RuntimeException('Nama skema pengembangan tidak sesuai.');
}
$before = financialChecksums($pdo);
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
$last = $today->format('Y-m-d');
$metadata = ReadSnapshot::run($pdo, static function () use ($pdo): array {
    return [
        'first_activity' => $pdo->query('SELECT DATE(MIN(tanggal)) FROM (
            SELECT MIN(tanggal) AS tanggal FROM transaksi UNION ALL SELECT MIN(tanggal) FROM pembayaran
            UNION ALL SELECT MIN(tanggal) FROM persediaan UNION ALL SELECT MIN(tanggal) FROM pengeluaran
        ) activity')->fetchColumn(),
        'attributes' => (int) $pdo->query('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()')->fetchColumn(),
        'constraints' => $pdo->query("SELECT CONSTRAINT_TYPE, COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = DATABASE() AND ENFORCED = 'YES' AND CONSTRAINT_TYPE IN ('FOREIGN KEY', 'CHECK')
            GROUP BY CONSTRAINT_TYPE")->fetchAll(PDO::FETCH_KEY_PAIR),
    ];
});
$first = $metadata['first_activity'] ?? $last;
$independent = reconcileFinance($pdo, $first, $last);
$dashboard = new DashboardService($pdo);
$reports = new FinancialReportService($pdo);
$reminders = (new ReminderService($pdo))->listing([], $today);
$periods = [[$today->modify('first day of this month')->format('Y-m-d'), $last], [$first, $first]];
for ($start = new DateTimeImmutable($first, $today->getTimezone()); $start <= $today; $start = $end->modify('+1 day')) {
    $end = min($start->modify('+365 days'), $today);
    $periods[] = [$start->format('Y-m-d'), $end->format('Y-m-d')];
}
$comparisons = [];
$differences = 0;
foreach ($periods as [$awal, $akhir]) {
    $data = $dashboard->read(['periode' => 'kustom', 'awal' => $awal, 'akhir' => $akhir], $today);
    $report = $reports->read(compact('awal', 'akhir'))['ringkasan'];
    $finance = $data['ringkasan_keuangan'];
    $finance['kewajiban_refund'] = $finance['kewajiban_refund']['saldo'];
    $expected = dashboardAmounts($report);
    ksort($finance);
    ksort($expected);
    $chart = $data['grafik']['keuangan'];
    $checks = [
        'finance' => $finance === $expected,
        'cutoff' => $data['periode']['cutoff'] === $akhir,
        'completed' => $data['kpi']['transaksi_selesai'] === $report['pendapatan']['jumlah_transaksi'],
        'composition' => $data['grafik']['komposisi_selesai'] === array_map(
            static fn (array $row): int => $row['jumlah_transaksi'], $report['pendapatan']['per_jenis']),
        'reminder_counts' => $data['perhatian']['pengingat_servis']['per_klasifikasi'] === $reminders['summary'],
        'reminder_rows' => array_column($data['rincian_operasional']['pengingat_servis']['baris'], 'id_jadwal')
            === array_slice(array_column($reminders['rows'], 'id_jadwal'), 0, 3),
    ];
    foreach ($chart['seri'] as $key) {
        $checks[$key] = Rupiah::sumDecimals(...array_column(array_column($chart['bucket'], 'nilai'), $key)) === $finance[$key];
    }
    $failed = array_keys($checks, false, true);
    $differences += count($failed);
    $comparisons[] = ['period' => [$awal, $akhir], 'kpi' => $data['kpi'], 'composition' => $data['grafik']['komposisi_selesai'],
        'operation_totals' => array_column($data['rincian_operasional'], 'jumlah'), 'differences' => $failed];
}
$result = ['schema' => $metadata + ['innodb_tables' => count($before)], 'independent' => $independent,
    'dashboard' => $comparisons, 'reminder_eligibility' => $reminders['summary'], 'checksum_identical' => $before === financialChecksums($pdo)];
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
exit($differences || $independent['differences'] || array_sum($independent['checks']) || !$independent['checksum_identical']
    || !$result['checksum_identical'] || $metadata['attributes'] !== 130
    || ($metadata['constraints']['FOREIGN KEY'] ?? 0) !== 24 || ($metadata['constraints']['CHECK'] ?? 0) !== 24 ? 1 : 0);
