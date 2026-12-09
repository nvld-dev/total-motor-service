<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<label class="choice">
    <input type="<?= ($type ?? 'checkbox') === 'radio' ? 'radio' : 'checkbox' ?>"
        name="<?= View::e($name) ?>" value="<?= View::e($value ?? '1') ?>"
        <?= !empty($checked) ? 'checked' : '' ?> <?= !empty($disabled) ? 'disabled' : '' ?>>
    <?= View::e($label) ?>
</label>
