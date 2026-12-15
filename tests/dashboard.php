<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Helpers\Rupiah;
use App\Services\DashboardService;
use App\Services\FinancialReportService;
use App\Services\ReminderService;
use function App\Tests\dashboardAmounts;

require __DIR__ . '/financial-reports.php';
require __DIR__ . '/dashboard-audit.php';
$config = require dirname(__DIR__) . '/app/bootstrap.php';
$tag = $argv[1] ?? '';
if ($config['environment'] !== 'test' || !preg_match('/\A[a-f0-9]{24}\z/', $tag)) {
    throw new RuntimeException('Dashboard memerlukan APP_ENV=test dan tag fixture acak.');
}

$settings = Database::settings('test');
$pdo = Database::connect($settings);
equalReport($pdo->query('SELECT DATABASE()')->fetchColumn(), 'total_motor_service_2_test', 'Isolasi fixture Dashboard');
$stmt = $pdo->prepare('SELECT id_user FROM users WHERE username = ? AND is_active = 1');
$stmt->execute(["auth-$tag-active"]);
$user = $stmt->fetchColumn() ?: throw new RuntimeException('Administrator dummy tidak ditemukan.');
$baseline = checksumReport($pdo);
$fixture = new FinancialReportFixture($pdo, (int) $user, $tag, true);
$now = new DateTimeImmutable('2026-12-13 17:00:00', new DateTimeZone('UTC'));
$dashboard = new DashboardService($pdo);
$read = static fn (string $first, string $last): array => $dashboard->read(['periode' => 'kustom', 'awal' => $first, 'akhir' => $last], $now);
$reports = new FinancialReportService($pdo);
$browser = in_array('--browser', $argv, true);

