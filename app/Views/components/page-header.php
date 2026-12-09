<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<header class="page-header">
    <div>
        <h1><?= View::e($title) ?></h1>
        <?php if (isset($description)): ?><p><?= View::e($description) ?></p><?php endif; ?>
    </div>
    <?php if (isset($secondaryAction)): ?>
        <div class="page-header-actions">
            <?php View::render('components/button', $secondaryAction); ?>
            <?php if (isset($action)): ?><?php View::render('components/button', $action); ?><?php endif; ?>
        </div>
    <?php elseif (isset($action)): ?>
        <?php View::render('components/button', $action); ?>
    <?php endif; ?>
</header>
