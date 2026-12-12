<?php
declare(strict_types=1);

use App\Helpers\View;

$valueLength = max(1, strlen((string) $value));
$displayValue = View::e($value);
$hasCaption = isset($caption) && $caption !== '';
$tooltipId = $hasCaption ? uniqid('kpi-info-') : '';
if ($valueLength > 12) {
    $displayValue = str_replace('.', '.<wbr>', $displayValue);
}
?>
<article class="card kpi">
    <div class="kpi-header">
        <h3><span class="kpi-indicator" data-tone="<?= View::e($tone ?? 'neutral') ?>" aria-hidden="true"></span><span><?= View::e($label) ?></span></h3>
        <?php if ($hasCaption): ?>
            <div data-kpi-info>
                <button type="button" class="kpi-icon" aria-label="Informasi <?= View::e($label) ?>" aria-expanded="false"
                    aria-describedby="<?= View::e($tooltipId) ?>"><?php View::icon($icon, 16); ?></button>
                <span class="kpi-tooltip" id="<?= View::e($tooltipId) ?>" role="tooltip" hidden><?= View::e($caption) ?></span>
            </div>
        <?php else: ?>
            <span class="kpi-icon"><?php View::icon($icon, 16); ?></span>
        <?php endif; ?>
    </div>
    <div class="kpi-reading" style="--kpi-value-length: <?= $valueLength ?>">
        <p class="kpi-value"><?= $displayValue ?></p>
        <?php if (isset($unit) && $unit !== ''): ?>
            <span class="kpi-unit"><?= View::e($unit) ?></span>
        <?php endif; ?>
    </div>
</article>
