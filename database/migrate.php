<?php
declare(strict_types=1);

use App\Helpers\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function migrationDefinitions(): array
{
    $files = glob(__DIR__ . '/migrations/[0-9][0-9][0-9]_*.sql');
    if (!$files) {
        throw new RuntimeException('Berkas migrasi SQL tidak ditemukan.');
    }
    sort($files, SORT_STRING);

    $definitions = [];
    $versions = [];
    foreach ($files as $file) {
        $version = substr(basename($file), 0, 3);
        $sql = file_get_contents($file);
        if ($sql === false || trim($sql) === '' || isset($versions[$version])) {
            throw new RuntimeException('Berkas atau nomor urut migrasi SQL tidak valid.');
        }
        $versions[$version] = true;
        foreach (explode(';', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            if (!preg_match('/\ACREATE TABLE `([a-z][a-z0-9_]*)` \(/', $statement, $match)
                || isset($definitions[$match[1]])
            ) {
                throw new RuntimeException('Migrasi baseline hanya menerima satu CREATE TABLE per nama tabel.');
            }
            $definitions[$match[1]] = $statement;
        }
    }

    if ($definitions === []) {
        throw new RuntimeException('Tidak ada definisi tabel dalam migrasi.');
    }
    return $definitions;
}

function normalizedDefinition(string $ddl): string
{
    // SHOW CREATE menampilkan posisi autoincrement saat ini sebagai opsi tabel.
    $ddl = preg_replace('/(\) ENGINE=InnoDB) AUTO_INCREMENT=\d+/', '$1', $ddl);
    return preg_replace("/'(?:''|\\\\.|[^'\\\\])*'(*SKIP)(*F)|\s+/", ' ', trim($ddl));
}

function verifyTable(PDO $pdo, string $table, string $expected): void
{
    $actual = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
    if (normalizedDefinition($actual) !== normalizedDefinition($expected)) {
        throw new RuntimeException("Schema drift pada tabel {$table}. Periksa SHOW CREATE TABLE terhadap SQL migrasi.");
    }
}

function migrate(PDO $pdo, string $schema, array $definitions, bool $verifyOnly): void
{
    $lookup = $pdo->prepare('SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
    $lookup->execute([$schema]);
    $collation = $lookup->fetchColumn();

    if ($collation === false && !$verifyOnly) {
        $pdo->exec("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
        echo "Skema dibuat {$schema}\n";
    } elseif ($collation !== 'utf8mb4_0900_ai_ci') {
        throw new RuntimeException('Skema target belum tersedia atau collation default berbeda dari migrasi.');
    }

    $pdo->exec("USE `{$schema}`");
    $pdo->exec('SET SESSION sql_quote_show_create = 1');
    $objects = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($objects as $table => $type) {
        if ($type !== 'BASE TABLE' || !isset($definitions[$table])) {
            throw new RuntimeException('Skema target memuat tabel atau view di luar migrasi.');
        }
        verifyTable($pdo, $table, $definitions[$table]);
    }

    if ($pdo->query('SHOW TRIGGERS')->fetch() !== false) {
        throw new RuntimeException('Skema target memuat trigger di luar migrasi.');
    }

    $missing = array_diff_key($definitions, $objects);
    if ($verifyOnly && $missing !== []) {
        throw new RuntimeException('Tabel belum lengkap. Jalankan migrasi untuk skema target.');
    }

    foreach ($missing as $table => $statement) {
        try {
            $pdo->exec($statement);
            verifyTable($pdo, $table, $statement);
            echo "Tabel dibuat {$table}\n";
        } catch (PDOException $error) {
            $code = (int) ($error->errorInfo[1] ?? 0);
            throw new RuntimeException("DDL gagal pada {$table} (MySQL {$code}). Tabel sebelumnya dapat sudah tersimpan.");
        }
    }
    printf("Migrasi %s terverifikasi | baru %d | sudah sesuai %d\n", $schema, count($missing), count($objects));
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';

try {
    if ($argc > 2 || ($argc === 2 && $argv[1] !== '--verify')) {
        throw new RuntimeException('Penggunaan php database/migrate.php [--verify]');
    }
    $settings = Database::settingsForLocalTools($config['environment']);
    $definitions = migrationDefinitions();
    $pdo = Database::connect($settings, false);

    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lockName = 'tms2:migration:' . $settings['schema'];
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Migrasi lain sedang berjalan. Coba kembali setelah selesai.');
    }

    try {
        migrate($pdo, $settings['schema'], $definitions, $argc === 2);
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lockName]);
    }
} catch (PDOException $error) {
    $code = (int) ($error->errorInfo[1] ?? 0);
    fwrite(STDERR, "Pemeriksaan skema gagal (MySQL {$code}).\n");
    exit(1);
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
