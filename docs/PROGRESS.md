# Progres proyek

**Pembaruan** 26 Desember 2026 WIB.

| Phase | Status |
|---|---|
| 00–13.3 | Implementasi dan verifikasi teknis tersedia sampai kandidat rilis lokal. Baseline Phase 13.3 mencatat 31/31 suite lulus. [Riwayat lengkap](TESTING.md#arsip-historis) |
| 14.1 — Database Cleanup & Local URL Configuration | Selesai secara teknis pada `30de038`. Backup terverifikasi, database operasional bersih, dan vhost Laragon memakai `http://total-motor-service-2.localhost`. |
| 14.2 — Source Code & Project Structure Cleanup | Selesai secara teknis pada `a4240cb`. Build, smoke, regresi terarah dan audit operasional lulus. [Arsip Phase 14.2](TESTING.md#arsip-historis) |
| 14.3 — Final Verification & Release v1.0.0 | Selesai secara teknis dan disetujui untuk rilis lokal. 31/31 suite, matriks Chrome dan smoke setelah restart lulus. UAT dan perangkat tetap berstatus Belum Diuji. [Laporan Phase 14.3](PHASE-14.3.md) |

## Pemeliharaan setelah rilis v1.0.0

- Navigasi Persediaan memuat Mutasi Stok sebagai tab default dan Batch Persediaan. Judul Ringkasan Stok, empat KPI, serta tombol Stok Masuk dan Stok Keluar tetap tersedia pada kedua tab. [Verifikasi](TESTING.md#navigasi-persediaan)
- Dialog Riwayat Pengingat, Detail Pengingat, dan Preview WhatsApp memakai lebar maksimum 800 px dan susunan satu kolom pada ponsel. Riwayat menempatkan waktu konfirmasi di atas identitas, pesan dan keterangan. [Verifikasi](TESTING.md#dialog-pengingat-dan-keterangan-lokal)
- Koreksi database lokal memperbarui 26 keterangan. Sebanyak 15 transaksi beserta data pendukung tersedia dan audit menghasilkan nol selisih. Backup, manifest dan audit privat tersedia untuk review. [Verifikasi](TESTING.md#dialog-pengingat-dan-keterangan-lokal)

## Phase 14.2

- Rute dan aset Showcase dihapus. Shell memakai tautan modul yang tersedia dan runner fokus membuka halaman operasional. Panduan instalasi dan maintenance disusun di README.
- Bukti fase sebelumnya, tangkapan layar, PDF, log, dump dan patch lokal telah disalin ke arsip privat dengan manifest. Runner, fixture dan matriks verifikasi tetap tersedia. [Prosedur dan arsip](TESTING.md)
- Agenda rilis mencakup 31 suite akhir, UAT bengkel, perangkat fisik, identitas resmi D10 serta tinjauan target lokal. [Checklist kesiapan](RELEASE-READINESS-PHASE-14.md)

## Phase 14.3

- Database operasional tetap bersih dengan satu administrator aktif. Checksum seluruh tabel identik sebelum dan sesudah regresi, dan skema sementara telah dibersihkan.
- Toolkit pemeliharaan dipindahkan ke arsip privat. Build dan smoke setelah pengarsipan lulus. Panduan pemulihan runner dan UAT terisolasi tersedia bersama manifest SHA-256. [Cara pemulihan](TESTING.md#menjalankan-uji-dengan-skema-sementara)
- Nota menampilkan nama Total Motor Service 2 sesuai keputusan pengguna. Alamat lengkap dan WhatsApp resmi masih menunggu konfirmasi.
