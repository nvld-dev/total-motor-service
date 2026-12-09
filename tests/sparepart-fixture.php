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
    throw new RuntimeException('Fixture suku cadang memerlukan APP_ENV=test dan tag acak.');
}
$pdo = Database::connect(Database::settingsForLocalTools('test'));
$prefix = 'SP-' . strtoupper($tag) . '-';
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
    $emit($query('SELECT (SELECT COUNT(*) FROM sparepart) AS parts, (SELECT COUNT(*) FROM persediaan) AS mutations,
        (SELECT COUNT(*) FROM batch_stok) AS batches, (SELECT COUNT(*) FROM alokasi_stok) AS allocations,
        (SELECT COUNT(*) FROM riwayat_harga) AS prices, (SELECT COUNT(*) FROM transaksi_detail) AS items')->fetch());
    exit;
}

$pdo->beginTransaction();
try {
    if ($operation === 'cleanup') {
        $pattern = $prefix . '%';
        $query('DELETE a FROM alokasi_stok a JOIN persediaan p USING (id_persediaan) JOIN sparepart s USING (id_sparepart)
            WHERE TRIM(s.kode_sparepart) LIKE ?', [$pattern]);
        $query('DELETE b FROM batch_stok b JOIN persediaan p USING (id_persediaan) JOIN sparepart s USING (id_sparepart)
            WHERE TRIM(s.kode_sparepart) LIKE ?', [$pattern]);
        $query('DELETE p FROM persediaan p JOIN sparepart s USING (id_sparepart) WHERE TRIM(s.kode_sparepart) LIKE ?', [$pattern]);
        $query('DELETE r FROM riwayat_harga r JOIN sparepart s USING (id_sparepart) WHERE TRIM(s.kode_sparepart) LIKE ?', [$pattern]);
        $query('DELETE d FROM transaksi_detail d JOIN sparepart s USING (id_sparepart) WHERE TRIM(s.kode_sparepart) LIKE ?', [$pattern]);
        $query('DELETE t FROM transaksi t JOIN users u USING (id_user) WHERE u.username = ? AND t.no_nota LIKE ?',
            [$account, 'SP-' . substr($tag, 0, 12) . '-%']);
        $query('DELETE FROM pelanggan WHERE nama_pelanggan LIKE ?', [$prefix . 'Pelanggan %']);
        $query('DELETE FROM sparepart WHERE TRIM(kode_sparepart) LIKE ?', [$pattern]);
        $pdo->commit();
        exit;
    }

    if (in_array($operation, ['hold-code', 'legacy-code'], true)) {
        $code = $prefix . ($operation === 'hold-code' ? 'UNIQUE' : 'LEGACY');
        $query("INSERT INTO sparepart (kode_sparepart, nama_sparepart, satuan, harga_beli, harga_jual)
            VALUES (?, 'Suku cadang fixture', 'pcs', 0, 1000)", [$operation === 'legacy-code' ? ' ' . $code . ' ' : $code]);
        if ($operation === 'hold-code') {
            $hold();
        }
        $pdo->commit();
        exit;
    }

    $part = $query('SELECT * FROM sparepart WHERE id_sparepart = ? AND kode_sparepart LIKE ?', [$argv[3] ?? null, $prefix . '%'])->fetch();
    if (!$part) {
        throw new RuntimeException('Suku cadang fixture tidak tersedia.');
    }
    $id = (int) $part['id_sparepart'];
    $user = $query('SELECT id_user FROM users WHERE username = ?', [$account])->fetchColumn();

    if ($operation === 'snapshot') {
        $emit([
            'part' => $part,
            'mutations' => $query('SELECT * FROM persediaan WHERE id_sparepart = ? ORDER BY id_persediaan', [$id])->fetchAll(),
            'batches' => $query('SELECT b.* FROM batch_stok b JOIN persediaan p USING (id_persediaan)
                WHERE p.id_sparepart = ? ORDER BY b.id_batch', [$id])->fetchAll(),
            'allocations' => $query('SELECT a.* FROM alokasi_stok a JOIN persediaan p USING (id_persediaan)
                WHERE p.id_sparepart = ? ORDER BY a.id_alokasi', [$id])->fetchAll(),
            'prices' => $query('SELECT * FROM riwayat_harga WHERE id_sparepart = ? ORDER BY id_riwayat', [$id])->fetchAll(),
            'items' => $query('SELECT * FROM transaksi_detail WHERE id_sparepart = ? ORDER BY id_detail', [$id])->fetchAll(),
        ]);
    } elseif ($operation === 'receive' || $operation === 'deplete') {
        $remaining = (int) ($argv[4] ?? 0);
        $qty = max(1, $remaining);
        $cost = $argv[5] ?? '30000.00';
        $query("INSERT INTO persediaan (id_sparepart, id_user, jenis, jumlah, harga_beli, tanggal, sumber_mutasi, metode_pembayaran)
            VALUES (?, ?, 'masuk', ?, ?, '2026-12-08 08:00:00', 'pembelian', 'tunai')", [$id, $user, $qty, $cost]);
        $query("INSERT INTO batch_stok (id_persediaan, tanggal_masuk, jumlah_awal, jumlah_sisa, harga_modal)
            VALUES (?, '2026-12-08 08:00:00', ?, ?, ?)", [$pdo->lastInsertId(), $qty, $remaining, $cost]);
        $batch = (int) $pdo->lastInsertId();
        if ($operation === 'deplete') {
            $query("INSERT INTO persediaan (id_sparepart, id_user, jenis, jumlah, tanggal, sumber_mutasi)
                VALUES (?, ?, 'keluar', 1, '2026-12-08 09:00:00', 'pengeluaran_manual')", [$id, $user]);
            $query('INSERT INTO alokasi_stok (id_batch, id_persediaan, jumlah, harga_modal, subtotal_hpp) VALUES (?, ?, 1, ?, ?)',
                [$batch, $pdo->lastInsertId(), $cost, $cost]);
        }
        $query('UPDATE sparepart SET stok = ?, harga_beli = ? WHERE id_sparepart = ?', [$remaining, $cost, $id]);
    } elseif ($operation === 'price') {
        $query("INSERT INTO riwayat_harga (id_sparepart, id_user, jenis, harga_lama, harga_baru, tanggal)
            VALUES (?, ?, 'jual', 1000, ?, '2026-12-08 09:00:00')", [$id, $user, $part['harga_jual']]);
    } elseif (in_array($operation, ['sale', 'hold-reference'], true)) {
        $name = $prefix . 'Pelanggan ' . $id;
        $query("INSERT INTO pelanggan (nama_pelanggan, no_whatsapp) VALUES (?, '6281234567800')", [$name]);
        $query("INSERT INTO transaksi (id_user, id_pelanggan, no_nota, jenis, tanggal, nama_pelanggan, subtotal, total)
            VALUES (?, ?, ?, 'retail', '2026-12-08 09:00:00', ?, 50000, 50000)",
            [$user, $pdo->lastInsertId(), 'SP-' . substr($tag, 0, 12) . '-' . $id, $name]);
        $query("INSERT INTO transaksi_detail (id_transaksi, id_sparepart, tipe, nama_item, qty, harga, subtotal)
            VALUES (?, ?, 'sparepart', 'Nama snapshot fixture', 1, 50000, 50000)", [$pdo->lastInsertId(), $id]);
        if ($operation === 'hold-reference') {
            $hold();
        }
    } else {
        throw new RuntimeException('Operasi fixture suku cadang tidak valid.');
    }
    $pdo->commit();
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