try {
    $empty = $dashboard->read([], $now)['rincian_operasional'];
    equalReport(array_column($empty, 'jumlah'), [0, 0, 0], 'Skema uji tidak memiliki rincian operasional');
    equalReport(array_column($empty, 'baris'), [[], [], []], 'List kosong asli dari database');
    if (!$browser) {
        $pdo->beginTransaction();
        $fixture->addDashboardOperation(0, $now->setTimezone(new DateTimeZone('Asia/Jakarta')));
        $pdo->commit();
        $single = $dashboard->read([], $now)['rincian_operasional'];
        equalReport(array_column($single, 'jumlah'), [1, 1, 1], 'Satu record eligible di setiap panel');
        equalReport(array_map('count', array_column($single, 'baris')), [1, 1, 1], 'Satu rincian asli di setiap panel');
        $pdo->beginTransaction();
        $fixture->cleanup();
        $pdo->commit();
    }
    $pdo->beginTransaction();
    $ids = $fixture->prepare();
    $recentIds = $fixture->prepareDashboardOperations($browser
        ? new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')) : null);
    if ($browser) {
        for ($index = 0; $index < 3; $index++) {
            $fixture->addDashboardOperation($index, new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')));
        }
    } else {
        $fixture->prepareInventoryLoad();
    }
    $pdo->commit();
    $before = checksumReport($pdo);
    if ($browser) {
        echo 'READY ' . json_encode(array_slice($recentIds, 0, 5), JSON_THROW_ON_ERROR) . PHP_EOL;
        fflush(STDOUT);
        fgets(STDIN);
        equalReport(checksumReport($pdo), $before, 'UI Dashboard hanya membaca seluruh tabel');
        echo "[PASS] Checksum tabel tetap sama selama uji Dashboard UI\n";
        return;
    }

    $default = $dashboard->read([], $now);
    equalReport($default['tanggal_acuan'], '2026-12-14', 'Batas tengah malam WIB');
    equalReport([$default['periode']['awal'], $default['periode']['akhir']], ['2026-12-01', '2026-12-14'], 'Bulan berjalan');
    foreach (['minggu', 'hari_ini'] as $mode) {
        $result = $dashboard->read(['periode' => $mode], $now);
        equalReport([$result['periode']['awal'], $result['periode']['akhir']], ['2026-12-14', '2026-12-14'], 'Periode ' . $mode);
    }
    $sunday = $dashboard->read(['periode' => 'minggu'], $now->modify('-1 day'));
    equalReport([$sunday['periode']['awal'], $sunday['periode']['akhir']], ['2026-12-07', '2026-12-13'], 'Minggu Senin–Minggu');

    foreach ([['2024-02-01', '2024-02-29'], ['2024-01-31', '2024-03-02'], ['2023-12-20', '2024-12-19'],
        ['2024-03-01', '2024-03-01'], ['2020-02-01', '2020-02-29'], ['2025-01-01', '2025-02-01']] as [$first, $last]) {
        $data = $read($first, $last);
        $summary = $data['ringkasan_keuangan'];
        $report = $reports->read(['awal' => $first, 'akhir' => $last])['ringkasan'];
        $comparison = $summary;
        $comparison['kewajiban_refund'] = $summary['kewajiban_refund']['saldo'];
        equalReport($comparison, dashboardAmounts($report), "Rekonsiliasi Laporan {$first}–{$last}");
        equalReport($data['kpi']['transaksi_selesai'], $report['pendapatan']['jumlah_transaksi'], 'Hitungan nota produktif');
        $chart = $data['grafik']['keuangan'];
        foreach ($chart['seri'] as $metric) {
            $values = array_column(array_column($chart['bucket'], 'nilai'), $metric);
            equalReport(Rupiah::sumDecimals(...$values), $summary[$metric], "Rekonsiliasi grafik $metric");
            equalReport(array_filter($values, static fn (string $value): bool => !preg_match('/^-?\d+\.\d{2}$/D', $value)), [], 'Skala DECIMAL');
        }
        $keys = array_column($chart['bucket'], 'bucket');
        $sorted = $keys;
        sort($sorted);
        equalReport($keys, array_values(array_unique($sorted)), 'Bucket kronologis tanpa duplikasi');
        equalReport([$chart['bucket'][0]['awal'], end($chart['bucket'])['akhir']], [$first, $last], 'Bucket dibatasi periode');
    }
    $feb = $read('2024-02-01', '2024-02-29');
    equalReport($feb['kpi'], ['pendapatan' => '331.45', 'laba_bersih' => '77.45', 'kas_masuk' => '238.70',
        'piutang' => '160.80', 'servis_proses' => 1, 'transaksi_selesai' => 4], 'KPI Februari dari fixture independen');
    $finance = $feb['ringkasan_keuangan'];
    equalReport([$finance['hpp_selesai'], $finance['laba_kotor'], $finance['pengeluaran_operasional'], $finance['kas_keluar'],
        $finance['arus_kas_bersih'], $finance['persediaan']['nilai']], ['163.70', '167.75', '39.40', '200.00', '38.70', '131.40'], 'Angka acuan finansial');
    equalReport($feb['grafik']['komposisi_selesai'], ['servis' => 1, 'retail' => 3], 'Komposisi transaksi Selesai');
    $attention = $feb['perhatian'];
    equalReport([$attention['stok_habis']['jumlah_sku'], $attention['stok_menipis']['jumlah_sku'], $attention['servis_proses']['jumlah_transaksi']],
        [1, 2, 1], 'Stok aktif 0 dan 1–5 serta Servis Proses saja');
    equalReport($attention['pengingat_servis']['per_klasifikasi'], ['akan_jatuh_tempo' => 1,
        'jatuh_tempo_hari_ini' => 1, 'lewat_jatuh_tempo' => 1], 'H-7, hari H, overdue, H-8, nonaktif, pindah pemilik dan nomor invalid');
    equalReport([$attention['piutang']['jumlah_transaksi'], $attention['piutang']['saldo'],
        $attention['kewajiban_refund']['jumlah_transaksi'], $attention['kewajiban_refund']['saldo']], [2, '160.80', 2, '45.50'], 'Jumlah nota dan nominal piutang/refund');
    $recent = $feb['transaksi_terbaru'];
    equalReport(array_column($recent, 'id_transaksi'), array_slice($recentIds, 0, 5), 'Batas lima, independen dari periode, tie-break ID');
    equalReport(array_column($recent, 'status_transaksi'), ['proses', 'selesai', 'batal', 'proses', 'proses'], 'Semua status dipertahankan');
    equalReport([$recent[0]['jenis'], $recent[1]['jenis'], $recent[0]['nama_pelanggan'], $recent[0]['no_polisi'],
        $recent[0]['total'], $recent[0]['status_pembayaran'], $recent[1]['no_polisi'], $recent[0]['no_nota'], $recent[0]['url']],
        ['servis', 'retail', 'Dummy snapshot', 'BM 0 ZZ', '20.25', 'belum_bayar', null, 'QP' . $tag,
            '/transaksi/detail?id_transaksi=' . $recentIds[0]], 'Snapshot nota setelah master berubah, nominal setelah diskon dan tautan detail');
    $operations = $feb['rincian_operasional'];
    equalReport(array_column($operations, 'jumlah'), [1, 3, 3], 'Hitungan rincian operasional terkini');
    equalReport(array_column($operations['servis_proses']['baris'], 'id_transaksi'), [$recentIds[0]], 'Hanya Servis Proses');
    equalReport(array_column($operations['servis_proses']['baris'], 'nama_pelanggan'), ['Dummy snapshot'], 'Identitas snapshot');
    equalReport(array_column($operations['stok_perlu_restok']['baris'], 'stok'), [0, 4, 5], 'Stok terurut dan SKU nonaktif dikecualikan');
    equalReport(array_column($operations['stok_perlu_restok']['baris'], 'kondisi_stok'), ['habis', 'menipis', 'menipis'], 'Kondisi stok');
    $reminders = $operations['pengingat_servis']['baris'];
    equalReport(array_column($reminders, 'selisih_hari'), [-7, 0, 7], 'Jadwal lewat, hari H, dan H-7');
    equalReport(array_column($reminders, 'klasifikasi'), ['lewat_jatuh_tempo', 'jatuh_tempo_hari_ini', 'akan_jatuh_tempo'], 'Klasifikasi pengingat');
    equalReport(array_column($reminders, 'no_polisi'), ['BM 107 QA', 'BM 111 QA', 'BM 112 QA'], 'Kendaraan terkini pada pengingat');
    equalReport([$reminders[0]['nama_pemilik_sekarang'], $reminders[0]['merek'], $reminders[0]['model']],
        ['Dummy pemilik terkini', 'Dummy Motor', 'Model Terkini'], 'Pengingat memakai master saat ini');
    equalReport($default['rincian_operasional'], $operations, 'Rincian operasional independen dari periode');
    foreach ([8 => 1, 6 => 2] as $daysBefore => $expected) {
        $earlier = $dashboard->read([], $now->modify("-$daysBefore days"))['rincian_operasional']['pengingat_servis'];
        equalReport([$earlier['jumlah'], count($earlier['baris'])], [$expected, $expected], 'Pengingat di bawah limit');
    }
    echo "[PASS] KPI, rekonsiliasi Dashboard–Laporan, posisi cutoff, perhatian terkini dan snapshot lima nota\n";

    $daily = $feb['grafik']['keuangan'];
    equalReport([$daily['granularitas'], count($daily['bucket']), $daily['bucket'][28]['awal']], ['harian', 29, '2024-02-29'], 'Februari kabisat');
    equalReport(array_unique(array_values($daily['bucket'][16]['nilai'])), ['0.00'], 'Hari kosong');
    equalReport([$daily['bucket'][28]['nilai']['pendapatan'], $daily['bucket'][28]['nilai']['kas_masuk'],
        $read('2024-03-01', '2024-03-01')['kpi']['kas_masuk']], ['170.55', '0.00', '120.30'], 'Pengakuan 23:59:59 dan bayar 00:00:00 WIB');
    equalReport($daily['bucket'][4]['nilai']['laba_kotor'], '-20.40', 'Laba negatif');
    $monthly = $read('2023-12-20', '2024-12-19')['grafik']['keuangan'];
    equalReport([$monthly['granularitas'], count($monthly['bucket']), $monthly['bucket'][1]['bucket'],
        $monthly['bucket'][1]['nilai']['kas_masuk'], $monthly['bucket'][1]['nilai']['pendapatan']],
        ['bulanan', 13, '2024-01-01', '50.25', '0.00'], 'Lintas tahun, bulan parsial, DP belum menjadi omzet');
    $maxDaily = $read('2024-01-01', '2024-01-31')['grafik']['keuangan'];
    $minMonthly = $read('2024-01-01', '2024-02-01')['grafik']['keuangan'];
    equalReport([$maxDaily['granularitas'], count($maxDaily['bucket']), $minMonthly['granularitas'], count($minMonthly['bucket'])],
        ['harian', 31, 'bulanan', 2], 'Batas 31/32 hari');
    $wide = $read('2025-01-01', '2025-02-01');
    $decoded = json_decode(json_encode($wide, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    equalReport([$decoded['ringkasan_keuangan']['pengeluaran_operasional'], $decoded['grafik']['keuangan']['bucket'][0]['nilai']['laba_bersih'],
        $decoded['kpi']['pendapatan']], ['10239999999999989.77', '-10239999999999989.77', '639999999999999.36'], 'JSON menjaga presisi agregat, tanda dan pecahan');
    equalReport(checksumReport($pdo), $before, 'Checksum seluruh tabel setelah baca Dashboard dan Laporan');
    echo "[PASS] Bucket kosong, presisi desimal, batas WIB, tahun kabisat, lintas tahun dan checksum 16 tabel\n";

    $writer = Database::connect($settings);
    $volume = $pdo->query('SELECT (SELECT COUNT(*) FROM transaksi) AS transaksi, (SELECT COUNT(*) FROM pembayaran) AS pembayaran,
        (SELECT COUNT(*) FROM pengeluaran) AS pengeluaran, (SELECT COUNT(*) FROM persediaan) AS mutasi,
        (SELECT COUNT(*) FROM batch_stok) AS batch, (SELECT COUNT(*) FROM alokasi_stok) AS alokasi,
        (SELECT COUNT(*) FROM sparepart) AS sku, (SELECT COUNT(*) FROM jadwal_servis) AS jadwal')->fetch();
    $captured = [];
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ReportProbe::class, [static function (string $sql, array $bindings, float $ms) use (&$captured): void {
        $captured[] = [$sql, $bindings, $ms];
    }]]);
    $performance = [];
    $stats = static function (array $samples): array {
        sort($samples);
        $middle = intdiv(count($samples), 2);
        return ['min_ms' => round($samples[0], 3),
            'median_ms' => round(($samples[$middle - 1] + $samples[$middle]) / 2, 3), 'max_ms' => round(end($samples), 3)];
    };
    $operationalQueries = [
        'servis_proses_hitung' => "SELECT COUNT(*) FROM transaksi WHERE jenis = 'servis'",
        'servis_proses_rincian' => 'SELECT id_transaksi, nama_pelanggan, no_polisi, total, status_transaksi',
        'restok_hitung' => 'AS menipis',
        'restok_rincian' => 'SELECT id_sparepart, nama_sparepart, stok, satuan',
        'pengingat_hitung_dan_rincian' => 'FROM jadwal_servis',
    ];
    foreach (['harian' => ['2024-02-01', '2024-02-29'], 'bulanan' => ['2025-01-01', '2026-01-01']] as $label => $period) {
        $read(...$period);
        $read(...$period);
        $elapsed = $queryTimes = [];
        for ($sample = 0; $sample < 12; $sample++) {
            $captured = [];
            $start = hrtime(true);
            $result = $read(...$period);
            $elapsed[] = (hrtime(true) - $start) / 1e6;
            equalReport(count($captured), 12, 'Jumlah query tetap pada kedua granularitas');
            foreach ($captured as [$sql, , $ms]) {
                foreach ($operationalQueries as $name => $pattern) {
                    if (str_contains($sql, $pattern)) {
                        $queryTimes[$name][] = $ms;
                    }
                }
            }
        }
        foreach ($operationalQueries as $name => $_) {
            equalReport(count($queryTimes[$name] ?? []), 12, "Kueri $name dijalankan sekali per snapshot");
        }
        $plans = [];
        foreach ($captured as [$sql, $bindings]) {
            $explain = $writer->prepare('EXPLAIN ' . $sql);
            foreach ($bindings as $index => [$value, $type]) {
                $explain->bindValue($index, $value, $type);
            }
            $explain->execute();
            foreach ($explain->fetchAll() as $row) {
                if ($row['table'] !== null) {
                    $plans[] = [$row['table'], $row['type'], $row['key'], $row['rows']];
                }
            }
        }
        $performance[$label] = ['samples' => count($elapsed), 'duration' => $stats($elapsed), 'select' => count($captured),
            'bucket' => count($result['grafik']['keuangan']['bucket']), 'operational_execute' => array_map($stats, $queryTimes), 'plan' => $plans];
    }
    echo '[PERF] ' . json_encode(['volume' => $volume, 'measurements' => $performance], JSON_THROW_ON_ERROR) . PHP_EOL;

    $changed = false;
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ReportProbe::class, [static function () use (&$changed, $pdo, $writer, $ids, $recentIds): void {
        if ($changed) {
            return;
        }
        $changed = true;
        try {
            $pdo->exec('UPDATE pengeluaran SET jumlah = jumlah WHERE 1 = 0');
            throw new RuntimeException('Snapshot Dashboard menerima UPDATE.');
        } catch (PDOException $error) {
            equalReport((int) $error->errorInfo[1], 1792, 'MySQL melarang UPDATE');
        }
        $writer->beginTransaction();
        $writer->prepare('UPDATE pengeluaran SET jumlah = 12.15 WHERE id_pengeluaran = ?')->execute([$ids['edit']]);
        $writer->prepare('UPDATE transaksi SET nama_pelanggan = ? WHERE id_transaksi = ?')->execute(['Dummy commit', $recentIds[0]]);
        $writer->commit();
    }]]);
    $snapshot = $read('2024-02-01', '2024-02-29');
    equalReport([$changed, $snapshot['kpi'], $snapshot['grafik'], $snapshot['transaksi_terbaru'], $snapshot['rincian_operasional']],
        [true, $feb['kpi'], $feb['grafik'], $feb['transaksi_terbaru'], $operations], 'Ringkasan, grafik, nota dan rincian membaca snapshot yang sama');
    $next = $read('2024-02-01', '2024-02-29');
    equalReport([$next['kpi']['laba_bersih'], $next['grafik']['keuangan']['bucket'][0]['nilai']['pengeluaran_operasional'],
        $next['transaksi_terbaru'][0]['nama_pelanggan']], ['76.45', '12.15', 'Dummy commit'], 'Commit terlihat pada pembacaan berikutnya');
    echo "[PASS] Commit bersamaan, snapshot tunggal dan penolakan UPDATE pada READ ONLY\n";

    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PDOStatement::class]);
    $added = [];
    for ($index = 0; $index < 3; $index++) {
        $pdo->beginTransaction();
        $added[] = $fixture->addDashboardOperation($index, $now->setTimezone(new DateTimeZone('Asia/Jakarta')));
        $pdo->commit();
        $current = $read('2024-02-01', '2024-02-29')['rincian_operasional'];
        equalReport(array_column($current, 'jumlah'), [2 + $index, 4 + $index, 4 + $index], 'Jumlah penuh melebihi preview');
        equalReport(array_map('count', array_column($current, 'baris')),
            [min(2 + $index, 3), min(4 + $index, 5), 3], 'Di bawah, tepat dan di atas batas 3/5/3');
    }
    equalReport(array_column($current['servis_proses']['baris'], 'id_transaksi'), array_column($added, 'service'), 'Servis tertua didahulukan, tie-break ID');
    equalReport(array_column($current['servis_proses']['baris'], 'total'), array_fill(0, 3, '9999999999999.99'), 'Presisi tagihan Servis Proses');
    equalReport(array_slice(array_column($current['stok_perlu_restok']['baris'], 'id_sparepart'), 1, 3), array_column($added, 'part'), 'Tie-break ID pada stok sama');
    equalReport(array_column($current['pengingat_servis']['baris'], 'id_jadwal'),
        [$reminders[0]['id_jadwal'], $reminders[1]['id_jadwal'], $added[0]['reminder']], 'Tie-break ID jadwal di batas preview');
    $listing = (new ReminderService($pdo))->listing([], $now);
    equalReport(array_column($current['pengingat_servis']['baris'], 'id_jadwal'),
        array_slice(array_column($listing['rows'], 'id_jadwal'), 0, 3), 'Kelayakan dan urutan sama dengan modul Pengingat Servis');
    equalReport($current['pengingat_servis']['jumlah'], $listing['count'], 'Hitungan sama dengan modul Pengingat Servis');
    $count = 0;
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ReportProbe::class, [static function () use (&$count): void { $count++; }]]);
    $read('2024-02-01', '2024-02-29');
    equalReport($count, 12, 'Hitungan SELECT tetap saat semua panel melebihi limit');
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PDOStatement::class]);
    echo "[PASS] Rincian operasional kosong, di bawah/tepat/di atas batas, urutan deterministik, presisi dan eligibility\n";
} catch (PDOException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    throw $error;
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    throw $error;
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->beginTransaction();
    $fixture->cleanup();
    $pdo->commit();
    equalReport(checksumReport($pdo), $baseline, 'Checksum seluruh tabel kembali ke baseline setelah cleanup');
}
