<?php
declare(strict_types=1);

use App\Helpers\View;

$format = static fn (int $number): string => number_format($number, 0, ',', '.');
?>
<section class="kpi-grid" aria-label="Ringkasan pelanggan" data-list-summary>
    <?php foreach ([
        ['Total Pelanggan', 'total', 'users', 'brand', 'Semua pelanggan terdaftar'],
        ['Pelanggan Aktif', 'active', 'circle-check', 'success', 'Pelanggan berstatus aktif'],
        ['Pelanggan Nonaktif', 'inactive', 'user-round', 'neutral', 'Pelanggan berstatus nonaktif'],
    ] as [$label, $key, $icon, $tone, $caption]): ?>
        <?php View::render('components/kpi', compact('label', 'icon', 'tone', 'caption') + [
            'value' => $format((int) $summary[$key]), 'unit' => 'pelanggan',
        ]); ?>
    <?php endforeach; ?>
</section>
<section class="card customer-list" aria-label="Daftar pelanggan">
    <?php View::render('components/live-filter', [
        'id' => 'customer-filters', 'path' => '/pelanggan', 'token' => $token,
        'label' => 'Filter pelanggan',
        'fields' => [
            ['id' => 'customer-search', 'name' => 'q', 'label' => 'Cari pelanggan', 'type' => 'search', 'value' => $search,
                'placeholder' => 'Nama atau no. WhatsApp', 'icon' => 'search', 'autocomplete' => 'off'],
            ['id' => 'customer-status', 'name' => 'status', 'label' => 'Status', 'type' => 'select', 'value' => $status,
                'options' => ['' => 'Semua Status', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']],
        ],
    ]); ?>
    <div data-list-content>
    <?php if ($count === 0): ?>
        <?php if ((int) $summary['total'] === 0): ?>
            <?php View::render('components/data-state', [
                'state' => 'empty', 'title' => 'Belum ada pelanggan', 'message' => 'Tambahkan pelanggan untuk mulai mencatat data bengkel.',
                'action' => [
                    'label' => 'Tambah Pelanggan', 'icon' => 'plus',
                    'controls' => ['open-dialog' => 'customer-form-dialog', 'customer-action' => 'create'],
                ],
            ]); ?>
        <?php else: ?>
            <?php View::render('components/data-state', [
                'state' => 'empty', 'title' => 'Pelanggan tidak ditemukan', 'message' => 'Ubah pencarian atau reset filter untuk melihat pelanggan lain.',
            ]); ?>
        <?php endif; ?>
    <?php else: ?>
        <?php
        $columns = [
            'number' => ['label' => 'No.', 'numeric' => true],
            'name' => ['label' => 'Nama Pelanggan', 'truncate' => true],
            'phone' => ['label' => 'Nomor WhatsApp', 'truncate' => true],
            'address' => ['label' => 'Alamat', 'truncate' => true],
            'vehicles' => ['label' => 'Jumlah Kendaraan', 'numeric' => true],
            'status' => ['label' => 'Status', 'badge' => true],
            'actions' => ['label' => 'Aksi', 'template' => 'pages/customer-actions', 'cardFooter' => true],
        ];
        $rows = [];
        foreach ($customers as $index => $customer) {
            $rows[] = [
                'number' => $format($offset + $index + 1), 'name' => $customer['nama_pelanggan'],
                'phone' => $customer['no_whatsapp'], 'address' => $customer['alamat'] ?? '—',
                'vehicles' => $format((int) $customer['vehicle_count']),
                'status' => $customer['is_active'] ? 'aktif' : 'nonaktif', 'actions' => $customer,
            ];
        }
        View::render('components/table', ['label' => 'Daftar pelanggan', 'columns' => $columns, 'rows' => $rows]);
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
        'label' => 'Paginasi pelanggan',
        'summary' => $count === 0 ? '0 pelanggan' : sprintf(
            '%s–%s dari %s pelanggan', $format($offset + 1), $format($offset + count($customers)), $format($count),
        ),
        'page' => $page, 'lastPage' => $lastPage, 'form' => 'customer-filters',
    ]); ?>
    </div>
</section>
