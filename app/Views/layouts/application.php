<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<a class="skip-link" href="#konten">Lewati ke konten</a>
<div class="app-shell">
    <?php View::render('partials/sidebar', compact('appName', 'navigation', 'active', 'navigationUrls')); ?>
    <div class="app-workspace">
        <?php View::render('partials/topbar', compact('title', 'compactTitle', 'notifications', 'accountName')); ?>
        <main id="konten" class="app-content" tabindex="-1">
            <?php View::render('partials/flash', ['messages' => $pageData['flash'] ?? []]); ?>
            <?php View::render($page, $pageData); ?>
        </main>
    </div>
</div>
<?php View::render('partials/mobile-navigation', compact('active', 'navigationUrls')); ?>
<?php View::render('partials/mobile-drawer', compact('appName', 'navigation', 'active', 'navigationUrls')); ?>
<?php View::render('partials/module-placeholder'); ?>
<?php View::render('components/toast-region'); ?>
