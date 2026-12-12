<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;

$format = static fn (int $value): string => number_format($value, 0, ',', '.');
$vehicleId = $filter['id_kendaraan'] ?? '';
?>
<section class="kpi-grid" aria-label="Ringkasan riwayat servis" data-list-summary>
    <?php foreach ([
        ['Total Servis Selesai', 'selesai', 'servis', 'circle-check', 'success', 'Semua periode'],
        ['Servis Bulan Ini', 'bulan_ini', 'servis', 'clock', 'brand', 'Bulan berjalan (WIB)'],
        ['Jumlah Kendaraan Pernah Diservis', 'kendaraan', 'kendaraan', 'car-front', 'neutral', 'Kendaraan unik, semua periode'],
    ] as [$label, $key, $unit, $icon, $tone, $caption]): ?>
        <?php View::render('components/kpi', compact('label', 'unit', 'icon', 'tone', 'caption') + [
            'value' => $format((int) $summary[$key]),
        ]); ?>
    <?php endforeach; ?>
</section>
<section class="card service-history-list" aria-label="Daftar riwayat servis">
    <?php View::render('components/live-filter', [
        'id' => 'service-history-filters', 'path' => '/riwayat-servis', 'label' => 'Filter riwayat servis', 'token' => $token,
        'extraFilters' => ['id_kendaraan' => $vehicleId],
        'fields' => [
            ['id' => 'service-history-search', 'name' => 'q', 'label' => 'Cari riwayat servis', 'type' => 'search',
                'placeholder' => 'No. nota, pelanggan, nopol', 'icon' => 'search', 'autocomplete' => 'off', 'value' => $filter['q']],
            ['id' => 'service-history-from', 'name' => 'dari', 'label' => 'Tanggal mulai', 'type' => 'date', 'value' => $filter['dari'] ?? ''],
            ['id' => 'service-history-until', 'name' => 'sampai', 'label' => 'Tanggal akhir', 'type' => 'date', 'value' => $filter['sampai'] ?? ''],
        ],
    ]); ?>
    <div data-list-content>
        <?php if ($vehicleId !== ''): ?>
            <p class="caption service-history-vehicle" data-history-vehicle>
                Kendaraan terpilih: <?= View::e($vehicle === null ? '#' . $vehicleId
                    : View::plate($vehicle['no_polisi']) . ' · ' . trim($vehicle['merek'] . ' ' . $vehicle['model']) . ' (data saat ini)') ?>
            </p>
        <?php endif; ?>
        <?php if ($count === 0): ?>
            <?php $empty = (int) $summary['selesai'] === 0;
            View::render('components/data-state', [
                'state' => 'empty', 'title' => $empty ? 'Belum ada riwayat servis' : 'Riwayat servis tidak ditemukan',
                'message' => $empty ? 'Servis yang selesai akan tampil di sini.' : 'Ubah kata kunci atau reset filter.',
            ]); ?>
        <?php else: ?>
            <?php
            $columns = [
                'receipt' => ['label' => 'Nomor Nota', 'strong' => true], 'date' => ['label' => 'Tanggal Selesai'],
                'customer' => ['label' => 'Pelanggan Historis'], 'plate' => ['label' => 'Nomor Polisi Historis'],
                'vehicle' => ['label' => 'Kendaraan Saat Ini'], 'items' => ['label' => 'Ringkasan Item'],
                'total' => ['label' => 'Total', 'numeric' => true], 'payment' => ['label' => 'Status Pembayaran', 'badge' => true],
                'actions' => ['label' => 'Aksi', 'template' => 'pages/service-history-actions', 'cardFooter' => true],
            ];
            $records = [];
            foreach ($rows as $row) {
                $preview = $previews[$row['id_transaksi']] ?? ['names' => [], 'count' => 0];
                $more = $preview['count'] - count($preview['names']);
                $records[] = [
                    'receipt' => $row['no_nota'], 'date' => date('d/m/Y H:i', strtotime($row['tanggal_selesai'])) . ' WIB',
                    'customer' => $row['nama_pelanggan'], 'plate' => View::plate($row['no_polisi']),
                    'vehicle' => trim($row['merek'] . ' ' . $row['model']) ?: '—',
                    'items' => $preview['names'] === [] ? '—' : implode(', ', $preview['names']) . ($more > 0 ? ' +' . $format($more) . ' item' : ''),
                    'total' => Rupiah::formatDecimal($row['total']), 'payment' => $row['status_pembayaran'], 'actions' => $row,
                ];
            }
            View::render('components/table', ['label' => 'Daftar riwayat servis', 'columns' => $columns, 'rows' => $records]);
            ?>
            <div class="record-cards">
                <?php foreach ($records as $row): ?>
                    <?php View::render('components/record-card', ['row' => $row, 'titleKey' => 'receipt', 'columns' => $columns]); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php View::render('components/pagination', [
            'label' => 'Paginasi riwayat servis', 'summary' => $count === 0 ? '0 servis' : sprintf(
                '%s–%s dari %s servis', $format($offset + 1), $format($offset + count($rows)), $format($count),
            ), 'page' => $page, 'lastPage' => $lastPage, 'form' => 'service-history-filters',
        ]); ?>
    </div>
</section>
