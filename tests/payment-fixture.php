<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\TransactionAuditRepository;
use App\Services\PaymentService;
use App\Services\TransactionProblem;
use App\Services\TransactionService;

if (PHP_SAPI !== 'cli' || !isset($fixture, $db)) {
    http_response_code(404);
    exit;
}

final class PaymentFixtureStatement extends PDOStatement
{
    public static int $attempts = 0;

    protected function __construct(private readonly PDO $pdo, private readonly string $failure, private readonly int $part = 0)
    {
    }

    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->queryString, $this->failure)) {
            throw new PDOException('Kegagalan pembayaran fixture.');
        }
        if ($this->part > 0 && str_starts_with($this->queryString, 'UPDATE transaksi SET status_pembayaran')
            && ++self::$attempts === 1) {
            echo "LOCKED\n";
            fflush(STDOUT);
            fgets(STDIN);
            $statement = $this->pdo->prepare('SELECT id_sparepart FROM sparepart WHERE id_sparepart = ? FOR UPDATE');
            $statement->execute([$this->part]);
        }
        return parent::execute($params);
    }
}

$payments = new PaymentService($db);
$input = json_decode((string) fgets(STDIN), true, 32, JSON_THROW_ON_ERROR);

switch ($argv[3]) {
    case 'service':
        $data = $fixture->setup();
        $engine = new TransactionService($db);
        $draft = $engine->create($fixture->user, $engine->issueKey(TransactionService::CREATE, $fixture->user),
            ['jenis' => 'servis', 'id_pelanggan' => $data['customer'], 'id_kendaraan' => $data['vehicle'],
                'items' => [['tipe' => 'jasa', 'id_jasa' => $data['labor'], 'qty' => 2, 'harga_dilihat' => 50000]]]);
        $id = $draft['id_transaksi'];
        $payload = ['id_transaksi' => $id, 'metode' => 'tunai', 'jumlah' => '99999.50', 'uang_diterima' => '109999.50'];
        foreach (['INSERT INTO pembayaran', 'UPDATE transaksi SET status_pembayaran', 'UPDATE idempotency_keys SET fingerprint'] as $failure) {
            $key = $engine->issueKey(PaymentService::RECORD, $fixture->user);
            $writer = Database::connect(Database::settingsForLocalTools('test'));
            $writer->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PaymentFixtureStatement::class, [$writer, $failure]]);
            try {
                (new PaymentService($writer))->record($fixture->user, $key, $payload);
                throw new RuntimeException('Operasi fixture semestinya rollback.');
            } catch (PDOException $error) {
                expectTransaction($error->getMessage() === 'Kegagalan pembayaran fixture.'
                    && !$writer->inTransaction() && $fixture->keySaved($key) === 0
                    && $payments->detail($id)['ringkasan']['sisa_tagihan'] === '100000.00'
                    && $engine->detail($id)['transaksi']['status_pembayaran'] === 'belum_bayar'
                    && $engine->detail($id)['pembayaran'] === [], 'Rollback saat gagal ' . $failure);
            }
        }
        $receipt = $payments->record($fixture->user, $key, $payload)['hasil'];
        $view = $payments->detail($id);
        expectTransaction($receipt['jumlah'] === '100000.00' && $receipt['kembalian'] === '10000.00'
            && $view['ringkasan']['status_pembayaran'] === 'lunas' && count($view['riwayat']) === 1,
            'Retry kunci setelah rollback mencatat satu pembayaran dan half-up berlaku pada nominal dan uang diterima.');
        return null;
    case 'timeout':
        $db->exec('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            $payments->record($fixture->user, $input['key'], $input['payload']);
            return 201;
        } catch (TransactionProblem $error) {
            return ['status' => $error->status, 'errors' => $error->errors];
        }
    case 'deadlock-peer':
        $db->beginTransaction();
        $fixture->query('UPDATE sparepart SET nama_sparepart = CONCAT(nama_sparepart, ?) WHERE id_sparepart = ? AND kode_sparepart LIKE ?',
            [' Fixture', $input['part'], 'TRX-' . $tag . '-%']);
        $fixture->query('UPDATE jasa SET is_active = 1 - is_active WHERE nama_jasa LIKE ?', ['TRX-' . $tag . '-%']);
        echo "LOCKED\n";
        fflush(STDOUT);
        fgets(STDIN);
        $fixture->query('SELECT id_transaksi FROM transaksi WHERE id_transaksi = ? AND id_user = ? FOR UPDATE', [$input['id'], $fixture->user]);
        $db->rollBack();
        return 0;
    case 'deadlock-payment':
        $db->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PaymentFixtureStatement::class, [$db, 'never', $input['part']]]);
        $result = $payments->record($fixture->user, $input['key'], $input['payload']);
        return ['result' => $result, 'attempts' => PaymentFixtureStatement::$attempts];
    case 'audit':
        return (new TransactionAuditRepository($db))->discrepancies();
    case 'cancel':
        return $fixture->query("UPDATE transaksi SET status_transaksi = 'batal', tanggal_batal = NOW(), alasan_batal = 'Fixture'
            WHERE id_transaksi = ? AND id_user = ?", [$input['id'], $fixture->user])->rowCount();
    case 'refund':
        return $fixture->query("INSERT INTO pembayaran (id_transaksi, id_user, jenis, tanggal, metode, jumlah)
            SELECT id_transaksi, id_user, 'refund', NOW(), 'transfer', 1.25 FROM transaksi WHERE id_transaksi = ? AND id_user = ?",
            [$input['id'], $fixture->user])->rowCount();
    case 'cash':
        return $fixture->query("SELECT COUNT(p.id_pembayaran) AS baris,
            COALESCE(SUM(CASE WHEN p.metode = 'tunai' THEN p.uang_diterima - p.kembalian ELSE p.jumlah END), 0.00) AS kas,
            (SELECT COUNT(*) FROM jadwal_servis WHERE id_transaksi = t.id_transaksi) AS jadwal
            FROM transaksi t LEFT JOIN pembayaran p USING (id_transaksi)
            WHERE t.id_transaksi = ? AND t.id_user = ? GROUP BY t.id_transaksi", [$input['id'], $fixture->user])->fetch();
}
throw new RuntimeException('Operasi pembayaran fixture tidak valid.');
