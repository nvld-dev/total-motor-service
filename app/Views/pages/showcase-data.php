<?php
declare(strict_types=1);

return [
    'metrics' => [
        ['label' => 'Total transaksi', 'value' => '8', 'unit' => 'transaksi', 'caption' => 'Catatan demonstrasi', 'icon' => 'receipt-text', 'tone' => 'brand'],
        ['label' => 'Servis dalam proses', 'value' => '3', 'unit' => 'servis', 'caption' => 'Status transaksi · Proses', 'icon' => 'wrench', 'tone' => 'warning'],
        ['label' => 'Pembayaran lunas', 'value' => 'Rp1.130.000', 'caption' => 'Total dari 4 transaksi contoh', 'icon' => 'wallet', 'tone' => 'success'],
    ],
    'columns' => [
        'nota' => ['label' => 'No. Nota', 'strong' => true],
        'layanan' => ['label' => 'Layanan'],
        'total' => ['label' => 'Total', 'numeric' => true],
        'status' => ['label' => 'Status', 'badge' => true],
    ],
    'records' => array_map(
        static fn (array $record): array => array_combine(['nota', 'layanan', 'total', 'status'], $record),
        [
            ['DEMO-008', 'Ganti oli mesin', 'Rp240.000', 'proses'],
            ['DEMO-007', 'Servis rem depan', 'Rp320.000', 'selesai'],
            ['DEMO-006', 'Pemeriksaan AC', 'Rp150.000', 'selesai'],
            ['DEMO-005', 'Spooring', 'Rp220.000', 'batal'],
            ['DEMO-004', 'Ganti filter udara', 'Rp180.000', 'selesai'],
            ['DEMO-003', 'Servis berkala', 'Rp480.000', 'selesai'],
            ['DEMO-002', 'Rotasi ban', 'Rp100.000', 'proses'],
            ['DEMO-001', 'Pemeriksaan mesin', 'Rp190.000', 'proses'],
        ],
    ),
    'buttons' => [
        ['label' => 'Utama', 'controls' => ['open-dialog' => 'demo-dialog']],
        ['label' => 'Sekunder', 'variant' => 'secondary', 'controls' => ['open-dialog' => 'demo-dialog']],
        ['label' => 'Hapus', 'variant' => 'danger', 'controls' => ['open-dialog' => 'demo-confirmation']],
        ['label' => 'Ghost', 'variant' => 'ghost', 'controls' => ['toast' => 'success', 'message' => 'Tombol ghost digunakan.']],
        ['label' => 'Info tombol', 'variant' => 'icon', 'icon' => 'info', 'controls' => ['toast' => 'success', 'message' => 'Tombol ikon digunakan.']],
        ['label' => 'Nonaktif', 'variant' => 'secondary', 'disabled' => true],
        ['label' => 'Memuat', 'busy' => true],
    ],
    'fields' => [
        ['id' => 'sample-name', 'label' => 'Nama contoh', 'placeholder' => 'Masukkan nama', 'required' => true, 'error' => 'Nama wajib diisi.'],
        ['id' => 'sample-date', 'label' => 'Tanggal', 'type' => 'date', 'value' => '2026-12-09'],
        ['id' => 'sample-amount', 'label' => 'Nominal', 'type' => 'currency', 'prefix' => 'Rp', 'value' => '150000'],
        ['id' => 'sample-option', 'label' => 'Jenis layanan', 'type' => 'select', 'options' => ['servis' => 'Servis', 'retail' => 'Retail'], 'value' => 'servis'],
        ['id' => 'sample-note', 'label' => 'Catatan', 'type' => 'textarea', 'placeholder' => 'Tambahkan catatan singkat'],
        ['id' => 'sample-reference', 'label' => 'Referensi nonaktif', 'value' => 'DEMO-001', 'disabled' => true],
    ],
    'statuses' => [
        'Master' => ['aktif', 'nonaktif'],
        'Transaksi' => ['proses', 'selesai', 'batal'],
        'Pembayaran' => ['belum_bayar', 'sebagian', 'lunas'],
        'Persediaan' => ['tersedia', 'menipis', 'habis'],
        'Pengingat' => ['terjadwal', 'mendekati_jadwal', 'jatuh_tempo', 'lewat_jadwal', 'dikonfirmasi_manual'],
    ],
];
