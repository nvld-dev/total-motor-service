<?php
declare(strict_types=1);

use App\Helpers\View;

if (str_starts_with($value, 'Rp-')): ?>
    <span class="price-negative" title="Harga jual di bawah harga beli terbaru">
        <span class="sr-only">Di bawah harga beli, </span><?= View::e($value) ?>
    </span>
<?php else: ?>
    <?= View::e($value) ?>
<?php endif; ?>
