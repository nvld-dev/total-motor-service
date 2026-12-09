<?php
declare(strict_types=1);

use App\Helpers\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';

try {
    if ($argc !== 1) {
        throw new RuntimeException('Gunakan environment proses untuk ADMIN_USERNAME, ADMIN_PASSWORD, dan ADMIN_NAME opsional.');
    }
    $settings = Database::settingsForLocalTools($config['environment']);
    $username = getenv('ADMIN_USERNAME');
    $password = getenv('ADMIN_PASSWORD');
    $name = getenv('ADMIN_NAME');
    if ($username === false || $password === false) {
        throw new RuntimeException('Isi ADMIN_USERNAME dan ADMIN_PASSWORD pada environment proses.');
    }

    $pdo = Database::connect($settings);
    $seed = require __DIR__ . '/seeders/administrator.php';
    echo $seed($pdo, $username, $password, $name === false ? null : $name)
        ? "Administrator awal dibuat.\n"
        : "Username sudah tersedia. Akun yang ada dipertahankan.\n";
} catch (PDOException $error) {
    $code = (int) ($error->errorInfo[1] ?? 0);
    fwrite(STDERR, "Seeder administrator gagal (MySQL {$code}).\n");
    exit(1);
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
