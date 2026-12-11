<?php
declare(strict_types=1);

use App\Helpers\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function migrationDefinitions(string $directory = __DIR__ . '/migrations'): array
{
    $files = glob($directory . '/[0-9][0-9][0-9]_*.sql');
    if (!$files) {
        throw new RuntimeException('Berkas migrasi SQL tidak ditemukan.');
    }
    sort($files, SORT_STRING);

    $definitions = [];
    $versions = [];
    $steps = [];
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
            if (preg_match('/\ACREATE TABLE `([a-z][a-z0-9_]*)` \(/', $statement, $match) && !isset($definitions[$match[1]])) {
                $table = $match[1];
                $definitions[$table][] = $statement;
            } elseif (preg_match('/\AALTER TABLE `([a-z][a-z0-9_]*)` DROP CHECK `([a-z0-9_]+)`, ADD (CONSTRAINT `\2` CHECK .+)\z/s', $statement, $match)
                && isset($definitions[$match[1]])) {
                [, $table, $check, $replacement] = $match;
                $previous = end($definitions[$table]);
                $pattern = '/^  CONSTRAINT `' . $check . '` CHECK .*?(?=,\R  CONSTRAINT|\R\) ENGINE=)/ms';
                $updated = preg_replace_callback($pattern, static fn (): string => '  ' . $replacement, $previous, -1, $count);
                if ($count !== 1 || normalizedDefinition($updated) === normalizedDefinition($previous)) {
                    throw new RuntimeException("Definisi CHECK {$check} tidak dapat diganti secara deterministik.");
                }
                $definitions[$table][] = $updated;
            } else {
                throw new RuntimeException('Migrasi hanya menerima CREATE TABLE dan penggantian CHECK yang terdefinisi.');
            }
            $steps[] = [$table, count($definitions[$table]) - 1, $statement];
        }
    }

    if ($definitions === []) {
        throw new RuntimeException('Tidak ada definisi tabel dalam migrasi.');
    }
    return [$definitions, $steps];
}

function normalizedDefinition(string $ddl): string
{
    // SHOW CREATE menampilkan posisi autoincrement saat ini sebagai opsi tabel.
    $ddl = preg_replace('/(\) ENGINE=InnoDB) AUTO_INCREMENT=\d+/', '$1', $ddl);
    return preg_replace("/'(?:''|\\\\.|[^'\\\\])*'(*SKIP)(*F)|\s+/", ' ', trim($ddl));
}

function tableRevision(PDO $pdo, string $table, array $definitions): int
{
    $actual = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
    foreach ($definitions as $revision => $expected) {
        if (normalizedDefinition($actual) === normalizedDefinition($expected)) {
            return $revision;
        }
    }
    throw new RuntimeException("Schema drift pada tabel {$table}. Periksa SHOW CREATE TABLE terhadap SQL migrasi.");
}

function migrate(PDO $pdo, string $schema, array $plan, bool $verifyOnly): void
{
    [$definitions, $steps] = $plan;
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
    $revisions = [];
    foreach ($objects as $table => $type) {
        if ($type !== 'BASE TABLE' || !isset($definitions[$table])) {
            throw new RuntimeException('Skema target memuat tabel atau view di luar migrasi.');
        }
        $revisions[$table] = tableRevision($pdo, $table, $definitions[$table]);
    }

    if ($pdo->query('SHOW TRIGGERS')->fetch() !== false) {
        throw new RuntimeException('Skema target memuat trigger di luar migrasi.');
    }

    $current = 0;
    foreach ($revisions as $table => $revision) {
        $current += (int) ($revision === array_key_last($definitions[$table]));
    }
    $created = $altered = 0;
    foreach ($steps as [$table, $revision, $statement]) {
        if (($revisions[$table] ?? -1) >= $revision) {
            continue;
        }
        if ($verifyOnly) {
            throw new RuntimeException('Migrasi skema belum lengkap. Jalankan migrasi untuk skema target.');
        }
        try {
            $pdo->exec($statement);
            $revisions[$table] = tableRevision($pdo, $table, [$revision => $definitions[$table][$revision]]);
            $created += (int) ($revision === 0);
            $altered += (int) ($revision > 0);
            echo ($revision === 0 ? 'Tabel dibuat ' : 'Tabel diperbarui ') . $table . PHP_EOL;
        } catch (PDOException $error) {
            $code = (int) ($error->errorInfo[1] ?? 0);
            throw new RuntimeException("DDL gagal pada {$table} (MySQL {$code}). Tabel sebelumnya dapat sudah tersimpan.");
        }
    }
    printf("Migrasi %s terverifikasi | baru %d | diperbarui %d | sudah sesuai %d\n",
        $schema, $created, $altered, $current);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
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
