<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\InventoryAuditRepository;
use App\Repositories\InventoryRepository;
use App\Repositories\TransactionAuditRepository;
use App\Services\InventoryProblem;
use App\Services\InventoryService;
use App\Services\PersistentIdempotencyService;
use App\Services\TransactionProblem;
use App\Services\TransactionService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class FailingTransactionStatement extends PDOStatement
{
    protected function __construct()
    {
    }

    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->queryString, 'INSERT INTO transaksi_detail')) {
            throw new PDOException('Kegagalan INSERT detail fixture.');
        }
        return parent::execute($params);
    }
}

function expectTransaction(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo '[PASS] ' . $message . PHP_EOL;
}

function transactionRejects(int $status, Closure $operation): bool
{
    try {
        $operation();
    } catch (TransactionProblem | InventoryProblem $error) {
        if ($error->status === $status) {
            return true;
        }
        throw new RuntimeException("Status {$error->status} berbeda dari {$status}: {$error->getMessage()}");
    }
    throw new RuntimeException("Operasi semestinya gagal dengan status {$status}.");
}

final class TransactionFixture
{
    public readonly int $user;
    public readonly int $other;
    private readonly string $prefix;

    public function __construct(public readonly PDO $pdo, private readonly string $tag)
    {
        $this->prefix = 'TRX-' . $tag . '-';
        $this->user = (int) $this->query('SELECT id_user FROM users WHERE username = ?', ["auth-{$tag}-active"])->fetchColumn();
        $this->other = (int) $this->query('SELECT id_user FROM users WHERE username = ?', ["auth-{$tag}-revoke"])->fetchColumn();
        if (!$this->user || !$this->other) {
            throw new RuntimeException('Administrator fixture tidak tersedia.');
        }
    }

    public function setup(): array
    {
        $customer = $this->customer('Pelanggan');
        $otherCustomer = $this->customer('Pemilik Lain');
        $inactiveCustomer = $this->customer('Nonaktif', false);
        $vehicle = $this->vehicle($customer, 'A');
        $inactiveVehicle = $this->vehicle($customer, 'B', false);
        $labor = $this->labor('Ganti Oli', '50000.00');
        $zero = $this->labor('Gratis', '0.00');
        $odd = $this->labor('Desimal', '105.51');
        $large = $this->labor('Kapasitas', '9999999999999.99');
        $inactiveLabor = $this->labor('Nonaktif', '1.00', false);
        $oil = $this->part('OIL', 80000, [2 => 50000, 5 => 60000]);
        $small = $this->part('SMALL', 1000, [1 => 100]);
        $inactivePart = $this->part('INACTIVE', 1000, [], false);
        return compact('customer', 'otherCustomer', 'inactiveCustomer', 'vehicle', 'inactiveVehicle', 'labor', 'zero', 'odd',
            'large', 'inactiveLabor', 'oil', 'small', 'inactivePart') + ['user' => $this->user, 'other' => $this->other];
    }

    public function financialMaster(): array
    {
        $customer = $this->customer('Dummy <b>Integrasi</b>');
        $vehicle = $this->vehicle($customer, 'F');
        $labor = $this->labor('Jasa Integrasi', '175000.00');
        $main = $this->part('FINANCE', 150000);
        $cross = $this->part('CUTOFF', 80000);
        return compact('customer', 'vehicle', 'labor', 'main', 'cross') + ['user' => $this->user];
    }

