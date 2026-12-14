<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\ReadSnapshot;
use App\Models\FinancialBucket;
use App\Models\LicensePlate;
use App\Models\Sparepart;
use App\Repositories\DashboardRepository;
use App\Repositories\SparepartRepository;
use App\Repositories\TransactionRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class DashboardService
{
    private const TIMEZONE = 'Asia/Jakarta';
    private const RECENT_LIMIT = 5;
    private const ACTIVE_SERVICE_LIMIT = 3;
    private const RESTOCK_LIMIT = 5;
    private const REMINDER_LIMIT = 3;
    private const MAX_DAYS = 366;
    private const DAILY_MAX_DAYS = 31;
    private const SERIES = ['pendapatan', 'hpp_selesai', 'laba_kotor', 'laba_bersih',
        'kas_masuk', 'pengeluaran_operasional', 'kas_keluar', 'arus_kas_bersih'];
    private const DEFINITIONS = [
        'pendapatan' => ['periode', 'Tagihan setelah diskon transaksi Selesai menurut tanggal selesai.'],
        'laba_bersih' => ['periode', 'Laba bersih sederhana sesuai Laporan Keuangan.'],
        'kas_masuk' => ['periode', 'Pembayaran reguler aktual menurut tanggal bayar, termasuk DP dan pelunasan.'],
        'piutang' => ['cutoff', 'Saldo positif tagihan Selesai setelah pembayaran sampai cutoff dan jumlah nota bersaldo.'],
        'servis_proses' => ['terkini', 'Jumlah transaksi jenis Servis dengan status Proses saat dibaca.'],
        'transaksi_selesai' => ['periode', 'Jumlah nota Servis dan Retail menurut tanggal selesai.'],
        'komposisi_selesai' => ['periode', 'Jumlah nota Selesai per jenis transaksi.'],
        'persediaan' => ['cutoff', 'Nilai FIFO dan saldo persediaan berdasarkan histori batch sampai cutoff.'],
        'stok_habis' => ['terkini', 'Jumlah SKU aktif dengan stok nol.'],
        'stok_menipis' => ['terkini', 'Jumlah SKU aktif dengan stok 1 sampai ' . Sparepart::LOW_STOCK_MAX . ' unit.'],
        'pengingat_servis' => ['terkini', 'Jumlah jadwal eligible menurut Pengingat Servis, dari H-7 hingga lewat jatuh tempo.'],
        'kewajiban_refund' => ['cutoff', 'Kesepakatan refund dikurangi realisasi sampai cutoff dan jumlah nota yang masih memiliki kewajiban positif.'],
        'transaksi_terbaru' => ['terkini', 'Lima nota lintas jenis dan status berdasarkan tanggal pembuatan dan ID menurun.'],
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function read(array $input, ?DateTimeImmutable $now = null): array
    {
        $zone = new DateTimeZone(self::TIMEZONE);
        $today = ($now ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->setTime(0, 0);
        [$mode, $first, $last] = self::period($input, $today);
        $end = $last->modify('+1 day');
        $bucket = $first->diff($end)->days <= self::DAILY_MAX_DAYS ? FinancialBucket::Day : FinancialBucket::Month;

        return ReadSnapshot::run($this->pdo, function () use ($mode, $today, $first, $last, $end, $bucket): array {
            $financial = (new FinancialReportService($this->pdo))->activityAndPositions(
                $first->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $last == $today, $bucket,
            );
            $spareparts = new SparepartRepository($this->pdo);
            $stock = $spareparts->summary();
            $dashboard = new DashboardRepository($this->pdo);
            $activeServices = $dashboard->activeServices();
            $reminders = (new ReminderService($this->pdo))->eligibleOverview($today, self::REMINDER_LIMIT);
            $reminderCount = array_sum($reminders['counts']);
            $totals = $financial['totals'];
            $composition = ['servis' => $totals['servis_selesai'], 'retail' => $totals['retail_selesai']];
            $activity = array_intersect_key($totals, array_flip(self::SERIES));
            return [
                'zona_waktu' => self::TIMEZONE,
                'mata_uang' => 'IDR',
                'tanggal_acuan' => $today->format('Y-m-d'),
                'periode' => ['jenis' => $mode, 'awal' => $first->format('Y-m-d'), 'akhir' => $last->format('Y-m-d'),
                    'cutoff' => $last->format('Y-m-d'), 'batas_akhir_eksklusif' => $end->format('Y-m-d H:i:s')],
                'definisi' => array_map(static fn (array $entry): array => ['cakupan' => $entry[0], 'keterangan' => $entry[1]], self::DEFINITIONS),
                'definisi_keuangan' => $financial['definisi'],
                'kpi' => array_intersect_key($activity, array_flip(['pendapatan', 'laba_bersih', 'kas_masuk'])) + [
                    'piutang' => $financial['piutang']['saldo'],
                    'servis_proses' => $activeServices,
                    'transaksi_selesai' => $totals['transaksi_selesai'],
                ],
                'ringkasan_keuangan' => $activity + ['piutang' => $financial['piutang'],
                    'kewajiban_refund' => $financial['refund'], 'persediaan' => $financial['persediaan']],
                'ringkasan_operasional' => ['servis_proses' => $activeServices, 'transaksi_selesai' => $totals['transaksi_selesai']],
                'grafik' => ['keuangan' => self::chart($first, $end, $bucket, $financial), 'komposisi_selesai' => $composition],
                'perhatian' => [
                    'stok_habis' => ['jumlah_sku' => (int) $stock['habis'], 'url' => '/suku-cadang'],
                    'stok_menipis' => ['jumlah_sku' => (int) $stock['menipis'], 'url' => '/suku-cadang'],
                    'servis_proses' => ['jumlah_transaksi' => $activeServices, 'url' => '/transaksi'],
                    'pengingat_servis' => ['jumlah_jadwal' => $reminderCount, 'per_klasifikasi' => $reminders['counts'], 'url' => '/pengingat-servis'],
                    'piutang' => $financial['piutang'] + ['url' => '/laporan'],
                    'kewajiban_refund' => $financial['refund'] + ['url' => '/laporan'],
                ],
                'rincian_operasional' => [
                    'servis_proses' => [
                        'jumlah' => $activeServices,
                        'baris' => array_map(self::transactionCard(...), $dashboard->oldestActiveServices(self::ACTIVE_SERVICE_LIMIT)),
                        'url' => '/transaksi?jenis=servis&status_transaksi=proses',
                    ],
                    'stok_perlu_restok' => [
                        'jumlah' => (int) $stock['habis'] + (int) $stock['menipis'],
                        'baris' => array_map(self::stockCard(...), $spareparts->restock(self::RESTOCK_LIMIT)),
                        'url' => '/suku-cadang',
                    ],
                    'pengingat_servis' => [
                        'jumlah' => $reminderCount, 'baris' => $reminders['rows'], 'url' => '/pengingat-servis',
                    ],
                ],
                'transaksi_terbaru' => array_map(self::transactionCard(...), (new TransactionRepository($this->pdo))->recent(self::RECENT_LIMIT)),
                'tautan' => ['transaksi_baru' => '/transaksi/baru', 'transaksi' => '/transaksi', 'laporan' => '/laporan'],
            ];
        });
    }

    private static function period(array $input, DateTimeImmutable $today): array
    {
        $mode = TransactionInput::choice($input['periode'] ?? 'bulan', ['hari_ini', 'minggu', 'bulan', 'kustom'], 'periode');
        $allowed = $mode === 'kustom' ? ['periode', 'awal', 'akhir'] : ['periode'];
        foreach (array_diff(array_keys($input), $allowed) as $field) {
            throw TransactionInput::invalid((string) $field, 'Parameter tidak berlaku untuk periode Dashboard ini.');
        }
        [$first, $last] = match ($mode) {
            'hari_ini' => [$today, $today],
            'minggu' => [$today->modify('monday this week'), $today],
            'bulan' => [$today->modify('first day of this month'), $today],
            'kustom' => [
                new DateTimeImmutable(TransactionInput::date($input['awal'] ?? null, 'awal'), $today->getTimezone()),
                new DateTimeImmutable(TransactionInput::date($input['akhir'] ?? null, 'akhir'), $today->getTimezone()),
            ],
        };
        if ($last < $first || $last > $today || strlen($last->modify('+1 day')->format('Y-m-d')) !== 10) {
            throw TransactionInput::invalid('akhir', 'Tanggal akhir harus sejak tanggal awal sampai hari ini dan memiliki batas cutoff yang valid.');
        }
        if ($first->diff($last)->days >= self::MAX_DAYS) {
            throw TransactionInput::invalid('akhir', 'Periode Dashboard maksimal ' . self::MAX_DAYS . ' hari inklusif.');
        }
        return [$mode, $first, $last];
    }

    private static function chart(DateTimeImmutable $first, DateTimeImmutable $end, FinancialBucket $bucket, array $financial): array
    {
        $rows = [];
        $series = array_flip(self::SERIES);
        $date = $bucket === FinancialBucket::Day ? $first : $first->modify('first day of this month');
        while ($date < $end) {
            $key = $date->format('Y-m-d');
            $next = $date->modify($bucket === FinancialBucket::Day ? '+1 day' : '+1 month');
            $rows[] = ['bucket' => $key, 'awal' => max($date, $first)->format('Y-m-d'),
                'akhir' => min($next, $end)->modify('-1 day')->format('Y-m-d'),
                'nilai' => array_intersect_key($financial['activity'][$key] ?? $financial['empty'], $series)];
            $date = $next;
        }
        return ['granularitas' => $bucket->value, 'seri' => self::SERIES, 'bucket' => $rows];
    }

    private static function transactionCard(array $row): array
    {
        $row['no_polisi'] = $row['no_polisi'] === null ? null : LicensePlate::format($row['no_polisi']);
        $row['url'] = '/transaksi/detail?id_transaksi=' . $row['id_transaksi'];
        return $row;
    }

    private static function stockCard(array $row): array
    {
        $row['stok'] = (int) $row['stok'];
        $row['kondisi_stok'] = Sparepart::stockCondition($row['stok']);
        return $row;
    }
}
