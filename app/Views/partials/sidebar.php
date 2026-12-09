<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<aside class="sidebar" id="desktop-sidebar" aria-label="Sidebar">
    <?php View::render('partials/wordmark', compact('appName')); ?>
    <?php View::render('partials/module-navigation', compact('navigation', 'active', 'navigationUrls', 'csrfToken')); ?>
</aside>
