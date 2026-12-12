<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Services\ServiceHistoryService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$app = require dirname(__DIR__) . '/app/bootstrap.php';
$settings = Database::settings($app['environment']);
[$operation, $tag] = array_slice($argv, 1, 2) + [null, null];
if ($app['environment'] !== 'test' || $settings['schema'] !== 'total_motor_service_2_test'
    || !is_string($tag) || !preg_match('/\A[a-f0-9]{24}\z/', $tag)) {
    throw new RuntimeException('Fixture memerlukan skema uji dan tag terisolasi.');
}
$pdo = Database::connect($settings);
$query = static function (string $sql, array $parameters = []) use ($pdo): PDOStatement {
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    return $statement;
};
$insert = static function (string $sql, array $parameters) use ($query, $pdo): int {
    $query($sql, $parameters);
    return (int) $pdo->lastInsertId();
};
$user = (int) $query('SELECT id_user FROM users WHERE username = ?', ['auth-' . $tag . '-active'])->fetchColumn();
if ($user === 0) {
    throw new RuntimeException('Administrator fixture tidak tersedia.');
}
$prefix = 'H' . substr($tag, 0, 12);
$oldName = $prefix . ' Pelanggan Lama <KP>';
$ownerName = $prefix . ' Pemilik Baru';
$masterName = $prefix . ' Nama Master Baru';
$oldPlate = 'BM' . (hexdec(substr($tag, 0, 4)) % 10000) . 'KP';
$newPlate = 'B ' . strtoupper(substr($tag, 0, 4)) . ' KJ';
$otherPlate = 'DK ' . strtoupper(substr($tag, 0, 4)) . ' PG';
$created = '2025-02-28 23:59:59';
$start = '2025-03-01 00:00:00';
$end = '2025-03-01 23:59:59';
$history = new ServiceHistoryService($pdo);
$makeTransaction = static function (string $key, int $customer, ?int $vehicle, ?string $plate, string $name,
    string $status, ?string $completed, int $subtotal, int $discount = 0, string $type = 'servis')
    use ($insert, $prefix, $user, $created): int {
    return $insert('INSERT INTO transaksi (id_user, id_pelanggan, id_kendaraan, no_nota, jenis, tanggal, tanggal_selesai,
        nama_pelanggan, no_polisi, subtotal, tipe_diskon, nilai_diskon, diskon, total, status_transaksi, tanggal_batal, alasan_batal)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$user, $customer, $vehicle, $prefix . '-' . $key, $type, $created, $completed, $name, $plate, $subtotal,
            $discount === 0 ? null : 'nominal', $discount, $discount, $subtotal - $discount, $status,
            $status === 'batal' ? $created : null, $status === 'batal' ? 'Batal fixture' : null]);
};
$findVehicle = static fn (string $plate): int => (int) $query('SELECT id_kendaraan FROM kendaraan WHERE no_polisi = ?', [$plate])->fetchColumn();
$findRecord = static fn (string $key): int => (int) $query('SELECT id_transaksi FROM transaksi WHERE id_user = ? AND no_nota = ?', [$user, $prefix . '-' . $key])->fetchColumn();

