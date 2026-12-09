<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<nav class="pagination" aria-label="<?= View::e($label ?? 'Paginasi') ?>" data-pagination>
    <p class="caption" <?= isset($page) ? '' : 'aria-live="polite"' ?> data-page-summary><?= View::e($summary) ?></p>
    <div class="pagination-actions">
        <?php if (isset($page)): ?>
            <?php foreach ([
                ['Halaman sebelumnya', 'chevron-left', $page - 1],
                ['Halaman berikutnya', 'chevron-right', $page + 1],
            ] as $index => [$direction, $icon, $target]): ?>
                <?php if ($index === 1): ?>
                    <span class="page-number" aria-current="page" aria-label="Halaman <?= View::e($page) ?> dari <?= View::e($lastPage) ?>" data-page-current><?= View::e($page) ?></span>
                <?php endif; ?>
                <?php View::render('components/button', [
                    'label' => $direction, 'icon' => $icon, 'variant' => 'icon', 'type' => 'submit',
                    'form' => $form, 'name' => 'page', 'value' => $target, 'disabled' => $target < 1 || $target > $lastPage,
                ]); ?>
            <?php endforeach; ?>
        <?php else: ?>
            <?php View::render('components/button', ['label' => 'Halaman sebelumnya', 'icon' => 'chevron-left', 'variant' => 'icon', 'controls' => ['page-step' => '-1'], 'disabled' => true]); ?>
            <span class="page-number" aria-current="page" data-page-current>1</span>
            <?php View::render('components/button', ['label' => 'Halaman berikutnya', 'icon' => 'chevron-right', 'variant' => 'icon', 'controls' => ['page-step' => '1'], 'disabled' => !($hasNext ?? false)]); ?>
        <?php endif; ?>
    </div>
</nav>
