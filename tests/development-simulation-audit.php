<?php
declare(strict_types=1);

namespace App\Tests;

use App\Helpers\Database;
use App\Helpers\ReadSnapshot;
use PDO;
use RuntimeException;

require_once __DIR__ . '/financial-reconciliation.php';

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$settings = Database::settingsForLocalTools($config['environment']);
if ($config['environment'] !== 'local' || $settings['schema'] !== 'total_motor_service_2') {
    throw new RuntimeException('Audit simulasi memerlukan skema pengembangan.');
}
$pdo = Database::connect($settings);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'total_motor_service_2') {
    throw new RuntimeException('Nama skema pengembangan tidak sesuai.');
}
$simulation = rtrim($argv[1] ?? dirname(__DIR__) . '/storage/dashboard-d3-simulation', '/\\');
$manifestPath = $simulation . '/manifest.json';
if (!is_file($manifestPath)) {
    fwrite(STDERR, "Berikan direktori arsip simulasi sebagai argumen.\n");
    exit(1);
}
$contents = file_get_contents($manifestPath);
$manifest = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
if (($manifest['state'] ?? null) !== 'complete' || count($manifest['baseline']) !== 16
    || count($manifest['records']) !== 16 || count($manifest['transactions']) !== 12
    || !preg_match('/\Abackup-total_motor_service_2-\d{8}-\d{6}\.sql\z/', $manifest['backup'])) {
    throw new RuntimeException('Manifest simulasi tidak sesuai format baseline.');
}
$backupPath = $simulation . '/' . $manifest['backup'];
$backupHash = hash_file('sha256', $backupPath);
$before = financialChecksums($pdo);
$detail = ReadSnapshot::run($pdo, static function () use ($pdo, $manifest): array {
    $keys = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_KEY_PAIR);
    $counts = [];
    $matched = [];
    $differences = [];
    foreach ($keys as $table => $key) {
        $baseline = $manifest['baseline'][$table] ?? [];
        if (($baseline['key'] ?? null) !== $key || !preg_match('/\A[a-z0-9_]+\z/', $table) || !preg_match('/\A[a-z0-9_]+\z/', $key)) {
            throw new RuntimeException('Primary key manifest tidak sesuai untuk ' . $table);
        }
        $statement = $pdo->prepare("SELECT * FROM `$table` WHERE `$key` <= ? ORDER BY `$key`");
        $statement->execute([$baseline['max_id']]);
        $rows = $statement->fetchAll();
        if (count($rows) !== $baseline['count'] || hash('sha256', serialize($rows)) !== $baseline['sha256']) {
            $differences[$table]['baseline'] = 'Rekaman awal berbeda dari snapshot manifest.';
        }
        $statement = $pdo->prepare("SELECT `$key` FROM `$table` WHERE `$key` > ? ORDER BY `$key`");
        $statement->execute([$baseline['max_id']]);
        $ids = array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
        $expected = array_map('strval', $manifest['records'][$table]);
        if ($ids !== $expected) {
            $differences[$table]['record_ids'] = ['missing' => array_values(array_diff($expected, $ids)),
                'new' => array_values(array_diff($ids, $expected))];
        }
        $counts[$table] = count($rows) + count($ids);
        $matched[$table] = count(array_intersect($ids, $expected));
    }

    $transaction = $pdo->prepare("SELECT t.no_nota, t.id_pelanggan, t.id_kendaraan, t.jenis, t.total, t.status_transaksi,
        t.tanggal, t.tanggal_selesai, d.id_jasa, d.id_sparepart, p.id_pembayaran, p.jumlah, v.id_kendaraan AS kendaraan_simulasi
        FROM transaksi t JOIN transaksi_detail d USING (id_transaksi)
        LEFT JOIN pembayaran p USING (id_transaksi)
        LEFT JOIN kendaraan v ON v.id_kendaraan = ? AND v.id_pelanggan = t.id_pelanggan
        WHERE t.id_transaksi = ?");
    foreach ($manifest['transactions'] as $row) {
        $transaction->execute([$row['id_kendaraan'], $row['id_transaksi']]);
        [$type, $total, $paid, $done] = $row['target'];
        $expected = [
            'no_nota' => $row['no_nota'],
            'id_pelanggan' => $row['id_pelanggan'],
            'id_kendaraan' => $type === 'servis' ? $row['id_kendaraan'] : null,
            'jenis' => $type, 'total' => $total . '.00', 'status_transaksi' => $done ? 'selesai' : 'proses',
            'tanggal' => $row['tanggal'], 'tanggal_selesai' => $row['tanggal_selesai'], 'id_jasa' => $row['id_jasa'],
            'id_sparepart' => $row['id_sparepart'], 'id_pembayaran' => $row['id_pembayaran'],
            'jumlah' => $paid ? $paid . '.00' : null, 'kendaraan_simulasi' => $row['id_kendaraan'],
        ];
        $actual = $transaction->fetchAll();
        $fields = count($actual) === 1
            ? array_keys(array_filter($actual[0], static fn ($value, $field): bool =>
                $value !== $expected[$field], ARRAY_FILTER_USE_BOTH))
            : ['jumlah_detail_atau_pembayaran'];
        if ($fields) {
            $differences['transaksi']['relations'][$row['id_transaksi']] = $fields;
        }
    }
    return ['row_counts' => $counts, 'matched_manifest_records' => $matched, 'differences' => $differences,
        'mysql' => $pdo->query('SELECT VERSION()')->fetchColumn()];
});
$after = financialChecksums($pdo);
$result = $detail + [
    'checksum_before' => $before, 'checksum_after' => $after, 'checksums_identical' => $before === $after,
    'manifest_unchanged' => hash('sha256', $contents) === hash_file('sha256', $manifestPath),
    'backup_matches_manifest' => $backupHash === $manifest['backup_sha256'] && $backupHash === hash_file('sha256', $backupPath),
];
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
exit($detail['differences'] || count($detail['row_counts']) !== 16 || $detail['row_counts']['transaksi'] !== 13
    || !$result['checksums_identical'] || !$result['manifest_unchanged'] || !$result['backup_matches_manifest'] ? 1 : 0);
