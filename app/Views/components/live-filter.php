<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<form id="<?= View::e($id) ?>" action="<?= View::e($action ?? $path . '/cari') ?>" method="post" class="live-filter" data-live-filter>
    <input type="hidden" name="_csrf" value="<?= View::e($token) ?>">
    <?php foreach ($extraFilters ?? [] as $name => $value): ?>
        <input type="hidden" name="<?= View::e($name) ?>" value="<?= View::e($value) ?>" data-list-extra-filter>
    <?php endforeach; ?>
    <?php View::render('components/filter-bar', compact('label', 'fields')); ?>
    <div class="live-filter-actions">
        <span class="spinner live-filter-spinner" aria-hidden="true"><?php View::icon('loader-circle', 18); ?></span>
        <a class="button button--ghost" data-list-reset href="<?= View::e($path) ?>">Reset Filter</a>
    </div>
</form>
<p class="sr-only" data-list-status role="status"></p>
<div class="live-filter-error" data-list-error hidden>
    <p class="field-error" data-list-error-message role="alert"></p>
    <button class="button button--secondary" type="button" data-list-retry>Coba Lagi</button>
</div>
