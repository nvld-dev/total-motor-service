<?php
declare(strict_types=1);

use App\Helpers\View;

$batch = $value['batch'];
$type = $batch ? 'batch' : 'mutasi';
$id = $value[$batch ? 'id_batch' : 'id_persediaan'];
View::render('components/dropdown', [
    'label' => 'Aksi ' . $type . ' ' . $id, 'icon' => 'ellipsis', 'iconOnly' => true,
    'items' => [[
        'text' => 'Detail', 'icon' => 'eye', 'dialog' => 'inventory-detail-dialog',
        'controls' => ['inventory-detail-type' => $type, 'inventory-id' => $id],
    ]],
]);
