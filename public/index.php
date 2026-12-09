<?php
declare(strict_types=1);

$config = require dirname(__DIR__) . '/app/bootstrap.php';
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
$name = htmlspecialchars($config['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $name ?></title>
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
