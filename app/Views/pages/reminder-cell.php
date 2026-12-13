<?php
declare(strict_types=1);

use App\Helpers\View;

if ($value !== 'actions'): ?>
    <span data-field="<?= View::e($value) ?>"></span>
<?php else: ?>
    <?php View::render('components/dropdown', [
        'label' => 'Aksi pengingat', 'icon' => 'ellipsis-vertical', 'iconOnly' => true,
        'items' => [
            ['text' => 'Preview WhatsApp', 'icon' => 'message-circle', 'controls' => ['reminder-dialog' => 'whatsapp']],
            ['text' => 'Lihat Detail', 'icon' => 'eye', 'controls' => ['reminder-dialog' => 'detail']],
            ['text' => 'Riwayat Pengingat', 'icon' => 'history', 'controls' => ['reminder-dialog' => 'history']],
        ],
    ]); ?>
<?php endif; ?>
