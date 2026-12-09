<?php
declare(strict_types=1);

use App\Helpers\View;

$tone ??= 'info';
$icon = match ($tone) {
    'danger' => 'circle-alert',
    'warning' => 'triangle-alert',
    'success' => 'circle-check',
    default => 'info',
};
?>
<div class="alert tone-<?= View::e($tone) ?>" <?= !empty($urgent) ? 'role="alert"' : '' ?>>
    <?php View::icon($icon, 19); ?>
    <div>
        <strong><?= View::e($title) ?></strong>
        <?php if (isset($message)): ?><p><?= View::e($message) ?></p><?php endif; ?>
    </div>
</div>
