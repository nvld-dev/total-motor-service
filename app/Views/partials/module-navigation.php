<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<nav class="module-navigation" aria-label="Navigasi modul">
    <?php foreach ($navigation as $group => $items): ?>
        <div class="module-group">
            <p class="module-heading"><?= View::e($group) ?></p>
            <ul>
                <?php foreach ($items as $key => [$label, $icon]): ?>
                    <?php
                        $isActive = $active === $key || ($key === 'transaksi' && $active === 'transaksi-baru');
                    $href = $navigationUrls[$key] ?? null;
                    ?>
                    <li class="module-item">
                        <?php if ($href !== null): ?>
                            <a class="module-link" href="<?= View::e($href) ?>" <?= $isActive ? 'aria-current="page"' : '' ?>>
                                <?php View::icon($icon, 18); ?><span class="module-label"><?= View::e($label) ?></span>
                            </a>
                        <?php elseif ($key === 'keluar' && isset($csrfToken)): ?>
                            <button class="module-link" type="submit" form="logout-form"
                                data-open-dialog="logout-confirmation" aria-haspopup="dialog">
                                <?php View::icon($icon, 18); ?><span class="module-label"><?= View::e($label) ?></span>
                            </button>
                        <?php else: ?>
                            <button class="module-link" type="button" aria-haspopup="dialog"
                                data-module="<?= View::e($label) ?>">
                                <?php View::icon($icon, 18); ?><span class="module-label"><?= View::e($label) ?></span>
                            </button>
                        <?php endif; ?>
                        <?php View::render('components/tooltip', ['text' => $label]); ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endforeach; ?>
</nav>
