<?php
declare(strict_types=1);

use App\Helpers\View;

if ($value !== 'actions'): ?>
    <span data-field="<?= View::e($value) ?>"></span>
<?php else: ?>
    <div class="reminder-actions">
        <?php foreach (['whatsapp' => ['WhatsApp', 'message-circle'], 'detail' => ['Detail Pengingat', 'eye'],
            'history' => ['Riwayat Pengingat', 'history']] as $mode => [$label, $icon]): ?>
            <?php View::render('components/button', [
                'label' => $label, 'icon' => $icon, 'variant' => 'icon', 'controls' => ['reminder-dialog' => $mode],
            ]); ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
