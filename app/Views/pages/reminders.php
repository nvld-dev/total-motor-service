<?php
declare(strict_types=1);

use App\Helpers\View;

$classifications = [
    'akan_jatuh_tempo' => ['Akan Jatuh Tempo', 'calendar-clock', 'neutral', 'Jadwal yang jatuh tempo dalam 1–7 hari ke depan.'],
    'jatuh_tempo_hari_ini' => ['Jatuh Tempo Hari Ini', 'clock', 'warning', 'Jadwal yang jatuh tempo pada hari ini (WIB).'],
    'lewat_jatuh_tempo' => ['Lewat Jatuh Tempo', 'circle-alert', 'danger', 'Jadwal dengan tanggal target yang sudah terlewati.'],
];
$columns = [
    'number' => ['label' => 'No.', 'numeric' => true], 'customer' => ['label' => 'Pelanggan'],
    'vehicle' => ['label' => 'Kendaraan'], 'plate' => ['label' => 'Nomor Polisi'],
    'last' => ['label' => 'Servis Terakhir'], 'next' => ['label' => 'Servis Berikutnya'],
    'classification' => ['label' => 'Jatuh Tempo'], 'confirmation' => ['label' => 'Konfirmasi Terakhir'],
    'actions' => ['label' => 'Aksi', 'cardFooter' => true],
];
foreach ($columns as &$column) {
    $column['template'] = 'pages/reminder-cell';
}
unset($column);
View::render('components/page-header', [
    'title' => 'Pengingat Servis', 'description' => 'Pantau jadwal servis yang perlu diingatkan dan tinjau riwayat pengingatnya.',
]);
?>
<div id="reminder-results" class="master-listing" data-administrator="<?= View::e($administrator) ?>">
    <section class="kpi-grid" aria-label="Ringkasan pengingat servis" data-reminder-summary>
        <?php foreach ($classifications as $key => [$label, $icon, $tone, $caption]): ?>
            <div data-kpi-key="<?= View::e($key) ?>">
                <?php View::render('components/kpi', compact('label', 'icon', 'tone', 'caption') + ['value' => '—']); ?>
            </div>
        <?php endforeach; ?>
    </section>
    <section class="card reminder-recovery" data-reminder-recovery hidden aria-label="Pemulihan konfirmasi pengingat">
        <p role="status" data-reminder-recovery-message></p>
        <div class="reminder-dialog-links">
            <?php foreach (['check' => 'Periksa Konfirmasi', 'retry' => 'Lanjutkan Konfirmasi', 'retire' => 'Akhiri Percobaan'] as $command => $label): ?>
                <?php View::render('components/button', ['label' => $label, 'variant' => 'secondary',
                    'controls' => ['recovery-action' => $command]]); ?>
            <?php endforeach; ?>
        </div>
    </section>
    <section class="card reminder-list" aria-labelledby="reminder-list-title">
        <h2 id="reminder-list-title">Daftar Pengingat</h2>
        <?php View::render('components/live-filter', [
            'id' => 'reminder-filters', 'path' => '/pengingat-servis', 'action' => '/api/pengingat-servis/cari',
            'label' => 'Filter pengingat servis', 'token' => $token,
            'fields' => [
                ['id' => 'reminder-search', 'name' => 'q', 'label' => 'Cari pengingat', 'type' => 'search',
                    'placeholder' => 'Pelanggan, kendaraan, nopol', 'icon' => 'search', 'autocomplete' => 'off'],
                ['id' => 'reminder-classification', 'name' => 'klasifikasi', 'label' => 'Klasifikasi', 'type' => 'select',
                    'options' => ['' => 'Semua klasifikasi'] + array_map(static fn (array $item): string => $item[0], $classifications)],
            ],
        ]); ?>
        <div data-reminder-loading hidden>
            <?php View::render('components/data-state', ['state' => 'loading', 'title' => 'Memuat pengingat servis…']); ?>
        </div>
        <noscript>
            <p class="reminder-notice">Aktifkan JavaScript untuk memuat daftar pengingat servis.</p>
        </noscript>
        <div data-list-content hidden>
            <?php View::render('components/table', ['label' => 'Daftar pengingat servis', 'columns' => $columns, 'rows' => []]); ?>
            <div class="record-cards"></div>
            <div data-reminder-empty hidden></div>
            <?php View::render('components/pagination', ['label' => 'Paginasi pengingat servis', 'summary' => '']); ?>
        </div>
    </section>
</div>
<template id="reminder-table-row">
    <tr data-record><?php foreach ($columns as $key => $column): ?>
        <td class="<?= !empty($column['numeric']) ? 'numeric' : '' ?>"><?php View::render('pages/reminder-cell', ['value' => $key]); ?></td>
    <?php endforeach; ?></tr>
</template>
<template id="reminder-card">
    <?php View::render('components/record-card', [
        'row' => array_combine(array_keys($columns), array_keys($columns)),
        'titleKey' => 'customer', 'columns' => $columns,
    ]); ?>
</template>
<?php foreach ([...array_keys($classifications), 'aktif', 'nonaktif', 'digantikan', 'selesai'] as $status): ?>
    <template id="reminder-badge-<?= View::e($status) ?>"><?php View::render('components/badge', compact('status')); ?></template>
