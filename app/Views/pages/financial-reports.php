<?php
declare(strict_types=1);

use App\Helpers\View;

$tabs = [
    'ringkasan' => ['Ringkasan', 'layout-dashboard'],
    'transaksi' => ['Transaksi', 'receipt-text'],
    'persediaan' => ['Persediaan', 'boxes'],
    'pendapatan' => ['Pendapatan', 'circle-dollar-sign'],
    'pengeluaran' => ['Pengeluaran', 'wallet'],
    'arus_kas' => ['Arus Kas', 'arrow-left-right'],
    'piutang' => ['Piutang', 'clock'],
    'laba_rugi' => ['Laba Rugi', 'chart-no-axes-column-increasing'],
];

View::render('components/page-header', [
    'title' => 'Laporan',
    'description' => 'Tinjau transaksi, posisi persediaan, dan hasil keuangan bengkel menurut periode.',
]);
?>
<div class="financial-reports">
    <section class="card report-period" aria-label="Periode laporan (WIB)">
        <form id="report-period" class="filter-bar" data-today="<?= View::e($akhir) ?>" novalidate>
            <?php foreach (['awal' => ['Tanggal Mulai (WIB)', $awal], 'akhir' => ['Tanggal Akhir (WIB)', $akhir]] as $name => [$label, $value]): ?>
                <?php View::render('components/field', compact('name', 'label', 'value') + [
                    'id' => 'report-' . $name, 'type' => 'date', 'required' => true,
                ]); ?>
            <?php endforeach; ?>
            <?php View::render('components/button', ['label' => 'Reset', 'icon' => 'rotate-ccw', 'variant' => 'secondary',
                'controls' => ['report-reset' => '']]); ?>
        </form>
        <p id="report-period-error" class="field-error" role="alert" hidden></p>
    </section>

    <div class="card report-tabs" role="tablist" aria-label="Jenis laporan">
        <?php foreach ($tabs as $key => [$label, $icon]): ?>
            <button id="report-tab-<?= View::e($key) ?>" type="button" role="tab" data-report="<?= View::e($key) ?>"
                aria-controls="report-panel" aria-selected="<?= $key === 'ringkasan' ? 'true' : 'false' ?>"
                tabindex="<?= $key === 'ringkasan' ? '0' : '-1' ?>">
                <?php View::icon($icon, 16); ?><?= View::e($label) ?>
            </button>
        <?php endforeach; ?>
    </div>

    <section id="report-panel" role="tabpanel" aria-labelledby="report-tab-ringkasan" tabindex="0">
        <div class="card" data-report-state hidden></div>
        <div data-report-content hidden>
            <section class="kpi-grid" aria-label="Indikator laporan" data-report-kpis hidden></section>
            <div class="report-summaries" data-report-summary hidden></div>
            <section class="card report-detail" aria-labelledby="report-detail-title" data-report-detail hidden>
                <div class="report-section-header">
                    <h2 id="report-detail-title">Rincian</h2>
                    <p class="caption" data-detail-caption></p>
                </div>
                <div class="filter-bar report-detail-filters" data-detail-choice hidden>
                    <?php View::render('components/field', ['id' => 'report-detail-type', 'label' => 'Jenis Rincian',
                        'type' => 'select', 'options' => []]); ?>
                </div>
                <div class="filter-bar report-detail-filters" data-note-filters hidden>
                    <?php foreach ([
                        'jenis_transaksi' => ['Jenis Transaksi', ['' => 'Semua Jenis', 'servis' => 'Servis', 'retail' => 'Retail']],
                        'status_transaksi' => ['Status pada Tanggal Akhir', ['' => 'Semua Status', 'proses' => 'Proses',
                            'selesai' => 'Selesai', 'batal' => 'Batal']],
                    ] as $name => [$label, $options]): ?>
                        <?php View::render('components/field', ['id' => 'report-' . $name, 'type' => 'select']
                            + compact('name', 'label', 'options')); ?>
                    <?php endforeach; ?>
                </div>
                <div data-detail-result></div>
                <?php View::render('components/pagination', ['summary' => '', 'label' => 'Paginasi rincian laporan']); ?>
            </section>
        </div>
    </section>

    <?php foreach (['circle-dollar-sign', 'wallet', 'arrow-down-left', 'arrow-up-right', 'arrow-left-right',
        'chart-no-axes-column-increasing', 'clock', 'rotate-ccw', 'boxes', 'package', 'receipt-text'] as $icon): ?>
        <template data-metric-icon="<?= View::e($icon) ?>">
            <?php View::render('components/kpi', ['label' => '', 'value' => '', 'caption' => 'Definisi', 'icon' => $icon]); ?>
        </template>
    <?php endforeach; ?>
    <?php foreach ([
        'loading' => ['Memuat laporan', null],
        'detail-loading' => ['Memuat rincian', null],
        'error' => ['Laporan gagal dimuat', 'Coba lagi untuk memuat data.'],
        'detail-error' => ['Rincian gagal dimuat', 'Coba lagi untuk memuat data.'],
        'empty' => ['Tidak ada rincian', 'Tidak ada rekaman yang cocok dengan periode atau filter ini.'],
    ] as $key => [$title, $message]): ?>
        <?php $state = str_replace('detail-', '', $key); ?>
        <template data-report-state-template="<?= View::e($key) ?>">
            <?php View::render('components/data-state', compact('state', 'title', 'message') + ($state === 'error' ? [
                'action' => ['label' => 'Coba Lagi', 'icon' => 'rotate-ccw', 'variant' => 'secondary',
                    'controls' => ['report-retry' => '']],
            ] : [])); ?>
        </template>
    <?php endforeach; ?>
    <template data-report-unavailable>
        <span class="report-unavailable" data-kpi-info>
            <button class="kpi-icon" type="button" aria-expanded="false" aria-label="Tagihan historis tidak tersedia">—</button>
            <span class="kpi-tooltip" role="tooltip" hidden>Riwayat perubahan tagihan transaksi Proses pada tanggal ini tidak tersedia.</span>
        </span>
    </template>
</div>
