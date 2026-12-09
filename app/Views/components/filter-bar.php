<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<div class="filter-bar" role="group" aria-label="<?= View::e($label ?? 'Filter data') ?>">
    <?php foreach ($fields as $field): ?>
        <?php View::render('components/field', $field); ?>
    <?php endforeach; ?>
</div>