<?php endforeach; ?>
<?php foreach ([
    'empty-global' => ['empty', 'Belum ada jadwal servis yang memerlukan pengingat.', null],
    'empty-filter' => ['empty', 'Pengingat tidak ditemukan', 'Ubah kata kunci atau reset filter.'],
    'empty-history' => ['empty', 'Belum ada catatan pengingat.', null],
    'dialog-loading' => ['loading', 'Memuat data pengingat…', null],
] as $key => [$state, $title, $message]): ?>
    <template id="reminder-<?= View::e($key) ?>">
        <?php View::render('components/data-state', compact('state', 'title', 'message')); ?>
    </template>
<?php endforeach; ?>
<template id="reminder-dialog-error">
    <?php View::render('components/data-state', [
        'state' => 'error', 'title' => 'Data pengingat belum dapat dimuat', 'message' => '',
        'action' => ['label' => 'Coba Lagi', 'variant' => 'secondary', 'controls' => ['reminder-retry' => '']],
    ]); ?>
</template>
<template id="reminder-detail">
    <p class="alert tone-warning reminder-notice" data-ineligible hidden>Jadwal ini sudah tidak memenuhi syarat untuk pengingat.</p>
    <dl class="transaction-facts reminder-facts">
        <?php foreach ([
            'owner' => 'Pemilik Saat Ini', 'phone' => 'Nomor WhatsApp Terkini', 'vehicle' => 'Kendaraan', 'plate' => 'Nomor Polisi',
            'source' => 'Servis Asal Jadwal', 'last' => 'Servis Terakhir Kendaraan', 'interval' => 'Interval Servis',
            'next' => 'Servis Berikutnya', 'status' => 'Status Jadwal', 'classification' => 'Klasifikasi Jatuh Tempo',
            'historical' => 'Pelanggan pada Transaksi Asal',
        ] as $key => $label): ?>
            <div><dt><?= View::e($label) ?></dt><dd data-field="<?= View::e($key) ?>"></dd></div>
        <?php endforeach; ?>
    </dl>
    <div class="reminder-dialog-links">
        <?php View::render('components/button', [
            'label' => 'Preview WhatsApp', 'variant' => 'secondary', 'icon' => 'message-circle',
            'controls' => ['reminder-dialog' => 'whatsapp'],
        ]); ?>
        <?php View::render('components/button', [
            'label' => 'Lihat Riwayat Pengingat', 'variant' => 'secondary', 'icon' => 'history',
            'controls' => ['reminder-dialog' => 'history'],
        ]); ?>
    </div>
</template>
<template id="reminder-whatsapp-summary">
    <dl class="transaction-facts reminder-facts">
        <?php foreach (['owner' => 'Pelanggan', 'phone' => 'Nomor WhatsApp', 'vehicle' => 'Kendaraan',
            'plate' => 'Nomor Polisi', 'next' => 'Servis Berikutnya', 'classification' => 'Klasifikasi Jatuh Tempo'] as $key => $label): ?>
            <div><dt><?= View::e($label) ?></dt><dd data-field="<?= View::e($key) ?>"></dd></div>
        <?php endforeach; ?>
    </dl>
    <div class="reminder-message">
        <h3>Pesan WhatsApp</h3>
        <p data-field="message"></p>
    </div>
</template>
<template id="reminder-whatsapp-open">
    <?php View::render('components/button', ['label' => 'Buka WhatsApp', 'variant' => 'secondary', 'icon' => 'message-circle',
        'controls' => ['whatsapp-open' => '']]); ?>
</template>
<template id="reminder-whatsapp-confirmation">
    <details class="reminder-confirmation-summary" data-whatsapp-summary hidden>
        <summary>Pesan dan Penerima</summary>
    </details>
    <form class="reminder-confirmation" data-whatsapp-confirmation>
        <p data-whatsapp-instruction>Kirim pesan secara manual di WhatsApp, lalu kembali ke sini untuk mencatat konfirmasi.</p>
        <div class="field">
            <label for="reminder-confirmation-note">Keterangan (opsional)</label>
            <textarea id="reminder-confirmation-note" name="keterangan" rows="2"></textarea>
        </div>
        <label class="choice">
            <input type="checkbox" name="dikirim" required>
            <span>Saya telah mengirim pesan pengingat ini melalui WhatsApp.</span>
        </label>
        <?php View::render('components/button', ['label' => 'Konfirmasi Pengiriman', 'icon' => 'check', 'type' => 'submit']); ?>
    </form>
</template>
<template id="reminder-history-entry">
    <article class="reminder-history-entry">
        <h3 data-field="confirmation"></h3>
        <dl class="transaction-facts reminder-facts">
            <?php foreach ([
                'admin' => 'Administrator', 'phone' => 'Nomor WhatsApp',
            ] as $key => $label): ?>
                <div><dt><?= View::e($label) ?></dt><dd data-field="<?= View::e($key) ?>"></dd></div>
            <?php endforeach; ?>
        </dl>
        <div class="reminder-message">
            <h4>Pesan WhatsApp</h4>
            <p data-field="message"></p>
        </div>
        <div class="reminder-note">
            <h4>Keterangan</h4>
            <p data-field="note"></p>
        </div>
    </article>
</template>
<?php View::render('components/dialog', [
    'id' => 'reminder-dialog', 'title' => 'Detail Pengingat', 'body' => '<div data-reminder-dialog-content></div>',
]); ?>
