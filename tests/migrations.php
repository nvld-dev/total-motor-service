<?php
declare(strict_types=1);

use App\Helpers\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/database/migrate.php';
$config = require dirname(__DIR__) . '/app/bootstrap.php';
if ($config['environment'] !== 'test') {
    fwrite(STDERR, "Pengujian DDL hanya tersedia di APP_ENV=test.\n");
    exit(1);
}
$pdo = Database::connect(Database::settingsForLocalTools('test'), false);
$prefix = 'total_motor_service_2_test_mig_' . bin2hex(random_bytes(6));
$scratch = [];
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "[PASS] {$message}\n";
};
$reject = static function (Closure $operation, string $message): bool {
    try {
        $operation();
    } catch (RuntimeException $error) {
        return str_contains($error->getMessage(), $message);
    }
    return false;
};

try {
    $plan = migrationDefinitions();
    $fresh = $prefix . '_fresh';
    $scratch[] = $fresh;
    migrate($pdo, $fresh, $plan, false);
    migrate($pdo, $fresh, $plan, true);
    $assert((int) $pdo->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchColumn() === 16,
        'Instalasi baru menerapkan migration 001 sampai 004 dari kosong');

    $upgrade = $prefix . '_upgrade';
    $scratch[] = $upgrade;
    [$definitions, $steps] = $plan;
    $baseline = array_map(static fn (array $revisions): array => [$revisions[0]], array_diff_key($definitions, ['idempotency_keys' => true]));
    $baselineSteps = array_filter($steps, static fn (array $step): bool => $step[1] === 0 && isset($baseline[$step[0]]));
    migrate($pdo, $upgrade, [$baseline, $baselineSteps], false);
    $pdo->exec("INSERT INTO users (nama, username, password) VALUES ('Admin Fixture Migrasi', 'fixture-migrasi', 'dummy')");
    $pdo->exec("INSERT INTO pelanggan (nama_pelanggan, no_whatsapp) VALUES ('Fixture Migrasi', '620000000001')");
    $pdo->exec("INSERT INTO transaksi (id_user, id_pelanggan, nama_pelanggan, no_nota, jenis, tanggal, subtotal, total)
        VALUES (1, 1, 'Fixture Migrasi', 'FIXTURE-001', 'retail', '2025-04-01 08:00:00', 100, 100)");
    $before = $pdo->query('SELECT * FROM transaksi')->fetch();
    $assert($reject(fn () => migrate($pdo, $upgrade, $plan, true), 'belum lengkap'), '--verify menolak skema baseline sebelum upgrade');

    $pdo->exec('ALTER TABLE users MODIFY username VARCHAR(51) NOT NULL');
    $assert($reject(fn () => migrate($pdo, $upgrade, $plan, false), 'Schema drift pada tabel users')
        && !$pdo->query("SHOW TABLES LIKE 'idempotency_keys'")->fetchColumn(), 'Drift terdeteksi sebelum DDL lanjutan menulis');
    $pdo->exec('ALTER TABLE users MODIFY username VARCHAR(50) NOT NULL');

    $pdo->exec($definitions['idempotency_keys'][0]);
    $assert($reject(fn () => migrate($pdo, $upgrade, $plan, true), 'belum lengkap'), 'Verify mendeteksi migration 002 yang baru selesai sebagian');
    $through002 = $definitions;
    array_pop($through002['transaksi']);
    array_pop($through002['transaksi']);
    migrate($pdo, $upgrade, [$through002, array_slice($steps, 0, -2)], false);
    $assert($reject(fn () => migrate($pdo, $upgrade, $plan, true), 'belum lengkap'), 'Verify mendeteksi CHECK migration 003 yang tertunda');
    $pdo->exec("INSERT INTO transaksi (id_user, no_nota, jenis, tanggal, subtotal, total)
        VALUES (1, 'FIXTURE-ANONIM', 'retail', '2025-04-01 08:00:00', 100, 100)");
    $partial = fn () => $pdo->exec("UPDATE transaksi SET status_pembayaran = 'sebagian' WHERE no_nota = 'FIXTURE-ANONIM'");
    $assert($reject($partial, 'ck_transaksi_identitas'), 'Migration 002 menolak status Sebagian untuk retail anonim');
    $through003 = $definitions;
    array_pop($through003['transaksi']);
    migrate($pdo, $upgrade, [$through003, array_slice($steps, 0, -1)], false);
    $cancel = fn () => $pdo->exec("UPDATE transaksi SET status_transaksi = 'batal', tanggal_batal = tanggal,
        alasan_batal = 'Fixture' WHERE no_nota = 'FIXTURE-ANONIM'");
    $assert($partial() === 1 && $reject($cancel, 'ck_transaksi_identitas'), 'Migration 003 masih menolak pembatalan retail anonim Sebagian');
    $assert($reject(fn () => migrate($pdo, $upgrade, $plan, true), 'belum lengkap'), 'Verify mendeteksi CHECK migration 004 yang tertunda');
    migrate($pdo, $upgrade, $plan, false);
    migrate($pdo, $upgrade, $plan, false);
    migrate($pdo, $upgrade, $plan, true);
    $assert($before === $pdo->query('SELECT * FROM transaksi')->fetch(), 'Upgrade dan pengulangan mempertahankan header bisnis lama');
    $assert($reject(fn () => $pdo->exec("UPDATE transaksi SET status_transaksi = 'selesai',
        tanggal_selesai = tanggal WHERE no_nota = 'FIXTURE-ANONIM'"), 'ck_transaksi_identitas'),
        'Migration 004 tetap menolak penyerahan retail anonim Sebagian');
    $assert($cancel() === 1 && $pdo->query("SELECT status_pembayaran FROM transaksi WHERE no_nota = 'FIXTURE-ANONIM'")->fetchColumn() === 'sebagian',
        'Migration 004 mengizinkan pembatalan retail anonim dengan status Sebagian');
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    $failed = true;
} finally {
    foreach ($scratch as $schema) {
        if (preg_match('/\Atotal_motor_service_2_test_mig_[0-9a-f]{12}_(fresh|upgrade)\z/', $schema)) {
            $pdo->exec("DROP DATABASE IF EXISTS `{$schema}`");
        }
    }
}
exit(isset($failed) ? 1 : 0);
