<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <?php if (isset($csrfToken)): ?><meta name="csrf-token" content="<?= View::e($csrfToken) ?>"><?php endif; ?>
    <title><?= View::e($title) ?> | <?= View::e($appName) ?></title>
    <link rel="icon" href="/assets/icons/favicon.svg" type="image/svg+xml">
    <script src="/assets/js/preferences.js"></script>
    <link rel="stylesheet" href="/assets/css/app.css">
    <?php if (isset($stylesheet)): ?><link rel="stylesheet" href="<?= View::e($stylesheet) ?>"><?php endif; ?>
    <script type="module" src="<?= View::e($script ?? '/assets/js/app.js') ?>"></script>
</head>
<body>
    <?php View::render($layout ?? 'layouts/application', $bodyData ?? (compact('title', 'appName', 'navigation', 'active', 'page') + [
        'pageData' => $pageData ?? [],
        'compactTitle' => $compactTitle ?? $title,
        'notifications' => $notifications ?? [],
        'accountName' => $accountName ?? 'Administrator Demo',
        'navigationUrls' => $navigationUrls ?? [],
        'csrfToken' => $csrfToken ?? null,
    ])); ?>
</body>
</html>
