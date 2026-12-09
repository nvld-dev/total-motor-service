<?php
declare(strict_types=1);

use App\Helpers\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$config = require dirname(__DIR__) . '/app/bootstrap.php';
$operation = $argv[1] ?? '';
$tag = $argv[2] ?? '';
if ($config['environment'] !== 'test' || !preg_match('/\A[a-f0-9]{24}\z/', $tag)) {
    throw new RuntimeException('Fixture pelanggan memerlukan APP_ENV=test dan tag acak.');
}
$pdo = Database::connect(Database::settingsForLocalTools('test'));
$prefix = 'CP-' . $tag . '-';
$username = 'auth-' . $tag . '-active';
$query = static function (string $sql, array $parameters = []) use ($pdo): PDOStatement {
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    return $statement;
};

if ($operation === 'empty') {
    echo $query('SELECT COUNT(*) FROM pelanggan')->fetchColumn();
    exit;
}

if ($operation === 'cleanup') {
    $pdo->beginTransaction();
    $query('DELETE r FROM riwayat_pengingat r JOIN jadwal_servis j USING (id_jadwal)
            JOIN transaksi t USING (id_transaksi) JOIN users u ON u.id_user = t.id_user WHERE u.username = ?', [$username]);
    $query('DELETE j FROM jadwal_servis j JOIN transaksi t USING (id_transaksi)
            JOIN users u USING (id_user) WHERE u.username = ?', [$username]);
    $query('DELETE t FROM transaksi t JOIN users u USING (id_user) WHERE u.username = ?', [$username]);
    $query('DELETE k FROM kendaraan k JOIN pelanggan p USING (id_pelanggan) WHERE p.nama_pelanggan LIKE ?', [$prefix . '%']);
    echo $query('DELETE FROM pelanggan WHERE nama_pelanggan LIKE ?', [$prefix . '%'])->rowCount();
    $pdo->commit();
    exit;
}

$id = filter_var($argv[3] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$customer = $query('SELECT * FROM pelanggan WHERE id_pelanggan = ? AND nama_pelanggan LIKE ?', [$id, $prefix . '%'])->fetch();
if (!$customer) {
    throw new RuntimeException('Pelanggan fixture tidak tersedia.');
}

if ($operation === 'snapshot') {
    echo json_encode([
        'vehicles' => $query('SELECT * FROM kendaraan WHERE id_pelanggan = ? ORDER BY id_kendaraan', [$id])->fetchAll(),
        'transactions' => $query('SELECT * FROM transaksi WHERE id_pelanggan = ? ORDER BY id_transaksi', [$id])->fetchAll(),
        'reminders' => $query('SELECT r.* FROM riwayat_pengingat r JOIN jadwal_servis j USING (id_jadwal)
            JOIN transaksi t USING (id_transaksi) WHERE t.id_pelanggan = ? ORDER BY r.id_pengingat', [$id])->fetchAll(),
    ], JSON_THROW_ON_ERROR);
    exit;
}

if (!in_array($operation, ['history', 'hold-reference', 'transaction-only'], true)) {
    throw new RuntimeException('Operasi fixture pelanggan tidak valid.');
}

$pdo->beginTransaction();
try {
    if ($operation !== 'transaction-only') {
        $plate = 'BM ' . strtoupper(substr(hash('sha256', $tag . $id), 0, 9));
        $query('INSERT INTO kendaraan (id_pelanggan, no_polisi, merek, model, tahun) VALUES (?, ?, ?, ?, 2022)',
            [$id, $plate, 'Merek Dummy', 'Model Dummy']);
        $vehicle = (int) $pdo->lastInsertId();
    }
    if ($operation === 'hold-reference') {
        echo "READY\n";
        fflush(STDOUT);
        if (trim((string) fgets(STDIN)) !== 'COMMIT') {
            throw new RuntimeException('Konfirmasi fixture konkurensi tidak valid.');
        }
        $pdo->commit();
        exit;
    }
    $user = $query('SELECT id_user FROM users WHERE username = ?', [$username])->fetchColumn();
    $query("INSERT INTO transaksi (id_user, id_pelanggan, id_kendaraan, no_nota, jenis, tanggal, tanggal_selesai,
                nama_pelanggan, no_polisi, subtotal, total, status_transaksi)
            VALUES (?, ?, ?, ?, ?, '2026-10-10 12:00:00', '2026-10-10 12:30:00', ?, ?, 0, 0, 'selesai')",
        [$user, $id, $vehicle ?? null, 'CP-' . substr($tag, 0, 12) . '-' . $id, isset($vehicle) ? 'servis' : 'retail',
            $customer['nama_pelanggan'], $plate ?? null]);
    if (isset($vehicle)) {
        $query("INSERT INTO jadwal_servis (id_transaksi, interval_bulan, tanggal_servis_berikutnya) VALUES (?, 2, '2026-12-10')",
            [(int) $pdo->lastInsertId()]);
        $query("INSERT INTO riwayat_pengingat (id_jadwal, id_user, no_whatsapp, pesan, tanggal_kirim)
                VALUES (?, ?, ?, 'Pesan fixture', '2026-12-09 09:00:00')",
            [(int) $pdo->lastInsertId(), $user, $customer['no_whatsapp']]);
    }
    $pdo->commit();
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
