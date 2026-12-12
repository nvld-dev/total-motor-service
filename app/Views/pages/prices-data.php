<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;
use App\Services\PriceService;

$base = '/pengelolaan-harga';
$path = $history ? $base . '/riwayat' : $base;
$label = $history ? 'Riwayat harga' : 'Daftar harga suku cadang';
$money = static fn (?string $value): string => $value === null ? 'Belum tersedia' : Rupiah::formatDecimal($value);
$number = static fn (int $value): string => number_format($value, 0, ',', '.');
$fields = [['id' => 'price-search', 'name' => 'q', 'label' => 'Cari suku cadang', 'type' => 'search',
    'placeholder' => 'Kode atau nama', 'icon' => 'search', 'autocomplete' => 'off', 'value' => $filters['q']]];
if ($history) {
    $fields[] = ['id' => 'price-type', 'name' => 'jenis', 'label' => 'Jenis Harga', 'type' => 'select',
        'value' => $filters['jenis'], 'options' => ['' => 'Semua Harga'] + PriceService::TYPES];
    foreach (['awal' => 'Tanggal Mulai', 'akhir' => 'Tanggal Akhir'] as $key => $fieldLabel) {
        $fields[] = ['id' => 'price-' . $key, 'name' => $key, 'label' => $fieldLabel, 'type' => 'date', 'value' => $filters[$key]];
    }
} else {
    $options = ['' => 'Semua Kategori'];
    foreach ($categories as $category) {
        $options[$category] = $category;
    }
    $fields[] = ['id' => 'price-category', 'name' => 'kategori', 'label' => 'Kategori', 'type' => 'select',
        'value' => $filters['kategori'], 'options' => $options];
    $fields[] = ['id' => 'price-status', 'name' => 'status', 'label' => 'Status', 'type' => 'select',
        'value' => $filters['status'], 'options' => ['' => 'Semua Status'] + PriceService::STATUSES];
}
?>
<?php if ($history): ?>
    <div data-list-summary <?= $filters['sku'] === '' ? 'hidden' : '' ?>>
        <p class="caption">Riwayat SKU #<?= View::e($filters['sku']) ?>. Gunakan Reset Filter untuk melihat semua SKU.</p>
    </div>
<?php else: ?>
    <section class="kpi-grid kpi-grid--four price-kpis" aria-label="Ringkasan harga" data-list-summary>
        <?php foreach ([
            ['Total Suku Cadang Aktif', 'aktif', 'SKU', 'package', 'brand', 'SKU berstatus aktif'],
            ['SKU dengan Harga Beli Tersedia', 'tersedia', 'SKU', 'circle-check', 'success', 'Memiliki penerimaan stok'],
            ['SKU dengan Harga Jual di Bawah Harga Beli Terbaru', 'di_bawah', 'SKU', 'triangle-alert', 'warning', 'SKU dengan harga beli tersedia'],
            ['Perubahan Harga Bulan Ini', 'bulan_ini', 'perubahan', 'history', 'neutral', 'Riwayat beli dan jual · WIB'],
        ] as [$label, $key, $unit, $icon, $tone, $caption]): ?>
            <?php View::render('components/kpi', compact('label', 'unit', 'icon', 'tone', 'caption') + [
                'value' => $number((int) $summary[$key]),
            ]); ?>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
<section class="card inventory-list price-list <?= $history ? 'price-list--history' : '' ?>" aria-label="<?= View::e($label) ?>">
    <?php View::render('components/live-filter', [
        'id' => 'price-filters', 'label' => 'Filter harga',
        'extraFilters' => $history ? ['sku' => $filters['sku']] : [],
    ] + compact('path', 'token', 'fields')); ?>
    <div data-list-content>
        <?php if ($records === []): ?>
            <?php View::render('components/data-state', [
                'state' => 'empty', 'title' => $history ? 'Riwayat harga tidak ditemukan' : 'Suku cadang tidak ditemukan',
                'message' => 'Ubah pencarian atau reset filter untuk melihat hasil lain.',
            ]); ?>
        <?php else: ?>
            <?php
            $identity = [
                'code' => ['label' => 'Kode', 'truncate' => true],
                'name' => ['label' => 'Nama Suku Cadang', 'truncate' => true],
            ];
            $actions = ['label' => 'Aksi', 'template' => 'pages/price-actions', 'cardFooter' => true];
            $columns = $history ? [
                'date' => ['label' => 'Tanggal dan Waktu (WIB)'],
            ] + $identity + [
                'type' => ['label' => 'Jenis Perubahan'],
                'old' => ['label' => 'Harga Lama', 'numeric' => true],
                'new' => ['label' => 'Harga Baru', 'numeric' => true],
                'diff' => ['label' => 'Selisih Perubahan', 'numeric' => true],
                'admin' => ['label' => 'Administrator', 'truncate' => true],
                'actions' => $actions,
            ] : ['number' => ['label' => 'No.', 'numeric' => true]] + $identity + [
                'cost' => ['label' => 'Harga Beli Terbaru', 'numeric' => true],
                'price' => ['label' => 'Harga Jual', 'numeric' => true],
                'diff' => ['label' => 'Selisih Harga', 'numeric' => true, 'template' => 'pages/price-difference'],
                'status' => ['label' => 'Status', 'badge' => true],
                'actions' => $actions,
            ];
            $rows = [];
            foreach ($records as $index => $record) {
                $row = ['code' => $record['kode_sparepart'], 'name' => $record['nama_sparepart'], 'actions' => $record];
                $rows[] = $row + ($history ? [
                    'date' => $record['tanggal'], 'type' => PriceService::TYPES[$record['jenis']],
                    'old' => $money($record['harga_lama']), 'new' => $money($record['harga_baru']),
                    'diff' => $money($record['selisih']), 'admin' => $record['administrator'],
                ] : [
                    'number' => $number($offset + $index + 1), 'cost' => $money($record['biaya_tersedia']),
                    'price' => $money($record['harga_jual']), 'diff' => $money($record['selisih']),
                    'status' => $record['is_active'] ? 'aktif' : 'nonaktif',
                ]);
            }
            View::render('components/table', compact('label', 'columns', 'rows') + ['scrollLabel' => $label]);
            ?>
            <div class="record-cards">
                <?php foreach ($rows as $row): ?>
                    <?php View::render('components/record-card', [
                        'row' => $row, 'titleKey' => 'name', 'columns' => array_diff_key($columns, ['number' => true]),
                    ]); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php View::render('components/pagination', [
            'label' => 'Paginasi harga', 'form' => 'price-filters',
            'summary' => $count === 0 ? '0 hasil' : sprintf(
                '%s–%s dari %s hasil', $number($offset + 1), $number($offset + count($records)), $number($count),
            ),
        ] + compact('page', 'lastPage')); ?>
    </div>
</section>
