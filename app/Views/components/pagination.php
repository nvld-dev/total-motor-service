<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<nav class="pagination" aria-label="<?= View::e($label ?? 'Paginasi') ?>" data-pagination>
    <p class="caption" aria-live="polite" data-page-summary><?= View::e($summary) ?></p>
    <div class="pagination-actions">
        <?php View::render('components/button', ['label' => 'Halaman sebelumnya', 'icon' => 'chevron-left', 'variant' => 'icon', 'controls' => ['page-step' => '-1'], 'disabled' => true]); ?>
        <span class="page-number" aria-current="page" data-page-current>1</span>
        <?php View::render('components/button', ['label' => 'Halaman berikutnya', 'icon' => 'chevron-right', 'variant' => 'icon', 'controls' => ['page-step' => '1'], 'disabled' => !($hasNext ?? false)]); ?>
    </div>
</nav>
