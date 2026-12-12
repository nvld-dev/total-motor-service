<?php
declare(strict_types=1);

use App\Helpers\View;

$valueLength = max(1, strlen((string) $value));
$displayValue = View::e($value);
if ($valueLength > 12) {
    $displayValue = str_replace('.', '.<wbr>', $displayValue);
}
?>
<article class="card kpi">
    <div class="kpi-header">
        <h3><?= View::e($label) ?></h3>
        <span class="kpi-icon"><?php View::icon($icon, 16); ?></span>
    </div>
    <div class="kpi-reading" style="--kpi-value-length: <?= $valueLength ?>">
        <p class="kpi-value"><?= $displayValue ?></p>
        <?php if (isset($unit) && $unit !== ''): ?>
            <span class="kpi-unit"><?= View::e($unit) ?></span>
        <?php endif; ?>
    </div>
    <?php if (isset($caption) && $caption !== ''): ?>
        <p class="kpi-caption">
            <span class="kpi-indicator" data-tone="<?= View::e($tone ?? 'neutral') ?>" aria-hidden="true"></span>
            <span><?= View::e($caption) ?></span>
        </p>
    <?php endif; ?>
</article>
