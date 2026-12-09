<?php
declare(strict_types=1);

use App\Helpers\View;

$active = (bool) $value['is_active'];
$actions = [
    ['Detail', 'eye', 'detail', 'service-item-detail-dialog'],
    ['Edit', 'pencil', 'edit', 'service-item-form-dialog'],
    $active ? ['Nonaktifkan', 'x', 'deactivate', 'service-item-confirmation'] : ['Aktifkan', 'check', 'activate', 'service-item-confirmation'],
];
if (!$value['has_references']) {
    $actions[] = ['Hapus', 'trash-2', 'delete', 'service-item-confirmation'];
}
$items = [];
foreach ($actions as [$text, $icon, $action, $dialog]) {
    $items[] = compact('text', 'icon', 'dialog') + [
        'controls' => ['service-item-action' => $action, 'service-item-id' => $value['id_jasa']],
    ];
}
View::render('components/dropdown', [
    'label' => 'Aksi untuk ' . $value['nama_jasa'], 'icon' => 'ellipsis', 'iconOnly' => true, 'items' => $items,
]);
