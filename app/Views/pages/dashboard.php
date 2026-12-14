<?php
declare(strict_types=1);

use App\Helpers\View;

$metrics = [
    'pendapatan' => ['Pendapatan', 'circle-dollar-sign', 'brand'],
    'laba_bersih' => ['Laba Bersih Sederhana', 'chart-no-axes-column-increasing', 'success'],
    'kas_masuk' => ['Kas Masuk', 'arrow-down-left', 'success'],
    'piutang' => ['Piutang', 'wallet', 'warning'],
    'servis_proses' => ['Servis Proses', 'wrench', 'neutral'],
    'transaksi_selesai' => ['Transaksi Selesai', 'receipt-text', 'neutral'],
];
$columns = ['Nota', 'Tanggal (WIB)', 'Jenis', 'Pelanggan / No. Polisi', 'Total', 'Transaksi', 'Pembayaran'];

?>
<header class="page-header dashboard-header">
    <div><h1>Dashboard</h1></div>
    <div class="page-header-actions">
        <div class="dashboard-refresh">
            <?php View::render('components/button', ['label' => 'Muat Ulang', 'icon' => 'refresh-cw',
                'variant' => 'icon', 'disabled' => true, 'controls' => ['dashboard-refresh' => '']]); ?>
            <span class="dashboard-refresh-tooltip" aria-hidden="true">Muat Ulang</span>
        </div>
        <?php View::render('components/button', ['label' => 'Transaksi Baru', 'icon' => 'plus', 'href' => '/transaksi/baru']); ?>
    </div>
