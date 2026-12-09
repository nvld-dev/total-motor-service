<?php
declare(strict_types=1);

use App\Helpers\View;
use App\Models\Sparepart;

$format = static fn (int $number): string => number_format($number, 0, ',', '.');
$categoryOptions = ['' => 'Semua Kategori'];
foreach ($categories as $name) {
    $categoryOptions[$name] = $name;
}
?>
<section class="kpi-grid sparepart-kpis" aria-label="Ringkasan suku cadang">
    <?php foreach ([
        ['Total Suku Cadang', 'total', 'package', 'brand', 'Semua SKU'],
        ['Stok Tersedia', 'tersedia', 'circle-check', 'success', 'SKU aktif · Lebih dari 5 unit'],
        ['Stok Menipis', 'menipis', 'triangle-alert', 'warning', 'SKU aktif · 1–5 unit'],
        ['Stok Habis', 'habis', 'circle-alert', 'danger', 'SKU aktif · 0 unit'],
    ] as [$label, $key, $icon, $tone, $caption]): ?>
        <?php View::render('components/kpi', compact('label', 'icon', 'tone', 'caption') + ['value' => $format((int) $summary[$key])]); ?>
    <?php endforeach; ?>
</section>
<section class="card sparepart-list" aria-label="Daftar suku cadang">
    <form id="sparepart-filters" action="/suku-cadang/cari" method="post" class="customer-filters sparepart-filters">
        <input type="hidden" name="_csrf" value="<?= View::e($token) ?>">
        <?php View::render('components/filter-bar', [
            'label' => 'Filter suku cadang',
            'fields' => [
                ['id' => 'sparepart-search', 'name' => 'q', 'label' => 'Cari suku cadang', 'type' => 'search', 'value' => $search,
                    'placeholder' => 'Kode atau nama', 'icon' => 'search', 'autocomplete' => 'off'],
                ['id' => 'sparepart-category', 'name' => 'kategori', 'label' => 'Kategori', 'type' => 'select', 'value' => $category,
                    'options' => $categoryOptions],
                ['id' => 'sparepart-stock', 'name' => 'stok', 'label' => 'Kondisi Stok', 'type' => 'select', 'value' => $stock,
                    'options' => ['' => 'Semua Kondisi', 'tersedia' => 'Tersedia', 'menipis' => 'Menipis', 'habis' => 'Habis']],
                ['id' => 'sparepart-status', 'name' => 'status', 'label' => 'Status', 'type' => 'select', 'value' => $status,
                    'options' => ['' => 'Semua Status', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']],
            ],
        ]); ?>
        <div class="customer-filter-actions">
            <?php View::render('components/button', ['label' => 'Terapkan', 'type' => 'submit', 'variant' => 'secondary']); ?>
            <a class="button button--ghost" href="/suku-cadang">Reset Filter</a>
        </div>
    </form>
    <?php if ($count === 0): ?>
        <?php if ((int) $summary['total'] === 0): ?>
            <?php View::render('components/data-state', [
                'state' => 'empty', 'title' => 'Belum ada suku cadang', 'message' => 'Tambahkan suku cadang untuk mulai mencatat data bengkel.',
                'action' => ['label' => 'Tambah Suku Cadang', 'icon' => 'plus',
                    'controls' => ['open-dialog' => 'sparepart-form-dialog', 'sparepart-action' => 'create']],
            ]); ?>
        <?php else: ?>
            <?php View::render('components/data-state', [
                'state' => 'empty', 'title' => 'Suku cadang tidak ditemukan', 'message' => 'Ubah pencarian atau reset filter untuk melihat suku cadang lain.',
            ]); ?>
        <?php endif; ?>
    <?php else: ?>
        <?php
        $columns = [
            'number' => ['label' => 'No.', 'numeric' => true],
            'code' => ['label' => 'Kode', 'truncate' => true],
            'name' => ['label' => 'Nama Suku Cadang', 'truncate' => true],
            'category' => ['label' => 'Kategori', 'truncate' => true],
            'cost' => ['label' => 'Harga Beli Terbaru', 'numeric' => true],
            'price' => ['label' => 'Harga Jual', 'numeric' => true],
            'stock' => ['label' => 'Stok / Satuan', 'truncate' => true, 'numeric' => true],
            'condition' => ['label' => 'Kondisi Stok', 'badge' => true],
            'status' => ['label' => 'Status', 'badge' => true],
            'actions' => ['label' => 'Aksi', 'template' => 'pages/sparepart-actions', 'cardFooter' => true],
        ];
        $rows = [];
        foreach ($parts as $index => $part) {
            $rows[] = [
                'number' => $format($offset + $index + 1), 'code' => $part['kode_sparepart'],
                'name' => $part['nama_sparepart'], 'category' => $part['kategori'] ?? '—',
                'cost' => Sparepart::latestCost($part), 'price' => Sparepart::rupiah($part['harga_jual']),
                'stock' => $format((int) $part['stok']) . ' ' . $part['satuan'],
                'condition' => Sparepart::stockCondition((int) $part['stok']),
                'status' => $part['is_active'] ? 'aktif' : 'nonaktif', 'actions' => $part,
            ];
        }
        View::render('components/table', ['label' => 'Daftar suku cadang', 'columns' => $columns, 'rows' => $rows]);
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
        'label' => 'Paginasi suku cadang',
        'summary' => $count === 0 ? '0 suku cadang' : sprintf(
            '%s–%s dari %s suku cadang', $format($offset + 1), $format($offset + count($parts)), $format($count),
        ),
        'page' => $page, 'lastPage' => $lastPage, 'form' => 'sparepart-filters',
    ]); ?>
</section>
