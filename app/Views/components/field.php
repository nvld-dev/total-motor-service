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
    <div class="field-control <?= isset($prefix) || isset($icon) ? 'field-control--adorned' : '' ?> <?= !empty($passwordToggle) ? 'field-control--password' : '' ?>">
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
                <?= isset($autocomplete) ? 'autocomplete="' . View::e($autocomplete) . '"' : '' ?>
                <?php if ($type === 'currency'): ?>
                    <?= !empty($allowFraction) ? 'inputmode="decimal"' : 'inputmode="numeric" pattern="[0-9]*"' ?>
                <?php endif; ?>
                <?= $disabledAttribute . $requiredAttribute . $invalidAttribute ?>>
            <?php if (!empty($passwordToggle)): ?>
                <button type="button" class="button button--icon password-toggle" data-password-toggle
                    aria-label="Tampilkan kata sandi" aria-controls="<?= View::e($id) ?>" aria-pressed="false" hidden>
                    <span data-password-show><?php View::icon('eye', 18); ?></span>
                    <span data-password-hide hidden><?php View::icon('eye-off', 18); ?></span>
                </button>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php if (isset($error) || !empty($inlineValidation)): ?>
        <p id="<?= View::e($id) ?>-error" class="field-error" <?= isset($error) ? '' : 'hidden' ?>><?= View::e($error ?? '') ?></p>
    <?php endif; ?>
</div>
