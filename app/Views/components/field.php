<?php
declare(strict_types=1);

use App\Helpers\View;

$type ??= 'text';
$value ??= '';
$disabledAttribute = !empty($disabled) ? ' disabled' : '';
$requiredAttribute = !empty($required) ? ' required' : '';
$invalidAttribute = isset($error) ? ' aria-invalid="true" aria-describedby="' . View::e($id) . '-error"' : '';
?>
<div class="field">
    <label for="<?= View::e($id) ?>"><?= View::e($label) ?><?= $requiredAttribute ? ' *' : '' ?></label>
    <div class="field-control <?= isset($prefix) || isset($icon) ? 'field-control--adorned' : '' ?>">
        <?php if (isset($icon) || isset($prefix)): ?>
            <span class="field-prefix" aria-hidden="true">
                <?php isset($icon) ? View::icon($icon, 17) : print View::e($prefix); ?>
            </span>
        <?php endif; ?>
        <?php if ($type === 'textarea'): ?>
            <textarea id="<?= View::e($id) ?>" name="<?= View::e($name ?? $id) ?>" rows="3"
                placeholder="<?= View::e($placeholder ?? '') ?>"<?= $disabledAttribute . $requiredAttribute . $invalidAttribute ?>><?= View::e($value) ?></textarea>
        <?php elseif ($type === 'select'): ?>
            <select id="<?= View::e($id) ?>" name="<?= View::e($name ?? $id) ?>"<?= $disabledAttribute . $requiredAttribute . $invalidAttribute ?>>
                <?php foreach ($options as $key => $option): ?>
                    <option value="<?= View::e($key) ?>" <?= (string) $key === (string) $value ? 'selected' : '' ?>><?= View::e($option) ?></option>
                <?php endforeach; ?>
            </select>
        <?php else: ?>
            <input id="<?= View::e($id) ?>" name="<?= View::e($name ?? $id) ?>" type="<?= View::e($type === 'currency' ? 'text' : $type) ?>"
                value="<?= View::e($value) ?>" placeholder="<?= View::e($placeholder ?? '') ?>"
                <?= $type === 'currency' ? 'inputmode="numeric" pattern="[0-9]*"' : '' ?>
                <?= $disabledAttribute . $requiredAttribute . $invalidAttribute ?>>
        <?php endif; ?>
    </div>
    <?php if (isset($error)): ?><p id="<?= View::e($id) ?>-error" class="field-error"><?= View::e($error) ?></p><?php endif; ?>
</div>