    public function cleanup(): void
    {
        $this->pdo->beginTransaction();
        $this->query('UPDATE sparepart SET kode_sparepart = nama_sparepart WHERE nama_sparepart = ? AND kode_sparepart = ?',
            [$this->prefix . 'FILTER', $this->filterCode()]);
        $this->query('DELETE FROM idempotency_keys WHERE id_user IN (?, ?)', [$this->user, $this->other]);
        $this->query('DELETE r FROM riwayat_pengingat r JOIN jadwal_servis j USING (id_jadwal)
            JOIN transaksi t USING (id_transaksi) WHERE t.id_user IN (?, ?)', [$this->user, $this->other]);
        $this->query('DELETE j FROM jadwal_servis j JOIN transaksi t USING (id_transaksi) WHERE t.id_user IN (?, ?)', [$this->user, $this->other]);
        $this->query('DELETE p FROM pembayaran p JOIN transaksi t USING (id_transaksi) WHERE t.id_user IN (?, ?)', [$this->user, $this->other]);
        foreach (['IS NOT NULL', 'IS NULL'] as $condition) {
            $this->query("DELETE a FROM alokasi_stok a JOIN persediaan p USING (id_persediaan)
                JOIN sparepart s USING (id_sparepart) WHERE s.kode_sparepart LIKE ? AND a.id_alokasi_asal {$condition}", [$this->prefix . '%']);
        }
        foreach (['batch_stok', 'riwayat_harga'] as $table) {
            $join = $table === 'batch_stok' ? 'JOIN persediaan p USING (id_persediaan)' : '';
            $this->query("DELETE child FROM {$table} child {$join} JOIN sparepart s USING (id_sparepart) WHERE s.kode_sparepart LIKE ?",
                [$this->prefix . '%']);
        }
        $this->query('DELETE p FROM persediaan p JOIN sparepart s USING (id_sparepart) WHERE s.kode_sparepart LIKE ?', [$this->prefix . '%']);
        $this->query('DELETE d FROM transaksi_detail d JOIN transaksi t USING (id_transaksi) WHERE t.id_user IN (?, ?)', [$this->user, $this->other]);
        $this->query('DELETE FROM transaksi WHERE id_user IN (?, ?)', [$this->user, $this->other]);
        $this->query('DELETE FROM sparepart WHERE kode_sparepart LIKE ?', [$this->prefix . '%']);
        $this->query('DELETE FROM jasa WHERE nama_jasa LIKE ?', [$this->prefix . '%']);
        $this->query('DELETE v FROM kendaraan v JOIN pelanggan p USING (id_pelanggan) WHERE p.nama_pelanggan LIKE ?', [$this->prefix . '%']);
        $this->query('DELETE FROM pelanggan WHERE nama_pelanggan LIKE ?', [$this->prefix . '%']);
        $this->pdo->commit();
    }

    public function stock(int $id): array
    {
        return $this->query("SELECT s.stok, COALESCE(SUM(b.jumlah_sisa * b.harga_modal), 0.00) AS nilai,
            (SELECT COUNT(*) FROM persediaan WHERE id_sparepart = s.id_sparepart AND jenis = 'keluar') AS keluar
            FROM sparepart s LEFT JOIN persediaan p USING (id_sparepart) LEFT JOIN batch_stok b USING (id_persediaan)
            WHERE s.id_sparepart = ? AND s.kode_sparepart LIKE ? GROUP BY s.id_sparepart", [$id, $this->prefix . '%'])->fetch();
    }

    public function integrationTotals(int $part, int $service, int $retail): array
    {
        return $this->query("WITH sales AS (
                SELECT id_transaksi, total FROM transaksi WHERE id_user = ? AND id_transaksi IN (?, ?)
                    AND status_transaksi = 'selesai'
            ), bill AS (
                SELECT COUNT(*) AS completed, SUM(total) AS sales_total FROM sales
            ), cost AS (
                SELECT SUM(total_hpp) AS hpp FROM transaksi_detail JOIN sales USING (id_transaksi)
            )
            SELECT bill.*, cost.*, bill.sales_total - cost.hpp AS margin,
                (SELECT COALESCE(SUM(p.jumlah * p.harga_beli), 0.00) FROM persediaan p JOIN sparepart s USING (id_sparepart)
                    WHERE p.id_sparepart = ? AND s.kode_sparepart LIKE ? AND p.sumber_mutasi = 'pembelian') AS cash_out,
                (SELECT COALESCE(SUM(p.jumlah), 0.00) FROM pembayaran p JOIN sales USING (id_transaksi)
                    WHERE p.jenis = 'pembayaran') AS cash_in,
                (SELECT COUNT(*) FROM pembayaran JOIN sales USING (id_transaksi)) AS payment_rows,
                (SELECT COUNT(*) FROM jadwal_servis JOIN sales USING (id_transaksi)) AS schedule_rows
            FROM bill CROSS JOIN cost", [$this->user, $service, $retail, $part, $this->prefix . '%'])->fetch();
    }

    public function auditProbe(int $service): array
    {
        $this->pdo->beginTransaction();
        try {
            $before = $this->auditDiscrepancies();
            $this->query("UPDATE transaksi SET subtotal = subtotal + 1, total = total + 1, status_pembayaran = 'lunas'
                WHERE id_transaksi = ? AND id_user = ? AND jenis = 'servis'", [$service, $this->user]);
            $this->query("UPDATE transaksi_detail d JOIN transaksi t USING (id_transaksi)
                SET d.total_hpp = d.total_hpp + 1, d.nama_item = '', d.qty = 4, d.subtotal = 4 * d.harga
                WHERE t.id_transaksi = ? AND t.id_user = ? AND t.jenis = 'servis' AND d.tipe = 'sparepart'",
                [$service, $this->user]);
            $altered = $this->auditDiscrepancies();
        } finally {
            $this->pdo->rollBack();
        }
        return ['before' => $before, 'altered' => $altered, 'after' => $this->auditDiscrepancies()];
    }

    public function pay(int $id, string $amount): void
    {
        $this->query("INSERT INTO pembayaran (id_transaksi, id_user, jenis, tanggal, metode, jumlah)
            SELECT id_transaksi, id_user, 'pembayaran', NOW(), 'transfer', ? FROM transaksi WHERE id_transaksi = ? AND id_user = ?",
            [$amount, $id, $this->user]);
        $this->query("UPDATE transaksi SET status_pembayaran = IF(total = ?, 'lunas', 'sebagian') WHERE id_transaksi = ? AND id_user = ?",
            [$amount, $id, $this->user]);
    }

    public function paymentAuditProbe(int $completed, int $canceled): array
    {
        $this->pdo->beginTransaction();
        try {
            $before = $this->auditDiscrepancies();
            // Equal extra payment and refund leave the net amount and Lunas badge unchanged.
            $this->query("INSERT INTO pembayaran (id_transaksi, id_user, jenis, tanggal, metode, jumlah)
                SELECT id_transaksi, id_user, 'pembayaran', DATE_SUB(tanggal, INTERVAL 1 SECOND), 'tunai', 1
                FROM transaksi WHERE id_transaksi = ? AND id_user = ? AND status_transaksi = 'selesai'
                UNION ALL
                SELECT id_transaksi, id_user, 'refund', tanggal_selesai, 'transfer', 1
                FROM transaksi WHERE id_transaksi = ? AND id_user = ? AND status_transaksi = 'selesai'",
                [$completed, $this->user, $completed, $this->user]);
            $this->query("UPDATE transaksi SET refund_disepakati = refund_disepakati - 1
                WHERE id_transaksi = ? AND id_user = ? AND status_transaksi = 'batal'", [$canceled, $this->user]);
            $altered = $this->auditDiscrepancies();
        } finally {
            $this->pdo->rollBack();
        }
        return ['before' => $before, 'altered' => $altered, 'after' => $this->auditDiscrepancies()];
    }

    private function auditDiscrepancies(): array
    {
        return (new TransactionAuditRepository($this->pdo))->discrepancies()
            + (new InventoryRepository($this->pdo))->allocationDiscrepancies()
            + (new InventoryAuditRepository($this->pdo))->discrepancies();
    }

    public function posList(): int
    {
        $retail = 0;
        for ($index = 1; $index <= 12; $index++) {
            $status = $index === 12 ? 'batal' : 'proses';
            $this->query("INSERT INTO transaksi (id_user, no_nota, jenis, tanggal, subtotal, total,
                status_transaksi, status_pembayaran, tanggal_batal, alasan_batal)
                VALUES (?, ?, 'retail', '2026-12-01 09:00:00', 0, 0, ?, 'lunas', ?, ?)", [
                $this->user, 'POS-' . substr($this->tag, 0, 12) . '-' . $index, $status,
                $status === 'batal' ? '2026-12-01 10:00:00' : null, $status === 'batal' ? 'Fixture' : null,
            ]);
            $retail = (int) $this->pdo->lastInsertId();
        }
        return $retail;
    }

    public function posCounts(): array
    {
        $counts = [];
        foreach ($this->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            if (!preg_match('/\A[a-z_]+\z/', $table)) {
                throw new RuntimeException('Nama tabel fixture tidak valid.');
            }
            $counts[$table] = (int) $this->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        }
        return $counts;
    }

    public function receiptStress(int $customer): array
    {
        $suffix = str_repeat('KomponenPanjang', 4) . ' <Dummy>';
        $this->query('UPDATE pelanggan SET nama_pelanggan = ? WHERE id_pelanggan = ? AND nama_pelanggan LIKE ?',
            [$this->prefix . $suffix, $customer, $this->prefix . '%']);
        $lines = [];
        for ($index = 0; $index < 25; $index++) {
            $price = $index === 0 ? '9999999999975.99' : '1.00';
            $id = $this->labor($index . ' ' . $suffix, $price);
            $lines[] = ['tipe' => 'jasa', 'id_jasa' => $id, 'qty' => 1, 'harga_dilihat' => $price];
        }
        return $lines;
    }

    public function receiptChecksum(): array
    {
        $checksums = [];
        foreach (array_keys($this->posCounts()) as $table) {
            $checksums[$table] = $this->query("CHECKSUM TABLE `{$table}` EXTENDED")->fetchColumn(1);
        }
        return $checksums;
    }

    private function filterCode(): string
    {
        return '00' . hexdec(substr($this->tag, 0, 12));
    }

    public function retailFilter(): string
    {
        $id = $this->part('FILTER', 40000);
        $this->query('UPDATE sparepart SET kode_sparepart = ? WHERE id_sparepart = ?', [$this->filterCode(), $id]);
        return $this->filterCode();
    }

    public function keySaved(string $key): int
    {
        return (int) $this->query('SELECT id_transaksi IS NOT NULL FROM idempotency_keys WHERE key_hash = ?', [hash('sha256', $key, true)])->fetchColumn();
    }

    public function guard(string $action, int $id): void
    {
        $this->pdo->beginTransaction();
        switch ($action) {
            case 'price':
                $this->query('UPDATE sparepart SET harga_jual = harga_jual + 1000 WHERE id_sparepart = ? AND kode_sparepart LIKE ?', [$id, $this->prefix . '%']);
                break;
            case 'part':
                $this->query('UPDATE sparepart SET is_active = 0 WHERE id_sparepart = ? AND kode_sparepart LIKE ?', [$id, $this->prefix . '%']);
                break;
            case 'customer':
                $this->query('UPDATE pelanggan SET is_active = 0 WHERE id_pelanggan = ? AND nama_pelanggan LIKE ?', [$id, $this->prefix . '%']);
                break;
            case 'vehicle':
                $this->query('UPDATE kendaraan v JOIN pelanggan p USING (id_pelanggan) SET v.is_active = 0
                    WHERE id_kendaraan = ? AND nama_pelanggan LIKE ?', [$id, $this->prefix . '%']);
                break;
            case 'delete-labor':
                $this->query('DELETE FROM jasa WHERE id_jasa = ? AND nama_jasa LIKE ?', [$id, $this->prefix . '%']);
                break;
            case 'lock':
                $this->query('SELECT id_sparepart FROM sparepart WHERE id_sparepart = ? AND kode_sparepart LIKE ? FOR UPDATE', [$id, $this->prefix . '%']);
                break;
            case 'transaction':
                $this->query('SELECT id_transaksi FROM transaksi WHERE id_transaksi = ? AND id_user = ? FOR UPDATE', [$id, $this->user]);
                break;
            default:
                throw new RuntimeException('Aksi kunci fixture tidak valid.');
        }
        echo "LOCKED\n";
        fflush(STDOUT);
        if (trim((string) fgets(STDIN)) === 'commit') {
            $this->pdo->commit();
        } else {
            $this->pdo->rollBack();
        }
    }

    public function part(string $suffix, int $price, array $batches = [], bool $active = true): int
    {
        $this->query('INSERT INTO sparepart (kode_sparepart, nama_sparepart, harga_beli, harga_jual, stok, satuan, is_active)
            VALUES (?, ?, 0, ?, 0, ?, ?)', [$this->prefix . $suffix, $this->prefix . $suffix, $price, 'unit', (int) $active]);
        $id = (int) $this->pdo->lastInsertId();
        $inventory = new InventoryService($this->pdo, new InventoryRepository($this->pdo));
        $source = 'stok_awal';
        foreach ($batches as $qty => $cost) {
            $receipt = $inventory->validateReceipt(['id_sparepart' => $id, 'sumber_mutasi' => $source, 'jumlah' => $qty,
                'harga_beli' => $cost, 'tanggal' => '2025-04-01T08:00', 'metode_pembayaran' => $source === 'pembelian' ? 'transfer' : '']);
            $inventory->receive($receipt, $this->user, null, static function (): void {});
            $source = 'pembelian';
        }
        return $id;
    }

    public function query(string $sql, array $parameters = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        return $statement;
    }

    private function customer(string $name, bool $active = true): int
    {
        $this->query('INSERT INTO pelanggan (nama_pelanggan, no_whatsapp, is_active) VALUES (?, ?, ?)',
            [$this->prefix . $name, '620000000001', (int) $active]);
        return (int) $this->pdo->lastInsertId();
    }

    private function vehicle(int $customer, string $suffix, bool $active = true): int
    {
        $this->query('INSERT INTO kendaraan (id_pelanggan, no_polisi, merek, model, is_active) VALUES (?, ?, ?, ?, ?)',
            [$customer, 'D' . substr($this->tag, 0, 12) . $suffix, 'Dummy', 'A', (int) $active]);
        return (int) $this->pdo->lastInsertId();
    }

    private function labor(string $name, string $price, bool $active = true): int
    {
        $this->query('INSERT INTO jasa (nama_jasa, harga, is_active) VALUES (?, ?, ?)', [$this->prefix . $name, $price, (int) $active]);
        return (int) $this->pdo->lastInsertId();
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
[$operation, $tag] = array_slice($argv, 1, 2) + ['', ''];
if ($config['environment'] !== 'test' || !preg_match('/\A[a-f0-9]{24}\z/', $tag)) {
    throw new RuntimeException('Fixture transaksi memerlukan APP_ENV=test dan tag acak.');
}
$db = Database::connect(Database::settingsForLocalTools('test'));
$fixture = new TransactionFixture($db, $tag);

try {
    $output = match ($operation) {
        'setup' => $fixture->setup(),
        'pos-list' => $fixture->posList(),
        'retail-filter' => $fixture->retailFilter(),
        'pos-counts' => $fixture->posCounts(),
        'receipt-checksum' => $fixture->receiptChecksum(),
        'receipt-stress' => $fixture->receiptStress((int) $argv[3]),
        'receipt-number' => $fixture->query('UPDATE transaksi SET no_nota = ? WHERE id_transaksi = ? AND id_user = ?',
            [$argv[4], (int) $argv[3], $fixture->user])->rowCount(),
        'pos-price' => $fixture->query('UPDATE sparepart SET harga_jual = ? WHERE id_sparepart = ? AND kode_sparepart LIKE ?',
            [$argv[4], (int) $argv[3], 'TRX-' . $tag . '-%'])->rowCount(),
        'pos-plate' => $fixture->query('UPDATE kendaraan v JOIN pelanggan p USING (id_pelanggan) SET v.no_polisi = ?
            WHERE v.id_kendaraan = ? AND p.nama_pelanggan LIKE ?', [$argv[4], (int) $argv[3], 'TRX-' . $tag . '-%'])->rowCount(),
        'cleanup' => $fixture->cleanup(),
        'stock' => $fixture->stock((int) $argv[3]),
        'integration-part' => $fixture->part('INTEGRATION', 80000),
        'payment-retail-part' => $fixture->part('PAYMENT-RETAIL', 80000, [2 => 50000, 5 => 60000]),
        'cancellation-part' => in_array($argv[3], ['full', 'none', 'rollback', 'correction', 'browser'], true)
            ? $fixture->part('CANCEL-' . strtoupper($argv[3]), 80000, [2 => 50000, 5 => 60000]) : throw new RuntimeException('SKU fixture tidak valid.'),
        'integration-totals' => $fixture->integrationTotals((int) $argv[3], (int) $argv[4], (int) $argv[5]),
        'audit-probe' => $fixture->auditProbe((int) $argv[3]),
        'payment-audit-probe' => $fixture->paymentAuditProbe((int) $argv[3], (int) $argv[4]),
        'pay' => $fixture->pay((int) $argv[3], $argv[4]),
        'paid-badge' => $fixture->query("UPDATE transaksi SET status_pembayaran = 'lunas'
            WHERE id_transaksi = ? AND id_user = ? AND jenis = 'retail' AND id_pelanggan IS NULL", [(int) $argv[3], $fixture->user])->rowCount(),
        'key' => $fixture->keySaved(trim((string) fgets(STDIN))),
        'guard' => $fixture->guard($argv[3], (int) $argv[4]),
        'timeout' => (static function () use ($db, $fixture): int {
            $db->exec('SET SESSION innodb_lock_wait_timeout = 1');
            $input = json_decode((string) fgets(STDIN), true, 32, JSON_THROW_ON_ERROR);
            try {
                (new TransactionService($db))->create($fixture->user, $input['key'], $input['payload']);
                return 201;
            } catch (TransactionProblem $error) {
                return $error->status;
            }
        })(),
        'deadlock-peer' => (static function () use ($db, $fixture, $tag): int {
            [$first, $second, $extra] = json_decode((string) fgets(STDIN), true, 32, JSON_THROW_ON_ERROR);
            $db->beginTransaction();
            $prefix = 'TRX-' . $tag . '-%';
            $fixture->query('UPDATE sparepart SET nama_sparepart = CONCAT(nama_sparepart, ?) WHERE id_sparepart IN (?, ?) AND kode_sparepart LIKE ?',
                [' Fixture', $first, $extra, $prefix]);
            $fixture->query('UPDATE jasa SET is_active = 1 - is_active WHERE nama_jasa LIKE ?', [$prefix]);
            $fixture->query('UPDATE pelanggan SET is_active = 1 - is_active WHERE nama_pelanggan LIKE ?', [$prefix]);
            echo "LOCKED\n";
            fflush(STDOUT);
            fgets(STDIN);
            $fixture->query('SELECT id_sparepart FROM sparepart WHERE id_sparepart = ? FOR UPDATE', [$second]);
            $db->rollBack();
            return 0;
        })(),
        'deadlock-operation' => (static function () use ($db, $fixture): int {
            [$first, $second, $reference] = json_decode((string) fgets(STDIN), true, 32, JSON_THROW_ON_ERROR);
            $keys = new PersistentIdempotencyService($db);
            $key = $keys->issue('fixture.deadlock', $fixture->user);
            $attempts = 0;
            $keys->execute('fixture.deadlock', $fixture->user, $key, [$first, $second],
                static function () use ($fixture, $first, $second, $reference, &$attempts): array {
                    $fixture->query('SELECT id_sparepart FROM sparepart WHERE id_sparepart = ? FOR UPDATE', [$first]);
                    if (++$attempts === 1) {
                        echo "LOCKED\n";
                        fflush(STDOUT);
                        fgets(STDIN);
                    }
                    $fixture->query('SELECT id_sparepart FROM sparepart WHERE id_sparepart = ? FOR UPDATE', [$second]);
                    return ['id_transaksi' => $reference, 'hasil' => []];
                });
            return $attempts;
        })(),
        'suite' => require __DIR__ . '/transaction-cases.php',
        'payment' => require __DIR__ . '/payment-fixture.php',
        'cancellation' => require __DIR__ . '/cancellation-fixture.php',
        'schedule' => require __DIR__ . '/service-schedule-fixture.php',
        'reminder' => require __DIR__ . '/reminder-fixture.php',
        'phase09' => require __DIR__ . '/phase09-fixture.php',
        default => throw new RuntimeException('Operasi fixture tidak valid.'),
    };
    if ($output !== null) {
        echo json_encode($output, JSON_THROW_ON_ERROR);
    }
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, $error->getMessage() . PHP_EOL . $error->getFile() . ':' . $error->getLine() . PHP_EOL);
    exit(1);
}
