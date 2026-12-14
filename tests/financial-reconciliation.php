<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\InventoryAuditRepository;
use App\Repositories\InventoryRepository;
use App\Repositories\TransactionAuditRepository;
use App\Services\FinancialReportService;
use App\Services\TransactionInput;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function financialChecksums(PDO $pdo): array
{
    $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN);
    $checksums = $pdo->query('CHECKSUM TABLE `' . implode('`, `', $tables) . '`')->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($checksums) !== 16 || in_array(null, $checksums, true)) {
        throw new RuntimeException('Checksum baseline 16 tabel tidak tersedia.');
    }
    return $checksums;
}

/** Compare independently stored source totals in a period that includes all stock movements and ledger entries. */
function reconcileFinance(PDO $pdo, string $first, string $last): array
{
    $before = financialChecksums($pdo);
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $pdo->beginTransaction();
    try {
        $transactions = new TransactionAuditRepository($pdo);
        $inventory = new InventoryRepository($pdo);
        $checks = $transactions->discrepancies() + $inventory->allocationDiscrepancies()
            + (new InventoryAuditRepository($pdo))->discrepancies() + ['stock_mismatches' => $inventory->summary()['mismatches']];
        $counts = $transactions->summary();
        $source = $pdo->prepare(<<<'SQL'
            WITH bounds AS (SELECT CAST(? AS DATE) AS first, DATE_ADD(CAST(? AS DATE), INTERVAL 1 DAY) AS last),
            bills AS (SELECT id_transaksi, jenis, total, diskon, status_transaksi, refund_disepakati,
                COALESCE(tanggal_selesai, tanggal_batal) AS settled FROM transaksi),
            sales AS (SELECT * FROM bills, bounds WHERE status_transaksi = 'selesai' AND settled >= first AND settled < last),
            cancelled AS (SELECT * FROM bills, bounds WHERE status_transaksi = 'batal' AND settled >= first AND settled < last),
            ledger AS (SELECT id_transaksi, SUM(IF(jenis = 'pembayaran', jumlah, 0)) AS paid,
                SUM(IF(jenis = 'refund', jumlah, 0)) AS refunded FROM pembayaran GROUP BY id_transaksi),
            totals AS (SELECT
                COALESCE((SELECT SUM(total) FROM sales WHERE jenis = 'servis'), 0.00) AS service,
                COALESCE((SELECT SUM(total) FROM sales WHERE jenis = 'retail'), 0.00) AS retail,
                COALESCE((SELECT SUM(diskon) FROM sales), 0.00) AS discount,
                COALESCE((SELECT SUM(subtotal) FROM transaksi_detail JOIN sales USING (id_transaksi) WHERE tipe = 'jasa'), 0.00) AS labor,
                COALESCE((SELECT SUM(subtotal) FROM transaksi_detail JOIN sales USING (id_transaksi) WHERE tipe = 'sparepart'), 0.00) AS parts,
                COALESCE((SELECT SUM(total_hpp) FROM transaksi_detail JOIN sales USING (id_transaksi)), 0.00) AS hpp,
                COALESCE((SELECT SUM(total_hpp) FROM transaksi_detail JOIN cancelled USING (id_transaksi)), 0.00) AS cancellation_hpp,
                COALESCE((SELECT SUM(COALESCE(paid, 0) - refund_disepakati) FROM cancelled LEFT JOIN ledger USING (id_transaksi)), 0.00) AS retained,
                COALESCE((SELECT SUM(jumlah) FROM pengeluaran, bounds WHERE tanggal >= first AND tanggal < last), 0.00) AS expenses,
                COALESCE((SELECT SUM(jumlah) FROM pembayaran, bounds WHERE jenis = 'pembayaran' AND tanggal >= first AND tanggal < last), 0.00) AS received,
                COALESCE((SELECT SUM(jumlah) FROM pembayaran, bounds WHERE jenis = 'refund' AND tanggal >= first AND tanggal < last), 0.00) AS refunded,
                COALESCE((SELECT SUM(jumlah_awal * harga_modal) FROM batch_stok JOIN persediaan USING (id_persediaan), bounds
                    WHERE sumber_mutasi = 'pembelian' AND tanggal_masuk >= first AND tanggal_masuk < last), 0.00) AS purchases,
                COALESCE((SELECT SUM(a.jumlah * b.harga_modal) FROM alokasi_stok a JOIN batch_stok b USING (id_batch)
                    JOIN persediaan p ON p.id_persediaan = a.id_persediaan CROSS JOIN bounds
                    WHERE p.sumber_mutasi = 'pengeluaran_manual' AND p.tanggal >= first AND p.tanggal < last), 0.00) AS manual_loss,
                COALESCE((SELECT SUM(GREATEST(total - COALESCE(paid, 0), 0)) FROM bills LEFT JOIN ledger USING (id_transaksi)
                    CROSS JOIN bounds WHERE status_transaksi = 'selesai' AND settled < last), 0.00) AS receivables,
                COALESCE((SELECT SUM(refund_disepakati - COALESCE(refunded, 0)) FROM bills LEFT JOIN ledger USING (id_transaksi)
                    CROSS JOIN bounds WHERE status_transaksi = 'batal' AND settled < last), 0.00) AS refund_due,
                COALESCE((SELECT SUM(jumlah_sisa) FROM batch_stok), 0) AS stock_units,
                COALESCE((SELECT SUM(jumlah_sisa * harga_modal) FROM batch_stok), 0.00) AS stock_value)
            SELECT totals.*, labor + parts - discount AS revenue, labor + parts - discount - hpp AS gross,
                labor + parts - discount - hpp - expenses - manual_loss + retained - cancellation_hpp AS profit,
                purchases + expenses + refunded AS cash_out, received - purchases - expenses - refunded AS cash_net
            FROM totals
            SQL);
        $end = (new DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d');
        $later = $pdo->prepare("SELECT EXISTS (SELECT 1 FROM persediaan WHERE tanggal >= ?)
            OR EXISTS (SELECT 1 FROM pembayaran WHERE tanggal >= ?)");
        $later->execute([$end, $end]);
        if ($later->fetchColumn()) {
            throw new RuntimeException('Rekonsiliasi saldo batch/ledger saat ini memerlukan cutoff setelah mutasi dan pembayaran terakhir.');
        }
        $source->execute([$first, $last]);
        $expected = $source->fetch();
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    $summary = (new FinancialReportService($pdo))->read(['awal' => $first, 'akhir' => $last])['ringkasan'];
    ['pendapatan' => $revenue, 'laba_rugi' => $profit, 'arus_kas' => $cash, 'piutang' => $position] = $summary;
    $actual = [
        'service' => $revenue['per_jenis']['servis']['total'], 'retail' => $revenue['per_jenis']['retail']['total'],
        'discount' => $revenue['diskon'], 'labor' => $revenue['subtotal_jasa'], 'parts' => $revenue['subtotal_sparepart'],
        'hpp' => $profit['hpp_selesai'], 'cancellation_hpp' => $profit['hpp_pembatalan'], 'retained' => $profit['dana_pembatalan_ditahan'],
        'expenses' => $summary['pengeluaran']['nominal'], 'received' => $cash['kas_masuk'], 'refunded' => $cash['refund'],
        'purchases' => $cash['pembelian'], 'manual_loss' => $profit['kerugian_stok_manual'],
        'receivables' => $position['piutang']['saldo'], 'refund_due' => $position['refund']['kewajiban'],
        'stock_units' => $summary['persediaan']['stok']['jumlah_unit'], 'stock_value' => $summary['persediaan']['stok']['nilai'],
        'revenue' => $revenue['total'], 'gross' => $profit['laba_kotor'], 'profit' => $profit['laba_bersih'],
        'cash_out' => $cash['kas_keluar'], 'cash_net' => $cash['arus_kas_bersih'],
    ];
    $differences = [];
    foreach ($expected as $metric => $value) {
        if ((string) $value !== (string) $actual[$metric]) {
            $differences[$metric] = [$value, $actual[$metric]];
        }
    }
    return ['period' => [$first, $last], 'counts' => $counts, 'actual' => $actual, 'differences' => $differences,
        'checks' => $checks, 'checksum_identical' => $before === financialChecksums($pdo)];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = Database::connect(Database::settingsForLocalTools($config['environment']));
if (($argv[1] ?? '') === '--checksum') {
    echo json_encode(financialChecksums($pdo), JSON_THROW_ON_ERROR) . PHP_EOL;
    exit;
}
$first = TransactionInput::date($argv[1] ?? null, 'awal');
$last = TransactionInput::date($argv[2] ?? null, 'akhir');
$result = reconcileFinance($pdo, $first, $last);
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
exit($result['differences'] !== [] || array_sum($result['checks']) !== 0 || !$result['checksum_identical'] ? 1 : 0);
