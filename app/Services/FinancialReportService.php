<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\ReadSnapshot;
use App\Helpers\Rupiah;
use App\Models\FinancialBucket;
use App\Repositories\ExpenseRepository;
use App\Repositories\FinancialReportRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class FinancialReportService
{
    private const TIMEZONE = 'Asia/Jakarta';
    private const PAGE_SIZE = 20;
    private const ZERO = '0.00';
    private const REPORTS = [
        'pendapatan' => ['pendapatan'],
        'laba_rugi' => ['pendapatan', 'pembatalan'],
        'arus_kas' => ['arus_kas'],
        'piutang' => ['piutang', 'proses', 'refund'],
        'pengeluaran' => ['pengeluaran'],
        'persediaan' => ['mutasi', 'stok', 'batch'],
    ];
    private const DEFINITIONS = [
        'pendapatan' => [
            'total' => 'Jumlah tagihan setelah diskon transaksi Selesai menurut tanggal selesai, dirinci per jenis transaksi.',
            'subtotal_jasa' => 'Subtotal item jasa sebelum diskon.',
            'subtotal_sparepart' => 'Subtotal item suku cadang sebelum diskon.',
            'diskon' => 'Diskon transaksi tersimpan, disajikan tanpa alokasi ke jenis item.',
        ],
        'laba_rugi' => [
            'hpp_selesai' => 'Alokasi FIFO keluar dikurangi retur ke batch asal sampai waktu selesai.',
            'laba_kotor' => 'Pendapatan normal dikurangi HPP transaksi Selesai.',
            'beban_operasional' => 'Pengeluaran operasional tersimpan dalam periode kejadian.',
            'kerugian_stok_manual' => 'Modal FIFO pada mutasi pengeluaran manual dalam periode.',
            'dana_pembatalan_ditahan' => 'Pembayaran reguler sampai waktu batal dikurangi refund yang disepakati, diakui pada tanggal batal.',
            'hpp_pembatalan' => 'Modal FIFO pemakaian yang belum kembali pada waktu pembatalan.',
            'laba_bersih' => 'Laba kotor dikurangi beban operasional dan kerugian stok manual, ditambah dana ditahan, lalu dikurangi HPP pembatalan.',
        ],
        'arus_kas' => [
            'kas_masuk' => 'Pembayaran reguler aktual termasuk DP dan pelunasan, sebesar nominal yang dialokasikan ke tagihan.',
            'kas_keluar' => 'Pembelian stok dibayar, pengeluaran operasional, dan refund aktual berdasarkan tanggal kejadian.',
            'arus_kas_bersih' => 'Kas masuk dikurangi kas keluar dalam periode. Saldo awal kas tidak tersedia pada baseline.',
        ],
        'piutang' => [
            'piutang' => 'Saldo positif tagihan Selesai dikurangi pembayaran reguler sampai cutoff.',
            'proses' => 'Jumlah transaksi yang masih Proses pada cutoff dan pembayaran regulernya. Tagihan dan sisa tagihan tersedia dari snapshot hari berjalan.',
            'refund' => 'Kesepakatan refund pembatalan yang telah terjadi dikurangi refund yang telah direalisasikan hingga cutoff.',
            'jumlah_anomali_ledger' => 'Jumlah transaksi dengan indikasi urutan ledger atau nominal yang melanggar batas tagihan atau kesepakatan.',
        ],
        'pengeluaran' => [
            'nominal' => 'Jumlah biaya operasional tersimpan menurut tanggal kejadian. Edit mengikuti periode tanggal yang tersimpan.',
            'kategori' => 'Subtotal biaya menurut kategori tersimpan.',
            'metode' => 'Subtotal biaya menurut metode pembayaran tersimpan.',
        ],
        'persediaan' => [
            'stok' => 'Jumlah awal batch yang sudah masuk, dikurangi alokasi keluar dan ditambah retur sampai cutoff. Nilai memakai modal tiap batch.',
            'mutasi' => 'Jumlah, unit, dan nilai aktivitas menurut sumber mutasi. Nilai keluar serta retur berasal dari alokasi FIFO.',
            'mutasi_per_jenis' => 'Total aktivitas masuk, keluar dan pengembalian dalam periode.',
            'kerugian_stok_manual' => 'Nilai keluar FIFO pada sumber mutasi pengeluaran manual.',
        ],
        'transaksi' => [
            'rekaman' => 'Nota berdasarkan tanggal pembuatan dalam periode. Status dan pembayaran mengikuti keadaan pada cutoff.',
        ],
    ];

    private readonly FinancialReportRepository $repository;
    private readonly ExpenseRepository $expenses;

    public function __construct(private readonly PDO $pdo)
    {
        $this->repository = new FinancialReportRepository($pdo);
        $this->expenses = new ExpenseRepository($pdo);
    }

    public function read(array $input): array
    {
        $type = TransactionInput::choice($input['jenis'] ?? 'ringkasan',
            ['ringkasan', 'transaksi', ...array_keys(self::REPORTS)], 'jenis');
        $detail = $this->detailType($type, $input);
        $filters = $this->filters($input, $detail);
        $page = array_key_exists('page', $input) ? TransactionInput::positiveInt($input['page'], 'page') : 1;
        $first = TransactionInput::date($input['awal'] ?? null, 'awal');
        $last = TransactionInput::date($input['akhir'] ?? null, 'akhir');
        if ($last < $first) {
            throw TransactionInput::invalid('akhir', 'Tanggal akhir harus sama dengan atau sesudah tanggal awal.');
        }
        $timezone = new DateTimeZone(self::TIMEZONE);
        $start = $first . ' 00:00:00';
        $end = (new DateTimeImmutable($last, $timezone))->modify('+1 day')->format('Y-m-d H:i:s');
        if (strlen($end) !== 19) {
            throw TransactionInput::invalid('akhir', 'Batas hari setelah tanggal akhir harus dapat disimpan sebagai DATETIME.');
        }
        $currentDay = $last === (new DateTimeImmutable('today', $timezone))->format('Y-m-d');

        return ReadSnapshot::run($this->pdo, function () use ($type, $detail, $filters, $page, $first, $last, $start, $end, $currentDay): array {
            $reports = match ($type) {
                'ringkasan' => array_keys(self::REPORTS),
                'transaksi' => [],
                default => [$type],
            };
            $definitions = $detail === 'transaksi' ? [...$reports, 'transaksi'] : $reports;
            $data = [
                'jenis' => $type,
                'periode' => ['awal' => $first, 'akhir' => $last, 'zona_waktu' => self::TIMEZONE, 'cutoff' => $last,
                    'batas_akhir_eksklusif' => $end],
                'mata_uang' => 'IDR',
                'ringkasan' => $this->summaries($reports, $start, $end, $currentDay),
                'definisi' => array_intersect_key(self::DEFINITIONS, array_flip($definitions)),
            ];
            if ($detail !== null) {
                $data['detail'] = ['jenis' => $detail, 'filter' => (object) $filters]
                    + $this->repository->detail($detail, $start, $end, $currentDay, $filters, $page, self::PAGE_SIZE);
            }
            return $data;
        });
    }

    /** Financial activity and end positions on the read snapshot owned by the caller. */
    public function activityAndPositions(string $start, string $end, bool $currentDay, FinancialBucket $bucket): array
    {
        $recognition = self::byBucket($this->repository->recognition($start, $end, $bucket));
        $cashSources = self::byBucket($this->repository->cashSources($start, $end, $bucket));
        $expenses = self::byBucket($this->expenses->periodByBucket($start, $end, $bucket));
        $movements = self::byBucket($this->repository->inventoryMovements($start, $end, $bucket));
        $keys = array_keys($recognition + $cashSources + $expenses + $movements);

        $empty = self::activity([], [], [], []);
        $activity = [];
        foreach ($keys as $key) {
            $activity[$key] = self::activity($recognition[$key] ?? [], $cashSources[$key] ?? [], $expenses[$key] ?? [], $movements[$key] ?? []);
        }
        $totals = [];
        foreach ($empty as $field => $zero) {
            $values = array_column($activity, $field);
            $totals[$field] = is_int($zero) ? array_sum($values) : Rupiah::sumDecimals(...$values);
        }

        $positions = $this->repository->positions($end, $currentDay);
        $receivables = self::receivableTotals($positions, $currentDay);
        return [
            'activity' => $activity,
            'empty' => $empty,
            'totals' => $totals,
            'piutang' => $receivables['piutang'],
            'refund' => [
                'jumlah_transaksi' => $positions['batal']['jumlah_refund_tertunda'] ?? 0,
                'saldo' => $receivables['refund']['kewajiban'],
            ],
            'persediaan' => $this->repository->inventoryPosition($end),
            'definisi' => array_intersect_key(self::DEFINITIONS, self::REPORTS),
        ];
    }

    private static function byBucket(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row['bucket']][] = $row;
        }
        return $groups;
    }

    private static function activity(array $recognized, array $cashSources, array $expenses, array $movements): array
    {
        $revenue = self::revenue($recognized);
        $expense = Rupiah::sumDecimals(...array_column($expenses, 'nominal'));
        $profit = self::profit($recognized, $expense, self::manualLoss($movements));
        $cash = self::cash($cashSources, $expenses);
        return [
            'pendapatan' => $revenue['total'],
            'hpp_selesai' => $profit['hpp_selesai'],
            'laba_kotor' => $profit['laba_kotor'],
            'laba_bersih' => $profit['laba_bersih'],
            'pengeluaran_operasional' => $expense,
            'kas_masuk' => $cash['kas_masuk'],
            'kas_keluar' => $cash['kas_keluar'],
            'arus_kas_bersih' => $cash['arus_kas_bersih'],
            'transaksi_selesai' => $revenue['jumlah_transaksi'],
            'servis_selesai' => $revenue['per_jenis']['servis']['jumlah_transaksi'],
            'retail_selesai' => $revenue['per_jenis']['retail']['jumlah_transaksi'],
        ];
    }

    private function detailType(string $type, array $input): ?string
    {
        $choices = match ($type) {
            'ringkasan' => ['transaksi', ...array_unique(array_merge(...array_values(self::REPORTS)))],
            'transaksi' => ['transaksi'],
            default => self::REPORTS[$type],
        };
        if (array_key_exists('detail', $input)) {
            return TransactionInput::choice($input['detail'], $choices, 'detail');
        }
        return $type === 'transaksi' ? 'transaksi' : null;
    }

    private function filters(array $input, ?string $detail): array
    {
        $allowed = ['awal', 'akhir', 'jenis', 'detail'];
        if ($detail !== null) {
            $allowed[] = 'page';
        }
        $filters = [];
        if ($detail === 'transaksi') {
            foreach (['jenis_transaksi' => ['servis', 'retail'], 'status_transaksi' => ['proses', 'selesai', 'batal']] as $key => $choices) {
                $allowed[] = $key;
                if (array_key_exists($key, $input)) {
                    $filters[$key] = TransactionInput::choice($input[$key], $choices, $key);
                }
            }
        }
        foreach (array_diff(array_keys($input), $allowed) as $key) {
            throw TransactionInput::invalid((string) $key, 'Parameter tidak berlaku untuk laporan ini.');
        }
        return $filters;
    }

    private function summaries(array $reports, string $start, string $end, bool $currentDay): array
    {
        $selection = array_fill_keys($reports, true);
        $recognized = isset($selection['pendapatan']) || isset($selection['laba_rugi'])
            ? $this->repository->recognition($start, $end) : [];
        $expenses = isset($selection['pengeluaran']) || isset($selection['laba_rugi']) || isset($selection['arus_kas'])
            ? $this->expenses->periodSummary($start, $end) : [];
        $movements = isset($selection['persediaan']) || isset($selection['laba_rugi'])
            ? $this->repository->inventoryMovements($start, $end) : [];
        $manualLoss = self::manualLoss($movements);
        $result = [];
        foreach ($reports as $report) {
            $result[$report] = match ($report) {
                'pendapatan' => self::revenue($recognized),
                'laba_rugi' => self::profit($recognized, $expenses['nominal'], $manualLoss),
                'arus_kas' => self::cash($this->repository->cashSources($start, $end), $expenses['metode']),
                'piutang' => self::receivableTotals($this->repository->positions($end, $currentDay), $currentDay),
                'pengeluaran' => $expenses,
                'persediaan' => $this->inventory($end, $movements, $manualLoss),
            };
        }
        return $result;
    }

    private static function manualLoss(array $movements): string
    {
        return array_column($movements, 'nilai', 'sumber_mutasi')['pengeluaran_manual'] ?? self::ZERO;
    }

    private function inventory(string $end, array $movements, string $manualLoss): array
    {
        $byType = array_fill_keys(['masuk', 'keluar', 'pengembalian'],
            ['jumlah_mutasi' => 0, 'jumlah_unit' => '0', 'nilai' => self::ZERO]);
        foreach ($movements as $row) {
            $kind = $row['jenis'];
            $summary = $byType[$kind];
            $byType[$kind] = [
                'jumlah_mutasi' => $summary['jumlah_mutasi'] + $row['jumlah_mutasi'],
                'jumlah_unit' => (string) ((int) $summary['jumlah_unit'] + (int) $row['jumlah_unit']),
                'nilai' => Rupiah::sumDecimals($summary['nilai'], $row['nilai']),
            ];
        }
        return [
            'stok' => $this->repository->inventoryPosition($end),
            'mutasi_per_jenis' => $byType,
            'mutasi' => $movements,
            'kerugian_stok_manual' => $manualLoss,
        ];
    }

    private static function revenue(array $recognized): array
    {
        $completed = array_column(array_filter($recognized, static fn (array $row): bool => $row['status_transaksi'] === 'selesai'),
            null, 'jenis');
        $zeros = ['total' => self::ZERO, 'subtotal_jasa' => self::ZERO, 'subtotal_sparepart' => self::ZERO,
            'diskon' => self::ZERO, 'jumlah_transaksi' => 0];
        $byType = [];
        foreach (['servis', 'retail'] as $kind) {
            $byType[$kind] = array_intersect_key($completed[$kind] ?? [], $zeros) + $zeros;
        }
        return [
            'total' => Rupiah::sumDecimals(...array_column($byType, 'total')),
            'subtotal_jasa' => Rupiah::sumDecimals(...array_column($byType, 'subtotal_jasa')),
            'subtotal_sparepart' => Rupiah::sumDecimals(...array_column($byType, 'subtotal_sparepart')),
            'diskon' => Rupiah::sumDecimals(...array_column($byType, 'diskon')),
            'jumlah_transaksi' => array_sum(array_column($byType, 'jumlah_transaksi')),
            'per_jenis' => $byType,
        ];
    }

    private static function profit(array $recognized, string $expenses, string $manualLoss): array
    {
        $completed = array_filter($recognized, static fn (array $row): bool => $row['status_transaksi'] === 'selesai');
        $cancelled = array_filter($recognized, static fn (array $row): bool => $row['status_transaksi'] === 'batal');
        $revenue = Rupiah::sumDecimals(...array_column($completed, 'total'));
        $cost = Rupiah::sumDecimals(...array_column($completed, 'hpp'));
        $cancelledCost = Rupiah::sumDecimals(...array_column($cancelled, 'hpp'));
        $retained = Rupiah::sumDecimals(...array_column($cancelled, 'dana_ditahan'));
        $gross = Rupiah::sumDecimals($revenue, self::negate($cost));
        return [
            'pendapatan_normal' => $revenue,
            'hpp_selesai' => $cost,
            'laba_kotor' => $gross,
            'beban_operasional' => $expenses,
            'kerugian_stok_manual' => $manualLoss,
            'pembayaran_sebelum_batal' => Rupiah::sumDecimals(...array_column($cancelled, 'pembayaran_sebelum_batal')),
            'refund_disepakati' => Rupiah::sumDecimals(...array_column($cancelled, 'refund_disepakati')),
            'dana_pembatalan_ditahan' => $retained,
            'hpp_pembatalan' => $cancelledCost,
            'laba_bersih' => Rupiah::sumDecimals($gross, self::negate($expenses), self::negate($manualLoss),
                $retained, self::negate($cancelledCost)),
        ];
    }

    private static function cash(array $cashSources, array $expensesByMethod): array
    {
        $zeros = array_fill_keys(['pembayaran', 'pembelian', 'pengeluaran', 'refund'], self::ZERO);
        $byMethod = array_fill_keys(array_keys(ExpenseService::METHODS), $zeros);
        foreach ($cashSources as $row) {
            $byMethod[$row['metode']][$row['sumber']] = $row['nominal'];
        }
        foreach ($expensesByMethod as $row) {
            $byMethod[$row['metode']]['pengeluaran'] = $row['nominal'];
        }
        $totals = [];
        foreach (array_keys($zeros) as $source) {
            $totals[$source] = Rupiah::sumDecimals(...array_column($byMethod, $source));
        }
        return self::cashTotals($totals) + ['per_metode' => array_map(self::cashTotals(...), $byMethod)];
    }

    private static function cashTotals(array $sources): array
    {
        $in = $sources['pembayaran'];
        $out = Rupiah::sumDecimals($sources['pembelian'], $sources['pengeluaran'], $sources['refund']);
        return ['kas_masuk' => $in, 'kas_keluar' => $out, 'arus_kas_bersih' => Rupiah::sumDecimals($in, self::negate($out))]
            + $sources;
    }

    private static function receivableTotals(array $positions, bool $currentDay): array
    {
        $completed = $positions['selesai'] ?? [];
        $working = $positions['proses'] ?? [];
        $cancelled = $positions['batal'] ?? [];
        return [
            'piutang' => ['jumlah_transaksi' => $completed['jumlah_bersaldo'] ?? 0, 'saldo' => $completed['saldo_positif'] ?? self::ZERO],
            'proses' => [
                'jumlah_transaksi' => $working['jumlah_transaksi'] ?? 0,
                'pembayaran' => $working['pembayaran'] ?? self::ZERO,
                'tagihan' => $working === [] ? self::ZERO : $working['total'],
                'sisa_tagihan' => $working === [] ? self::ZERO : $working['sisa_tagihan'],
                'status_tagihan' => match (true) {
                    $working === [] => 'kosong',
                    $currentDay => 'snapshot_hari_ini',
                    default => 'tidak_tersedia',
                },
            ],
            'refund' => [
                'jumlah_pembatalan' => $cancelled['jumlah_transaksi'] ?? 0,
                'refund_disepakati' => $cancelled['refund_disepakati'] ?? self::ZERO,
                'refund_aktual' => $cancelled['refund_aktual'] ?? self::ZERO,
                'kewajiban' => $cancelled['sisa_refund'] ?? self::ZERO,
            ],
            'jumlah_anomali_ledger' => array_sum(array_column($positions, 'jumlah_anomali_ledger')),
        ];
    }

    private static function negate(string $amount): string
    {
        return str_starts_with($amount, '-') ? substr($amount, 1) : '-' . $amount;
    }
}
