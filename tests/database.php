<?php
declare(strict_types=1);

use App\Helpers\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function query(PDO $pdo, string $sql, array $parameters = []): PDOStatement
{
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    return $statement;
}

function insert(PDO $pdo, string $table, array $row): int
{
    $columns = implode(', ', array_keys($row));
    $parameters = implode(', ', array_fill(0, count($row), '?'));
    query($pdo, "INSERT INTO {$table} ({$columns}) VALUES ({$parameters})", array_values($row));
    return (int) $pdo->lastInsertId();
}

function expect(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
    echo "[PASS] {$message}\n";
}

function rejects(Closure $operation, int $code, string $message): void
{
    try {
        $operation();
    } catch (PDOException $error) {
        $actual = (int) ($error->errorInfo[1] ?? 0);
        expect($actual === $code, "{$message} (MySQL {$actual}, diharapkan {$code})");
        return;
    }
    throw new RuntimeException("{$message} (operasi seharusnya ditolak oleh MySQL {$code})");
}

function rowCounts(PDO $pdo, array $tables): array
{
    $counts = [];
    foreach ($tables as $table) {
        $counts[$table] = (int) query($pdo, "SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    }
    return $counts;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';

try {
    if ($config['environment'] !== 'test') {
        throw new RuntimeException('Fixture database hanya boleh dijalankan di APP_ENV=test.');
    }
    $settings = Database::settings('test');
    $pdo = Database::connect($settings);
    $server = query($pdo, 'SELECT VERSION() AS versi, DATABASE() AS db, @@session.time_zone AS zona,
        @@character_set_connection AS karakter, @@session.foreign_key_checks AS fk,
        @@session.sql_mode AS mode, @@port AS port')->fetch();
    expect(PHP_VERSION_ID >= 80300 && PHP_VERSION_ID < 80400 && !$pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES)
        && $pdo->getAttribute(PDO::ATTR_ERRMODE) === PDO::ERRMODE_EXCEPTION,
        'PHP 8.3, PDO MySQL, exception mode dan native prepared statements');
    expect(str_starts_with($server['versi'], '8.0.30') && $server['db'] === 'total_motor_service_2_test'
        && $server['zona'] === '+07:00' && $server['karakter'] === 'utf8mb4' && (int) $server['fk'] === 1
        && str_contains($server['mode'], 'STRICT_TRANS_TABLES'),
        "MySQL {$server['versi']} port {$server['port']}, skema test, WIB, utf8mb4, mode ketat dan FK aktif");

    $tables = query($pdo, 'SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
        FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME')->fetchAll();
    $tableNames = array_column($tables, 'TABLE_NAME');
    $expected = ['alokasi_stok', 'batch_stok', 'idempotency_keys', 'jadwal_servis', 'jasa', 'kendaraan', 'pelanggan', 'pembayaran',
        'pengeluaran', 'persediaan', 'riwayat_harga', 'riwayat_pengingat', 'sparepart', 'transaksi', 'transaksi_detail', 'users'];
    expect($tableNames === $expected && array_unique(array_column($tables, 'ENGINE')) === ['InnoDB']
        && array_unique(array_column($tables, 'TABLE_COLLATION')) === ['utf8mb4_0900_ai_ci'],
        '15 tabel bisnis dan 1 tabel teknis, seluruhnya InnoDB dan utf8mb4_0900_ai_ci');
    $attributeCounts = query($pdo, "SELECT IF(TABLE_NAME = 'idempotency_keys', 'teknis', 'bisnis'), COUNT(*)
        FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() GROUP BY 1")->fetchAll(PDO::FETCH_KEY_PAIR);
    expect((int) $attributeCounts['bisnis'] === 122 && (int) $attributeCounts['teknis'] === 8, '122 atribut bisnis dan 8 atribut teknis');
    $constraints = query($pdo, "SELECT CONSTRAINT_TYPE, COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
        WHERE TABLE_SCHEMA = DATABASE() AND ENFORCED = 'YES' GROUP BY CONSTRAINT_TYPE")->fetchAll(PDO::FETCH_KEY_PAIR);
    $fkCount = (int) query($pdo, "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND UNIQUE_CONSTRAINT_SCHEMA = DATABASE()
        AND DELETE_RULE IN ('RESTRICT', 'NO ACTION') AND UPDATE_RULE IN ('RESTRICT', 'NO ACTION')")->fetchColumn();
    $businessFkCount = (int) query($pdo, "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME <> 'idempotency_keys'")->fetchColumn();
    expect((int) $constraints['PRIMARY KEY'] === 16 && (int) $constraints['UNIQUE'] === 7
        && (int) $constraints['CHECK'] === 24 && (int) $constraints['FOREIGN KEY'] === 24 && $fkCount === 24 && $businessFkCount === 22,
        '16 PK, 7 UNIQUE, 24 CHECK aktif, 22 FK bisnis dan 2 FK teknis dengan RESTRICT atau NO ACTION');

    $before = rowCounts($pdo, $tableNames);
    $tag = bin2hex(random_bytes(6));
    $date = '2026-12-09 10:00:00';
    $later = '2026-12-09 11:30:00';
    $pdo->beginTransaction();
    try {
        $seed = require dirname(__DIR__) . '/database/seeders/administrator.php';
        $username = 'fixture-' . $tag;
        $password = bin2hex(random_bytes(20));
        $created = $seed($pdo, $username, $password, ' Admin Fixture ');
        $admin = query($pdo, 'SELECT id_user, nama, password, is_active FROM users WHERE username = ?', [$username])->fetch();
        $repeat = $seed($pdo, $username, bin2hex(random_bytes(20)), 'Nama Pengganti');
        $adminAfter = query($pdo, 'SELECT id_user, nama, password, is_active FROM users WHERE username = ?', [$username])->fetch();
        expect($created && !$repeat && $admin === $adminAfter && $admin['nama'] === 'Admin Fixture' && (int) $admin['is_active'] === 1
            && $admin['password'] !== $password && password_verify($password, $admin['password']),
            'Seeder menyimpan nama, hash dan status aktif; pengulangan mempertahankan akun');
        unset($password);
        $user = (int) $admin['id_user'];
        rejects(fn () => insert($pdo, 'users', ['nama' => 'Dummy', 'username' => strtoupper($username),
            'password' => $admin['password']]), 1062, 'Username unik, termasuk variasi kapitalisasi');

        $customer = insert($pdo, 'pelanggan', ['nama_pelanggan' => 'Pelanggan Dummy', 'no_whatsapp' => '620000000001']);
        $owner = insert($pdo, 'pelanggan', ['nama_pelanggan' => 'Pemilik Dummy Baru', 'no_whatsapp' => '620000000002']);
        $vehicle = ['id_pelanggan' => $customer, 'no_polisi' => 'D' . $tag . 'A', 'merek' => 'Dummy', 'model' => 'A'];
        $car = insert($pdo, 'kendaraan', $vehicle);
        insert($pdo, 'kendaraan', array_replace($vehicle, ['no_polisi' => 'D' . $tag . 'B', 'tahun' => 2020]));
        expect((int) query($pdo, 'SELECT COUNT(*) FROM kendaraan WHERE id_pelanggan = ?', [$customer])->fetchColumn() === 2,
            'Satu pelanggan memiliki dua kendaraan');
        rejects(fn () => insert($pdo, 'kendaraan', $vehicle), 1062, 'Nomor polisi unik');
        rejects(fn () => insert($pdo, 'kendaraan', array_replace($vehicle, ['id_pelanggan' => -1, 'no_polisi' => 'D' . $tag . 'C'])),
            1452, 'FK menolak pelanggan yang tidak tersedia');
        rejects(fn () => query($pdo, 'DELETE FROM pelanggan WHERE id_pelanggan = ?', [$customer]),
            1451, 'Penghapusan induk bersejarah ditolak tanpa cascade');

        $part = ['kode_sparepart' => 'D-' . $tag, 'nama_sparepart' => 'Sparepart Dummy',
            'harga_beli' => 60000, 'harga_jual' => 80000, 'satuan' => 'unit'];
        $sku = insert($pdo, 'sparepart', $part);
        $labor = insert($pdo, 'jasa', ['nama_jasa' => 'Jasa Dummy', 'harga' => 0]);
        rejects(fn () => insert($pdo, 'sparepart', $part), 1062, 'Kode sparepart unik');
        rejects(fn () => query($pdo, 'UPDATE sparepart SET stok = -1 WHERE id_sparepart = ?', [$sku]),
            3819, 'Saldo stok negatif ditolak');

        $move = ['id_sparepart' => $sku, 'id_user' => $user, 'jenis' => 'masuk', 'tanggal' => $date];
        $opening = $move + ['jumlah' => 2, 'harga_beli' => 50000, 'sumber_mutasi' => 'stok_awal'];
        $purchase = $move + ['jumlah' => 5, 'harga_beli' => 60000, 'sumber_mutasi' => 'pembelian', 'metode_pembayaran' => 'transfer'];
        rejects(fn () => insert($pdo, 'persediaan', array_replace($opening, ['jumlah' => 0])), 3819, 'Qty mutasi nol ditolak');
        rejects(fn () => insert($pdo, 'persediaan', array_replace($purchase, ['metode_pembayaran' => null])), 3819,
            'Pembelian wajib metode pembayaran');
        rejects(fn () => insert($pdo, 'persediaan', array_replace($opening, ['jenis' => 'keluar'])), 3819,
            'Pemetaan jenis dan sumber mutasi divalidasi');
        rejects(fn () => insert($pdo, 'persediaan', array_replace($opening, ['sumber_mutasi' => 'dummy'])), 1265,
            'Nilai enum di luar baseline ditolak');
        rejects(fn () => insert($pdo, 'persediaan', array_replace($opening, ['harga_beli' => null])), 3819,
            'Mutasi masuk wajib mempunyai modal');

        $openId = insert($pdo, 'persediaan', $opening);
        $purchaseId = insert($pdo, 'persediaan', $purchase);
        $batchA = ['id_persediaan' => $openId, 'tanggal_masuk' => $date, 'jumlah_awal' => 2, 'jumlah_sisa' => 2, 'harga_modal' => 50000];
        $batchB = ['id_persediaan' => $purchaseId, 'tanggal_masuk' => $date, 'jumlah_awal' => 5, 'jumlah_sisa' => 5, 'harga_modal' => 60000];
        $firstBatch = insert($pdo, 'batch_stok', $batchA);
        $secondBatch = insert($pdo, 'batch_stok', $batchB);
        query($pdo, 'UPDATE sparepart SET stok = ? WHERE id_sparepart = ?', [7, $sku]);
        rejects(fn () => insert($pdo, 'batch_stok', $batchA), 1062, 'Satu batch per mutasi masuk');
        rejects(fn () => query($pdo, 'UPDATE batch_stok SET jumlah_sisa = 6 WHERE id_batch = ?', [$secondBatch]),
            3819, 'Sisa batch melebihi qty awal ditolak');
        rejects(fn () => query($pdo, 'UPDATE batch_stok SET jumlah_sisa = -1 WHERE id_batch = ?', [$firstBatch]),
            3819, 'Sisa batch negatif ditolak');

        $sale = ['id_user' => $user, 'id_pelanggan' => $customer, 'id_kendaraan' => $car, 'no_nota' => 'D-' . $tag . '-S',
            'jenis' => 'servis', 'tanggal' => $date, 'nama_pelanggan' => 'Pelanggan Dummy', 'no_polisi' => $vehicle['no_polisi'],
            'subtotal' => 240000, 'total' => 240000];
        $service = insert($pdo, 'transaksi', $sale);
        rejects(fn () => insert($pdo, 'transaksi', $sale), 1062, 'Nomor nota unik');
        rejects(fn () => insert($pdo, 'transaksi', array_replace($sale, ['no_nota' => 'D-' . $tag . '-X', 'id_kendaraan' => null])),
            3819, 'Servis wajib pelanggan dan kendaraan');
        rejects(fn () => query($pdo, "UPDATE transaksi SET tipe_diskon = 'persen', nilai_diskon = 101 WHERE id_transaksi = ?", [$service]),
            3819, 'Diskon persen di luar rentang ditolak');
        $item = ['id_transaksi' => $service, 'id_sparepart' => $sku, 'tipe' => 'sparepart', 'nama_item' => 'Sparepart Dummy',
            'qty' => 3, 'harga' => 80000, 'subtotal' => 240000];
        $detail = insert($pdo, 'transaksi_detail', $item);
        insert($pdo, 'transaksi_detail', ['id_transaksi' => $service, 'id_jasa' => $labor, 'tipe' => 'jasa',
            'nama_item' => 'Jasa Dummy', 'qty' => 1, 'harga' => 0, 'subtotal' => 0]);
        expect(query($pdo, 'SELECT tipe FROM transaksi_detail WHERE id_transaksi = ? ORDER BY id_detail', [$service])->fetchAll(PDO::FETCH_COLUMN)
            === ['sparepart', 'jasa'], 'Transaksi servis memuat jasa dan sparepart');
        rejects(fn () => insert($pdo, 'transaksi_detail', $item + ['id_jasa' => $labor]), 3819, 'Tipe detail menolak kedua FK terisi');
        rejects(fn () => insert($pdo, 'transaksi_detail', array_replace($item, ['id_sparepart' => null])), 3819, 'Tipe detail wajib FK yang sesuai');
        rejects(fn () => insert($pdo, 'transaksi_detail', array_replace($item, ['qty' => -1, 'subtotal' => -80000])),
            3819, 'Qty detail negatif ditolak');

        $retailRow = ['id_user' => $user, 'no_nota' => 'D-' . $tag . '-R', 'jenis' => 'retail', 'tanggal' => $date,
            'subtotal' => 0, 'total' => 0, 'status_pembayaran' => 'lunas'];
        $retail = insert($pdo, 'transaksi', $retailRow);
        insert($pdo, 'transaksi_detail', array_replace($item, ['id_transaksi' => $retail, 'qty' => 1, 'harga' => 0, 'subtotal' => 0]));
        expect(query($pdo, 'SELECT id_kendaraan FROM transaksi WHERE id_transaksi = ?', [$retail])->fetchColumn() === null,
            'Retail lunas tersimpan tanpa kendaraan');
        $draftRetail = insert($pdo, 'transaksi', array_replace($retailRow, ['no_nota' => 'D-' . $tag . '-RP',
            'subtotal' => 100, 'total' => 100, 'status_pembayaran' => 'belum_bayar']));
        foreach (['belum_bayar', 'sebagian'] as $paymentStatus) {
            query($pdo, 'UPDATE transaksi SET status_pembayaran = ? WHERE id_transaksi = ?', [$paymentStatus, $draftRetail]);
            rejects(fn () => query($pdo, "UPDATE transaksi SET status_transaksi = 'selesai', tanggal_selesai = ? WHERE id_transaksi = ?",
                [$later, $draftRetail]), 3819, "Retail anonim {$paymentStatus} dapat disimpan sebagai Proses dan tidak dapat ditandai Selesai");
        }

        $pendingKey = ['id_user' => $user, 'key_hash' => random_bytes(32), 'operation' => 'transaksi.buat', 'created_at' => $date];
        $pendingId = insert($pdo, 'idempotency_keys', $pendingKey);
        rejects(fn () => insert($pdo, 'idempotency_keys', $pendingKey), 1062, 'Hash kunci idempotensi unik');
        rejects(fn () => query($pdo, 'UPDATE idempotency_keys SET result = ? WHERE id = ?', ['{}', $pendingId]), 3819,
            'Hasil idempotensi mewajibkan fingerprint dan referensi transaksi');
        rejects(fn () => query($pdo, 'UPDATE idempotency_keys SET id_transaksi = ?, fingerprint = ?, result = ? WHERE id = ?',
            [-1, random_bytes(32), '{}', $pendingId]), 1452, 'FK teknis menolak referensi transaksi yang tidak tersedia');

        $pay = ['id_transaksi' => $service, 'id_user' => $user, 'jenis' => 'pembayaran', 'tanggal' => $date];
        insert($pdo, 'pembayaran', $pay + ['metode' => 'tunai', 'jumlah' => 100000, 'uang_diterima' => 120000, 'kembalian' => 20000]);
        insert($pdo, 'pembayaran', array_replace($pay, ['tanggal' => $later]) + ['metode' => 'transfer', 'jumlah' => 140000]);
        $payments = query($pdo, 'SELECT COUNT(*) AS catatan, SUM(jumlah) AS neto FROM pembayaran WHERE id_transaksi = ?', [$service])->fetch();
        expect((int) $payments['catatan'] === 2 && $payments['neto'] === '240000.00', 'Pembayaran bertahap dua catatan, neto Rp240.000');
        rejects(fn () => insert($pdo, 'pembayaran', $pay + ['metode' => 'transfer', 'jumlah' => 1, 'kembalian' => 1]),
            3819, 'Transfer tidak dapat mencatat kembalian tunai');

        $out = array_replace($move, ['jenis' => 'keluar', 'tanggal' => $later]) + ['id_detail' => $detail, 'jumlah' => 3, 'sumber_mutasi' => 'transaksi'];
        $outId = insert($pdo, 'persediaan', $out);
        $fifo = query($pdo, "SELECT b.id_batch, b.jumlah_sisa, b.harga_modal FROM batch_stok b
            JOIN persediaan p ON p.id_persediaan = b.id_persediaan
            WHERE p.id_sparepart = ? AND b.jumlah_sisa > 0
            ORDER BY b.tanggal_masuk, b.id_batch FOR UPDATE", [$sku])->fetchAll();
        expect(array_map('intval', array_column($fifo, 'id_batch')) === [$firstBatch, $secondBatch],
            'FIFO memilih batch A lalu B dengan id_batch sebagai tie-breaker tanggal');
        $allocation = ['id_persediaan' => $outId, 'id_batch' => $firstBatch, 'jumlah' => 2, 'harga_modal' => 50000, 'subtotal_hpp' => 100000];
        insert($pdo, 'alokasi_stok', $allocation);
        $allocationB = array_replace($allocation, ['id_batch' => $secondBatch, 'jumlah' => 1, 'harga_modal' => 60000, 'subtotal_hpp' => 60000]);
        insert($pdo, 'alokasi_stok', $allocationB);
        query($pdo, 'UPDATE batch_stok SET jumlah_sisa = 0 WHERE id_batch = ?', [$firstBatch]);
        query($pdo, 'UPDATE batch_stok SET jumlah_sisa = 4 WHERE id_batch = ?', [$secondBatch]);
        query($pdo, 'UPDATE sparepart SET stok = 4 WHERE id_sparepart = ?', [$sku]);
        query($pdo, 'UPDATE transaksi_detail SET total_hpp = 160000 WHERE id_detail = ?', [$detail]);
        query($pdo, "UPDATE transaksi SET status_transaksi = 'selesai', status_pembayaran = 'lunas', tanggal_selesai = ?
            WHERE id_transaksi = ?", [$later, $service]);

        $fifoTotal = query($pdo, 'SELECT SUM(a.jumlah) AS qty, SUM(a.subtotal_hpp) AS hpp, d.total_hpp,
            d.subtotal AS omzet, d.subtotal - d.total_hpp AS laba FROM transaksi_detail d
            JOIN persediaan p ON p.id_detail = d.id_detail JOIN alokasi_stok a ON a.id_persediaan = p.id_persediaan
            WHERE d.id_detail = ? GROUP BY d.id_detail', [$detail])->fetch();
        $inventory = query($pdo, 'SELECT SUM(b.jumlah_sisa) AS qty, s.stok, SUM(b.jumlah_sisa * b.harga_modal) AS nilai
            FROM sparepart s JOIN persediaan p ON p.id_sparepart = s.id_sparepart
            JOIN batch_stok b ON b.id_persediaan = p.id_persediaan WHERE s.id_sparepart = ? GROUP BY s.id_sparepart', [$sku])->fetch();
        expect((int) $fifoTotal['qty'] === 3 && $fifoTotal['hpp'] === '160000.00' && $fifoTotal['total_hpp'] === '160000.00'
            && $fifoTotal['omzet'] === '240000.00' && $fifoTotal['laba'] === '80000.00'
            && (int) $inventory['qty'] === 4 && (int) $inventory['stok'] === 4 && $inventory['nilai'] === '240000.00',
            'FIFO 3 unit: omzet Rp240.000, HPP Rp160.000, laba Rp80.000, stok 4, nilai sisa Rp240.000');
        $remaining = query($pdo, "SELECT d.qty - COALESCE(SUM(CASE p.jenis
                WHEN 'keluar' THEN a.jumlah WHEN 'pengembalian' THEN -a.jumlah ELSE 0 END), 0)
            FROM transaksi_detail d LEFT JOIN persediaan p ON p.id_detail = d.id_detail
            LEFT JOIN alokasi_stok a ON a.id_persediaan = p.id_persediaan
            WHERE d.id_detail = ? GROUP BY d.id_detail FOR UPDATE", [$detail])->fetchColumn();
        expect($remaining !== false && (int) $remaining === 0, 'Rekonsiliasi permintaan ulang menemukan sisa alokasi nol');

        $cancel = insert($pdo, 'transaksi', array_replace($sale, ['no_nota' => 'D-' . $tag . '-B', 'subtotal' => 80000, 'total' => 80000]));
        $cancelItem = insert($pdo, 'transaksi_detail', array_replace($item, ['id_transaksi' => $cancel, 'qty' => 1, 'subtotal' => 80000]));
        $cancelOut = insert($pdo, 'persediaan', array_replace($out, ['id_detail' => $cancelItem, 'jumlah' => 1]));
        $origin = insert($pdo, 'alokasi_stok', array_replace($allocationB, ['id_persediaan' => $cancelOut]));
        query($pdo, 'UPDATE batch_stok SET jumlah_sisa = jumlah_sisa - 1 WHERE id_batch = ?', [$secondBatch]);
        query($pdo, 'UPDATE sparepart SET stok = stok - 1 WHERE id_sparepart = ?', [$sku]);
        insert($pdo, 'pembayaran', array_replace($pay, ['id_transaksi' => $cancel]) + ['metode' => 'transfer', 'jumlah' => 30000]);
        query($pdo, "UPDATE transaksi SET status_transaksi = 'batal', status_pembayaran = 'sebagian', tanggal_batal = ?,
            alasan_batal = 'Pembatalan dummy', refund_disepakati = 20000 WHERE id_transaksi = ?", [$later, $cancel]);
        insert($pdo, 'pembayaran', array_replace($pay, ['id_transaksi' => $cancel, 'jenis' => 'refund', 'tanggal' => $later])
            + ['metode' => 'transfer', 'jumlah' => 10000]);
        $returnId = insert($pdo, 'persediaan', array_replace($out, ['id_detail' => $cancelItem, 'jumlah' => 1,
            'jenis' => 'pengembalian', 'sumber_mutasi' => 'pengembalian']));
        $returned = insert($pdo, 'alokasi_stok', array_replace($allocationB, ['id_persediaan' => $returnId]) + ['id_alokasi_asal' => $origin]);
        query($pdo, 'UPDATE batch_stok SET jumlah_sisa = jumlah_sisa + 1 WHERE id_batch = ?', [$secondBatch]);
        query($pdo, 'UPDATE sparepart SET stok = stok + 1 WHERE id_sparepart = ?', [$sku]);
        $cancelBalance = query($pdo, "SELECT t.refund_disepakati - SUM(IF(p.jenis = 'refund', p.jumlah, 0)) AS sisa_refund,
            SUM(IF(p.jenis = 'pembayaran', p.jumlah, 0)) - t.refund_disepakati AS dana_ditahan
            FROM transaksi t JOIN pembayaran p USING (id_transaksi) WHERE t.id_transaksi = ? GROUP BY t.id_transaksi", [$cancel])->fetch();
        expect($cancelBalance === ['sisa_refund' => '10000.00', 'dana_ditahan' => '10000.00'],
            'Pembatalan menyimpan refund parsial, sisa Rp10.000 dan dana ditahan Rp10.000');
        expect((int) query($pdo, 'SELECT a.id_alokasi_asal FROM alokasi_stok a JOIN alokasi_stok b
            ON a.id_alokasi_asal = b.id_alokasi AND a.id_batch = b.id_batch AND a.harga_modal = b.harga_modal
            WHERE a.id_alokasi = ?', [$returned])->fetchColumn() === $origin, 'Pengembalian merujuk alokasi, batch dan modal asal');
        expect(query($pdo, "SELECT SUM(jumlah * harga_beli) FROM persediaan WHERE id_sparepart = ? AND sumber_mutasi = 'pembelian'",
            [$sku])->fetchColumn() === '300000.00', 'Kas keluar stok Rp300.000, stok awal dan pengembalian terpisah');

        insert($pdo, 'riwayat_harga', ['id_sparepart' => $sku, 'id_user' => $user, 'jenis' => 'beli',
            'harga_lama' => 60000, 'harga_baru' => 70000, 'tanggal' => $later]);
        query($pdo, 'UPDATE sparepart SET harga_beli = 70000, harga_jual = 90000 WHERE id_sparepart = ?', [$sku]);
        insert($pdo, 'pengeluaran', ['id_user' => $user, 'tanggal' => $later, 'kategori' => 'Dummy',
            'nama_pengeluaran' => 'Biaya dummy', 'jumlah' => 25000, 'metode' => 'tunai']);

        $schedule = ['id_transaksi' => $service, 'interval_bulan' => 3, 'tanggal_servis_berikutnya' => '2027-03-09'];
        $reminder = insert($pdo, 'jadwal_servis', $schedule);
        $history = insert($pdo, 'riwayat_pengingat', ['id_jadwal' => $reminder, 'id_user' => $user, 'no_whatsapp' => '620000000001',
            'pesan' => 'Pengingat dummy', 'tanggal_kirim' => '2027-03-03 09:00:00']);
        expect((int) query($pdo, 'SELECT j.id_transaksi FROM riwayat_pengingat r JOIN jadwal_servis j USING (id_jadwal)
            WHERE r.id_pengingat = ?', [$history])->fetchColumn() === $service, 'Jadwal servis dan riwayat pengingat tersambung');
        rejects(fn () => insert($pdo, 'jadwal_servis', $schedule), 1062, 'Satu jadwal per transaksi asal');
        rejects(fn () => query($pdo, 'DELETE FROM jadwal_servis WHERE id_jadwal = ?', [$reminder]),
            1451, 'Riwayat pengingat terlindungi dari penghapusan induk');
        query($pdo, 'UPDATE kendaraan SET id_pelanggan = ? WHERE id_kendaraan = ?', [$owner, $car]);
        query($pdo, "UPDATE jadwal_servis SET status = 'nonaktif' WHERE id_jadwal = ?", [$reminder]);
        $snapshot = query($pdo, 'SELECT t.nama_pelanggan, t.no_polisi, d.harga, d.total_hpp, k.id_pelanggan, j.status
            FROM transaksi t JOIN transaksi_detail d USING (id_transaksi) JOIN kendaraan k USING (id_kendaraan)
            JOIN jadwal_servis j USING (id_transaksi) WHERE d.id_detail = ?', [$detail])->fetch();
        expect($snapshot['nama_pelanggan'] === 'Pelanggan Dummy' && $snapshot['no_polisi'] === $vehicle['no_polisi']
            && $snapshot['harga'] === '80000.00' && $snapshot['total_hpp'] === '160000.00'
            && (int) $snapshot['id_pelanggan'] === $owner && $snapshot['status'] === 'nonaktif',
            'Snapshot harga, HPP dan identitas historis bertahan saat master berubah');

        $contender = Database::connect($settings);
        $contender->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $contender->beginTransaction();
        try {
            rejects(fn () => query($contender, 'SELECT id_batch FROM batch_stok WHERE id_batch = ? FOR UPDATE', [$secondBatch]),
                1205, 'Sesi kedua menunggu kunci baris batch pada sesi pertama');
        } finally {
            $contender->rollBack();
        }

        rejects(fn () => query($pdo, 'UPDATE sparepart SET stok = NULL WHERE id_sparepart = ?', [$sku]),
            1048, 'NOT NULL menolak saldo kosong setelah penulisan fixture');
    } finally {
        $pdo->rollBack();
    }
    expect(rowCounts($pdo, $tableNames) === $before, 'Rollback mengembalikan jumlah baris semua tabel tanpa data parsial');
} catch (PDOException $error) {
    $code = (int) ($error->errorInfo[1] ?? 0);
    fwrite(STDERR, "[FAIL] Operasi fixture gagal (MySQL {$code}).\n");
    exit(1);
} catch (RuntimeException $error) {
    fwrite(STDERR, '[FAIL] ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
