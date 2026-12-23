# Roadmap pengembangan

Urutan ini memecah tahap fondasi pada PRD §9 menjadi beberapa phase. Acuan penerimaan tetap [PRD](PRD.md) dan [DESIGN](DESIGN.md). Selesaikan dan uji phase aktif, catat hasilnya, lalu tinjau bersama pengguna sebelum pindah phase. Status aktual ada di [PROGRESS](PROGRESS.md).

| Phase | Tahap | Kriteria keluar |
|---|---|---|
| 00 | Finalisasi PRD | Baseline kebutuhan dan keputusan bisnis disetujui. Keputusan terbuka dicatat dengan phase penanggung jawab. |
| 01 | Project Setup | Fondasi PHP, struktur modular, batas DocumentRoot, Git dan dokumentasi tersedia. Uji CLI, lint, struktur, dan smoke HTTP di lingkungan yang tersedia dicatat. |
| 02 | Database MySQL | Baseline divalidasi pada MySQL target. Migrasi, koneksi PDO dan fixture dummy diuji pada basis data terisolasi. Temuan D09 dicatat. |
| 03 | Design System & Layout | Token, komponen dan shell reusable sesuai DESIGN. Responsive, light/dark, fokus, dan state utama diuji. |
| 04 | Authentication & Security | Login/logout administrator, sesi, penjagaan rute, dan CSRF lulus uji, termasuk akses tanpa sesi. |
| 05 | Master Data | Pelanggan, kendaraan, sparepart, dan jasa mendukung pengelolaan aman tanpa merusak histori. |
| 06 | Inventory, FIFO & Pricing | Mutasi, batch, FIFO dan riwayat harga lulus uji saldo, HPP, dan konkurensi. |
| 07 | Transaction & POS | Servis/retail, snapshot, diskon, status dan alokasi penggunaan/penyerahan lulus uji konsistensi. |
| 08 | Payment, Refund & Receipt | Pembayaran bertahap, pembatalan, pengembalian/refund, dan preview/cetak nota 58 mm divalidasi. |
| 09 | Service History & Scheduling | Riwayat servis dan aturan perhitungan, supersesi, serta penonaktifan jadwal tervalidasi. |
| 10 | WhatsApp Reminder | H-7 sampai lewat jadwal, preview wa.me, konfirmasi manual, dan histori lulus uji. |
| 11 | Finance & Reports | Pengeluaran, laporan transaksi/persediaan/keuangan, dan angka cutoff historis dapat direkonsiliasi. |
| 12 | Dashboard Integration | Agregasi dashboard sesuai data sumber dan periode. Tautan perhatian operasional berfungsi. |
| 13 | Testing & Bug Fixing | Uji penerimaan dan regresi lintas modul, keamanan, responsive, cetak, dan backup/restore pada lingkungan yang relevan tercatat. |
| 14 | Finalisasi rilis lokal | Operasional lokal di Laragon, cleanup proyek dan regresi akhir v1.0.0. Kesiapan akses, backup, UAT dan perangkat dicatat sesuai target localhost. |
| 15 | Dokumentasi Implementasi KP | Dokumen dan bukti pengujian konsisten dengan implementasi aktual serta membedakan rancangan, data dummy, dan hasil aktual. |

### Phase 12 — Dashboard Integration

| Subphase | Tahap | Kriteria keluar |
|---|---|---|
| 12.1 | Dashboard Engine & Data Integration | API baca-saja, kontrak periode dan cutoff, integrasi sumber, rekonsiliasi grafik, regresi terarah, serta audit baca-saja lulus. |
| 12.2 | Dashboard UI & Data Visualization | Dashboard memakai data API, menyajikan periode dan nilai presisi, serta memenuhi DESIGN pada desktop dan mobile. |
| 12.3 | Integration, Audit & Testing | Tautan dan alur lintas modul terverifikasi, audit akhir serta regresi penuh lulus, dan hasil siap ditinjau. |

### Phase 13 — Testing & Bug Fixing

| Subphase | Tahap | Kriteria keluar |
|---|---|---|
| 13.1 | System-wide Testing & Business Workflow Validation | Skenario operasional end-to-end, matriks black-box, penolakan input, navigasi dan Chrome, register temuan, rekonsiliasi serta audit pengembangan baca-saja terdokumentasi. |
| 13.2 | Security, Reliability & Performance Audit | Verifikasi keamanan mendalam, reliabilitas termasuk backup/restore pada lingkungan relevan, dan pengukuran performa terdokumentasi. Mulai setelah review Phase 13.1. |
| 13.3 | Bug Fixing, Final Regression & UAT | Temuan diprioritaskan dan ditangani, regresi akhir dijalankan, serta hasil UAT dan verifikasi perangkat yang tersedia dicatat. |

### Phase 14 — Finalisasi rilis lokal

| Subphase | Tahap | Kriteria keluar |
|---|---|---|
| 14.1 | Database Cleanup & Local URL Configuration | Backup ketiga skema diverifikasi, simulasi dan skema uji permanen dibersihkan, administrator dan skema dipertahankan, dan akses loopback melalui `http://total-motor-service-2.localhost` lulus smoke serta audit. |
| 14.2 | Source Code & Project Structure Cleanup | Struktur proyek, aset dan dokumen dirapikan. Demo development dihapus, bukti dipindahkan ke arsip privat, dan regresi terarah memverifikasi baseline aplikasi serta checksum operasional. |
| 14.3 | Final Verification & Release v1.0.0 | Regresi akhir memakai skema sementara yang dibersihkan, smoke lokal dan readiness diverifikasi, status UAT serta perangkat dicatat, dan rilis ditinjau pengguna. |
