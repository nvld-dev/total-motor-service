<?php
declare(strict_types=1);

use App\Helpers\View;

$icon = match ($state) {
    'loading' => 'loader-circle',
    'error' => 'circle-alert',
    default => 'inbox',
};
?>
<div class="data-state" <?= $state === 'loading' ? 'role="status"' : '' ?>>
    <span class="data-state-icon <?= $state === 'error' ? 'tone-danger' : 'tone-neutral' ?> <?= $state === 'loading' ? 'spinner' : '' ?>"><?php View::icon($icon); ?></span>
    <h3><?= View::e($title) ?></h3>
    <?php if (isset($message)): ?><p><?= View::e($message) ?></p><?php endif; ?>
    <?php if (isset($action)): ?><?php View::render('components/button', $action); ?><?php endif; ?>
</div>
