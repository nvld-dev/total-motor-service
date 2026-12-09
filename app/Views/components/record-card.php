<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<article class="record-card" data-record <?= !empty($hidden) ? 'hidden' : '' ?>>
    <h3><?= View::e($row[$titleKey]) ?></h3>
    <dl>
        <?php foreach ($columns as $key => $column): ?>
            <?php if ($key === $titleKey || !empty($column['cardFooter'])) { continue; } ?>
            <div>
                <dt><?= View::e($column['label']) ?></dt>
                <dd><?php View::render('components/record-value', ['value' => $row[$key], 'column' => $column]); ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <?php foreach ($columns as $key => $column): ?>
        <?php if (!empty($column['cardFooter'])): ?>
            <div class="record-card-actions">
                <?php View::render('components/record-value', ['value' => $row[$key], 'column' => $column]); ?>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
</article>
