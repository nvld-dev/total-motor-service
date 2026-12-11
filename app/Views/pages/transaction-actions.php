<?php
declare(strict_types=1);

use App\Helpers\View;

$id = $value['id_transaksi'];
$detail = '/transaksi/detail?id_transaksi=' . $id;
$items = [['text' => 'Detail', 'icon' => 'eye', 'href' => $detail]];
if ($value['jenis'] === 'servis' && $value['status_transaksi'] === 'proses') {
    if (!$value['ada_pembayaran'] && !$value['ada_pemakaian']) {
        $items[] = ['text' => 'Edit', 'icon' => 'pencil', 'href' => '/transaksi/servis/edit?id_transaksi=' . $id];
    }
    if ($value['ada_sisa']) {
        $items[] = ['text' => 'Catat Pemakaian', 'icon' => 'package', 'href' => $detail . '#pemakaian'];
    }
    if ($value['ada_item']) {
        $items[] = ['text' => 'Selesaikan Transaksi', 'icon' => 'circle-check', 'href' => $detail . '#selesai'];
    }
}
View::render('components/dropdown', [
    'label' => 'Aksi ' . $value['no_nota'], 'icon' => 'ellipsis', 'iconOnly' => true, 'items' => $items,
]);
