<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;
use App\Models\Inventory;

$number = static fn (int $value): string => number_format($value, 0, ',', '.');
$money = static fn (?string $value): string => $value === null ? '—' : Rupiah::formatDecimal($value);
$form = 'inventory-filters';
$label = $batches ? 'Batch Persediaan' : 'Mutasi Stok';
$noun = $batches ? 'batch' : 'mutasi';
?>
<section id="ringkasan-stok" class="inventory-summary" aria-labelledby="inventory-summary-title" data-list-summary>
    <h2 id="inventory-summary-title">Ringkasan Stok</h2>
    <div class="kpi-grid kpi-grid--four sparepart-kpis">
        <?php foreach ([
            ['Total SKU', $number((int) $summary['skus']), 'SKU', 'package', 'brand', 'Seluruh SKU terdaftar'],
            ['Total Unit Persediaan', $number((int) $summary['units']), 'unit', 'warehouse', 'brand', 'Jumlah unit tersisa di semua batch'],
            ['Nilai Persediaan', $money($summary['inventory_value']), null, 'wallet', 'neutral', 'Sisa unit × modal per batch, termasuk SKU nonaktif'],
            ['SKU Menipis atau Habis', $number((int) $summary['low']), 'SKU', 'triangle-alert', 'warning', 'SKU aktif dengan saldo 0–5 unit'],
        ] as [$label, $value, $unit, $icon, $tone, $caption]): ?>
            <?php View::render('components/kpi', compact('label', 'value', 'unit', 'icon', 'tone', 'caption')); ?>
        <?php endforeach; ?>
    </div>
    <?php if ((int) $summary['mismatches'] > 0): ?>
        <p class="inventory-reconciliation field-error" role="alert"><?= View::e($number((int) $summary['mismatches'])) ?> SKU memiliki selisih saldo master dan sisa batch. Periksa riwayat SKU sebelum mencatat perubahan stok.</p>
    <?php endif; ?>
</section>
<section id="daftar-persediaan" class="card inventory-list" aria-labelledby="inventory-list-title">
    <h2 id="inventory-list-title"><?= View::e($label) ?></h2>
    <?php
    $fields = [
        ['id' => 'inventory-search', 'name' => 'q', 'label' => 'Cari suku cadang', 'type' => 'search',
            'value' => $filters['q'], 'placeholder' => 'Kode atau nama', 'icon' => 'search', 'autocomplete' => 'off'],
    ];
    if (!$batches) {
        $fields[] = ['id' => 'inventory-type', 'name' => 'jenis', 'label' => 'Jenis Mutasi', 'type' => 'select',
            'value' => $filters['jenis'], 'options' => ['' => 'Semua Jenis'] + Inventory::TYPES];
    }
    $fields[] = ['id' => 'inventory-source', 'name' => 'sumber_mutasi', 'label' => 'Sumber Mutasi', 'type' => 'select',
        'value' => $filters['sumber_mutasi'], 'options' => ['' => 'Semua Sumber'] + ($batches
            ? array_intersect_key(Inventory::SOURCES, ['stok_awal' => true, 'pembelian' => true]) : Inventory::SOURCES)];
    foreach (['awal' => 'Tanggal Mulai', 'akhir' => 'Tanggal Akhir'] as $key => $dateLabel) {
        $fields[] = ['id' => 'inventory-date-' . $key, 'name' => $key, 'label' => $dateLabel, 'type' => 'date',
            'value' => $filters[$key]];
    }
    View::render('components/live-filter', [
        'id' => $form, 'path' => $batches ? '/persediaan?tab=batch' : '/persediaan',
        'action' => $batches ? '/persediaan/batch/cari' : '/persediaan/cari',
        'token' => $token, 'label' => 'Filter ' . $noun, 'fields' => $fields,
    ]);
    ?>
    <div data-list-content>
        <?php if ($count === 0): ?>
            <?php View::render('components/data-state', [
                'state' => 'empty', 'title' => 'Belum ada ' . $noun,
                'message' => array_filter($filters) ? 'Ubah pencarian atau reset filter untuk melihat hasil lain.'
                    : ($batches ? 'Batch dari penerimaan stok akan tampil di sini.' : 'Mutasi stok yang tercatat akan tampil di sini.'),
            ]); ?>
        <?php else: ?>
            <?php
            $columns = [
                'name' => ['label' => 'Nama Suku Cadang', 'truncate' => true],
                'code' => ['label' => 'Kode', 'truncate' => true],
                'date' => ['label' => 'Tanggal & Waktu'],
            ] + ($batches ? [
                'source' => ['label' => 'Sumber Penerimaan'],
                'initial' => ['label' => 'Jumlah Awal', 'numeric' => true],
                'remaining' => ['label' => 'Jumlah Tersisa', 'numeric' => true],
                'cost' => ['label' => 'Modal per Unit', 'numeric' => true],
                'value' => ['label' => 'Nilai Tersisa', 'numeric' => true],
            ] : [
                'type' => ['label' => 'Jenis Mutasi'],
                'source' => ['label' => 'Sumber Mutasi'],
                'quantity' => ['label' => 'Jumlah', 'numeric' => true],
                'cost' => ['label' => 'Modal per Unit', 'numeric' => true],
                'value' => ['label' => 'Nilai Penerimaan', 'numeric' => true],
                'payment' => ['label' => 'Pembayaran'],
                'administrator' => ['label' => 'Administrator', 'truncate' => true],
            ]) + ['actions' => ['label' => 'Aksi', 'template' => 'pages/inventory-actions', 'cardFooter' => true]];
            $rows = [];
            foreach ($records as $record) {
                $date = $batches ? $record['tanggal_masuk'] : $record['tanggal'];
                $rows[] = [
                    'name' => $record['nama_sparepart'], 'code' => $record['kode_sparepart'],
                    'date' => substr($date, 8, 2) . '/' . substr($date, 5, 2) . '/' . substr($date, 0, 4) . ' ' . substr($date, 11),
                    'source' => Inventory::SOURCES[$record['sumber_mutasi']],
                ] + ($batches ? [
                    'initial' => $number((int) $record['jumlah_awal']),
                    'remaining' => $number((int) $record['jumlah_sisa']),
                    'cost' => $money($record['harga_modal']), 'value' => $money($record['remaining_value']),
                ] : [
                    'type' => Inventory::TYPES[$record['jenis']],
                    'quantity' => $number((int) $record['jumlah']),
                    'cost' => $money($record['harga_beli']), 'value' => $money($record['receipt_value']),
                    'payment' => Inventory::PAYMENTS[$record['metode_pembayaran']] ?? '—',
                    'administrator' => $record['administrator'],
                ]) + ['actions' => $record + ['batch' => $batches]];
            }
            View::render('components/table', [
                'label' => $label, 'columns' => $columns, 'rows' => $rows,
                'scrollLabel' => 'Tabel ' . $noun . ' dapat digulir horizontal',
            ]);
            ?>
            <div class="record-cards">
                <?php foreach ($rows as $row): ?>
                    <?php View::render('components/record-card', ['row' => $row, 'titleKey' => 'name', 'columns' => $columns]); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php View::render('components/pagination', [
            'label' => 'Paginasi ' . $noun, 'summary' => $count === 0 ? '0 ' . $noun : sprintf(
                '%s–%s dari %s %s', $number($offset + 1), $number($offset + count($records)), $number($count), $noun,
            ),
            'page' => $page, 'lastPage' => $lastPage, 'form' => $form,
        ]); ?>
    </div>
</section>
