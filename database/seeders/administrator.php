<?php
declare(strict_types=1);

return static function (PDO $pdo, string $username, #[SensitiveParameter] string $password, ?string $name = null): bool {
    $username = trim($username);
    $name = trim($name ?? 'Administrator');
    if (!preg_match('/\A[a-zA-Z0-9_.-]{1,50}\z/', $username)
        || strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")
    ) {
        throw new RuntimeException('Tentukan username valid dan password dengan panjang 12–72 byte.');
    }
    if (!preg_match('/\A[^\p{Cc}]{1,100}\z/u', $name)) {
        throw new RuntimeException('Tentukan nama administrator dengan panjang 1–100 karakter tanpa karakter kontrol.');
    }

    $lookup = $pdo->prepare('SELECT id_user FROM users WHERE username = ?');
    $lookup->execute([$username]);
    if ($lookup->fetchColumn() !== false) {
        return false;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $insert = $pdo->prepare('INSERT INTO users (nama, username, password, is_active) VALUES (?, ?, ?, 1)');
    try {
        $insert->execute([$name, $username, $hash]);
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) === 1062) {
            return false;
        }
        throw $error;
    }
    return true;
};
