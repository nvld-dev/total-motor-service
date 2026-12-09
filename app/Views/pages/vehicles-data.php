<?php
declare(strict_types=1);

use App\Helpers\View;

$format = static fn (int $number): string => number_format($number, 0, ',', '.');
?>
<section class="kpi-grid" aria-label="Ringkasan kendaraan">
    <?php foreach ([
        ['Total Kendaraan', 'total', 'car-front', 'brand'],
        ['Kendaraan Aktif', 'active', 'circle-check', 'success'],
        ['Kendaraan Nonaktif', 'inactive', 'car-front', 'neutral'],
    ] as [$label, $key, $icon, $tone]): ?>
        <?php View::render('components/kpi', compact('label', 'icon', 'tone') + ['value' => $format((int) $summary[$key])]); ?>
    <?php endforeach; ?>
</section>
<section class="card vehicle-list" aria-label="Daftar kendaraan">
    <form id="vehicle-filters" action="/kendaraan/cari" method="post" class="customer-filters">
        <input type="hidden" name="_csrf" value="<?= View::e($token) ?>">
        <?php View::render('components/filter-bar', [
            'label' => 'Filter kendaraan',
            'fields' => [
                ['id' => 'vehicle-search', 'name' => 'q', 'label' => 'Cari kendaraan', 'type' => 'search', 'value' => $search,
                    'placeholder' => 'Nomor polisi, merek, model, atau pemilik', 'icon' => 'search', 'autocomplete' => 'off'],
                ['id' => 'vehicle-status', 'name' => 'status', 'label' => 'Status', 'type' => 'select', 'value' => $status,
                    'options' => ['' => 'Semua Status', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']],
            ],
        ]); ?>
        <div class="customer-filter-actions">
            <?php View::render('components/button', ['label' => 'Terapkan', 'type' => 'submit', 'variant' => 'secondary']); ?>
            <a class="button button--ghost" href="/kendaraan">Reset Filter</a>
        </div>
    </form>
    <?php if ($count === 0): ?>
        <?php if ((int) $summary['total'] === 0): ?>
            <?php View::render('components/data-state', [
                'state' => 'empty', 'title' => 'Belum ada kendaraan',
                'message' => 'Tambahkan kendaraan milik pelanggan bengkel.',
                'action' => [
                    'label' => 'Tambah Kendaraan', 'icon' => 'plus',
                    'controls' => ['open-dialog' => 'vehicle-form-dialog', 'vehicle-action' => 'create'],
                ],
            ]); ?>
        <?php else: ?>
            <?php View::render('components/data-state', [
                'state' => 'empty', 'title' => 'Kendaraan tidak ditemukan',
                'message' => 'Ubah pencarian atau reset filter untuk melihat kendaraan lain.',
            ]); ?>
        <?php endif; ?>
    <?php else: ?>
        <?php
        $columns = [
            'number' => ['label' => 'No.', 'numeric' => true],
            'plate' => ['label' => 'Nomor Polisi', 'truncate' => true],
            'vehicle' => ['label' => 'Kendaraan', 'truncate' => true],
            'year' => ['label' => 'Tahun', 'numeric' => true],
            'owner' => ['label' => 'Pemilik', 'truncate' => true],
            'status' => ['label' => 'Status', 'badge' => true],
            'actions' => ['label' => 'Aksi', 'template' => 'pages/vehicle-actions', 'cardFooter' => true],
        ];
        $rows = [];
        foreach ($vehicles as $index => $vehicle) {
            $rows[] = [
                'number' => $format($offset + $index + 1), 'plate' => $vehicle['no_polisi'],
                'vehicle' => $vehicle['merek'] . ' ' . $vehicle['model'],
                'year' => (int) $vehicle['tahun'] > 0 ? $vehicle['tahun'] : '—',
                'owner' => $vehicle['owner_name'], 'status' => $vehicle['is_active'] ? 'aktif' : 'nonaktif',
                'actions' => $vehicle,
            ];
        }
        View::render('components/table', ['label' => 'Daftar kendaraan', 'columns' => $columns, 'rows' => $rows]);
        ?>
        <div class="record-cards">
            <?php foreach ($rows as $row): ?>
                <?php View::render('components/record-card', [
                    'row' => $row, 'titleKey' => 'plate', 'columns' => array_diff_key($columns, ['number' => true]),
                ]); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php View::render('components/pagination', [
        'label' => 'Paginasi kendaraan',
        'summary' => $count === 0 ? '0 kendaraan' : sprintf(
            '%s–%s dari %s kendaraan', $format($offset + 1), $format($offset + count($vehicles)), $format($count),
        ),
        'page' => $page, 'lastPage' => $lastPage, 'form' => 'vehicle-filters',
    ]); ?>
</section>
