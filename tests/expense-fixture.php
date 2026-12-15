<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\ExpenseRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$operation = $argv[1] ?? '';
$tag = $argv[2] ?? '';
if ($config['environment'] !== 'test' || !preg_match('/\A[a-f0-9]{24}\z/', $tag)) {
    throw new RuntimeException('Fixture pengeluaran memerlukan APP_ENV=test dan tag acak.');
}
$pdo = Database::connect(Database::settings('test'));
$query = static function (string $sql, array $params = []) use ($pdo): PDOStatement {
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement;
};
$insert = static function (string $table, array $fields) use ($pdo, $query): int {
    $query("INSERT INTO $table (" . implode(', ', array_keys($fields)) . ') VALUES ('
        . implode(', ', array_fill(0, count($fields), '?')) . ')', array_values($fields));
    return (int) $pdo->lastInsertId();
};
$user = $query('SELECT id_user FROM users WHERE username = ?', ["auth-$tag-active"])->fetchColumn();
if (!$user) {
    throw new RuntimeException('Akun fixture pengeluaran tidak tersedia.');
}
$trigger = 'expense_probe_' . $tag;
$anchor = '2004-02-29 00:00:00';

switch ($operation) {
    case 'prepare':
        $pdo->beginTransaction();
        try {
            $expense = ['id_user' => $user, 'kategori' => $tag . ' Rutin', 'metode' => 'tunai'];
            $legacy = $insert('pengeluaran', $expense + ['tanggal' => '2004-02-29 21:50:00',
                'nama_pengeluaran' => "$tag Historis", 'jumlah' => '9999999999999.99']);
            $insert('pengeluaran', $expense + ['tanggal' => '2004-03-01 00:00:00',
                'nama_pengeluaran' => "$tag Batas akhir", 'jumlah' => '73.25']);
            $customer = $insert('pelanggan', ['nama_pelanggan' => "Dummy $tag", 'no_whatsapp' => '620000000001']);
            $plate = 'T' . substr($tag, 0, 10);
            $vehicle = $insert('kendaraan', ['id_pelanggan' => $customer, 'no_polisi' => $plate, 'merek' => 'Dummy', 'model' => 'Dummy']);
            $service = $insert('transaksi', [
                'id_user' => $user, 'id_pelanggan' => $customer, 'id_kendaraan' => $vehicle, 'no_polisi' => $plate,
                'nama_pelanggan' => "Dummy $tag", 'no_nota' => 'E' . substr($tag, 0, 20), 'tanggal' => $anchor,
                'jenis' => 'servis', 'status_transaksi' => 'selesai', 'tanggal_selesai' => $anchor,
                'subtotal' => '70.00', 'total' => '70.00', 'status_pembayaran' => 'lunas',
            ]);
            $refund = $insert('transaksi', [
                'id_user' => $user, 'no_nota' => 'R' . substr($tag, 0, 20), 'tanggal' => $anchor,
                'jenis' => 'retail', 'status_transaksi' => 'batal', 'tanggal_batal' => $anchor,
                'alasan_batal' => 'Fixture dummy', 'subtotal' => '35.00', 'total' => '35.00',
                'status_pembayaran' => 'lunas', 'refund_disepakati' => '35.00',
            ]);
            $sku = $insert('sparepart', ['kode_sparepart' => 'E' . substr($tag, 0, 18), 'nama_sparepart' => "Dummy $tag",
                'satuan' => 'unit', 'stok' => 1, 'harga_beli' => '25.00', 'harga_jual' => '70.00']);
            $detail = $insert('transaksi_detail', ['id_transaksi' => $service, 'id_sparepart' => $sku, 'tipe' => 'sparepart',
                'nama_item' => "Dummy $tag", 'qty' => 1, 'harga' => '70.00', 'subtotal' => '70.00', 'total_hpp' => '25.00']);
            $movement = ['id_sparepart' => $sku, 'id_user' => $user, 'tanggal' => $anchor];
            $purchase = $insert('persediaan', $movement + ['jenis' => 'masuk', 'sumber_mutasi' => 'pembelian', 'jumlah' => 2,
                'harga_beli' => '25.00', 'metode_pembayaran' => 'transfer']);
            $issue = $insert('persediaan', $movement + ['jenis' => 'keluar', 'sumber_mutasi' => 'transaksi', 'jumlah' => 1,
                'id_detail' => $detail]);
            $batch = $insert('batch_stok', ['id_persediaan' => $purchase, 'tanggal_masuk' => $anchor,
                'jumlah_awal' => 2, 'jumlah_sisa' => 1, 'harga_modal' => '25.00']);
            $insert('alokasi_stok', ['id_persediaan' => $issue, 'id_batch' => $batch, 'jumlah' => 1,
                'harga_modal' => '25.00', 'subtotal_hpp' => '25.00']);
            foreach ([[$service, 'pembayaran', '70.00'], [$refund, 'pembayaran', '35.00'], [$refund, 'refund', '35.00']] as [$id, $kind, $amount]) {
                $insert('pembayaran', ['id_transaksi' => $id, 'id_user' => $user, 'jenis' => $kind, 'tanggal' => $anchor,
                    'metode' => 'transfer', 'jumlah' => $amount]);
            }
            $schedule = $insert('jadwal_servis', ['id_transaksi' => $service,
                'interval_bulan' => 1, 'tanggal_servis_berikutnya' => '2004-03-29']);
            $insert('riwayat_pengingat', ['id_jadwal' => $schedule, 'id_user' => $user, 'no_whatsapp' => '620000000001',
                'pesan' => 'Pesan fixture dummy', 'tanggal_kirim' => '2004-03-28 12:00:00']);
            $pdo->commit();
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
        echo json_encode(compact('legacy', 'user'), JSON_THROW_ON_ERROR);
        break;
    case 'snapshot':
        $snapshot = [];
        foreach (['transaksi' => 'id_transaksi', 'transaksi_detail' => 'id_detail', 'pembayaran' => 'id_pembayaran',
            'sparepart' => 'id_sparepart', 'persediaan' => 'id_persediaan', 'batch_stok' => 'id_batch',
            'alokasi_stok' => 'id_alokasi', 'jadwal_servis' => 'id_jadwal', 'riwayat_pengingat' => 'id_pengingat',
            'idempotency_keys' => 'id'] as $table => $primaryKey) {
            $rows = $pdo->query("SELECT * FROM $table ORDER BY $primaryKey")->fetchAll();
            $snapshot[$table] = ['rows' => count($rows), 'hash' => hash('sha256', serialize($rows))];
        }
        echo json_encode($snapshot, JSON_THROW_ON_ERROR);
        break;
    case 'period':
        echo json_encode((new ExpenseRepository($pdo))->periodSummary($anchor, '2004-03-01 00:00:00'), JSON_THROW_ON_ERROR);
        break;
    case 'fail-on':
        $pdo->exec("CREATE TRIGGER $trigger BEFORE INSERT ON pengeluaran FOR EACH ROW BEGIN
            IF NEW.nama_pengeluaran = 'FAIL-$tag' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Expense fixture storage failure';
            END IF; END");
        break;
    case 'fail-off':
        $pdo->exec("DROP TRIGGER IF EXISTS $trigger");
        break;
    case 'hold-account':
        $pdo->beginTransaction();
        try {
            $query('SELECT id_user FROM users WHERE id_user = ? FOR UPDATE', [$user])->fetchColumn();
            echo "READY\n";
            fflush(STDOUT);
            $deadline = hrtime(true) + 5_000_000_000;
            $waiting = $pdo->prepare('SELECT 1 FROM performance_schema.data_lock_waits w
                JOIN performance_schema.threads t ON t.THREAD_ID = w.BLOCKING_THREAD_ID
                WHERE t.PROCESSLIST_ID = CONNECTION_ID() LIMIT 1');
            do {
                $waiting->execute();
                if ($waiting->fetchColumn()) {
                    sleep(3);
                    echo "WAITED\n";
                    break 2;
                }
                usleep(20_000);
            } while (hrtime(true) < $deadline);
            throw new RuntimeException('Mutasi pengeluaran tidak menunggu kunci administrator.');
        } finally {
            $pdo->rollBack();
        }
    case 'cleanup':
        $pdo->beginTransaction();
        try {
            $query('DELETE FROM pengeluaran WHERE id_user = ?', [$user]);
            $query('DELETE FROM riwayat_pengingat WHERE id_user = ?', [$user]);
            $query('DELETE j FROM jadwal_servis j JOIN transaksi t USING (id_transaksi) WHERE t.id_user = ?', [$user]);
            $query('DELETE a FROM alokasi_stok a JOIN persediaan p USING (id_persediaan) WHERE p.id_user = ?', [$user]);
            $query('DELETE b FROM batch_stok b JOIN persediaan p USING (id_persediaan) WHERE p.id_user = ?', [$user]);
            $query('DELETE FROM persediaan WHERE id_user = ?', [$user]);
            $query('DELETE FROM pembayaran WHERE id_user = ?', [$user]);
            $query('DELETE d FROM transaksi_detail d JOIN transaksi t USING (id_transaksi) WHERE t.id_user = ?', [$user]);
            $query('DELETE FROM transaksi WHERE id_user = ?', [$user]);
            $query('DELETE FROM sparepart WHERE kode_sparepart = ?', ['E' . substr($tag, 0, 18)]);
            $query('DELETE FROM kendaraan WHERE no_polisi = ?', ['T' . substr($tag, 0, 10)]);
            $query('DELETE FROM pelanggan WHERE nama_pelanggan = ?', ["Dummy $tag"]);
            $pdo->commit();
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
        break;
    default:
        throw new RuntimeException('Operasi fixture pengeluaran tidak valid.');
}
