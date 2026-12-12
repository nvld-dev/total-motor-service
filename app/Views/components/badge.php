<?php
declare(strict_types=1);

use App\Helpers\View;

[$label, $tone] = match ($status) {
    'aktif' => ['Aktif', 'success'],
    'retail' => ['Retail', 'info'],
    'servis' => ['Servis', 'neutral'],
    'nonaktif' => ['Nonaktif', 'neutral'],
    'digantikan' => ['Digantikan', 'neutral'],
    'proses' => ['Proses', 'warning'],
    'selesai' => ['Selesai', 'success'],
    'batal' => ['Batal', 'danger'],
    'belum_bayar' => ['Belum Bayar', 'danger'],
    'sebagian' => ['Sebagian', 'warning'],
    'lunas' => ['Lunas', 'success'],
    'tersedia' => ['Tersedia', 'success'],
    'menipis' => ['Menipis', 'warning'],
    'habis' => ['Habis', 'danger'],
    'terjadwal' => ['Terjadwal', 'neutral'],
    'mendekati_jadwal' => ['Mendekati Jadwal', 'info'],
    'jatuh_tempo' => ['Jatuh Tempo', 'warning'],
    'lewat_jadwal' => ['Lewat Jadwal', 'danger'],
    'dikonfirmasi_manual' => ['Dikonfirmasi Manual', 'success'],
    default => ['Status tidak dikenal', 'neutral'],
};
?>
<span class="badge tone-<?= View::e($tone) ?>"><span aria-hidden="true"></span><?= View::e($label) ?></span>
