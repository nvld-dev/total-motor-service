<?php
declare(strict_types=1);

use App\Helpers\View;
use App\Services\SparepartService;

$active = (bool) $value['is_active'];
$actions = [
    ['Detail', 'eye', 'detail', 'sparepart-detail-dialog'],
    ['Edit', 'pencil', 'edit', 'sparepart-form-dialog'],
    $active ? ['Nonaktifkan', 'x', 'deactivate', 'sparepart-confirmation'] : ['Aktifkan', 'check', 'activate', 'sparepart-confirmation'],
];
if (SparepartService::canDelete($value)) {
    $actions[] = ['Hapus', 'trash-2', 'delete', 'sparepart-confirmation'];
}
$items = [];
foreach ($actions as [$text, $icon, $action, $dialog]) {
    $items[] = compact('text', 'icon', 'dialog') + [
        'controls' => ['sparepart-action' => $action, 'sparepart-id' => $value['id_sparepart']],
    ];
}
View::render('components/dropdown', [
    'label' => 'Aksi untuk ' . $value['nama_sparepart'], 'icon' => 'ellipsis', 'iconOnly' => true, 'items' => $items,
]);
