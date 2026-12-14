<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<section class="card dashboard-panel dashboard-operation" data-dashboard-operation="<?= View::e($key) ?>"
    aria-labelledby="dashboard-<?= View::e($key) ?>-title">
    <div class="dashboard-operation-header">
        <h2 id="dashboard-<?= View::e($key) ?>-title"><?= View::e($label) ?></h2>
        <span class="caption"><strong data-operation-count></strong> <?= View::e($unit) ?></span>
    </div>
    <ul class="dashboard-operation-list" role="list"></ul>
    <p class="caption dashboard-operation-empty" hidden><?= View::e($empty) ?></p>
    <a class="dashboard-operation-link" aria-label="Lihat Semua <?= View::e($label) ?>">
        Lihat Semua <?php View::icon('chevron-right', 14); ?>
    </a>
</section>
