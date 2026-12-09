<?php
declare(strict_types=1);

return static function (PDO $pdo, string $username, #[SensitiveParameter] string $password): bool {
    $username = trim($username);
    if (!preg_match('/\A[a-zA-Z0-9_.-]{1,50}\z/', $username)
        || strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")
    ) {
        throw new RuntimeException('Tentukan username valid dan password dengan panjang 12–72 byte.');
    }

    $lookup = $pdo->prepare('SELECT id_user FROM users WHERE username = ?');
    $lookup->execute([$username]);
    if ($lookup->fetchColumn() !== false) {
        return false;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $insert = $pdo->prepare('INSERT INTO users (nama, username, password) VALUES (?, ?, ?)');
    try {
        $insert->execute(['Administrator', $username, $hash]);
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) === 1062) {
            return false;
        }
        throw $error;
    }
    return true;
};