$result = match ($operation) {
    'plate-format' => array_map(App\Helpers\View::plate(...),
        ['bm0ns', 'BM12AB', 'BM123AB', 'BM1234AB', 'BM9012CD', 'B1234XYZ', 'BM5678', 'CD12-34', '', null]),
    'setup' => (static function () use ($pdo, $query, $insert, $user, $prefix, $oldName, $ownerName, $masterName,
        $oldPlate, $newPlate, $otherPlate, $start, $end, $makeTransaction): array {
        $pdo->beginTransaction();
        $customer = $insert('INSERT INTO pelanggan (nama_pelanggan, no_whatsapp) VALUES (?, ?)', [$oldName, '6280000000000']);
        $owner = $insert('INSERT INTO pelanggan (nama_pelanggan, no_whatsapp) VALUES (?, ?)', [$ownerName, '6280000000001']);
        $vehicle = $insert('INSERT INTO kendaraan (id_pelanggan, no_polisi, merek, model, tahun) VALUES (?, ?, ?, ?, ?)',
            [$customer, $oldPlate, 'Merek Lama', 'Model Lama', 2015]);
        $other = $insert('INSERT INTO kendaraan (id_pelanggan, no_polisi, merek, model) VALUES (?, ?, ?, ?)', [$owner, $otherPlate, 'Merek Dua', 'Model Dua']);
        $labor = $insert('INSERT INTO jasa (nama_jasa, harga) VALUES (?, ?)', [$prefix . ' Jasa Master', 50000]);
        $part = $insert('INSERT INTO sparepart (kode_sparepart, nama_sparepart, harga_beli, harga_jual, satuan)
            VALUES (?, ?, ?, ?, ?)', [$prefix, $prefix . ' Suku Cadang Master', 10000, 25000, 'unit']);
        $transactions = [];
        foreach (['UNPAID' => ['selesai', $end, 170000, 10000], 'PARTIAL' => ['selesai', $start, 50000, 0],
            'PAID' => ['selesai', $start, 50000, 0], 'FREE' => ['selesai', '2025-03-02 00:00:00', 0, 0],
            'PROCESS' => ['proses', null, 50000, 0], 'CANCEL' => ['batal', null, 50000, 0]] as $key => [$status, $finished, $amount, $discount]) {
            $id = $transactions[$key] = $makeTransaction($key, $customer, $vehicle, $oldPlate, $oldName, $status, $finished, $amount, $discount);
            $laborPrice = $key === 'FREE' ? 0 : 50000;
            $query("INSERT INTO transaksi_detail (id_transaksi, id_jasa, tipe, nama_item, qty, harga, subtotal)
                VALUES (?, ?, 'jasa', ?, 1, ?, ?)", [$id, $labor, 'Jasa Snapshot <KP>', $laborPrice, $laborPrice]);
        }
        $transactions['RETAIL'] = $makeTransaction('RETAIL', $owner, null, null, $ownerName, 'selesai', $end, 25000, 0, 'retail');
        $query("INSERT INTO transaksi_detail (id_transaksi, id_sparepart, tipe, nama_item, qty, harga, subtotal)
            VALUES (?, ?, 'sparepart', ?, 2, 35000, 70000), (?, ?, 'sparepart', ?, 2, 25000, 50000), (?, ?, 'sparepart', ?, 1, 25000, 25000)",
            [$transactions['UNPAID'], $part, 'Suku Cadang Snapshot', $transactions['UNPAID'], $part, 'Item Ketiga Snapshot',
                $transactions['RETAIL'], $part, 'Retail Snapshot']);
        foreach (['PARTIAL' => 20000, 'PAID' => 50000] as $key => $amount) {
            // The cached badge deliberately stays Belum Bayar so reads have to use the ledger.
            $query("INSERT INTO pembayaran (id_transaksi, id_user, jenis, tanggal, metode, jumlah)
                VALUES (?, ?, 'pembayaran', '2025-03-04 13:00:00', 'transfer', ?)", [$transactions[$key], $user, $amount]);
        }
        $pdo->commit();
        return compact('customer', 'owner', 'vehicle', 'other', 'transactions', 'prefix', 'oldName', 'oldPlate', 'newPlate', 'masterName', 'ownerName');
    })(),
    'change-master' => (static function () use ($pdo, $query, $insert, $findVehicle, $findRecord, $prefix,
        $oldName, $masterName, $ownerName, $oldPlate, $newPlate): int {
        $pdo->beginTransaction();
        $vehicle = $findVehicle($oldPlate);
        $owner = (int) $query('SELECT id_pelanggan FROM pelanggan WHERE nama_pelanggan = ?', [$ownerName])->fetchColumn();
        $query('UPDATE pelanggan SET nama_pelanggan = ?, is_active = 0 WHERE nama_pelanggan = ?', [$masterName, $oldName]);
        $query('UPDATE kendaraan SET id_pelanggan = ?, no_polisi = ?, is_active = 0, merek = ?, model = ?, tahun = ? WHERE id_kendaraan = ?',
            [$owner, $newPlate, 'Merek Terkini', 'Model Terkini', 2018, $vehicle]);
        $query('UPDATE jasa SET nama_jasa = ?, harga = 75000 WHERE nama_jasa = ?', [$prefix . ' Jasa Baru', $prefix . ' Jasa Master']);
        $query('UPDATE sparepart SET nama_sparepart = ?, harga_jual = 99000 WHERE kode_sparepart = ?', [$prefix . ' Suku Cadang Baru', $prefix]);
        $schedule = $insert("INSERT INTO jadwal_servis (id_transaksi, interval_bulan, tanggal_servis_berikutnya, status)
            VALUES (?, 3, '2025-06-01', 'nonaktif')", [$findRecord('UNPAID')]);
        $pdo->commit();
        return $schedule;
    })(),
    'pagination' => (static function () use ($pdo, $query, $makeTransaction, $findVehicle, $otherPlate, $ownerName): array {
        $month = new DateTimeImmutable('first day of this month midnight');
        $owner = (int) $query('SELECT id_pelanggan FROM pelanggan WHERE nama_pelanggan = ?', [$ownerName])->fetchColumn();
        $vehicle = $findVehicle($otherPlate);
        $pdo->beginTransaction();
        $keys = [];
        for ($index = 1; $index <= 12; $index++) {
            $key = sprintf('PAGE-%02d', $index);
            $finish = match ($index) {
                1 => $month->modify('-1 second'),
                12 => $month->modify('+1 month'),
                default => $month,
            };
            $keys[$key] = $makeTransaction($key, $owner, $vehicle, $otherPlate, $ownerName, 'selesai', $finish->format('Y-m-d H:i:s'), 0);
        }
        $pdo->commit();
        return $keys;
    })(),
    'context' => $history->schedulingContext($findRecord('UNPAID')),
    'context-ineligible' => (static function () use ($history, $findRecord): int {
        try {
            $history->schedulingContext($findRecord('PROCESS'));
        } catch (App\Services\TransactionProblem $error) {
            return $error->status;
        }
        return 200;
    })(),
    'listing' => $history->listing(json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR)),
    'checksum' => (static function () use ($query): array {
        $checksums = [];
        foreach (['transaksi', 'transaksi_detail', 'pembayaran', 'persediaan', 'batch_stok', 'alokasi_stok',
            'jadwal_servis', 'riwayat_pengingat', 'idempotency_keys', 'pelanggan', 'kendaraan', 'jasa', 'sparepart'] as $table) {
            $checksums[$table] = hash('sha256', serialize($query("SELECT * FROM {$table} ORDER BY 1")->fetchAll()));
        }
        return $checksums;
    })(),
    'cleanup' => (static function () use ($pdo, $query, $user, $prefix, $oldPlate, $newPlate, $otherPlate): bool {
        $pdo->beginTransaction();
        foreach (['pembayaran', 'jadwal_servis', 'transaksi_detail'] as $table) {
            $query("DELETE r FROM {$table} r JOIN transaksi t USING (id_transaksi) WHERE t.id_user = ?", [$user]);
        }
        $query('DELETE FROM idempotency_keys WHERE id_user = ?', [$user]);
        $query('DELETE FROM transaksi WHERE id_user = ?', [$user]);
        $query('DELETE FROM kendaraan WHERE no_polisi IN (?, ?, ?)', [$oldPlate, $newPlate, $otherPlate]);
        $query('DELETE FROM pelanggan WHERE nama_pelanggan LIKE ?', [$prefix . ' %']);
        $query('DELETE FROM jasa WHERE nama_jasa LIKE ?', [$prefix . ' %']);
        $query('DELETE FROM sparepart WHERE kode_sparepart = ?', [$prefix]);
        return $pdo->commit();
    })(),
    default => throw new RuntimeException('Operasi fixture tidak dikenal.'),
};
echo json_encode($result, JSON_THROW_ON_ERROR);
