<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;
use App\Services\ExpenseService;

$path = '/pengeluaran';
$label = 'Daftar Pengeluaran';
$number = static fn (int $value): string => number_format($value, 0, ',', '.');
$categoryOptions = ['' => 'Semua Kategori'];
foreach ($categories as $category) {
    $categoryOptions[$category] = $category;
}
$fields = [
    ['name' => 'q', 'label' => 'Cari Pengeluaran', 'type' => 'search', 'placeholder' => 'Nama atau kategori',
        'icon' => 'search', 'autocomplete' => 'off'],
    ['name' => 'awal', 'label' => 'Tanggal Mulai', 'type' => 'date'],
    ['name' => 'akhir', 'label' => 'Tanggal Akhir', 'type' => 'date'],
    ['name' => 'kategori', 'label' => 'Kategori', 'type' => 'select', 'options' => $categoryOptions],
    ['name' => 'metode', 'label' => 'Metode', 'type' => 'select', 'options' => ['' => 'Semua Metode'] + ExpenseService::METHODS],
];
foreach ($fields as &$field) {
    $field += ['id' => 'expense-filter-' . $field['name'], 'value' => $filters[$field['name']]];
}
unset($field);
?>
<section class="kpi-grid" aria-label="Ringkasan pengeluaran" data-list-summary>
    <?php foreach ([
        ['Total Pengeluaran', Rupiah::formatDecimal($summary['nominal']), 'wallet', 'brand', 'Total nominal sepanjang waktu.'],
        ['Pengeluaran Bulan Ini', Rupiah::formatDecimal($summary['bulan_ini']), 'calendar-clock', 'warning',
            'Total nominal menurut tanggal kejadian pada bulan kalender berjalan (WIB).'],
        ['Jumlah Pengeluaran', $number((int) $summary['jumlah_entri']), 'receipt-text', 'neutral', 'Jumlah catatan sepanjang waktu.'],
    ] as [$metric, $value, $icon, $tone, $caption]): ?>
        <?php View::render('components/kpi', ['label' => $metric] + compact('value', 'icon', 'tone', 'caption')); ?>
    <?php endforeach; ?>
</section>
<section class="card expense-list" aria-labelledby="expense-list-title">
    <h2 id="expense-list-title"><?= View::e($label) ?></h2>
    <?php View::render('components/live-filter', ['id' => 'expense-filters', 'label' => 'Filter pengeluaran']
        + compact('path', 'token', 'fields')); ?>
    <div data-list-content>
        <?php if ($records === []): ?>
            <?php View::render('components/data-state', [
                'state' => 'empty',
                'title' => (int) $summary['jumlah_entri'] === 0 ? 'Belum ada pengeluaran' : 'Pengeluaran tidak ditemukan',
                'message' => (int) $summary['jumlah_entri'] === 0 ? 'Tambahkan pengeluaran operasional pertama.'
                    : 'Ubah pencarian atau reset filter untuk melihat hasil lain.',
            ]); ?>
        <?php else: ?>
            <?php
            $columns = [
                'date' => ['label' => 'Tanggal (WIB)'],
                'name' => ['label' => 'Nama Pengeluaran'],
                'category' => ['label' => 'Kategori'],
                'amount' => ['label' => 'Nominal', 'numeric' => true],
                'method' => ['label' => 'Metode'],
                'administrator' => ['label' => 'Administrator'],
                'actions' => ['label' => 'Aksi', 'template' => 'pages/expense-actions', 'cardFooter' => true],
            ];
            $rows = [];
            foreach ($records as $record) {
                $rows[] = [
                    'date' => substr($record['tanggal'], 8, 2) . '/' . substr($record['tanggal'], 5, 2) . '/' . substr($record['tanggal'], 0, 4),
                    'name' => $record['nama_pengeluaran'],
                    'category' => $record['kategori'],
                    'amount' => Rupiah::formatDecimal($record['jumlah']),
                    'method' => ExpenseService::METHODS[$record['metode']],
                    'administrator' => $record['administrator'],
                    'actions' => $record['id_pengeluaran'],
                ];
            }
            View::render('components/table', compact('label', 'columns', 'rows'));
            ?>
            <div class="record-cards">
                <?php foreach ($rows as $row): ?>
                    <?php View::render('components/record-card', compact('row', 'columns') + ['titleKey' => 'name']); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php View::render('components/pagination', [
            'label' => 'Paginasi pengeluaran', 'form' => 'expense-filters',
            'summary' => $count === 0 ? '0 hasil' : sprintf(
                '%s–%s dari %s hasil', $number($offset + 1), $number($offset + count($records)), $number($count),
            ),
        ] + compact('page', 'lastPage')); ?>
    </div>
</section>
