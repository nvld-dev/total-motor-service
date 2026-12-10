<?php
declare(strict_types=1);

use App\Helpers\View;

$variant ??= 'primary';
if (isset($href)) {
    ?>
    <a class="button button--<?= View::e($variant) ?>" href="<?= View::e($href) ?>">
        <?php if (isset($icon)): ?><?php View::icon($icon, 17); ?><?php endif; ?>
        <?= View::e($label) ?>
    </a>
    <?php
    return;
}
$type = ($type ?? 'button') === 'submit' ? 'submit' : 'button';
$busy = $busy ?? false;
?>
<button type="<?= $type ?>" class="button button--<?= View::e($variant) ?>"
    <?= isset($form) ? 'form="' . View::e($form) . '"' : '' ?>
    <?= isset($name, $value) ? 'name="' . View::e($name) . '" value="' . View::e($value) . '"' : '' ?>
    <?= ($disabled ?? false) || $busy ? 'disabled' : '' ?>
    <?= !empty($autofocus) ? 'autofocus' : '' ?>
    <?= $busy ? 'aria-busy="true"' : '' ?>
    <?= $variant === 'icon' ? 'aria-label="' . View::e($label) . '"' : '' ?>
    <?php foreach ($controls ?? [] as $key => $value): ?>
        <?php if (preg_match('/\A[a-z][a-z0-9-]*\z/', $key)): ?>data-<?= $key ?>="<?= View::e($value) ?>"<?php endif; ?>
    <?php endforeach; ?>>
    <?php if ($busy): ?>
        <span class="spinner"><?php View::icon('loader-circle', 17); ?></span>
    <?php elseif (isset($icon)): ?>
        <?php View::icon($icon, 17); ?>
    <?php endif; ?>
    <?php if (isset($loadingLabel)): ?>
        <span data-button-label><?= View::e($label) ?></span>
        <span class="spinner" data-loading hidden><?php View::icon('loader-circle', 17); ?></span>
        <span data-loading hidden><?= View::e($loadingLabel) ?></span>
    <?php elseif ($variant !== 'icon'): ?><?= View::e($label) ?><?php endif; ?>
</button>
