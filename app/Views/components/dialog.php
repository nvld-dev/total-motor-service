<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<dialog id="<?= View::e($id) ?>" class="dialog" data-overlay aria-labelledby="<?= View::e($id) ?>-title"
    <?= isset($descriptionId) ? 'aria-describedby="' . View::e($descriptionId) . '"' : '' ?>>
    <div class="dialog-header">
        <h2 id="<?= View::e($id) ?>-title" <?= !empty($dynamicTitle) ? 'data-module-title' : '' ?>><?= View::e($title) ?></h2>
        <?php View::render('components/button', ['label' => 'Tutup dialog', 'icon' => 'x', 'variant' => 'icon', 'controls' => ['close-dialog' => '']]); ?>
    </div>
    <div class="dialog-body"><?= $body ?></div>
    <div class="dialog-actions">
        <?php View::render('components/button', [
            'label' => isset($action) ? 'Batal' : 'Tutup',
            'variant' => 'secondary', 'controls' => ['close-dialog' => ''], 'autofocus' => empty($focusBody),
        ]); ?>
        <?php if (isset($action)): ?><?php View::render('components/button', $action); ?><?php endif; ?>
    </div>
</dialog>
