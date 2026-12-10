<?php
declare(strict_types=1);

use App\Helpers\View;

$history = isset($value['id_riwayat']);
$id = $history ? $value['id_riwayat'] : $value['id_sparepart'];
$items = [[
    'text' => $history ? 'Detail' : 'Detail Harga', 'icon' => 'eye', 'dialog' => 'price-detail-dialog',
    'controls' => ['price-action' => $history ? 'history' : 'detail', 'price-id' => $id],
]];
if (!$history) {
    if ($value['is_active']) {
        array_unshift($items, ['text' => 'Ubah Harga Jual', 'icon' => 'pencil', 'dialog' => 'price-edit-dialog',
            'controls' => ['price-action' => 'edit', 'price-id' => $id]]);
    }
    $items[] = ['text' => 'Riwayat Harga', 'icon' => 'history', 'href' => '/pengelolaan-harga/riwayat?sku=' . $id];
}
View::render('components/dropdown', [
    'label' => 'Aksi untuk ' . $value['nama_sparepart'], 'icon' => 'ellipsis', 'iconOnly' => true, 'items' => $items,
]);
