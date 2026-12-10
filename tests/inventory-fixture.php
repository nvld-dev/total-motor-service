<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\InventoryAuditRepository;
use App\Repositories\InventoryRepository;
use App\Repositories\PriceRepository;
use App\Repositories\SparepartRepository;
use App\Services\FifoService;
use App\Services\InventoryProblem;
use App\Services\InventoryService;
use App\Services\PriceService;
use App\Services\SparepartService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class FailingInventoryStatement extends PDOStatement
{
    protected function __construct(private readonly string $statementPrefix, private readonly ?object $skip = null)
    {
    }

    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->queryString, $this->statementPrefix) && ($this->skip === null || $this->skip->remaining-- === 0)) {
            throw new PDOException('Kegagalan fixture persediaan.');
        }
        return parent::execute($params);
    }
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$operation = $argv[1] ?? '';
$tag = $argv[2] ?? '';
if ($config['environment'] !== 'test' || !preg_match('/\A[a-f0-9]{24}\z/', $tag)) {
    throw new RuntimeException('Fixture persediaan memerlukan APP_ENV=test dan tag acak.');
}
$pdo = Database::connect(Database::settingsForLocalTools('test'));
$prefix = 'INV-' . strtoupper($tag) . '-';
$query = static function (string $sql, array $params = []) use ($pdo): PDOStatement {
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement;
};
$emit = static function (mixed $value): void {
    echo json_encode($value, JSON_THROW_ON_ERROR);
};
if ($operation === 'counts') {
    $emit($query('SELECT (SELECT COUNT(*) FROM sparepart) AS parts, (SELECT COUNT(*) FROM persediaan) AS movements,
        (SELECT COUNT(*) FROM batch_stok) AS batches, (SELECT COUNT(*) FROM alokasi_stok) AS allocations,
        (SELECT COUNT(*) FROM riwayat_harga) AS prices, (SELECT COUNT(*) FROM pengeluaran) AS expenses,
        (SELECT COUNT(*) FROM transaksi) AS sales, (SELECT COUNT(*) FROM transaksi_detail) AS details,
        (SELECT COUNT(*) FROM pembayaran) AS payments, (SELECT COALESCE(SUM(total), 0.00) FROM transaksi) AS revenue')->fetch());
    exit;
}
if ($operation === 'create') {
    $suffix = $argv[3] ?? '';
    if (!preg_match('/\A[A-Z0-9-]{1,20}\z/', $suffix)) {
        throw new RuntimeException('Nama fixture tidak valid.');
    }
    $query('INSERT INTO sparepart (kode_sparepart, nama_sparepart, satuan, harga_beli, harga_jual, is_active)
        VALUES (?, ?, ?, 0, 80000, ?)', [$prefix . $suffix, 'Dummy ' . $suffix . ($suffix === 'BASE' ? ' <b>' : ''), 'pcs',
        $suffix === 'INACTIVE' ? 0 : 1]);
    $emit((int) $pdo->lastInsertId());
    exit;
}
if ($operation === 'service-flow') {
    $user = (int) $query('SELECT id_user FROM users WHERE username = ?', ['auth-' . $tag . '-active'])->fetchColumn();
    $master = new SparepartService($pdo, new SparepartRepository($pdo));
    $inventory = new InventoryService($pdo, new InventoryRepository($pdo));
    $prices = new PriceService($pdo, new PriceRepository($pdo));
    $id = $master->create(['kode_sparepart' => $prefix . 'SERVICE', 'nama_sparepart' => 'Dummy Service',
        'satuan' => 'pcs', 'harga_jual' => '80000']);
    $persist = static function (int $id): void {};
    $opening = $inventory->receive($inventory->validateReceipt([
        'id_sparepart' => $id, 'sumber_mutasi' => 'stok_awal', 'jumlah' => 2, 'harga_beli' => 50000,
        'tanggal' => '2025-04-01T08:00',
    ]), $user, null, $persist);
    $purchase = $inventory->receive($inventory->validateReceipt([
        'id_sparepart' => $id, 'sumber_mutasi' => 'pembelian', 'jumlah' => 5, 'harga_beli' => 60000,
        'metode_pembayaran' => 'tunai', 'tanggal' => '2025-04-02T08:00',
    ]), $user, null, $persist);
    $before = $prices->detail($id, true);
    $salePrice = $prices->update($id, $user, $prices->validate(['version' => $before['version'], 'harga_jual' => '90000']));
    $plan = $inventory->estimateIssue(['id_sparepart' => $id, 'jumlah' => 3]);
    $issued = $inventory->issue($inventory->validateIssue([
        'id_sparepart' => $id, 'jumlah' => 3, 'keterangan' => 'Dummy keluar', 'estimasi' => $plan['fingerprint'],
    ]), $user, null, $persist);
    $emit(compact('id', 'opening', 'purchase', 'salePrice', 'plan', 'issued'));
    exit;
}
if ($operation === 'cleanup') {
    $pdo->beginTransaction();
    foreach (['IS NOT NULL', 'IS NULL'] as $origin) {
        $query("DELETE a FROM alokasi_stok AS a JOIN persediaan AS p USING (id_persediaan)
            JOIN sparepart AS s USING (id_sparepart) WHERE s.kode_sparepart LIKE ? AND a.id_alokasi_asal $origin", [$prefix . '%']);
    }
    $query('DELETE b FROM batch_stok AS b JOIN persediaan AS p USING (id_persediaan)
        JOIN sparepart AS s USING (id_sparepart) WHERE s.kode_sparepart LIKE ?', [$prefix . '%']);
    $query('DELETE p FROM persediaan AS p JOIN sparepart AS s USING (id_sparepart) WHERE s.kode_sparepart LIKE ?', [$prefix . '%']);
    $query('DELETE r FROM riwayat_harga AS r JOIN sparepart AS s USING (id_sparepart) WHERE s.kode_sparepart LIKE ?', [$prefix . '%']);
    $query('DELETE d FROM transaksi_detail AS d JOIN transaksi AS t USING (id_transaksi) WHERE t.no_nota = ?', ['FIFO-' . $tag]);
    $query('DELETE FROM transaksi WHERE no_nota = ?', ['FIFO-' . $tag]);
    $query('DELETE FROM sparepart WHERE kode_sparepart LIKE ?', [$prefix . '%']);
    $pdo->commit();
    exit;
}

$part = $query('SELECT * FROM sparepart WHERE id_sparepart = ? AND kode_sparepart LIKE ?', [$argv[3] ?? '', $prefix . '%'])->fetch();
if (!$part) {
    throw new RuntimeException('Suku cadang fixture tidak tersedia.');
}
$id = (int) $part['id_sparepart'];
$user = (int) $query('SELECT id_user FROM users WHERE username = ?', ['auth-' . $tag . '-active'])->fetchColumn();

switch ($operation) {
    case 'audit-drift':
        $pdo->beginTransaction();
        try {
            $query('UPDATE sparepart SET stok = stok + 1, harga_beli = harga_beli + 1 WHERE id_sparepart = ?', [$id]);
            $query('UPDATE batch_stok SET harga_modal = harga_modal + 1 WHERE id_batch = ?', [(int) $argv[4]]);
            $query('UPDATE riwayat_harga SET keterangan = NULL WHERE id_riwayat = ?', [(int) $argv[5]]);
            $repository = new InventoryRepository($pdo);
            $emit(['mismatches' => $repository->summary()['mismatches']] + (new InventoryAuditRepository($pdo))->discrepancies());
        } finally {
            $pdo->rollBack();
        }
        break;
    case 'price-commit-without-receipt':
        $service = new PriceService($pdo, new PriceRepository($pdo));
        $data = $service->validate(['version' => $argv[4], 'harga_jual' => $argv[5]]);
        $emit($service->update($id, $user, $data));
        break;
    case 'price-category':
        $query('UPDATE sparepart SET kategori = ? WHERE id_sparepart = ?', ['Uji Harga ' . substr($tag, 0, 8), $id]);
        break;
    case 'price-sale-snapshot':
        $sale = $query('SELECT id_transaksi FROM transaksi WHERE no_nota = ?', ['FIFO-' . $tag])->fetchColumn();
        if ($sale === false) {
            $query("INSERT INTO transaksi (no_nota, id_user, jenis, subtotal, total, tanggal, status_pembayaran)
                VALUES (?, ?, 'retail', 80000, 80000, '2025-12-01 09:00:00', 'lunas')", ['FIFO-' . $tag, $user]);
            $sale = (int) $pdo->lastInsertId();
            $query("INSERT INTO transaksi_detail (id_transaksi, id_sparepart, tipe, nama_item, qty, harga, subtotal)
                VALUES (?, ?, 'sparepart', 'Dummy Harga', 1, 80000, 80000)", [$sale, $id]);
        }
        $emit($query('SELECT d.* FROM transaksi_detail d WHERE d.id_transaksi = ? AND d.id_sparepart = ?', [$sale, $id])->fetch());
        break;
    case 'price-fail':
        $service = new PriceService($pdo, new PriceRepository($pdo));
        $version = $service->detail($id, true)['version'];
        $data = $service->validate(['version' => $version, 'harga_jual' => '99000']);
        $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [FailingInventoryStatement::class, ['INSERT INTO riwayat_harga']]);
        try {
            $service->update($id, $user, $data);
            throw new RuntimeException('Kegagalan insert riwayat tidak terjadi.');
        } catch (PDOException $error) {
            if ($pdo->inTransaction() || $error->getMessage() !== 'Kegagalan fixture persediaan.') {
                throw $error;
            }
        }
        break;
    case 'snapshot':
        $emit([
            'part' => $part, 'user' => $user,
            'movements' => $query('SELECT * FROM persediaan WHERE id_sparepart = ? ORDER BY id_persediaan', [$id])->fetchAll(),
            'batches' => $query('SELECT b.* FROM batch_stok AS b JOIN persediaan AS p USING (id_persediaan)
                WHERE p.id_sparepart = ? ORDER BY b.id_batch', [$id])->fetchAll(),
            'prices' => $query('SELECT * FROM riwayat_harga WHERE id_sparepart = ? ORDER BY id_riwayat', [$id])->fetchAll(),
            'allocations' => (int) $query('SELECT COUNT(*) FROM alokasi_stok AS a JOIN persediaan AS p USING (id_persediaan)
                WHERE p.id_sparepart = ?', [$id])->fetchColumn(),
            'allocationRows' => $query('SELECT a.* FROM alokasi_stok AS a JOIN persediaan AS p USING (id_persediaan)
                WHERE p.id_sparepart = ? ORDER BY a.id_alokasi', [$id])->fetchAll(),
            'stockValue' => $query('SELECT COALESCE(SUM(b.jumlah_sisa * b.harga_modal), 0.00)
                FROM batch_stok AS b JOIN persediaan AS p USING (id_persediaan) WHERE p.id_sparepart = ?', [$id])->fetchColumn(),
            'cashOut' => $query("SELECT COALESCE(SUM(jumlah * harga_beli), 0.00) FROM persediaan
                WHERE id_sparepart = ? AND sumber_mutasi = 'pembelian'", [$id])->fetchColumn(),
        ]);
        break;
    case 'deactivate':
        $query('UPDATE sparepart SET is_active = 0 WHERE id_sparepart = ?', [$id]);
        break;
    case 'mismatch':
        $query('UPDATE sparepart SET stok = 3 WHERE id_sparepart = ?', [$id]);
        break;
    case 'hold':
        $pdo->beginTransaction();
        $query('SELECT stok FROM sparepart WHERE id_sparepart = ? FOR UPDATE', [$id]);
        echo "READY\n";
        fflush(STDOUT);
        if (trim((string) fgets(STDIN)) !== 'RELEASE') {
            throw new RuntimeException('Fixture konkurensi tidak menerima konfirmasi.');
        }
        $pdo->commit();
        break;
    case 'legacy':
        $pdo->beginTransaction();
        $query("INSERT INTO persediaan (id_sparepart, id_user, jenis, jumlah, harga_beli, tanggal, sumber_mutasi)
            VALUES (?, ?, 'masuk', 2, ?, '2025-01-01 00:00:00', 'stok_awal')", [$id, $user, $argv[4]]);
        $query("INSERT INTO batch_stok (id_persediaan, tanggal_masuk, jumlah_awal, jumlah_sisa, harga_modal)
            VALUES (?, '2025-01-01 00:00:00', 2, 2, ?)", [(int) $pdo->lastInsertId(), $argv[4]]);
        $query('UPDATE sparepart SET stok = 2 WHERE id_sparepart = ?', [$id]);
        $pdo->commit();
        break;
    case 'issue-fail':
        $inventory = new InventoryService($pdo, new InventoryRepository($pdo));
        $plan = $inventory->estimateIssue(['id_sparepart' => $id, 'jumlah' => 3]);
        $payload = $inventory->validateIssue(['id_sparepart' => $id, 'jumlah' => 3, 'keterangan' => 'Fixture', 'estimasi' => $plan['fingerprint']]);
        $stage = $argv[4];
        $sql = match ($stage) {
            'movement' => 'INSERT INTO persediaan',
            'allocation', 'allocation-second' => 'INSERT INTO alokasi_stok',
            'batch' => 'UPDATE batch_stok SET',
            'master' => 'UPDATE sparepart SET stok',
            'journal' => 'unused statement',
            default => throw new RuntimeException('Tahap fixture tidak valid.'),
        };
        $skip = $stage === 'allocation-second' ? (object) ['remaining' => 1] : null;
        $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [FailingInventoryStatement::class, [$sql, $skip]]);
        $tentative = null;
        try {
            $inventory->issue($payload, $user, null, static function (int $movement) use (&$tentative): never {
                $tentative = $movement;
                throw new PDOException('Fixture sebelum commit.');
            });
            throw new RuntimeException('Kegagalan stok keluar tidak terjadi.');
        } catch (PDOException $error) {
            if ($pdo->inTransaction() || ($stage === 'journal') !== ($tentative !== null)) {
                throw new RuntimeException('Rollback stok keluar gagal.', previous: $error);
            }
        }
        $emit($tentative);
        break;
    case 'issue-retry':
        $inventory = new InventoryService($pdo, new InventoryRepository($pdo));
        $plan = $inventory->estimateIssue(['id_sparepart' => $id, 'jumlah' => 3]);
        $payload = $inventory->validateIssue(['id_sparepart' => $id, 'jumlah' => 3, 'keterangan' => 'Fixture', 'estimasi' => $plan['fingerprint']]);
        $result = $inventory->issue($payload, $user, (int) $argv[4], static function (): void {});
        $replay = $inventory->issue($payload, $user, $result['id'], static function (): never {
            throw new RuntimeException('Mutasi yang sudah commit harus dibaca kembali.');
        });
        $emit(compact('result', 'replay'));
        break;
    case 'return':
        $fifo = new FifoService($pdo, new InventoryRepository($pdo));
        $origin = (int) $argv[4];
        $quantity = (int) $argv[5];
        $mode = $argv[6] ?? '';
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $pdo->beginTransaction();
        try {
            $result = $fifo->returnToOrigin($id, $origin, $quantity, $user, 'Fixture', $mode === 'replay' ? (int) $argv[7] : null);
            if ($mode === 'rollback') {
                $pdo->rollBack();
            } else {
                $pdo->commit();
            }
            $emit($result);
        } catch (InventoryProblem $error) {
            $pdo->rollBack();
            $emit(['status' => $error->status]);
        }
        break;
    case 'detail-contract':
        $fifo = new FifoService($pdo, new InventoryRepository($pdo));
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $pdo->beginTransaction();
        try {
            $query("INSERT INTO transaksi (no_nota, id_user, jenis, subtotal, total, tanggal, status_pembayaran)
                VALUES (?, ?, 'retail', 240000, 240000, '2025-12-01 09:00:00', 'lunas')", ['FIFO-' . $tag, $user]);
            $sale = (int) $pdo->lastInsertId();
            $query("INSERT INTO transaksi_detail (id_transaksi, id_sparepart, tipe, nama_item, qty, harga, subtotal)
                VALUES (?, ?, 'sparepart', 'Fixture', 3, 80000, 240000)", [$sale, $id]);
            $detail = (int) $pdo->lastInsertId();
            $saleBefore = $query('SELECT * FROM transaksi WHERE id_transaksi = ?', [$sale])->fetch();
            $detailBefore = $query('SELECT * FROM transaksi_detail WHERE id_detail = ?', [$detail])->fetch();
            $empty = $fifo->detailUsage($detail);
            $first = $fifo->allocate($id, 1, $user, null, $detail);
            $usage = $fifo->detailUsage($detail);
            $fifo->allocate($id, (int) $usage['qty'] - (int) $usage['allocated'], $user, null, $detail);
            $full = $fifo->detailUsage($detail);
            try {
                $fifo->allocate($id, 1, $user, null, $detail);
                throw new RuntimeException('Pemakaian detail tercatat dua kali.');
            } catch (InventoryProblem $error) {
                if ($error->status !== 409) {
                    throw $error;
                }
            }
            $origin = (int) $query('SELECT id_alokasi FROM alokasi_stok WHERE id_persediaan = ?', [$first['id']])->fetchColumn();
            $fifo->returnToOrigin($id, $origin, 1, $user, 'Fixture');
            $net = $fifo->detailUsage($detail);
            $detailAfter = $query('SELECT * FROM transaksi_detail WHERE id_detail = ?', [$detail])->fetch();
            $stored = $detailAfter['total_hpp'];
            $detailAfter['total_hpp'] = $detailBefore['total_hpp'];
            if (!$pdo->inTransaction() || $detailAfter !== $detailBefore
                || $query('SELECT * FROM transaksi WHERE id_transaksi = ?', [$sale])->fetch() !== $saleBefore) {
                throw new RuntimeException('FIFO harus mempertahankan transaksi pemanggil dan snapshot selain HPP neto.');
            }
            $emit(compact('empty', 'full', 'net', 'stored'));
        } finally {
            $pdo->rollBack();
        }
        break;
    case 'fail':
        $stage = $argv[4] ?? '';
        $sql = match ($stage) {
            'batch' => 'INSERT INTO batch_stok',
            'master' => 'UPDATE sparepart SET stok',
            'history' => 'INSERT INTO riwayat_harga',
            'journal' => 'unused statement',
            default => throw new RuntimeException('Tahap fixture tidak valid.'),
        };
        $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [FailingInventoryStatement::class, [$sql]]);
        $service = new InventoryService($pdo, new InventoryRepository($pdo));
        $payload = $service->validateReceipt([
            'id_sparepart' => $id, 'sumber_mutasi' => 'pembelian', 'metode_pembayaran' => 'transfer', 'jumlah' => 1, 'harga_beli' => 70,
        ]);
        $raised = false;
        $tentative = null;
        try {
            $service->receive($payload, $user, null, static function (int $movement) use (&$tentative): never {
                $tentative = $movement;
                throw new PDOException('Kegagalan fixture sebelum commit.');
            });
        } catch (PDOException) {
            $raised = true;
        }
        if (!$raised || ($stage === 'journal') !== ($tentative !== null) || $pdo->inTransaction()) {
            throw new RuntimeException('Rollback fixture gagal.');
        }
        $emit($tentative);
        break;
    case 'retry':
        $service = new InventoryService($pdo, new InventoryRepository($pdo));
        $payload = $service->validateReceipt([
            'id_sparepart' => $id, 'sumber_mutasi' => 'pembelian', 'metode_pembayaran' => 'transfer', 'jumlah' => 1, 'harga_beli' => 70,
        ]);
        $pendingId = (int) ($argv[4] ?? '');
        $result = $service->receive($payload, $user, $pendingId, static function (): void {});
        $replay = $service->receive($payload, $user, $result['id'], static function (): never {
            throw new RuntimeException('Permintaan sudah commit harus dibaca kembali.');
        });
        $emit(compact('result', 'replay'));
        break;
    default:
        throw new RuntimeException('Operasi fixture persediaan tidak valid.');
}
