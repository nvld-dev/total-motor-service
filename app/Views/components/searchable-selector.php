<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<div class="field customer-selector" <?= $marker === 'customer' ? 'data-customer-selector' : 'data-inventory-selector' ?>>
    <label for="<?= View::e($id) ?>"><?= View::e($label) ?><?= ($required ?? true) ? ' *' : '' ?></label>
    <div class="field-control field-control--adorned">
        <span class="field-prefix" aria-hidden="true"><?php View::icon('search', 17); ?></span>
        <input id="<?= View::e($id) ?>" type="text" role="combobox" aria-autocomplete="list"
            aria-controls="<?= View::e($id) ?>-options" aria-expanded="false"
            <?= ($required ?? true) ? 'aria-required="true"' : '' ?> <?= !empty($disabled) ? 'disabled' : '' ?>
            placeholder="<?= View::e($placeholder) ?>" autocomplete="off" maxlength="100">
    </div>
    <input type="hidden" name="<?= View::e($name) ?>">
    <ul id="<?= View::e($id) ?>-options" class="customer-options" role="listbox" aria-label="<?= View::e($label) ?>" hidden></ul>
    <div class="customer-selector-feedback">
        <p data-selector-status role="status"></p>
        <?php if (!empty($customerLink)): ?>
            <a href="/pelanggan" hidden data-selector-customer-link>Buka Data Pelanggan</a>
        <?php endif; ?>
    </div>
    <p id="<?= View::e($id) ?>-error" class="field-error" hidden></p>
</div>