</header>
<div class="dashboard" data-dashboard>
    <section class="card dashboard-period" aria-label="Filter periode Dashboard">
        <fieldset class="dashboard-segments" id="dashboard-period" aria-label="Periode Dashboard" disabled>
            <?php foreach (['hari_ini' => 'Hari Ini', 'minggu' => 'Minggu', 'bulan' => 'Bulan', 'kustom' => 'Periode'] as $key => $label): ?>
                <label>
                    <input class="sr-only" type="radio" name="dashboard-period" value="<?= $key ?>" <?= $key === 'bulan' ? 'checked' : '' ?>>
                    <span><?= $label ?></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <div class="dashboard-dates" hidden>
            <?php foreach (['awal' => 'Tanggal Awal', 'akhir' => 'Tanggal Akhir'] as $key => $label): ?>
                <div class="field">
                    <label for="dashboard-<?= $key ?>"><?= $label ?></label>
                    <input id="dashboard-<?= $key ?>" type="date" min="1000-01-01"
                        aria-describedby="dashboard-date-error" required>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="field-error" id="dashboard-date-error" role="alert" hidden></p>
        <p class="caption dashboard-range" hidden>
            <?php View::icon('calendar-days', 16); ?>
            <span data-dashboard-range role="status"></span>
        </p>
    </section>
    <div data-dashboard-loading>
        <?php View::render('components/data-state', ['state' => 'loading', 'title' => 'Memuat Dashboard']); ?>
    </div>
    <div class="card" data-dashboard-error hidden>
        <?php View::render('components/data-state', ['state' => 'error', 'title' => 'Dashboard gagal dimuat',
            'message' => 'Muat ulang data untuk periode yang dipilih.', 'action' => [
                'label' => 'Coba Lagi', 'icon' => 'rotate-ccw', 'variant' => 'secondary',
                'controls' => ['dashboard-retry' => ''],
            ]]); ?>
    </div>
    <noscript><p>Aktifkan JavaScript untuk melihat ringkasan Dashboard.</p></noscript>
    <div class="dashboard-content" data-dashboard-content hidden>
        <section class="kpi-grid dashboard-kpis" aria-label="Ringkasan Dashboard">
            <?php foreach ($metrics as $key => [$label, $icon, $tone]): ?>
                <div data-dashboard-kpi="<?= $key ?>">
                    <?php View::render('components/kpi', compact('label', 'icon', 'tone') + [
                        'value' => '—', 'caption' => 'Definisi metrik',
                    ]); ?>
                </div>
            <?php endforeach; ?>
        </section>
        <div class="dashboard-main">
            <div class="dashboard-actions">
                <section class="card dashboard-panel dashboard-quick" aria-labelledby="dashboard-quick-title">
                    <h2 id="dashboard-quick-title"><?php View::icon('zap', 18); ?> Akses Cepat</h2>
                    <ul>
                        <?php foreach ([
                            ['Servis Baru', 'wrench', '/transaksi/servis/baru'],
                            ['Retail Baru', 'shopping-cart', '/transaksi/retail/baru'],
                            ['Stok Masuk', 'package-plus', '/persediaan#stok-masuk'],
                            ['Stok Keluar', 'package-minus', '/persediaan#stok-keluar'],
                            ['Pengeluaran', 'wallet', '/pengeluaran#tambah'],
                            ['Pengingat Servis', 'bell-ring', '/pengingat-servis'],
                        ] as [$label, $icon, $url]): ?>
                            <li><a href="<?= $url ?>">
                                <?php View::icon($icon, 18); ?>
                                <span><?= $label ?></span>
                                <?php View::icon('chevron-right', 16); ?>
                            </a></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
                <section class="card dashboard-panel" aria-labelledby="dashboard-composition-title">
                    <h2 id="dashboard-composition-title">Komposisi Transaksi</h2>
                    <div class="dashboard-composition">
                        <div class="dashboard-plot"><canvas id="dashboard-composition" aria-hidden="true"></canvas></div>
                        <div>
                            <p class="sr-only"><strong data-composition-total></strong> nota selesai</p>
                            <dl class="dashboard-breakdown">
                                <div><dt>Servis</dt><dd data-composition-servis></dd></div>
                                <div><dt>Retail</dt><dd data-composition-retail></dd></div>
                            </dl>
                        </div>
                    </div>
                </section>
                <?php View::render('components/dashboard-operation', [
                    'key' => 'pengingat_servis', 'label' => 'Pengingat Servis', 'unit' => 'jadwal',
                    'empty' => 'Tidak ada pengingat servis yang perlu ditindaklanjuti.',
                ]); ?>
            </div>
            <div class="dashboard-work">
                <div class="dashboard-financial">
                    <?php foreach (['performance' => 'Kinerja Keuangan', 'cash' => 'Arus Kas'] as $key => $label): ?>
                        <section class="card dashboard-panel" aria-labelledby="dashboard-<?= $key ?>-title" data-dashboard-financial="<?= $key ?>">
                            <h2 id="dashboard-<?= $key ?>-title"><?= $label ?></h2>
                            <p class="caption" data-bucket-caption></p>
                            <div class="dashboard-plot"><canvas aria-hidden="true"></canvas></div>
                            <details>
                                <summary>Rincian <?= $label ?></summary>
                                <div class="field">
                                    <label for="dashboard-<?= $key ?>-bucket">Tanggal atau Bulan (WIB)</label>
                                    <select id="dashboard-<?= $key ?>-bucket"></select>
                                </div>
                                <dl data-bucket-values aria-live="polite"></dl>
                            </details>
                        </section>
                    <?php endforeach; ?>
                </div>
                <section class="card" aria-labelledby="dashboard-recent-title">
                    <div class="dashboard-panel dashboard-recent-header">
                        <div>
                            <h2 id="dashboard-recent-title">Transaksi Terbaru</h2>
                            <p class="caption">Lima nota terakhir berdasarkan waktu pembuatan</p>
                        </div>
                        <a class="button button--secondary" data-dashboard-all>Lihat Semua</a>
                    </div>
                    <div class="table-wrap dashboard-recent-table" tabindex="0" role="region" aria-labelledby="dashboard-recent-title">
                        <table class="data-table" aria-labelledby="dashboard-recent-title">
                            <thead><tr><?php foreach ($columns as $column): ?><th scope="col"><?= $column ?></th><?php endforeach; ?></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <div class="record-cards dashboard-recent-cards"></div>
                    <div data-dashboard-recent-empty hidden>
                        <?php View::render('components/data-state', ['state' => 'empty', 'title' => 'Belum ada transaksi']); ?>
                    </div>
                </section>
                <div class="dashboard-operations">
                    <?php View::render('components/dashboard-operation', [
                        'key' => 'servis_proses', 'label' => 'Servis Proses', 'unit' => 'nota',
                        'empty' => 'Tidak ada servis dalam proses.',
                    ]); ?>
                    <?php View::render('components/dashboard-operation', [
                        'key' => 'stok_perlu_restok', 'label' => 'Stok Perlu Restok', 'unit' => 'SKU',
                        'empty' => 'Tidak ada suku cadang yang perlu restok.',
                    ]); ?>
                </div>
            </div>
        </div>
    </div>
    <?php foreach (['servis', 'retail', 'proses', 'selesai', 'batal', 'belum_bayar', 'sebagian', 'lunas',
        'habis', 'menipis', 'akan_jatuh_tempo', 'jatuh_tempo_hari_ini', 'lewat_jatuh_tempo'] as $status): ?>
        <template data-dashboard-badge="<?= $status ?>"><?php View::render('components/badge', compact('status')); ?></template>
    <?php endforeach; ?>
    <template data-dashboard-operation-row>
        <li>
            <div class="dashboard-operation-name"></div>
            <p class="caption dashboard-operation-vehicle" hidden><span></span><span class="dashboard-operation-plate"></span></p>
            <div class="dashboard-operation-meta"><span></span></div>
        </li>
    </template>
    <template data-dashboard-row>
        <tr>
            <td><a class="dashboard-note"></a></td><td data-field="date"></td><td data-field="kind"></td>
            <td><span data-field="customer"></span><small class="caption" data-field="plate"></small></td>
            <td data-field="total"></td><td data-field="status"></td><td data-field="payment"></td>
        </tr>
    </template>
    <template data-dashboard-record>
        <article class="record-card">
            <h3><a class="dashboard-note"></a></h3>
            <dl>
                <div><dt>Tanggal (WIB)</dt><dd data-field="date"></dd></div>
                <div><dt>Jenis</dt><dd data-field="kind"></dd></div>
                <div><dt>Pelanggan</dt><dd data-field="customer"></dd></div>
                <div><dt>No. Polisi</dt><dd data-field="plate"></dd></div>
                <div><dt>Total</dt><dd data-field="total"></dd></div>
                <div><dt>Transaksi</dt><dd data-field="status"></dd></div>
                <div><dt>Pembayaran</dt><dd data-field="payment"></dd></div>
            </dl>
        </article>
    </template>
</div>
