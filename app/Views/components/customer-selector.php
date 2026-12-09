<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<div class="field customer-selector" data-customer-selector>
    <label for="<?= View::e($id) ?>"><?= View::e($label) ?> *</label>
    <div class="field-control field-control--adorned">
        <span class="field-prefix" aria-hidden="true"><?php View::icon('search', 17); ?></span>
        <input id="<?= View::e($id) ?>" type="text" role="combobox" aria-autocomplete="list"
            aria-controls="<?= View::e($id) ?>-options" aria-expanded="false" aria-required="true"
            placeholder="Cari nama atau nomor WhatsApp" autocomplete="off" maxlength="100">
    </div>
    <input type="hidden" name="id_pelanggan">
    <ul id="<?= View::e($id) ?>-options" class="customer-options" role="listbox" aria-label="<?= View::e($label) ?>" hidden></ul>
    <div class="customer-selector-feedback">
        <p data-selector-status role="status"></p>
        <a href="/pelanggan" hidden data-selector-customer-link>Buka Data Pelanggan</a>
    </div>
    <p id="<?= View::e($id) ?>-error" class="field-error" hidden></p>
</div>
