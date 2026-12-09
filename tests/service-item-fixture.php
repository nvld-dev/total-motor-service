<?php
declare(strict_types=1);

use App\Helpers\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
[$operation, $tag] = array_pad(array_slice($argv, 1), 2, '');
if ($config['environment'] !== 'test' || !preg_match('/\A[a-f0-9]{24}\z/', $tag)) {
    throw new RuntimeException('Fixture jasa servis memerlukan APP_ENV=test dan tag acak.');
}
$pdo = Database::connect(Database::settingsForLocalTools('test'));
$prefix = 'JS-' . $tag . '-';
$nota = 'JS-' . substr($tag, 0, 12);
$account = 'auth-' . $tag . '-active';
$query = static function (string $sql, array $parameters = []) use ($pdo): PDOStatement {
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    return $statement;
};

$pdo->beginTransaction();
try {
    if ($operation === 'counts') {
        $result = $query('SELECT (SELECT COUNT(*) FROM jasa) AS items,
            (SELECT COUNT(*) FROM riwayat_harga) AS prices,
            (SELECT COUNT(*) FROM transaksi_detail) AS details')->fetch();
    } elseif ($operation === 'cleanup') {
        $query('DELETE d FROM transaksi_detail d JOIN transaksi t USING (id_transaksi)
            JOIN users u USING (id_user) WHERE u.username = ? AND t.no_nota = ?', [$account, $nota]);
        $query('DELETE t FROM transaksi t JOIN users u USING (id_user)
            WHERE u.username = ? AND t.no_nota = ?', [$account, $nota]);
        $query('DELETE k FROM kendaraan k JOIN pelanggan p USING (id_pelanggan) WHERE p.nama_pelanggan = ?', [$prefix . 'Pelanggan']);
        $query('DELETE FROM pelanggan WHERE nama_pelanggan = ?', [$prefix . 'Pelanggan']);
        $query('DELETE FROM jasa WHERE nama_jasa LIKE ?', [$prefix . '%']);
        $result = null;
    } elseif ($operation === 'legacy') {
        $query('INSERT INTO jasa (nama_jasa, harga) VALUES (?, 4.50)', [$prefix . 'Legacy']);
        $result = (int) $pdo->lastInsertId();
    } else {
        $item = $query('SELECT * FROM jasa WHERE id_jasa = ? AND nama_jasa LIKE ?', [$argv[3] ?? '', $prefix . '%'])->fetch();
        if (!$item) {
            throw new RuntimeException('Jasa servis fixture tidak tersedia.');
        }
        $id = $item['id_jasa'];
        if ($operation === 'snapshot') {
            $result = $query('SELECT * FROM transaksi_detail WHERE id_jasa = ? ORDER BY id_detail', [$id])->fetchAll();
        } elseif ($operation === 'hold-reference') {
            $name = $prefix . 'Pelanggan';
            $plate = 'B ' . substr($tag, 0, 12);
            $user = $query('SELECT id_user FROM users WHERE username = ?', [$account])->fetchColumn();
            $query("INSERT INTO pelanggan (nama_pelanggan, no_whatsapp) VALUES (?, '6281234567800')", [$name]);
            $customer = $pdo->lastInsertId();
            $query("INSERT INTO kendaraan (id_pelanggan, no_polisi, merek, model) VALUES (?, ?, 'Dummy', 'Dummy')", [$customer, $plate]);
            $query("INSERT INTO transaksi (id_user, id_pelanggan, id_kendaraan, no_nota, jenis, tanggal,
                nama_pelanggan, no_polisi, subtotal, total) VALUES (?, ?, ?, ?, 'servis', '2026-12-09 09:00:00', ?, ?, 0, 0)",
                [$user, $customer, $pdo->lastInsertId(), $nota, $name, $plate]);
            $transaction = $pdo->lastInsertId();
            // Two lines on the same invoice verify the count of distinct transactions.
            for ($line = 0; $line < 2; $line++) {
                $query("INSERT INTO transaksi_detail (id_transaksi, id_jasa, tipe, nama_item, qty, harga, subtotal)
                    VALUES (?, ?, 'jasa', ?, 1, ?, ?)", [$transaction, $id, $item['nama_jasa'], $item['harga'], $item['harga']]);
            }
            $query('UPDATE transaksi SET subtotal = ? * 2, total = ? * 2 WHERE id_transaksi = ?',
                [$item['harga'], $item['harga'], $transaction]);
            echo "READY\n";
            fflush(STDOUT);
            if (trim((string) fgets(STDIN)) !== 'RELEASE') {
                throw new RuntimeException('Fixture konkurensi tidak menerima konfirmasi.');
            }
            $result = null;
        } else {
            throw new RuntimeException('Operasi fixture jasa servis tidak valid.');
        }
    }
    $pdo->commit();
    echo json_encode($result, JSON_THROW_ON_ERROR);
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
