<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\InventoryRepository;
use App\Services\InventoryService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class FailingInventoryStatement extends PDOStatement
{
    protected function __construct(private readonly string $statementPrefix)
    {
    }

    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->queryString, $this->statementPrefix)) {
            throw new PDOException('Kegagalan fixture penerimaan.');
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
        (SELECT COUNT(*) FROM riwayat_harga) AS prices, (SELECT COUNT(*) FROM pengeluaran) AS expenses')->fetch());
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
if ($operation === 'cleanup') {
    $pdo->beginTransaction();
    $query('DELETE b FROM batch_stok AS b JOIN persediaan AS p USING (id_persediaan)
        JOIN sparepart AS s USING (id_sparepart) WHERE s.kode_sparepart LIKE ?', [$prefix . '%']);
    $query('DELETE p FROM persediaan AS p JOIN sparepart AS s USING (id_sparepart) WHERE s.kode_sparepart LIKE ?', [$prefix . '%']);
    $query('DELETE r FROM riwayat_harga AS r JOIN sparepart AS s USING (id_sparepart) WHERE s.kode_sparepart LIKE ?', [$prefix . '%']);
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
    case 'snapshot':
        $emit([
            'part' => $part, 'user' => $user,
            'movements' => $query('SELECT * FROM persediaan WHERE id_sparepart = ? ORDER BY id_persediaan', [$id])->fetchAll(),
            'batches' => $query('SELECT b.* FROM batch_stok AS b JOIN persediaan AS p USING (id_persediaan)
                WHERE p.id_sparepart = ? ORDER BY b.id_batch', [$id])->fetchAll(),
            'prices' => $query('SELECT * FROM riwayat_harga WHERE id_sparepart = ? ORDER BY id_riwayat', [$id])->fetchAll(),
            'allocations' => (int) $query('SELECT COUNT(*) FROM alokasi_stok AS a JOIN persediaan AS p USING (id_persediaan)
                WHERE p.id_sparepart = ?', [$id])->fetchColumn(),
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
