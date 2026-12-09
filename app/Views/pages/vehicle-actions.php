<?php
declare(strict_types=1);

use App\Helpers\View;

$active = (bool) $value['is_active'];
$items = [
    ['text' => 'Detail', 'icon' => 'eye', 'action' => 'detail', 'dialog' => 'vehicle-detail-dialog'],
    ['text' => 'Edit', 'icon' => 'pencil', 'action' => 'edit', 'dialog' => 'vehicle-form-dialog'],
    ['text' => 'Pindah Pemilik', 'icon' => 'users', 'action' => 'transfer', 'dialog' => 'vehicle-transfer-dialog'],
    ['text' => $active ? 'Nonaktifkan' : 'Aktifkan', 'icon' => $active ? 'x' : 'check',
        'action' => $active ? 'deactivate' : 'activate', 'dialog' => 'vehicle-confirmation'],
];
if (!$value['has_transactions']) {
    $items[] = ['text' => 'Hapus', 'icon' => 'trash-2', 'action' => 'delete', 'dialog' => 'vehicle-confirmation'];
}
View::render('components/dropdown', [
    'label' => 'Aksi untuk ' . $value['no_polisi'], 'icon' => 'ellipsis', 'iconOnly' => true,
    'items' => array_map(static fn (array $item): array => $item + [
        'controls' => ['vehicle-action' => $item['action'], 'vehicle-id' => $value['id_kendaraan']],
    ], $items),
]);
