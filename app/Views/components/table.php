<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<div class="table-wrap" <?php if (isset($scrollLabel)): ?>tabindex="0" role="region" aria-label="<?= View::e($scrollLabel) ?>"<?php endif; ?>>
    <table class="data-table" aria-label="<?= View::e($label) ?>">
        <thead>
            <tr>
                <?php foreach ($columns as $key => $column): ?>
                    <th scope="col" data-column="<?= View::e($key) ?>" class="<?= !empty($column['numeric']) ? 'numeric' : '' ?>"><?= View::e($column['label']) ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach (array_values($rows) as $index => $row): ?>
                <tr data-record <?= isset($pageSize) && $index >= $pageSize ? 'hidden' : '' ?>>
                    <?php foreach ($columns as $key => $column): ?>
                        <td class="<?= !empty($column['numeric']) ? 'numeric' : '' ?>">
                            <?php View::render('components/record-value', ['value' => $row[$key], 'column' => $column]); ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
