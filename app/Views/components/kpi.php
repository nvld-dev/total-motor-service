<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<article class="card kpi">
    <div class="kpi-header">
        <h3><?= View::e($label) ?></h3>
        <span class="kpi-icon tone-<?= View::e($tone ?? 'neutral') ?>"><?php View::icon($icon, 19); ?></span>
    </div>
    <p class="kpi-value"><?= View::e($value) ?></p>
    <?php if (isset($caption)): ?><p class="caption"><?= View::e($caption) ?></p><?php endif; ?>
</article>
