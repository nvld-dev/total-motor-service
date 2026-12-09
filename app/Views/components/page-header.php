<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<header class="page-header">
    <div>
        <h1><?= View::e($title) ?></h1>
        <?php if (isset($description)): ?><p><?= View::e($description) ?></p><?php endif; ?>
    </div>
    <?php if (isset($action)): ?><?php View::render('components/button', $action); ?><?php endif; ?>
</header>
