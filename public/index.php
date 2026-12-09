<?php
declare(strict_types=1);

$config = require dirname(__DIR__) . '/app/bootstrap.php';
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($path) ? rtrim($path, '/') : null;
if ($path !== '' && $path !== '/index.php') {
    $routes = require dirname(__DIR__) . '/routes/web.php';
    $route = $routes[$path] ?? null;

    if ($route === null || $route['environment'] !== $config['environment']) {
        http_response_code(404);
        echo 'Halaman tidak ditemukan.';
        exit;
    }

    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        http_response_code(405);
        exit;
    }

    ($route['handler'])($config);
    exit;
}

$name = htmlspecialchars($config['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $name ?></title>
    <link rel="icon" href="/assets/icons/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/setup.css">
</head>
<body>
    <main>
        <p class="brand"><?= $name ?></p>
        <h1>Penyiapan Proyek</h1>
        <p>Fondasi PHP berhasil dijalankan.</p>
        <p class="status">Phase 01 — pemeriksaan lingkungan</p>
    </main>
</body>
</html>
