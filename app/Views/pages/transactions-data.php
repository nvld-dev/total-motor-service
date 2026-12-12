<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;
use App\Repositories\TransactionRepository;

$offset = ($halaman - 1) * TransactionRepository::SCREEN_PAGE_SIZE;
$format = static fn (int $value): string => number_format($value, 0, ',', '.');
?>
<section class="kpi-grid kpi-grid--four" aria-label="Ringkasan transaksi" data-list-summary>
    <?php foreach ([
        ['Total Hari Ini', 'hari_ini', 'receipt-text', 'brand', 'Tanggal transaksi hari ini (WIB)'],
        ['Transaksi Proses', 'proses', 'clock', 'warning', 'Semua tanggal transaksi'],
        ['Transaksi Selesai', 'selesai', 'circle-check', 'success', 'Semua tanggal transaksi'],
        ['Transaksi Batal', 'batal', 'circle-alert', 'danger', 'Semua tanggal transaksi'],
    ] as [$label, $key, $icon, $tone, $caption]): ?>
        <?php View::render('components/kpi', compact('label', 'icon', 'tone', 'caption') + [
            'value' => $format((int) $ringkasan[$key]), 'unit' => 'transaksi',
        ]); ?>
    <?php endforeach; ?>
</section>
<section class="card transaction-list" aria-label="Daftar transaksi">
    <?php
    $fields = [
        ['id' => 'transaction-search', 'name' => 'q', 'label' => 'Cari transaksi', 'type' => 'search',
            'placeholder' => 'No. nota, pelanggan, nopol', 'icon' => 'search', 'autocomplete' => 'off'],
        ['id' => 'transaction-kind', 'name' => 'jenis', 'label' => 'Jenis transaksi', 'type' => 'select',
            'options' => ['' => 'Semua Jenis', 'servis' => 'Servis', 'retail' => 'Retail']],
        ['id' => 'transaction-status', 'name' => 'status_transaksi', 'label' => 'Status transaksi', 'type' => 'select',
            'options' => ['' => 'Semua Status', 'proses' => 'Proses', 'selesai' => 'Selesai', 'batal' => 'Batal']],
        ['id' => 'transaction-payment', 'name' => 'status_pembayaran', 'label' => 'Status pembayaran', 'type' => 'select',
            'options' => ['' => 'Semua Status', 'belum_bayar' => 'Belum Bayar', 'sebagian' => 'Sebagian', 'lunas' => 'Lunas']],
        ['id' => 'transaction-from', 'name' => 'dari', 'label' => 'Tanggal mulai', 'type' => 'date'],
        ['id' => 'transaction-until', 'name' => 'sampai', 'label' => 'Tanggal akhir', 'type' => 'date'],
    ];
    foreach ($fields as &$field) {
        $field['value'] = $filter[$field['name']] ?? '';
    }
    unset($field);
    View::render('components/live-filter', [
        'id' => 'transaction-filters', 'path' => '/transaksi', 'label' => 'Filter transaksi', 'token' => $token, 'fields' => $fields,
    ]);
    ?>
    <div data-list-content>
        <?php if ($jumlah_hasil === 0): ?>
            <?php
            $empty = (int) $ringkasan['proses'] + (int) $ringkasan['selesai'] + (int) $ringkasan['batal'] === 0;
            View::render('components/data-state', [
                'state' => 'empty', 'title' => $empty ? 'Belum ada transaksi' : 'Transaksi tidak ditemukan',
                'message' => $empty ? 'Buat transaksi servis atau retail pertama.' : 'Ubah kata kunci atau reset filter.',
            ] + ($empty ? ['action' => ['label' => 'Transaksi Baru', 'icon' => 'plus', 'href' => '/transaksi/baru']] : []));
            ?>
        <?php else: ?>
            <?php
            $columns = [
                'number' => ['label' => 'No.', 'numeric' => true], 'receipt' => ['label' => 'Nomor Nota', 'truncate' => true],
                'date' => ['label' => 'Tanggal'], 'customer' => ['label' => 'Pelanggan', 'truncate' => true],
                'vehicle' => ['label' => 'Kendaraan'], 'kind' => ['label' => 'Jenis', 'badge' => true],
                'total' => ['label' => 'Total', 'numeric' => true],
                'status' => ['label' => 'Status Transaksi', 'badge' => true],
                'payment' => ['label' => 'Status Pembayaran', 'badge' => true],
                'actions' => ['label' => 'Aksi', 'template' => 'pages/transaction-actions', 'cardFooter' => true],
            ];
            $rows = [];
            foreach ($transaksi as $index => $row) {
                $rows[] = [
                    'number' => $format($offset + $index + 1), 'receipt' => $row['no_nota'],
                    'date' => date('d/m/Y H:i', strtotime($row['tanggal'])),
                    'customer' => $row['nama_pelanggan'] ?? 'Tanpa Pelanggan', 'vehicle' => View::plate($row['no_polisi']),
                    'kind' => $row['jenis'], 'total' => Rupiah::formatDecimal($row['total']),
                    'status' => $row['status_transaksi'], 'payment' => $row['status_pembayaran'], 'actions' => $row,
                ];
            }
            View::render('components/table', ['label' => 'Daftar transaksi', 'columns' => $columns, 'rows' => $rows]);
            ?>
            <div class="record-cards">
                <?php foreach ($rows as $row): ?>
                    <?php View::render('components/record-card', [
                        'row' => $row, 'titleKey' => 'receipt', 'columns' => array_diff_key($columns, ['number' => true]),
                    ]); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php View::render('components/pagination', [
            'label' => 'Paginasi transaksi', 'summary' => $jumlah_hasil === 0 ? '0 transaksi' : sprintf(
                '%s–%s dari %s transaksi', $format($offset + 1), $format($offset + count($transaksi)), $format($jumlah_hasil),
            ), 'page' => $halaman, 'lastPage' => $jumlah_halaman, 'form' => 'transaction-filters',
        ]); ?>
    </div>
</section>
