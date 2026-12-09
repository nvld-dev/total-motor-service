<?php
declare(strict_types=1);

use App\Helpers\View;

View::render('components/page-header', [
    'title' => 'UI Component Showcase',
    'description' => 'Pratinjau komponen dan tata letak aplikasi dengan data dummy.',
    'action' => ['label' => 'Buka modal', 'icon' => 'plus', 'controls' => ['open-dialog' => 'demo-dialog']],
]);
?>
<div class="kpi-grid" aria-label="Contoh kartu ringkasan">
    <?php foreach ($metrics as $metric): ?>
        <?php View::render('components/kpi', $metric); ?>
    <?php endforeach; ?>
</div>

<div class="showcase-grid">
    <section class="card record-section" aria-labelledby="data-title" data-data-demo>
        <div class="section-heading">
            <div>
                <h2 id="data-title">Komponen Data</h2>
                <p class="caption">Tabel dan kartu menggunakan data yang sama.</p>
            </div>
            <span class="data-caption"><?php View::icon('receipt-text', 17); ?> Transaksi contoh</span>
        </div>
        <?php View::render('components/filter-bar', ['fields' => [
            ['id' => 'record-search', 'type' => 'search', 'label' => 'Cari transaksi', 'icon' => 'search', 'placeholder' => 'No. nota atau layanan'],
            ['id' => 'record-filter', 'type' => 'select', 'label' => 'Status transaksi', 'options' => [
                '' => 'Semua status', 'proses' => 'Proses', 'selesai' => 'Selesai', 'batal' => 'Batal',
            ]],
        ]]); ?>
        <div data-record-list>
            <?php View::render('components/table', ['label' => 'Transaksi contoh', 'columns' => $columns, 'rows' => $records, 'pageSize' => 4]); ?>
            <div class="record-cards">
                <?php foreach ($records as $index => $row): ?>
                    <?php View::render('components/record-card', compact('row', 'columns') + ['titleKey' => 'nota', 'hidden' => $index >= 4]); ?>
                <?php endforeach; ?>
            </div>
        </div>
        <div data-no-results hidden>
            <?php View::render('components/data-state', ['state' => 'empty', 'title' => 'Transaksi tidak ditemukan', 'message' => 'Coba kata kunci atau status yang berbeda.']); ?>
        </div>
        <?php View::render('components/pagination', ['summary' => 'Menampilkan 1–4 dari ' . count($records), 'hasNext' => count($records) > 4]); ?>
    </section>

    <section class="card section-panel" aria-labelledby="interaction-title">
        <div class="section-heading">
            <div>
                <h2 id="interaction-title">Kontrol &amp; Umpan Balik</h2>
                <p class="caption">Aksi tombol, dialog, dan pesan sistem.</p>
            </div>
        </div>
        <div class="panel-content">
            <h3>Tombol</h3>
            <div class="button-row">
                <?php foreach ($buttons as $button): ?>
                    <?php View::render('components/button', $button); ?>
                <?php endforeach; ?>
            </div>
            <h3>Pesan sistem</h3>
            <div class="button-row">
                <?php View::render('components/button', ['label' => 'Toast sukses', 'variant' => 'secondary', 'icon' => 'check', 'controls' => ['toast' => 'success', 'message' => 'Aksi contoh berhasil dijalankan.']]); ?>
                <?php View::render('components/button', ['label' => 'Toast error', 'variant' => 'secondary', 'icon' => 'circle-alert', 'controls' => ['toast' => 'error', 'message' => 'Aksi contoh gagal. Silakan coba lagi.']]); ?>
                <?php View::render('components/dropdown', ['label' => 'Aksi lain', 'items' => [
                    ['text' => 'Tampilkan pesan', 'icon' => 'info', 'toast' => 'success', 'message' => 'Aksi dipilih dari dropdown.'],
                ]]); ?>
            </div>
            <?php View::render('components/alert', ['title' => 'Lingkungan pengembangan', 'message' => 'Aksi di halaman ini tidak menyimpan data.']); ?>
        </div>
    </section>
</div>

<div class="showcase-grid">
    <section class="card section-panel" aria-labelledby="forms-title">
        <div class="section-heading">
            <div><h2 id="forms-title">Elemen Formulir</h2><p class="caption">Masukan, pilihan, dan validasi inline.</p></div>
        </div>
        <div class="panel-content">
            <div class="form-grid">
                <?php foreach ($fields as $field): ?>
                    <?php View::render('components/field', $field); ?>
                <?php endforeach; ?>
            </div>
            <div class="form-grid">
                <fieldset>
                    <legend>Opsi</legend>
                    <?php View::render('components/choice', ['name' => 'include-note', 'label' => 'Sertakan catatan', 'checked' => true]); ?>
                </fieldset>
                <fieldset>
                    <legend>Metode pembayaran</legend>
                    <?php View::render('components/choice', ['type' => 'radio', 'name' => 'method', 'value' => 'tunai', 'label' => 'Tunai', 'checked' => true]); ?>
                    <?php View::render('components/choice', ['type' => 'radio', 'name' => 'method', 'value' => 'transfer', 'label' => 'Transfer']); ?>
                </fieldset>
            </div>
        </div>
    </section>

    <section class="card section-panel" aria-labelledby="status-title">
        <div class="section-heading">
            <div><h2 id="status-title">Label Status</h2><p class="caption">Varian status berdasarkan modul.</p></div>
        </div>
        <div class="panel-content status-list">
            <?php foreach ($statuses as $group => $variants): ?>
                <div>
                    <h3><?= View::e($group) ?></h3>
                    <div class="badge-row">
                        <?php foreach ($variants as $status): ?>
                            <?php View::render('components/badge', ['status' => $status]); ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<section class="card section-panel" aria-labelledby="states-title">
    <div class="section-heading"><h2 id="states-title">Kondisi Data</h2></div>
    <div class="state-grid">
        <?php View::render('components/data-state', ['state' => 'empty', 'title' => 'Belum ada data', 'message' => 'Catatan akan muncul di sini.']); ?>
        <?php View::render('components/data-state', ['state' => 'loading', 'title' => 'Memuat data', 'message' => 'Contoh indikator pemuatan.']); ?>
        <?php View::render('components/data-state', [
            'state' => 'error', 'title' => 'Gagal memuat data', 'message' => 'Silakan coba lagi.',
            'action' => ['label' => 'Coba lagi', 'variant' => 'secondary', 'icon' => 'rotate-ccw', 'controls' => ['toast' => 'success', 'message' => 'Percobaan ulang demo berhasil.']],
        ]); ?>
    </div>
</section>

<?php
ob_start();
?>
<form id="demo-form" method="dialog">
    <?php View::render('components/field', ['id' => 'dialog-name', 'label' => 'Nama contoh', 'placeholder' => 'Masukkan nama', 'required' => true]); ?>
    <p class="field-error" id="dialog-name-error" hidden>Masukkan nama contoh terlebih dahulu.</p>
</form>
<?php
View::render('components/dialog', [
    'id' => 'demo-dialog', 'title' => 'Modal contoh', 'body' => ob_get_clean(), 'focusBody' => true,
    'action' => ['label' => 'Simpan contoh', 'controls' => ['submit-demo' => '']],
]);
View::render('components/confirmation', [
    'id' => 'demo-confirmation', 'title' => 'Hapus contoh?',
    'message' => 'Aksi ini hanya mendemonstrasikan konfirmasi hapus.',
    'action' => ['label' => 'Hapus contoh', 'controls' => ['confirm-demo' => '']],
]);
