<?php
declare(strict_types=1);

use App\Helpers\View;

$id = $value['id_transaksi'];
View::render('components/dropdown', [
    'label' => 'Aksi ' . $value['no_nota'], 'icon' => 'ellipsis', 'iconOnly' => true, 'items' => [
        ['text' => 'Detail Riwayat Servis', 'icon' => 'eye', 'href' => '/riwayat-servis/detail?id_transaksi=' . $id],
        ['text' => 'Riwayat Kendaraan Ini', 'icon' => 'history', 'href' => '/riwayat-servis?id_kendaraan=' . $value['id_kendaraan']],
        ['text' => 'Cetak Nota', 'icon' => 'printer', 'href' => '/transaksi/nota?id_transaksi=' . $id],
    ],
]);
