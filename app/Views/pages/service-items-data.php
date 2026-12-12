<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;

$format = static fn (int $number): string => number_format($number, 0, ',', '.');
?>
<section class="kpi-grid" aria-label="Ringkasan jasa servis" data-list-summary>
    <?php foreach ([
        ['Total Jasa Servis', 'total', 'wrench', 'brand', 'Semua jasa servis terdaftar'],
        ['Jasa Aktif', 'active', 'circle-check', 'success', 'Jasa servis berstatus aktif'],
        ['Jasa Nonaktif', 'inactive', 'circle-alert', 'neutral', 'Jasa servis berstatus nonaktif'],
    ] as [$label, $key, $icon, $tone, $caption]): ?>
        <?php View::render('components/kpi', compact('label', 'icon', 'tone', 'caption') + [
            'value' => $format((int) $summary[$key]), 'unit' => 'jenis jasa',
        ]); ?>
    <?php endforeach; ?>
</section>
<section class="card service-item-list" aria-label="Daftar jasa servis">
    <?php View::render('components/live-filter', [
        'id' => 'service-item-filters', 'path' => '/jasa-servis', 'token' => $token,
        'label' => 'Filter jasa servis',
        'fields' => [
            ['id' => 'service-item-search', 'name' => 'q', 'label' => 'Cari jasa servis', 'type' => 'search',
                'value' => $search, 'placeholder' => 'Nama jasa servis', 'icon' => 'search', 'autocomplete' => 'off'],
            ['id' => 'service-item-status', 'name' => 'status', 'label' => 'Status', 'type' => 'select', 'value' => $status,
                'options' => ['' => 'Semua Status', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']],
        ],
    ]); ?>
    <div data-list-content>
    <?php if ($count === 0): ?>
        <?php if ((int) $summary['total'] === 0): ?>
            <?php View::render('components/data-state', [
                'state' => 'empty', 'title' => 'Belum ada jasa servis', 'message' => 'Tambahkan jenis dan harga jasa servis bengkel.',
                'action' => ['label' => 'Tambah Jasa Servis', 'icon' => 'plus',
                    'controls' => ['open-dialog' => 'service-item-form-dialog', 'service-item-action' => 'create']],
            ]); ?>
        <?php else: ?>
            <?php View::render('components/data-state', [
                'state' => 'empty', 'title' => 'Jasa servis tidak ditemukan', 'message' => 'Ubah pencarian atau reset filter.',
            ]); ?>
        <?php endif; ?>
    <?php else: ?>
        <?php
        $columns = [
            'number' => ['label' => 'No.', 'numeric' => true],
            'name' => ['label' => 'Nama Jasa Servis', 'truncate' => true],
            'price' => ['label' => 'Harga', 'numeric' => true],
            'status' => ['label' => 'Status', 'badge' => true],
            'actions' => ['label' => 'Aksi', 'template' => 'pages/service-item-actions', 'cardFooter' => true],
        ];
        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = [
                'number' => $format($offset + $index + 1), 'name' => $item['nama_jasa'],
                'price' => Rupiah::formatDecimal($item['harga']),
                'status' => $item['is_active'] ? 'aktif' : 'nonaktif', 'actions' => $item,
            ];
        }
        View::render('components/table', ['label' => 'Daftar jasa servis', 'columns' => $columns, 'rows' => $rows]);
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
        'label' => 'Paginasi jasa servis',
        'summary' => $count === 0 ? '0 jasa servis' : sprintf(
            '%s–%s dari %s jasa servis', $format($offset + 1), $format($offset + count($items)), $format($count),
        ),
        'page' => $page, 'lastPage' => $lastPage, 'form' => 'service-item-filters',
    ]); ?>
    </div>
</section>
