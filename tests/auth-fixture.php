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
    throw new RuntimeException('Fixture autentikasi memerlukan APP_ENV=test dan tag acak.');
}

$pdo = Database::connect(Database::settingsForLocalTools('test'));
$prefix = 'auth-' . $tag;
$users = [$prefix . '-active', $prefix . '-inactive', $prefix . '-revoke'];
$disabled = $pdo->prepare('UPDATE users SET is_active = 0 WHERE username = ?');

switch ($operation) {
    case 'create':
        $password = stream_get_contents(STDIN);
        $seed = require dirname(__DIR__) . '/database/seeders/administrator.php';
        $pdo->beginTransaction();
        try {
            foreach ($users as $username) {
                if (!$seed($pdo, $username, $password)) {
                    throw new RuntimeException('Akun fixture sudah ada.');
                }
            }
            $disabled->execute([$users[1]]);
            $pdo->prepare('UPDATE users SET nama = ? WHERE username = ?')->execute(['Admin Dummy <TMS>', $users[0]]);
            $check = $pdo->prepare('SELECT password FROM users WHERE username = ?');
            $check->execute([$users[0]]);
            $hash = $check->fetchColumn();
            if ($hash === $password || !password_verify($password, $hash)) {
                throw new RuntimeException('Hash fixture tidak valid.');
            }
            $pdo->commit();
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
        break;
    case 'revoke':
        $disabled->execute([$users[2]]);
        break;
    case 'cleanup':
        $pdo->prepare('DELETE FROM users WHERE username IN (?, ?, ?)')->execute($users);
        break;
    default:
        throw new RuntimeException('Operasi fixture tidak valid.');
}
