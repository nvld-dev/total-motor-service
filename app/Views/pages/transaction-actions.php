<?php
declare(strict_types=1);

use App\Helpers\View;

$id = $value['id_transaksi'];
$detail = '/transaksi/detail?id_transaksi=' . $id;
$items = [['text' => 'Detail', 'icon' => 'eye', 'href' => $detail]];
if ($value['boleh_bayar']) {
    $items[] = ['text' => 'Catat Pembayaran', 'icon' => 'wallet', 'href' => $detail . '#pembayaran'];
}
if ($value['status_transaksi'] === 'proses') {
    if (!$value['ada_pembayaran'] && !$value['ada_pemakaian']) {
        $items[] = ['text' => 'Edit', 'icon' => 'pencil', 'href' => '/transaksi/' . $value['jenis'] . '/edit?id_transaksi=' . $id];
    }
    if ($value['jenis'] === 'servis' && $value['ada_sisa']) {
        $items[] = ['text' => 'Catat Pemakaian', 'icon' => 'package', 'href' => $detail . '#pemakaian'];
    }
    if ($value['ada_item']) {
        $items[] = ['text' => $value['jenis'] === 'retail' ? 'Periksa Penyerahan' : 'Selesaikan Transaksi', 'icon' => 'circle-check', 'href' => $detail . '#selesai'];
    }
    if ($value['boleh_batal']) {
        $items[] = ['text' => 'Batalkan Transaksi', 'icon' => 'x', 'href' => $detail . '#batal'];
    }
}
View::render('components/dropdown', [
    'label' => 'Aksi ' . $value['no_nota'], 'icon' => 'ellipsis', 'iconOnly' => true, 'items' => $items,
]);
