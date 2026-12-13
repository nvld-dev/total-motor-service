<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<details class="dropdown" data-dropdown<?= empty($iconOnly) && !isset($avatar) ? ' data-dropdown-align="start"' : '' ?>>
    <summary class="button <?= !empty($iconOnly) ? 'button--icon' : 'button--ghost dropdown-trigger' ?>"
        <?= !empty($iconOnly) || isset($avatar) ? 'aria-label="' . View::e($label) . '"' : '' ?>>
        <?php if (isset($avatar)): ?><span class="avatar" aria-hidden="true"><?= View::e($avatar) ?></span><?php endif; ?>
        <?php if (isset($icon)): ?><?php View::icon($icon, 19); ?><?php endif; ?>
        <?php if (empty($iconOnly)): ?>
            <span class="<?= isset($avatar) ? 'account-label' : '' ?>"><?= View::e($label) ?></span>
            <?php View::icon('chevron-down', 15); ?>
        <?php endif; ?>
    </summary>
    <div class="dropdown-panel" popover="manual">
        <?php if (isset($heading)): ?><p class="dropdown-heading"><?= View::e($heading) ?></p><?php endif; ?>
        <ul>
            <?php foreach ($items as $item): ?>
                <li>
                    <?php if (isset($item['href'])): ?>
                        <a class="dropdown-item" href="<?= View::e($item['href']) ?>">
                            <?php View::icon($item['icon'], 17); ?><?= View::e($item['text']) ?>
                        </a>
                    <?php elseif (isset($item['controls'])): ?>
                        <button type="button" class="dropdown-item" aria-haspopup="dialog"
                            <?php if (isset($item['dialog'])): ?>data-open-dialog="<?= View::e($item['dialog']) ?>"<?php endif; ?>
                            <?php foreach ($item['controls'] as $key => $value): ?>
                                <?php if (preg_match('/\A[a-z][a-z0-9-]*\z/', $key)): ?>data-<?= $key ?>="<?= View::e($value) ?>"<?php endif; ?>
                            <?php endforeach; ?>>
                            <?php View::icon($item['icon'], 17); ?><?= View::e($item['text']) ?>
                        </button>
                    <?php elseif (isset($item['dialog'], $item['form'])): ?>
                        <button type="submit" form="<?= View::e($item['form']) ?>" class="dropdown-item"
                            data-open-dialog="<?= View::e($item['dialog']) ?>" aria-haspopup="dialog">
                            <?php View::icon($item['icon'], 17); ?><?= View::e($item['text']) ?>
                        </button>
                    <?php elseif (isset($item['module'])): ?>
                        <button type="button" class="dropdown-item" data-module="<?= View::e($item['module']) ?>" aria-haspopup="dialog">
                            <?php View::icon($item['icon'], 17); ?><?= View::e($item['text']) ?>
                        </button>
                    <?php elseif (isset($item['toast'])): ?>
                        <button type="button" class="dropdown-item" data-toast="<?= View::e($item['toast']) ?>" data-message="<?= View::e($item['message']) ?>">
                            <?php View::icon($item['icon'], 17); ?><?= View::e($item['text']) ?>
                        </button>
                    <?php else: ?>
                        <div class="dropdown-item">
                            <?php if (isset($item['icon'])): ?><?php View::icon($item['icon'], 17); ?><?php endif; ?>
                            <span><?= View::e($item['text']) ?></span>
                        </div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</details>
