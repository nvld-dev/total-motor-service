<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\CustomerRepository;
use App\Repositories\VehicleRepository;
use App\Services\VehicleProblem;
use App\Services\VehicleService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$config = require dirname(__DIR__) . '/app/bootstrap.php';
$operation = $argv[1] ?? '';
$tag = $argv[2] ?? '';
if ($config['environment'] !== 'test' || !preg_match('/\A[a-f0-9]{24}\z/', $tag)) {
    throw new RuntimeException('Fixture kendaraan memerlukan APP_ENV=test dan tag acak.');
}
$pdo = Database::connect(Database::settingsForLocalTools('test'));
$prefix = 'VP-' . $tag . '-';
$account = 'auth-' . $tag . '-active';
$query = static function (string $sql, array $parameters = []) use ($pdo): PDOStatement {
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    return $statement;
};
$emit = static function (mixed $result): void {
    echo json_encode($result, JSON_THROW_ON_ERROR);
};
$hold = static function (): void {
    echo "READY\n";
    fflush(STDOUT);
    if (trim((string) fgets(STDIN)) !== 'RELEASE') {
        throw new RuntimeException('Fixture konkurensi tidak menerima konfirmasi.');
    }
};

if ($operation === 'counts') {
    $emit($query('SELECT (SELECT COUNT(*) FROM pelanggan) AS customers, (SELECT COUNT(*) FROM kendaraan) AS vehicles')->fetch());
    exit;
}
if ($operation === 'cleanup') {
    $pdo->beginTransaction();
    try {
        $query('DELETE r FROM riwayat_pengingat r JOIN jadwal_servis j USING (id_jadwal)
                JOIN transaksi t USING (id_transaksi) JOIN users u ON u.id_user = t.id_user WHERE u.username = ?', [$account]);
        $query('DELETE j FROM jadwal_servis j JOIN transaksi t USING (id_transaksi)
                JOIN users u USING (id_user) WHERE u.username = ?', [$account]);
        $query('DELETE t FROM transaksi t JOIN users u USING (id_user) WHERE u.username = ?', [$account]);
        $query('DELETE v FROM kendaraan v JOIN pelanggan p USING (id_pelanggan) WHERE p.nama_pelanggan LIKE ?', [$prefix . '%']);
        $query('DELETE FROM pelanggan WHERE nama_pelanggan LIKE ?', [$prefix . '%']);
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
    exit;
}

$fixtureOwner = static function (mixed $id) use ($query, $prefix): array {
    $owner = $query('SELECT * FROM pelanggan WHERE id_pelanggan = ? AND nama_pelanggan LIKE ?', [$id, $prefix . '%'])->fetch();
    if (!$owner) {
        throw new RuntimeException('Pelanggan fixture kendaraan tidak tersedia.');
    }
    return $owner;
};

if (in_array($operation, ['hold-owner-status', 'hold-plate', 'legacy-plate'], true)) {
    $owner = $fixtureOwner($argv[3] ?? null);
    $pdo->beginTransaction();
    try {
        if ($operation === 'hold-owner-status') {
            $query('UPDATE pelanggan SET is_active = 0 WHERE id_pelanggan = ?', [$owner['id_pelanggan']]);
        } else {
            $query("INSERT INTO kendaraan (id_pelanggan, no_polisi, merek, model) VALUES (?, ?, 'Merek Fixture', 'Model')",
                [$owner['id_pelanggan'], $argv[4]]);
        }
        if ($operation !== 'legacy-plate') {
            $hold();
        }
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
    exit;
}

$vehicle = $query('SELECT v.* FROM kendaraan v JOIN pelanggan p USING (id_pelanggan)
                    WHERE id_kendaraan = ? AND p.nama_pelanggan LIKE ?', [$argv[3] ?? null, $prefix . '%'])->fetch();
if (!$vehicle) {
    throw new RuntimeException('Kendaraan fixture tidak tersedia.');
}
$id = (int) $vehicle['id_kendaraan'];

if ($operation === 'snapshot') {
    $emit([
        'vehicle' => $vehicle,
        'transactions' => $query('SELECT * FROM transaksi WHERE id_kendaraan = ? ORDER BY id_transaksi', [$id])->fetchAll(),
        'schedules' => $query('SELECT j.* FROM jadwal_servis j JOIN transaksi t USING (id_transaksi)
            WHERE t.id_kendaraan = ? ORDER BY id_jadwal', [$id])->fetchAll(),
        'reminders' => $query('SELECT r.* FROM riwayat_pengingat r JOIN jadwal_servis j USING (id_jadwal)
            JOIN transaksi t USING (id_transaksi) WHERE t.id_kendaraan = ? ORDER BY id_pengingat', [$id])->fetchAll(),
    ]);
    exit;
}
if ($operation === 'transfer-timeout') {
    $owner = $fixtureOwner($argv[4] ?? null);
    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
    $service = new VehicleService($pdo, new VehicleRepository($pdo), new CustomerRepository($pdo));
    try {
        $service->transfer($id, ['id_pelanggan' => $owner['id_pelanggan'], 'version' => $argv[5]]);
        $emit(200);
    } catch (VehicleProblem $error) {
        $emit($error->status);
    }
    exit;
}

$pdo->beginTransaction();
try {
    if ($operation === 'hold-vehicle') {
        $query('SELECT id_kendaraan FROM kendaraan WHERE id_kendaraan = ? FOR UPDATE', [$id]);
        $hold();
    } elseif ($operation === 'hold-schedule') {
        // Kunci hanya jadwal agar transfer sempat mengubah pemilik sebelum menunggu.
        $schedule = $query("SELECT j.id_jadwal FROM jadwal_servis j JOIN transaksi t USING (id_transaksi)
            WHERE t.id_kendaraan = ? AND j.status = 'aktif'", [$id])->fetchColumn();
        if (!$schedule) {
            throw new RuntimeException('Jadwal aktif fixture tidak tersedia.');
        }
        $query('SELECT id_jadwal FROM jadwal_servis WHERE id_jadwal = ? FOR UPDATE', [$schedule]);
        $hold();
    } elseif (in_array($operation, ['history', 'hold-reference'], true)) {
        $user = $query('SELECT id_user FROM users WHERE username = ?', [$account])->fetchColumn();
        $owner = $fixtureOwner($vehicle['id_pelanggan']);
        $statuses = $operation === 'history' ? ['aktif', 'digantikan'] : [''];
        foreach ($statuses as $index => $status) {
            $query("INSERT INTO transaksi (id_user, id_pelanggan, id_kendaraan, no_nota, jenis, tanggal, tanggal_selesai,
                        nama_pelanggan, no_polisi, subtotal, total, status_transaksi)
                    VALUES (?, ?, ?, ?, 'servis', '2026-10-10 12:00:00', '2026-10-10 12:30:00', ?, ?, 0, 0, 'selesai')",
                [$user, $owner['id_pelanggan'], $id, 'VP-' . substr($tag, 0, 12) . '-' . $id . '-' . $index,
                    $owner['nama_pelanggan'], $vehicle['no_polisi']]);
            if ($status !== '') {
                $query("INSERT INTO jadwal_servis (id_transaksi, interval_bulan, tanggal_servis_berikutnya, status)
                        VALUES (?, 2, '2026-12-10', ?)", [$pdo->lastInsertId(), $status]);
                $query("INSERT INTO riwayat_pengingat (id_jadwal, id_user, no_whatsapp, pesan, tanggal_kirim)
                        VALUES (?, ?, ?, 'Pesan dummy', '2026-12-09 09:00:00')",
                    [$pdo->lastInsertId(), $user, $owner['no_whatsapp']]);
            }
        }
        if ($operation === 'hold-reference') {
            $hold();
        }
    } else {
        throw new RuntimeException('Operasi fixture kendaraan tidak valid.');
    }
    $pdo->commit();
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
