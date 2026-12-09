<?php
declare(strict_types=1);

use App\Helpers\View;

$active = (bool) $value['is_active'];
$items = [
    ['text' => 'Detail', 'icon' => 'eye', 'customerAction' => 'detail', 'dialog' => 'customer-detail-dialog'],
    ['text' => 'Edit', 'icon' => 'pencil', 'customerAction' => 'edit', 'dialog' => 'customer-form-dialog'],
    ['text' => $active ? 'Nonaktifkan' : 'Aktifkan', 'icon' => $active ? 'x' : 'check',
        'customerAction' => $active ? 'deactivate' : 'activate', 'dialog' => 'customer-confirmation'],
];
if ((int) $value['vehicle_count'] === 0 && !$value['has_transactions']) {
    $items[] = ['text' => 'Hapus', 'icon' => 'trash-2', 'customerAction' => 'delete', 'dialog' => 'customer-confirmation'];
}
View::render('components/dropdown', [
    'label' => 'Aksi untuk ' . $value['nama_pelanggan'], 'icon' => 'ellipsis', 'iconOnly' => true,
    'items' => array_map(static fn (array $item): array => $item + [
        'controls' => ['customer-action' => $item['customerAction'], 'customer-id' => $value['id_pelanggan']],
    ], $items),
]);
