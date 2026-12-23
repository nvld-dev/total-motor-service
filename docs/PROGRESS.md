# Progres proyek

**Pembaruan** 24 Desember 2026 (WIB)

| Phase | Status aktual |
|---|---|
| 00 — Finalisasi PRD | Baseline PRD v1.1 disetujui. D09 (validasi database) dan D10 (identitas/praktik bengkel) tercatat terbuka. |
| 01 — Project Setup | Selesai untuk lingkungan lokal dan siap ditinjau. Fondasi dan dokumentasi tersedia, pemeriksaan lokal lulus, dan akses langsung melalui HTTP port 80/443 diblokir. TLS lokal belum dikonfigurasi. |
| 02 — Database MySQL | Selesai untuk cakupan database lokal dan siap ditinjau. Koneksi PDO, migrasi, seeder, DBML, constraint, fixture FIFO, locking dan regresi HTTP lulus. |
| 03 — Design System & Layout | Selesai dan disetujui pengguna setelah perbaikan loading indicator dan alignment header shell. |
| 04 — Authentication & Security | Selesai dan ditinjau pengguna. Pengujian HTTP, MySQL, keamanan, dan Chrome lulus. Pengguna mengonfirmasi akun lokal, login, akses dashboard, dan logout. |
| 05.1 — Data Pelanggan | Implementasi dan pengujian lulus. Siap ditinjau pengguna. |
| 05.2 — Data Kendaraan | Implementasi KF-04 dan bagian kendaraan dari KF-31 selesai dan lulus pengujian. Siap ditinjau pengguna. |
| 05.3 — Data Suku Cadang | Implementasi dan perbaikan UI lulus pengujian. Siap ditinjau kembali. |
| 05.4 — Data Jasa Servis | KF-06 dan bagian jasa dari KF-31 diimplementasikan. Uji HTTP, MySQL dan Chrome lulus. Siap ditinjau pengguna. |
| 05 — Master Data | Keempat modul selesai diimplementasikan dan lulus regresi. Penutupan phase menunggu review pengguna. |
| 06.1 — Inventory & Stock Receiving | Implementasi dan pengujian HTTP, MySQL, konkurensi, rollback, serta Chrome lulus. Siap ditinjau pengguna. |
| 06.2 — Stok keluar dan FIFO | Pengeluaran manual, engine FIFO dan fondasi pengembalian lulus uji HTTP, MySQL, konkurensi, rollback dan Chrome. Siap ditinjau pengguna. |
| 06.3 — Pengelolaan Harga | Daftar harga, pembaruan harga jual, riwayat beli dan jual, serta integrasi Persediaan dan Data Suku Cadang tersedia. Siap ditinjau pengguna. |
| 06.4 — Integrasi dan audit persediaan | Skenario lintas modul, audit baca-saja, kontrak FIFO, konkurensi, rollback, dan regresi lulus. |
| 06 — Inventory, FIFO & Pricing | Kriteria teknis penutupan terpenuhi. Siap ditinjau pengguna sebelum Phase 07. |
| 07.1 — Transaction Engine | Engine, migration 002, dan API internal tersedia. Uji service, HTTP, konkurensi, rollback dan regresi Phase 01–06.4 lulus. Siap ditinjau pengguna. |
| 07.2 — POS Servis | Selesai diimplementasikan. Uji POS, engine, regresi browser, migrasi, smoke HTTP, dan audit baca-saja lulus. Siap ditinjau pengguna. |
| 07.3 — POS Retail | Implementasi dan pengujian otomatis lulus. Siap ditinjau pengguna. |
| 07.4 — Integrasi dan pengujian akhir transaksi | Selesai. Integrasi, audit, rollback, konkurensi, regresi dan Chrome kedua POS lulus. |
| 07 — Transaction & POS | Kriteria teknis penutupan terpenuhi. Siap ditinjau pengguna sebelum Phase 08. |
| 08.1 — Payment Engine | Tunai, transfer, DP, pelunasan, API riwayat dan penyerahan retail anonim tersedia. Siap ditinjau pengguna. |
| 08.2 — Payment UI | Implementasi, Chrome, regresi terarah dan audit baca-saja lulus. Siap ditinjau pengguna. |
| 08.3 — Cancellation & Refund | Implementasi dan regresi terarah lulus. Migration 001–004 terverifikasi pada skema uji dan pengembangan. Finalisasi lokal selesai dan siap ditinjau sebelum Phase 08.4. |
| 08.4 — Receipt & Thermal Printing | Preview, cetak, dan cetak ulang nota 58 mm lulus pengujian terarah, verifikasi skema, dan audit lokal. Siap ditinjau pengguna. |
| 08.5 — Integrasi pembayaran dan pengujian akhir | Integrasi A/B/C, audit, konkurensi, rollback, nota dan regresi Phase 01–08.4 lulus. |
| 08 — Payment, Refund & Receipt | Kriteria teknis penutupan terpenuhi. Siap ditinjau pengguna. |
| 09.1 — Riwayat Servis | Implementasi dan pengujian terarah selesai. Siap ditinjau pengguna. |
| 09.2 — Penjadwalan Servis | Kriteria teknis terpenuhi. Uji kalender, siklus jadwal, konkurensi, rollback, Chrome, regresi terarah, dan audit baca-saja lulus. Siap ditinjau pengguna. |
| 09.3 — Integrasi dan pengujian | Selesai. Skenario A–E, kontrak baca Phase 10, audit fixture, audit pengembangan, matriks Chrome dan regresi menyeluruh lulus. |
| 09 — Riwayat Servis dan Penjadwalan | Selesai dan disetujui, termasuk penyelarasan KPI Clean Compact pada checkpoint `de733a4`. |
| 10.1 — Reminder Engine dan Query Data | Fondasi backend, kontrak JSON baca-saja, uji khusus, lima regresi terarah, dan audit lulus. Siap ditinjau pengguna. |
| 10.2 — Reminder Management UI | Halaman pengingat, akses riwayat dari detail Riwayat Servis, dan pemeriksaan teknis selesai. Siap ditinjau pengguna. |
| 10.3 — Klik WhatsApp dan riwayat konfirmasi | Implementasi, uji integrasi, matriks Chrome, regresi terarah dan audit baca-saja lulus. Siap ditinjau pengguna. |
| 10.4 — Integrasi, audit, dan pengujian | Selesai secara teknis. Integrasi, audit baca-saja, konkurensi, Chrome dan regresi menyeluruh lulus. |
| 10 — Pengingat WhatsApp | Selesai, termasuk penyempurnaan template WhatsApp dan UI Pengingat Servis sampai checkpoint `5b3dd15`. |
| 11.1 — Expense Management | Implementasi Pengeluaran Operasional dan kontrak baca periode selesai pada checkpoint `d52a319`. |
| 11.2 — Financial Reporting Engine | Selesai secara teknis. Kontrak baca enam laporan, detail nota, uji cutoff, presisi dan rekonsiliasi tersedia untuk ditinjau sebelum Phase 11.3. |
| 11.3 — Financial Reports UI | Selesai secara teknis. Delapan tab, browser, regresi terarah, skema dan audit baca-saja lulus. Siap ditinjau pengguna sebelum Phase 11.4. |
| 11.4 — Integrasi, audit finansial, dan pengujian | Phase 11 selesai secara teknis dan siap ditinjau. Integrasi, audit finansial, Chrome, regresi penuh serta checksum pengembangan lulus. |
| 12.1 — Dashboard Engine & Data Integration | Selesai secara teknis. Kontrak API, rekonsiliasi, agregasi grafik, keamanan, regresi terarah, audit pengembangan, dan verifikasi skema lulus. |
| 12.2 — Dashboard UI & Data Visualization | Dashboard D3 Enhanced dan standar KPI global disetujui pengguna sebagai acuan Phase 12.3. |
| 12.3 — Integrasi, audit, dan pengujian Dashboard | Definition of Done Phase 12 terpenuhi. Regresi 28/28, Chrome, audit baca-saja, checksum pengembangan dan skema lulus. Hasil siap ditinjau pengguna. |
| 13.1 — System-wide Testing & Business Workflow Validation | Kriteria teknis selesai dan siap ditinjau. Skenario terpadu A–E, matriks black-box, navigasi Chrome, dan audit pengembangan tersedia. |
| 13.2 — Security, Reliability & Performance Audit | Audit, benchmark, regresi terarah dan restore fixture terverifikasi. Kesiapan target mengikuti keputusan rilis lokal Phase 14.1. |
| 13.3 — Bug Fixing, Final Regression & UAT | Selesai secara teknis. Regresi aplikasi 31/31 lulus. UAT pengguna dan perangkat tetap terbuka. |
| 14.1 — Database Cleanup & Local URL Configuration | Selesai secara teknis dan siap ditinjau. Tiga backup terverifikasi, 136 baris simulasi serta dua skema uji dihapus, dan smoke URL baru lulus. |
| 14.2 — Source Code & Project Structure Cleanup | Menunggu review dan persetujuan pengguna. |
| 14.3 — Final Verification & Release v1.0.0 | Dijadwalkan setelah Phase 14.2. |

## Phase 14.1 — Database Cleanup & Local URL Configuration

- Checkpoint awal `f411b59` bersih. Seluruh checksum operasional sama dengan bukti Phase 13.3. Arsip privat memuat tiga dump, manifest pemulihan dan salinan vhost sebelum perubahan. Ketiga impor ulang lulus dan skema pemulihannya dibersihkan.
- Database `total_motor_service_2` memuat satu administrator aktif. Jumlah baris, PK, pemeriksaan skema, dan audit nol selisih tercatat dalam TESTING. Schema drift dan FK orphan menghasilkan nol temuan.
- Apache melayani `http://total-motor-service-2.localhost` melalui `public/` dari loopback. Login administrator, logout, menu, tema, empty state, dan proteksi akses privat lulus. Screenshot desktop dan mobile tersedia di `storage/phase14-1/`.
- Penutupan Phase 14.1 diajukan untuk review. UAT bengkel, perangkat fisik, D10, dan verifikasi akhir rilis tetap tercatat. [Bukti Phase 14.1](TESTING.md#phase-141--database-cleanup--local-url-configuration) · [Kesiapan lokal](RELEASE-READINESS-PHASE-14.md)

## Phase 13.3 — Bug Fixing, Final Regression & UAT

- Dari `b22002e`, SELECT daftar Transaksi Proses berkurang dari 24/54 menjadi 7/7 pada fixture ringan/besar. Pemuatan detail Pengingat dibatasi ke halaman setelah eligibility dan filter global, dengan p95 service volume besar turun dari 24,423 ke 9,672 ms. p95 HTTP Pengingat volume besar diukur 69,659 → 70,778 ms. [Benchmark dan register](TESTING.md#phase-133--bug-fixing-final-regression--uat)
- Regresi aplikasi 31/31 lulus, termasuk alur A–E, keamanan dan Dashboard D3 Enhanced dengan selisih alignment 0 CSS px pada 100 pengukuran. Edge lulus empat pengulangan alur utama. Build, lint, verifikasi skema dan smoke Laragon lulus. Restore fixture Phase 13.2 serta bukti manifest dan backup diverifikasi ulang secara baca-saja. [Bukti final](TESTING.md#regresi-aplikasi)
- Audit pengembangan mengonfirmasi 13 nota dan 16/16 checksum identik dengan awal Phase 13.3 dan akhir Phase 13.2. Rekonsiliasi, ledger, persediaan FIFO, jadwal, histori pengingat, Dashboard dan Laporan cocok. [Audit database dan pemulihan](TESTING.md#audit-database-backup-dan-pemulihan)
- Formulir berisi 17 skenario UAT dan tujuh pemeriksaan perangkat. UAT pengguna, verifikasi perangkat nyata dan persetujuan belum dijalankan. Phase 14 menunggu review serta persetujuan pengguna. [Panduan UAT](UAT-PHASE-13-3.md) · [Checklist kesiapan rilis](RELEASE-READINESS-PHASE-14.md)

## Phase 13.2 — Security, Reliability & Performance Audit

- Dari `396d4c2`, inventaris dan regresi keamanan mencakup 81 rute internal, 137 pasangan rute/metode dan 61 metode yang memerlukan CSRF. Front controller melarang framing, menyembunyikan header versi PHP, dan membatasi referer. Audit npm melaporkan nol advisori pada paket terkunci.
- Regresi terarah mencakup rollback, konkurensi, lock timeout, deadlock, ulang permintaan, konflik versi, snapshot baca-saja, dan rekonsiliasi. Benchmark mengukur dua volume fixture melalui jalur CLI dan HTTP serta mencatat biaya per baris Transaksi Proses dan pemrosesan kandidat pengingat.
- Dump dummy diimpor ke skema restore khusus. Validasi migration 001–004, 16 tabel, 130 atribut, 24 FK, 24 CHECK, checksum dan rekonsiliasi lulus. Audit pengembangan mempertahankan 13 nota, 16 checksum, backup dan manifest simulasi.
- Hasil menunggu review pengguna. Register Phase 13.2 mencatat gerbang runtime dan HTTPS produksi, keterbatasan tanda terima berbasis sesi, serta tindak lanjut performa. [Bukti dan register temuan](TESTING.md#phase-132--security-reliability--performance-audit) · [Keputusan](DECISIONS.md#phase-132--security-reliability--performance-audit)

## Phase 13.1 — System-wide Testing & Business Workflow Validation

- Dari `9995b27`, satu fixture menghubungkan servis, retail termasuk Rp0, DP/pelunasan, pembatalan/retur/refund, nota, jadwal, simulasi pengingat, stok, harga, pengeluaran, Dashboard dan Laporan. Rekonsiliasi Januari 2024 WIB menghasilkan nol selisih.
- Chrome menelusuri seluruh menu modul pada desktop, tablet dan ponsel, kedua tema, dan kedua posisi sidebar desktop. NAV-01 memperbaiki status aktif tab Baru pada pemilih jenis transaksi. POS-01 memendekkan petunjuk barcode agar utuh pada lebar 390 CSS px.
- Audit baca-saja merekonsiliasi 13 nota termasuk 12 simulasi dalam manifest, memverifikasi baseline 16 tabel dan 16 checksum identik, serta mencocokkan hash backup.
- Bukti untuk BAB IV mencakup matriks fungsional, batas dan negatif, serta pemisahan hasil otomatis, review screenshot, perangkat fisik, dan UAT. Phase 13.2 menunggu review pengguna. [Hasil dan reproduksi](TESTING.md#phase-131--system-wide-testing--business-workflow-validation) · [Matriks black-box](TESTING-PHASE-13-1.md)

## Phase 12.3 — Integrasi, audit, dan pengujian Dashboard

- Dari `432b18b`, Dashboard dan Laporan cocok pada tujuh periode fixture integrasi Phase 11 dan tiga rentang audit pengembangan. Enam Akses Cepat, panel operasional 3/5/3, lima nota terbaru, enam seri grafik dan komposisi lulus verifikasi.
- Chrome memverifikasi tujuh viewport, kedua tema, dan kedua posisi sidebar desktop. Seratus sampel alignment desktop menghasilkan selisih maksimum 0 CSS px. Regresi KPI global memeriksa computed style, posisi nilai, pembungkusan judul, dan nominal presisi.
- Sebanyak 28 suite aplikasi, environment, skema, migrasi, lint, build, dan smoke Laragon lulus. Dashboard Engine memakai 12 SELECT dengan median lokal 36,128 ms untuk bucket harian dan 40,205 ms untuk bucket bulanan. Audit pengembangan menemukan 13 nota dan nol selisih pada pemeriksaan transaksi, persediaan, keuangan, serta pengingat. Checksum 16 tabel identik.
- Perubahan mencakup audit baca-saja, pengujian, dan dokumentasi. Review pengguna menjadi gerbang Phase 13. Data simulasi harus dipisahkan sebelum deployment produksi. [Bukti pengujian](TESTING.md#phase-123--integrasi-audit-dan-pengujian-dashboard) · [Keputusan dan batas teknis](DECISIONS.md#phase-123--integrasi-audit-dan-pengujian-dashboard)

## Phase 12.2 — Dashboard UI & Data Visualization

- Dari checkpoint `d071fb2`, Dashboard menampilkan enam KPI, periode WIB, grafik kinerja keuangan dan arus kas, komposisi Selesai, perhatian, dan lima nota terbaru dari Dashboard Engine. Transaksi Baru, Lihat Semua, nomor nota, dan perhatian menuju rute modul yang sudah tersedia.
- Chrome menguji empat viewport, dua tema, sidebar desktop terbuka/ringkas, dan interaksi sentuh. Skenario data mencakup angka fixture independen, batas periode, presisi sampai Rp10.239.999.999.999.989,77, respons tertunda, retry, dan sesi berakhir. Audit pengembangan mencocokkan relasi simulasi dan checksum 16 tabel.
- Review pengguna menjadi gerbang Phase 12.3. Regresi penuh dan audit integrasi akhir dijadwalkan pada tahap itu. [Panduan Dashboard](../README.md#dashboard-ui-phase-122) · [Keputusan](DECISIONS.md#phase-122--dashboard-ui--data-visualization) · [Bukti pengujian](TESTING.md#phase-122--dashboard-ui--data-visualization)
- Koreksi dari `14c08df` menerapkan pemilih periode empat segmen, rentang tanggal panjang, dan ikon Muat Ulang pada header. Build, lint, dan matriks Chrome terarah lulus. [Desain](DESIGN.md#dashboard) · [Bukti pengujian](TESTING.md#koreksi-pemilih-periode-dashboard)
- Koreksi D3 dari `794936d` menempatkan grafik dan nota di area kerja kiri serta enam Akses Cepat, Perlu Perhatian, dan Komposisi Transaksi di panel kanan. Pada konten sempit, panel tampil lebih dulu dengan CTA dua kolom. Matriks Chrome, navigasi enam CTA dengan keyboard dan klik, serta penutupan ketiga modal lulus. Review D3 menjadi gerbang Phase 12.3. [Desain](DESIGN.md#dashboard) · [Bukti pengujian](TESTING.md#koreksi-dashboard-d3)
- Koreksi dari `1f38684` menampilkan doughnut D3 pada periode dengan total nol melalui cincin netral dan angka 0 di tengah. [Bukti pengujian](TESTING.md#koreksi-doughnut-dashboard-d3)
- Koreksi dari `03cc106` menyelaraskan breakpoint panel D3 dengan shell desktop, menyesuaikan lebar panel kanan, dan membungkus judul KPI antar kata. [Bukti pengujian](TESTING.md#koreksi-layout-responsif-dashboard-d3)
- Koreksi dari `202651d` mempertahankan tabel Transaksi Terbaru saat sidebar desktop dibuka atau ditutup. Kolom kerja sempit menggunakan gulir horizontal lokal. [Bukti pengujian](TESTING.md#koreksi-tabel-transaksi-terbaru-d3)
- Dashboard D3 Enhanced dari `25885e5` menampilkan Servis Proses, Stok Perlu Restok, dan Pengingat Servis dengan batas 3/5/3 serta jumlah keseluruhan. Seratus pengukuran Chrome desktop mencatat selisih tepi bawah maksimum 0 CSS px. Build, lint, Dashboard Engine, matriks Chrome, dan regresi terarah lulus. Audit baca-saja menemukan 13 nota dengan checksum identik pada 16 tabel. Phase 12.3 menunggu persetujuan visual pengguna. [Desain](DESIGN.md#dashboard) · [Bukti pengujian](TESTING.md#dashboard-d3-enhanced)
- Koreksi visual KPI dari `eb2a902` menyelaraskan nilai di bagian bawah kartu secara global dan menyamakan ukuran font keempat KPI moneter Dashboard. [Standar KPI](DESIGN.md#kpi-card--modern-industrial-pro--clean-compact) · [Bukti pengujian](TESTING.md#koreksi-ratakan-bawah-kpi-global)

## Phase 12.1 — Dashboard Engine & Data Integration

- Dari checkpoint `c071d7d`, `GET /api/dashboard` menyediakan enam KPI, ringkasan keuangan dan operasional, data grafik, perhatian, dan lima nota terkini dalam satu snapshot baca-saja. Dashboard dan Laporan memakai sumber serta formula Phase 11 yang sama. Saldo finansial berposisi pada cutoff, sedangkan antrean servis, kondisi stok, pengingat, dan nota terbaru bersifat terkini.
- Pengguna menyetujui bulan berjalan sebagai default, minggu mulai Senin, maksimum 366 hari, serta grafik harian sampai 31 hari dan bulanan untuk rentang yang lebih panjang. Kontrak dan hasil uji siap dipakai pada Phase 12.2 setelah review. Regresi penuh masuk penutupan Phase 12. [Kontrak](../README.md#dashboard-engine-phase-121) · [Keputusan](DECISIONS.md#phase-121--dashboard-engine--data-integration) · [Bukti pengujian](TESTING.md#phase-121--dashboard-engine--data-integration)

## Phase 11.4 — Integrasi, audit finansial, dan pengujian

- Dari checkpoint `db1fcb8`, fixture endpoint bisnis merekonsiliasi omzet Rp1.050.000, HPP Rp300.000, laba bersih sederhana Rp600.000, arus kas bersih Rp400.000, serta 4 unit stok senilai Rp200.000. Pengujian lintas periode mencakup DP, penyelesaian, pelunasan, pengeluaran, batch FIFO, pembatalan dan refund. API, UI dan sumber aktual cocok dengan nilai acuan.
- Audit transaksi menambahkan pemeriksaan tanggal mutasi terhadap siklus transaksi dan integritas sumber pengeluaran. Probe database uji mendeteksi lima anomali dan memulihkan checksum melalui rollback. Audit pengembangan baca-saja menghasilkan nol selisih dan checksum 16 tabel identik. Migration 001–004 tetap sesuai pada kedua skema.
- Sebanyak 26 suite aplikasi serta pemeriksaan environment, migrasi, database, lint, build dan smoke Laragon lulus. Laporan dan Pengeluaran lulus matriks Chrome. Catatan benchmark mencakup jumlah query, indeks yang dipakai dan batas fixture lokal.
- Kontrak `FinancialReportService` siap digunakan lagi untuk KPI keuangan Dashboard. Hitungan khusus Servis Proses, agregasi grafik per bucket, dan data operasional menjadi bahan review Phase 12. Review pengguna menjadi gerbang berikutnya. [Bukti pengujian](TESTING.md#phase-114--integrasi-audit-finansial-dan-pengujian) · [Keputusan dan register teknis](DECISIONS.md#phase-114--integrasi-audit-finansial-dan-pengujian)

## Phase 11.3 — Financial Reports UI

- Dari checkpoint `6d129b9`, halaman `/laporan` terhubung ke satu menu Keuangan pada sidebar desktop dan drawer mobile. Delapan tab memuat ringkasan lintas laporan, daftar nota, persediaan, pendapatan, pengeluaran, arus kas, piutang dan laba rugi sederhana.
- Filter tanggal bersama berlaku langsung saat valid, memakai WIB dan mempertahankan rentang saat berpindah tab. Ringkasan dan rincian dibaca melalui `GET /api/laporan`. Rincian dipaginasi dan daftar nota memakai jenis serta status pada tanggal akhir. Respons usang dibatalkan atau diabaikan.
- KPI dan tabel mempertahankan pecahan historis dan agregat besar. Piutang, transaksi Proses dan kewajiban refund memiliki bagian tersendiri. Tagihan Proses historis yang tidak tersedia memakai tanda em dash dengan tooltip. Nilai stok memakai posisi FIFO pada tanggal akhir dan mutasi ditampilkan menurut aktivitas periode.
- Review pengguna menjadi gerbang sebelum Phase 11.4, yang mencakup regresi menyeluruh dan audit finansial akhir. [Panduan review](../README.md#laporan-phase-113) · [Keputusan](DECISIONS.md#phase-113--financial-reports-ui) · [Bukti uji](TESTING.md#phase-113--financial-reports-ui)

## Phase 11.2 — Financial Reporting Engine

- Dari checkpoint `d52a319`, tersedia enam laporan keuangan dan persediaan serta daftar transaksi pendukung. Reports UI dan Dashboard dapat menggunakan service PHP atau `GET /api/laporan` dengan periode eksplisit dan detail berhalaman.
- Laporan memakai tanggal kejadian WIB dan menghitung posisi dari ledger pembayaran serta histori alokasi FIFO sampai cutoff. Pembayaran atas transaksi Proses tersedia pada cutoff historis. Histori perubahan tagihan Proses belum tersedia pada baseline.
- Uji engine, lint, skema, keamanan rute, commit bersamaan, presisi, audit baca-saja, dan regresi modul sumber lulus. Audit pengembangan merekonsiliasi pendapatan dan penerimaan Rp1.500.000 pada transaksi simulasi dan memverifikasi checksum 16 tabel.
- Phase 11.2 menyerahkan keputusan periode bawaan UI ke Phase 11.3. [Kontrak](../README.md#financial-reporting-engine-phase-112) · [Formula dan keterbatasan](DECISIONS.md#phase-112--financial-reporting-engine) · [Bukti uji](TESTING.md#phase-112--financial-reporting-engine)

## Phase 11.1 — Expense Management

- Dari checkpoint `5b3dd15`, halaman Pengeluaran tersedia di menu Keuangan. Administrator aktif dapat menambah dan mengedit biaya, mencari, menyaring, dan berpindah halaman. Tiga KPI menunjukkan total sepanjang waktu, total bulan berjalan WIB, dan jumlah catatan.
- Simpan nominal baru dalam rupiah bulat dengan half-up. Edit mempertahankan nominal historis yang sama hingga dua desimal, waktu pada tanggal yang sama, dan ID administrator pencatat awal. Kunci sesi dan versi rekaman menangani submit berulang dan perubahan bersamaan.
- Query periode membaca total dan pengelompokan dari `pengeluaran` untuk integrasi laporan. Skema pengembangan diaudit baca-saja dan data simulasi tetap tersedia. [Keputusan](DECISIONS.md#phase-111--expense-management) · [Bukti pengujian](TESTING.md#phase-111--expense-management) · [Review manual](../README.md#pengeluaran-operasional-phase-111)

## Penyelarasan ikon Aksi Pengingat Servis

- Dari checkpoint `ff79055`, pemicu dropdown memakai Lucide Ellipsis horizontal yang sama dengan Data Kendaraan. Tabel dan kartu menggunakan pemicu yang sama dari komponen bersama. [Bukti pengujian](TESTING.md#penyelarasan-ikon-aksi-pengingat-servis)

## Dropdown aksi Pengingat Servis

- Dari checkpoint `c77c598`, tabel dan kartu memakai dropdown aksi bersama dengan ikon titik tiga vertikal. Menu mengurutkan Preview WhatsApp, Lihat Detail, lalu Riwayat Pengingat. Handler dan modal tetap memakai alur pengingat yang sudah ada. [Bukti pengujian](TESTING.md#dropdown-aksi-pengingat-servis)

## Penyempurnaan template Pengingat Servis

- Dari checkpoint `c38ec15`, pesan WhatsApp menambahkan merek dan model kendaraan terkini di depan nomor polisi. Format berlaku pada ketiga kategori pengingat. Preview baru memakai template terbaru, sementara isi riwayat tetap berasal dari snapshot tersimpan. [Keputusan](DECISIONS.md#penyempurnaan-template-pengingat-servis) · [Pengujian](TESTING.md#penyempurnaan-template-pengingat-servis)

## Penutupan Phase 10.4

- Dari checkpoint `a90defd`, alur pelanggan, kendaraan, penerimaan, servis, pembayaran, FIFO dan jadwal diverifikasi sampai preview WhatsApp terintersep dan konfirmasi tersimpan. Konfirmasi mempertahankan checksum jadwal, transaksi, stok, alokasi, HPP dan pembayaran. Histori tetap terbaca dari Riwayat Servis setelah edit master, supersesi, penonaktifan dan transfer.
- Audit baca-saja diperluas untuk memeriksa snapshot dan hubungan riwayat dengan hasil idempotensi. Probe positif dan negatif lulus. Kedua skema sesuai migration 001–004 dengan 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK. Snapshot pengembangan dan skema uji yang telah dibersihkan melaporkan nol selisih.
- Validasi keterangan browser memakai hitungan karakter Unicode agar selaras dengan batas server. Kelayakan H-7 hingga terlewat, preview 30 menit, pembatalan, konfirmasi manual, pengiriman ulang, konkurensi, rollback, replay dan pemulihan lintas sesi lulus. Matriks Chrome empat viewport dan dua tema, seluruh regresi, lint, build serta smoke HTTP lulus. [Hasil dan perintah pengujian](TESTING.md#phase-104--integrasi-audit-dan-pengujian)
- Seluruh deliverable teknis Phase 10 siap direview. Kontrak bisnis untuk Phase 11 sudah tersedia. Verifikasi fisik dan aksesibilitas, browser lain, Click to Chat nyata, skala query kandidat dan pekerjaan sebelum produksi tercatat dalam register. [Panduan review](../README.md#review-integrasi-phase-104) · [Keputusan dan register teknis](DECISIONS.md#phase-104--integrasi-audit-dan-pengujian)

## Perubahan Phase 10.3

- Checkpoint awal `e5ea968`. Tombol WhatsApp pada daftar dan detail membuka preview dari data server. Tab menuju `wa.me` setelah klik administrator dan validasi konteks terkini. Template PRD yang disetujui dipakai untuk semua klasifikasi.
- Konfirmasi manual menyimpan snapshot nomor, pesan, admin, waktu WIB dan keterangan opsional. Riwayat serta konfirmasi terakhir diperbarui dengan pencarian, filter dan halaman yang masih valid. Konfirmasi dengan konteks usang ditolak. Pesan yang sudah dikirim tetap ada di WhatsApp.
- Idempotensi memakai transaksi servis asal serta operasi `pengingat.konfirmasi`. Konkurensi, rollback, respons hilang, replay lintas sesi, dan perlindungan terhadap perubahan master teruji. Migration 001–004 dan register technical debt tetap menjadi acuan. Verifikasi Click to Chat pada perangkat fisik menunggu nomor uji yang diizinkan. [Panduan review](../README.md#whatsapp-dan-konfirmasi-manual-phase-103) · [Keputusan](DECISIONS.md#phase-103--whatsapp-dan-riwayat-konfirmasi) · [Bukti uji](TESTING.md#phase-103--whatsapp-dan-riwayat-konfirmasi)

## Perubahan Phase 10.2

- Checkpoint awal `579b085`. Sidebar, navigasi bawah, dan drawer mengarah ke `/pengingat-servis`. Halaman memakai tiga KPI global, pencarian privat dan filter instan, paginasi dari server, daftar desktop, kartu tablet dan ponsel, serta dialog detail dan riwayat. Detail memuat kondisi aktual dan daftar diperbarui setelah dialog mendeteksi jadwal yang sudah tidak memenuhi syarat.
- Riwayat mengikuti snapshot catatan, termasuk jadwal yang telah keluar dari daftar kandidat. Detail Riwayat Servis menyediakan tautan langsung ke riwayat jadwal asal. [Panduan review](../README.md#pengingat-servis-phase-102) · [Keputusan](DECISIONS.md#phase-102--reminder-management-ui)
- Browser Chrome lulus pada empat viewport dalam dua tema, dengan sidebar desktop terbuka dan ringkas. Reminder Engine, regresi terarah, build, lint, smoke HTTP, dan verifikasi skema lulus. Audit baca-saja menemukan nol selisih. Register technical debt tetap berlaku. [Bukti pengujian](TESTING.md#phase-102--reminder-management-ui) · [Register](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Perubahan Phase 10.1

- Checkpoint `de733a4` menjadi baseline. Kontrak JSON menyediakan KPI global, daftar eligible dengan pencarian dan filter, detail dan riwayat. Urutan tanggal target paling awal lalu ID jadwal terkecil mengikuti persetujuan pengguna. Konteks preview dan validasi per jadwal tersedia untuk integrasi berikutnya. [Kontrak API](../README.md#reminder-engine-phase-101)
- Eligibility menggunakan Service Scheduling. Pembacaan riwayat mempertahankan snapshot nomor tujuan dan pesan setelah perubahan master atau jadwal. Pengujian batas kalender WIB, siklus jadwal, akses HTTP, checksum dan konsistensi snapshot lintas koneksi lulus. [Bukti pengujian](TESTING.md#phase-101--reminder-engine-dan-query-data)
- Verifikasi kedua skema lulus pada migration 001–004 dengan 16 tabel, 130 atribut, 24 FK dan 24 CHECK aktif. Audit pengembangan baca-saja menemukan nol selisih, nol jadwal dan nol catatan pengingat. Register technical debt tetap tercatat. [Audit dan keputusan](DECISIONS.md#phase-101--reminder-engine-dan-query-data) · [Register Phase 08](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Penutupan Phase 09.3

- Mulai dari `5aba896`. Integrasi mencakup siklus servis, pelunasan, penggantian jadwal, transfer pemilik, pembatalan, retail, servis Rp0 dan preservasi snapshot. Replay, konflik interval, konkurensi dan rollback completion maupun transfer terverifikasi.
- Audit baca-saja memeriksa sumber, interval, tanggal jadwal dan tanda terima completion. Probe dummy mendeteksi anomali yang ditanam dan skema uji kembali bersih. Audit pengembangan menemukan nol selisih pada migration 001–004 dengan 16 tabel, 130 atribut, 24 FK dan 24 CHECK. [Keputusan integritas](DECISIONS.md#phase-093--integrasi-dan-pengujian)
- Judul daftar Persediaan diperbaiki setelah label KPI ditemukan menimpanya. Fixture browser dropdown menyediakan ruang gulir untuk layout ringkas. Putaran ulang Pelanggan, Kendaraan dan Persediaan serta regresi modul lain lulus. [Bukti pengujian](TESTING.md#phase-093--integrasi-dan-pengujian)
- Phase 09 siap direview tanpa blocker kritis. Verifikasi scanner, printer thermal, perangkat mobile dan pembaca layar, kebijakan kasus nominal pecahan dan koreksi khusus, identitas D10, backup/restore serta kesiapan deployment tetap tercatat. [Review manual](../README.md#review-integrasi-phase-093) · [Register keterbatasan](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Perubahan Phase 09.2

- Dari checkpoint `914efa9`, tambahkan interval opsional pada penyelesaian servis. Server menghitung target dalam bulan kalender WIB dan menyimpan jadwal bersama completion, perubahan FIFO dan hasil idempotensi. Jadwal berinterval baru menggantikan jadwal aktif sebelumnya. Penyelesaian tanpa interval mempertahankannya.
- Detail transaksi dan riwayat menampilkan jadwal berdasarkan transaksi asal. Transfer pemilik menonaktifkan jadwal aktif secara atomik, mempertahankan snapshot transaksi, dan memakai kunci kendaraan yang sama dengan penjadwalan. [Keputusan dan urutan kunci](DECISIONS.md#phase-092--penjadwalan-servis)
- Pengujian terarah lulus pada skema uji, termasuk delapan kombinasi viewport/tema. Audit baca-saja pada pengembangan mencatat dua transaksi servis dan nol jadwal, dengan nol selisih. [Bukti pengujian](TESTING.md#phase-092--penjadwalan-servis)
- Kontrak baca Phase 10 memeriksa tanggal, kecocokan pemilik, status aktif dan nomor WhatsApp sah. Skema pada migration 001–004 berisi 16 tabel, 130 atribut, 24 FK dan 24 CHECK. Register technical debt Phase 08 tetap berlaku. Kelanjutan pekerjaan menunggu review pengguna. [Uji dan audit](TESTING.md#phase-092--penjadwalan-servis) · [Register Phase 08](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Penyempurnaan KPI Card Modern Industrial Pro — Clean Compact

- Dari checkpoint `1c3426e`, komponen KPI bersama menempatkan titik semantik di samping judul, menampilkan angka utama, dan menggunakan ikon Lucide sebagai pemicu tooltip informasi. Semua pemanggil memakai tampilan baru dengan definisi metrik yang sama. [Standar desain](DESIGN.md#kpi-card--modern-industrial-pro--clean-compact)
- Cakupan meliputi Pelanggan, Kendaraan, Suku Cadang, Jasa Servis, Mutasi Stok dan Batch Persediaan, Pengelolaan Harga, Transaksi, Riwayat Servis, dan `/dev/ui`. Penyempurnaan ini merupakan checkpoint UI setelah Phase 09.2. [Hasil pengujian](TESTING.md#kpi-card-modern-industrial-pro--clean-compact)

## Redesign KPI Card Modern Industrial Pro Compact

- Dari checkpoint `6b2ac9e`, terapkan komponen KPI bersama pada Pelanggan, Kendaraan, Suku Cadang, Jasa Servis, Persediaan (Mutasi Stok dan Batch Persediaan), Pengelolaan Harga, Transaksi, Riwayat Servis, dan contoh komponen `/dev/ui`.
- Seluruh kartu metrik memakai label uppercase, ikon monokrom, nilai tabular, satuan sesuai data, dan indikator pada deskripsi. Definisi, nilai, periode, query, logika bisnis, dan kontrak API tetap mengikuti acuan masing-masing modul. Dashboard operasional dijadwalkan pada Phase 12. Phase 09.2 tetap menunggu review Phase 09.1. [Standar desain](DESIGN.md#kpi-card--modern-industrial-pro-compact)
- Build, lint, 80 kombinasi halaman/viewport/tema di Chrome, dan regresi delapan modul lulus. Kartu desktop sejajar satu baris dengan sidebar terbuka dan tinggi 111–119 px. Redesign siap ditinjau. [Hasil pengujian](TESTING.md#kpi-card-modern-industrial-pro-compact)

## Perubahan Phase 09.1

- Mulai dari `bb80ae1`. Cakupan KF-21 meliputi daftar dan detail servis selesai, tiga KPI aktual, pencarian snapshot, filter tanggal selesai dan kendaraan, paginasi 10 hasil, serta akses baca-saja ke transaksi dan preview nota. Filter bar memakai standar halaman Transaksi. [Panduan review](../README.md#riwayat-servis-phase-091)
- Histori tetap terhubung ke ID kendaraan setelah perubahan nomor polisi, transfer dan penonaktifan. Pembayaran terkini mengikuti ledger. Skema MySQL tetap pada migration 001–004 dengan 16 tabel, 130 atribut, 24 FK dan 24 CHECK. [Arsitektur dan kontrak Phase 09.2](DECISIONS.md#phase-091--riwayat-servis)
- Pengujian HTTP, MySQL, Chrome dan regresi terarah dicatat bersama audit database pengembangan baca-saja. Penjadwalan dan pengingat tetap pada scope phase berikutnya. Register technical debt Phase 08 tetap berlaku. [Bukti pengujian](TESTING.md#phase-091--riwayat-servis) · [Register Phase 08](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Penyelarasan tombol Detail Transaksi

- Dari checkpoint `5e94fd1`, pindahkan tombol pemakaian, penyelesaian, dan pembatalan ke kanan header Informasi Transaksi serta tombol pencatatan pembayaran ke kanan header Ringkasan Pembayaran. Informasi dan riwayat pembayaran mengikuti header. [Hasil pengujian](TESTING.md#penyelarasan-tombol-detail-transaksi)

## Pemilih jenis item POS Servis

- Dari checkpoint `ac8866f`, POS Servis Baru dan Edit Servis memakai dua pilihan radio horizontal untuk Jasa dan Suku Cadang. Perpindahan jenis memakai reset pencarian yang sudah ada untuk membatalkan permintaan lama dan membersihkan hasil, dengan isi keranjang tetap tersedia. [Hasil pengujian](TESTING.md#pemilih-jenis-item-pos-servis)

## Penyelarasan tampilan nomor polisi

- Dari checkpoint `458281e`, daftar dan detail Transaksi, Edit Servis, Riwayat Servis, serta nota memakai `View::plate()`. Selector POS Servis menerima label yang sudah diformat dari server. Pembacaan snapshot dan pencarian tetap memakai sumber yang sama. [Standar desain](DESIGN.md#format-tampilan-nomor-polisi)

## Perbaikan filter daftar Transaksi

- Pada viewport di atas 1.100 px, tempatkan enam kontrol `/transaksi` dan Reset Filter dalam satu baris, dengan label sejajar dan jarak antarkolom 6 px. Tablet memakai tiga kolom. Pada mobile, pencarian dan status pembayaran memakai lebar penuh. [Hasil pengujian](TESTING.md#perbaikan-filter-daftar-transaksi)

## Perubahan Phase 08.5

- Checkpoint awal `61a58d9`. Cakupan meliputi integrasi servis, retail, pembatalan, refund dan nota, serta regresi Phase 01–08.4. Perubahan kode aplikasi terbatas pada pemeriksaan audit ledger baca-saja. Skema terverifikasi terhadap migration 001–004 dengan 16 tabel, 130 atribut, 24 FK dan 24 CHECK.
- Audit kini mendeteksi pembayaran reguler di atas total meski refund menurunkan nilai neto, refund pada transaksi selain Batal, data uang tunai/kembalian yang tidak konsisten, tanggal ledger sebelum transaksi, dan status pembayaran Batal yang tidak sesuai dana sebelum pembatalan. [Perintah dan bukti uji](TESTING.md#phase-085--integrasi-pembayaran-dan-pengujian-akhir)
- Verifikasi mencakup tiga skenario fixture, pemulihan lintas sesi, enam pasangan race, rollback, matriks browser 4×2 dan enam PDF nota 58 mm. Audit pengembangan baca-saja menemukan nol selisih, dengan 25 unit stok senilai Rp650.000. Audit akhir skema uji mengonfirmasi pembersihan fixture.
- Fitur riwayat servis dan penjadwalan Phase 09 serta laporan Phase 11 mengikuti kontrak yang dicatat untuk review. Batas koreksi tagihan dan saldo pecahan, verifikasi alat dan aksesibilitas, identitas bengkel, serta pemulihan backup tetap tercatat. [Kontrak dan keterbatasan](DECISIONS.md#phase-085--integrasi-pembayaran-dan-pengujian-akhir)

## Perubahan Phase 08.4

- Mulai dari `a3f048d`. KF-20 dan skenario penerimaan U29 mencakup preview sebelum cetak, nota servis/retail, saldo tagihan, status transaksi, serta penyajian refund. Action **Cetak Nota** tersedia pada daftar dan detail transaksi Selesai atau Batal.
- Preview membaca snapshot item, identitas, tagihan dan ledger aktual melalui transaksi baca-saja. Harga nota historis tetap bersumber dari snapshot setelah perubahan harga master. Setelah pembayaran atau refund tambahan, preview yang dibuka kembali menampilkan saldo terbaru dengan nomor nota yang sama. [Keputusan Phase 08.4](DECISIONS.md#phase-084--receipt-dan-thermal-printing)
- Stylesheet khusus mencetak area 48 mm untuk kertas 58 mm. Bukti PDF dan Chrome emulasi tersimpan di `storage/ui-testing/phase08-4/`. Sebelum deployment, verifikasi alamat dan WhatsApp resmi (D10), printer thermal 58 mm fisik, serta pemulihan backup pada lingkungan terisolasi. [Panduan review](../README.md#preview-dan-cetak-nota-phase-084) · [Bukti pengujian](TESTING.md#phase-084--receipt-dan-thermal-printing)

## Perubahan Phase 08.3

- Mulai dari `5c49192`. Daftar dan detail menampilkan aksi pembatalan berdasarkan kelayakan server. Administrator memilih retur per alokasi asal dan meninjau HPP neto serta kesepakatan. Status Batal mempertahankan data historis dan memisahkan penyimpanan kesepakatan dari setiap realisasi refund. [Panduan review manual](../README.md#pembatalan-refund-dan-koreksi-phase-083)
- Refund memakai metode tunai/transfer dengan konfirmasi, riwayat baca-saja, perhitungan dana ditahan, kewajiban, dan kas bersih. Pembatalan dan refund memakai transaksi tulis serta tanda terima persisten terpisah. Koreksi fisik dan tagihan sesuai D12/D16 memakai alokasi FIFO, harga snapshot, alasan dan riwayat perubahan.
- Migration 004 dan DBML mendukung retail anonim Batal dengan pembayaran Belum Bayar atau Sebagian. Pada finalisasi dari checkpoint `cf483e0`, skema pengembangan dicadangkan sebelum runner memperbarui satu CHECK. Seluruh checksum data bisnis identik dan verifikasi skema, audit baca-saja, serta smoke HTTP lulus. Saldo refund pecahan di bawah Rp1 dipertahankan. Retur fisik ke neto nol tetap menyimpan detail dan tagihan. [Keputusan dan dampak Phase 11](DECISIONS.md#phase-083--pembatalan-refund-dan-koreksi) · [Hasil verifikasi](TESTING.md#finalisasi-migration-004-di-pengembangan)

| Cakupan | File baru | File yang diubah |
|---|---|---|
| Service dan API | `CancellationService.php`, `RefundService.php` | `TransactionService.php`, `PaymentService.php`, `TransactionController.php`, `routes/web.php` |
| Data dan audit | `004_anonymous_retail_cancellation.sql` | `schema.dbml`, `TransactionRepository.php`, `PaymentRepository.php`, `IdempotencyRepository.php`, `TransactionAuditRepository.php` |
| UI transaksi | `transaction-adjustment-dialog.php`, `transaction-adjustment.js` | `transaction-recovery.php`, `transaction-actions.php`, `transaction-detail.php`, `transaction-payment-summary.php`, `transaction-money.js`, `transaction-operation.js`, `transaction-payment.js`, `transactions.js`, sumber dan hasil build `app.css`, `package.json` |
| Uji | `cancellations.mjs`, `cancellation-fixture.php`, `cancellation-ui-browser.mjs` | `authentication.mjs`, `migrations.php`, `service-pos-browser.mjs`, `transaction-fixture.php`, `transactions.mjs` |
| Dokumentasi | — | `README.md`, `DATABASE.md`, `DECISIONS.md`, `PROGRESS.md`, `TESTING.md` |

## Perubahan Phase 08.2

- Checkpoint awal `361841d`. Menu aksi daftar dan detail memakai kelayakan Payment Engine. Modal menampilkan saldo, DP, Bayar Lunas, serta perkiraan kembalian dan status. Detail memuat riwayat baca-saja dengan waktu WIB dan membedakan refund yang sudah tercatat. [Alur pembayaran dan review manual](../README.md#payment-ui-phase-082)
- Konflik saldo mempertahankan isian dan meminta peninjauan ulang. Setelah timeout atau sesi berakhir, administrator dapat memeriksa hasil dan mencoba lagi dengan kunci yang sama. Setelah commit terkonfirmasi, saldo terbaru diambil dan detail dimuat ulang untuk menyegarkan status, riwayat, edit dan aksi penyerahan.
- Browser memverifikasi DP, pelunasan, kembalian, pemulihan dan konfirmasi penyerahan terpisah pada fixture uji. Audit baca-saja lokal menghasilkan nol selisih. Baseline terverifikasi pada 16 tabel, 130 atribut dan 24 FK. [Bukti dan batas pengujian](TESTING.md#phase-082--payment-ui)
- Penanganan saldo historis di bawah Rp1 tetap menunggu keputusan. Pembatalan, refund baru, koreksi tagihan, dan pengembalian stok berada pada Phase 08.3. Preview dan cetak nota berada pada phase lanjutan.

## Perubahan Phase 08.1

- Checkpoint awal `15b74e0`. Pembayaran dan status disimpan dalam satu commit dengan tanda terima idempotensi. Sesi administrator mengikat operasi. Server menghitung nominal, uang diterima dan kembalian dengan pembulatan half-up. Pembayaran pertama mengunci edit bebas tanpa mengubah nilai, status transaksi, stok, atau HPP. [Kontrak API](../README.md#payment-engine-phase-081)
- Retail anonim Rp240.000 menerima DP dan pelunasan, lalu mengalokasikan FIFO saat barang diserahkan. Retail anonim Rp0 dapat diserahkan dengan konfirmasi eksplisit tanpa baris pembayaran. Migration 003 yang disetujui mengizinkan status Sebagian untuk retail anonim Proses. Skema uji dan lokal terverifikasi pada 16 tabel, 130 atribut dan 24 FK. Checksum data 15 tabel bisnis lokal identik setelah migrasi dan audit baca-saja melaporkan nol selisih. [Keputusan PRD v1.3](DECISIONS.md#phase-081--payment-engine)
- Payment UI menjadi cakupan Phase 08.2. Pembatalan, refund, pengembalian dan koreksi tagihan menunggu Phase 08.3. Sisa historis pecahan kurang dari Rp1 dipertahankan dan belum dapat dilunasi dalam aturan pembulatan yang berlaku. [Hasil pengujian dan batas verifikasi](TESTING.md#phase-081--payment-engine)

## Perubahan Phase 07.4

- Checkpoint awal `87fc485`. Satu fixture HTTP mengalir dari stok awal dan pembelian melalui pemakaian serta penyelesaian servis, perubahan harga, lalu penyerahan retail pada batch yang sama. Kedua transaksi selesai dengan status Belum Bayar. Total transaksi Rp460.000, HPP FIFO Rp280.000 dan persediaan akhir 2 unit senilai Rp120.000. Pembelian mencatat kas keluar Rp300.000. Fixture menghasilkan nol kas masuk, baris pembayaran, dan jadwal servis.
- Audit lokal dijalankan baca-saja. Skema berisi 15 tabel bisnis dan satu tabel teknis, 130 atribut dan 24 FK. Database pengembangan belum memiliki transaksi pada saat audit. Persediaan 25 unit senilai Rp650.000 cocok dengan batch. Penyimpangan yang disengaja pada fixture terdeteksi dan di-rollback.
- Perbaikan pemulihan stok menampilkan penolakan pada dialog yang sebelumnya tertutup karena respons terputus. Operator melihat kembali jumlah semula dan perlu mencentang konfirmasi untuk pengajuan baru. Browser menguji `Periksa Hasil`, reload, login ulang, retry dengan kunci sama dan pemeriksaan nota lewat tab baru saat kunci asal tidak tersedia.
- Regresi Phase 01–07.3 lulus. Chrome memeriksa POS Servis dan Retail pada empat viewport dengan dua tema untuk masing-masing POS. Scanner fisik, perangkat fisik dan pembaca layar belum diuji.
- Kontrak pembayaran, pembatalan, pengembalian, refund, dan nota 58 mm ditinjau untuk Phase 08. Keputusan yang menunggu persetujuan dicatat di [DECISIONS](DECISIONS.md#phase-074--audit-dan-kesiapan-phase-08). Angka rekonsiliasi berasal dari fixture uji. [Hasil dan batas pengujian](TESTING.md#phase-074--integrasi-dan-audit-transaksi)

| Bagian | File baru | File diubah |
|---|---|---|
| Audit | `app/Repositories/TransactionAuditRepository.php`, `database/audit-transactions.php` | — |
| Pemulihan UI | — | `public/assets/js/transactions.js` |
| Uji | — | `tests/transaction-fixture.php`, `tests/transactions.mjs`, `tests/service-pos-browser.mjs` |
| Dokumentasi | — | `README.md`, `docs/PROGRESS.md`, `docs/TESTING.md`, `docs/DECISIONS.md` |

## Perubahan Phase 07.3

Checkpoint awal `5852f87`. Tombol Transaksi Baru pada daftar, hasil kosong dan navigasi bawah membuka pilihan Servis atau Retail. POS Retail menggunakan form, selector, keranjang, perhitungan uang, pemulihan operasi dan detail bersama POS Servis. Scanner HID dan input manual menggunakan kode SKU exact. Daftar serta detail retail menampilkan pelanggan opsional, snapshot harga, status pembayaran dan kuantitas yang diserahkan.

Penyimpanan Proses mempertahankan persediaan. Konfirmasi penyerahan membukukan sisa barang, HPP FIFO dan penyelesaian secara atomik. Persiapan review 07.4 mencakup kontrak API, fixture dan bukti pengujian kedua jenis POS. Keputusan penyerahan anonim Rp0 dan integrasi pembayaran mengikuti Phase 08. [Panduan POS](../README.md#pos-retail-phase-073) · [Keputusan](DECISIONS.md#phase-073--pos-retail) · [Pengujian](TESTING.md#phase-073--pos-retail)

| Bagian | File baru | File diubah |
|---|---|---|
| Route dan PHP | — | `routes/web.php`, `app/Controllers/TransactionPageController.php`, `app/Models/Sparepart.php`, `app/Repositories/SparepartRepository.php`, `app/Services/SparepartService.php`, `TransactionOptionsService.php`, `TransactionService.php` |
| Template | `app/Views/pages/transaction-types.php` | `app/Views/components/badge.php`, `customer-selector.php`, `app/Views/layouts/application.php`, `app/Views/pages/transaction-actions.php`, `transaction-detail.php`, `transaction-pos.php`, `transaction-stock-dialog.php`, `transactions-data.php`, `transactions.php` |
| Aset | — | `frontend/app.css`, `public/assets/css/app.css`, `public/assets/js/transaction-operation.js`, `transaction-pos.js`, `transactions.js` |
| Tes | `tests/retail-pos-browser.mjs` | `tests/authentication.mjs`, `service-pos-browser.mjs`, `transaction-cases.php`, `transaction-fixture.php`, `transactions.mjs` |
| Dokumentasi | — | `README.md`, `docs/PROGRESS.md`, `docs/TESTING.md`, `docs/DECISIONS.md` |

## Perubahan Phase 07.2

- Mulai dari checkpoint `f7cea10`. Daftar Transaksi membaca servis dan retail aktual. Daftar memakai KPI WIB, pencarian, filter langsung, 10 hasil per halaman, action dropdown, dan kartu pada viewport sempit.
- POS Servis memakai selector pelanggan aktif dan kendaraan aktif sesuai pemilik. Cart menampilkan jasa dan suku cadang, kuantitas, harga snapshot, diskon nominal/persen, dan total. Penyimpanan Proses mengarahkan administrator ke detail. Konflik harga meminta persetujuan sebelum ringkasan diperbarui.
- Detail menampilkan status transaksi dan pembayaran, snapshot identitas, item, riwayat alokasi FIFO, dan HPP aktual. Edit memakai form POS yang sama dan dikunci setelah alokasi atau pembayaran. Penyelesaian merekam jumlah aktual terakhir yang dikonfirmasi dan mempertahankan status pembayaran yang sah.
- Retry persisten memakai kunci per administrator dan operasi. Tab dapat memeriksa tanda terima dan mengulang permintaan setelah reload atau login ulang. Server memeriksa hasil atomik sebelum mengizinkan kunci yang ditolak ditutup. [Keputusan teknis](DECISIONS.md#phase-072--pos-servis) · [Hasil uji](TESTING.md#phase-072--pos-servis) · [Panduan penggunaan](../README.md#pos-servis-phase-072)
- Chrome lulus pada empat viewport dan kedua tema. Audit lokal mengonfirmasi 16 tabel, 130 atribut dan 24 FK, serta nol selisih persediaan. Jumlah baris seluruh tabel uji kembali ke kondisi awal setelah pembersihan fixture POS.

| Bagian | File baru | File diubah |
|---|---|---|
| PHP | `app/Controllers/TransactionPageController.php`, `app/Services/TransactionOptionsService.php` | `app/Controllers/TransactionController.php`, `app/Repositories/IdempotencyRepository.php`, `app/Repositories/TransactionRepository.php`, `app/Repositories/VehicleRepository.php`, `app/Services/PersistentIdempotencyService.php`, `app/Services/TransactionService.php`, `public/index.php`, `routes/web.php` |
| Template | `app/Views/components/transaction-recovery.php`, `app/Views/pages/transactions.php`, `app/Views/pages/transactions-data.php`, `app/Views/pages/transaction-actions.php`, `app/Views/pages/transaction-detail.php`, `app/Views/pages/transaction-pos.php`, `app/Views/pages/transaction-stock-dialog.php` | `app/Views/components/customer-selector.php`, `app/Views/components/searchable-selector.php`, `app/Views/layouts/application.php`, `app/Views/partials/mobile-navigation.php` |
| Frontend | `public/assets/js/transaction-money.js`, `public/assets/js/transaction-operation.js`, `public/assets/js/transaction-pos.js`, `public/assets/js/transactions.js` | `frontend/app.css`, `frontend/build-assets.mjs`, `package.json`, `public/assets/css/app.css`, `public/assets/icons/lucide.svg`, `public/assets/js/customer-selector.js`, `public/assets/js/master-data.js`, `public/assets/js/overlays.js`, `public/assets/js/searchable-selector.js` |
| Tes dan dokumentasi | `tests/service-pos-browser.mjs` | `tests/authentication.mjs`, `tests/transaction-fixture.php`, `tests/transactions.mjs`, `README.md`, `docs/DECISIONS.md`, `docs/PROGRESS.md`, `docs/TESTING.md` |

## Perubahan Phase 07.1

- Memulai dari checkpoint `2a403ec`. Menambahkan penyimpanan transaksi servis/retail Proses, nomor nota berbasis ID, snapshot identitas dan item, perhitungan harga/diskon, edit sebelum terkunci, pemakaian dan penyelesaian terintegrasi FIFO, kontrak koreksi internal, dan kueri transaksi baca-saja.
- Migration 002 terpasang pada skema test dan lokal. Skema berisi 15 tabel bisnis, 122 atribut dan 22 FK bisnis, serta satu tabel teknis dengan 8 atribut dan 2 FK. CHECK identitas yang disetujui mengizinkan retail anonim Proses. Checksum gabungan 15 tabel bisnis lokal sama sebelum dan sesudah migrasi. Audit persediaan memakai agregat saja dan melaporkan nol selisih.
- Uji engine mencakup nota dan snapshot, diskon, alokasi bertahap, retur batch asal, edit terkunci, penyelesaian, replay lintas sesi/proses, hasil commit setelah respons terputus, deadlock, lock timeout, rollback parsial yang dicegah, serta konkurensi stok dan master.
- Pekerjaan berikutnya mengikuti review pengguna. POS Servis dan Retail memakai kontrak API Phase 07.1. Penyerahan retail anonim Rp0, aturan pembayaran dan refund untuk koreksi, pilihan alokasi asal pada UI, pembatalan dan nota berada pada phase terkait. [Kontrak API](../README.md#transaction-engine-phase-071) · [Keputusan](DECISIONS.md#phase-071--transaction-engine) · [Hasil uji](TESTING.md#phase-071--transaction-engine)

## Audit awal Phase 01

- Workspace berisi 21 file starter, termasuk PRD, DESIGN, halaman setup dengan CSS, empat file PHP, serta penanda folder kosong. Struktur modular starter dipertahankan.
- README starter masih mengacu pada XAMPP. PHP 8.3.37 NTS tersedia di Laragon dan PATH PowerShell mengarah ke PHP 8.1.10. Baseline Git belum tersedia.
- Apache sudah memiliki vhost `total-motor-service-2.test` dengan DocumentRoot `public/`. Default `localhost` bisa menyajikan `docs/PRD.md` lewat path proyek pada port 80 sebelum perbaikan. Pemeriksaan port tambahan menemukan HTTP biasa pada port 443 juga menyajikan dokumen tersebut.
- Workspace memuat spesifikasi data di PRD. File DBML/ERD terpisah belum tersedia. Lampiran mockup yang dirujuk DESIGN juga belum tersedia di workspace.

## Perubahan Phase 01

- Tambah `AGENTS.md`, contoh environment, autoload, dan handler error/log. Lengkapi konfigurasi tetap dan bootstrap. Gunakan halaman setup yang sudah tersedia untuk smoke test.
- Tambah aturan `.htaccess` di root dan `public/`, sesuaikan `.gitignore`, serta inisialisasi Git lokal pada `main`.
- Perbarui README untuk Laragon, penyiapan vhost, dan perlindungan default `localhost`. Aturan dalam workspace menutup jalur port 80. Dengan persetujuan pengguna, tambahkan `C:\laragon\etc\apache2\sites-enabled\total-motor-service-2-access.conf` untuk menutup akses proyek pada konfigurasi server utama yang menerima HTTP di port 443. Pemeriksaan konfigurasi, graceful restart, dan smoke test proyek lain lulus.
- Tambah dokumentasi baseline database, roadmap, progres, testing, dan keputusan. PRD dan DESIGN utuh berdasarkan pemeriksaan SHA-256.
- Jalankan versi PHP, environment test, lint semua PHP, cek struktur, proteksi HTTP, dan uji error/log dengan data dummy. Hasil ada di [TESTING](TESTING.md).

Checkpoint Phase 01 tersimpan di commit lokal `c7447da`.

## Perubahan Phase 02

- Audit PRD dan kamus data memverifikasi 15 tabel, 122 atribut, 22 FK dan D01–D08. Skema aktual mempertahankan baseline tersebut.
- Tambahkan koneksi PDO dengan konfigurasi terpisah untuk lokal dan uji, migrasi yang memeriksa struktur aktual, seeder administrator, dan DBML berdasarkan metadata MySQL.
- Terapkan DDL pada `total_motor_service_2` dan `total_motor_service_2_test`. Kedua skema tersedia di MySQL 8.0.30. Fixture di skema uji di-rollback dan akun administrator lokal dapat dibuat melalui seeder dengan kredensial operator.
- Fixture FIFO merekonsiliasi Rp240.000 penjualan, Rp160.000 HPP, Rp80.000 laba kotor, dan 4 unit senilai Rp240.000. Uji baris lintas sesi, constraint dan regresi HTTP lulus. [Rincian pengujian](TESTING.md)
- ERD dan kamus fisik siap dipakai sebagai sumber BAB IV laporan KP. Artefak Gambar 4.14 terdahulu belum tersedia untuk perbandingan langsung. [Skema dan dampak KP](DATABASE.md)

D09 tuntas untuk fondasi skema. Uji aturan lintas tabel pada jalur aplikasi, idempotensi request, dan konkurensi alokasi akhir mengikuti modul penggunaannya. D10 tetap menunggu verifikasi sebelum deployment. [Keputusan](DECISIONS.md) · [Roadmap](ROADMAP.md)

## Perubahan Phase 03

- Terapkan token Automotive Industrial, Poppins lokal, Lucide lokal, CSS hasil build Tailwind, serta preferensi tema dan sidebar yang persisten.
- Buat layout PHP, navigasi terpusat, sidebar, topbar, drawer, navigasi bawah, dan komponen reusable untuk formulir, data, status, dialog, serta umpan balik.
- Sediakan `/dev/ui` pada `APP_ENV=local` dengan data dummy, filter/paginasi klien, dan placeholder modul. Halaman penyiapan tetap tersedia di `/`.
- Uji Chrome pada 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844, keduanya dalam light/dark. Smoke HTTP, lint, build, dan pengujian MySQL terisolasi lulus. [Bukti pengujian dan skenario review manual](TESTING.md)
- Tindak lanjut review visual memperbaiki spinner pada loading state dan loading button. Ikon memakai token Automotive Orange dan berputar linear setiap 900 ms dengan pembungkus tetap diam. Ikon tampil statis saat reduced motion aktif. Build dan pengujian ulang Chrome lulus. [Bukti uji perbaikan](TESTING.md#perbaikan-spinner-phase-03)
- Tindak lanjut review visual menyamakan header merek sidebar desktop dengan topbar melalui token bersama 64 px. Garis bawah sejajar pada kedua tema dan kedua lebar sidebar. Pengukuran tablet dan mobile cocok dengan baseline. Perbaikan spinner lulus pengujian ulang bersama perubahan shell. [Bukti uji alignment](TESTING.md#perbaikan-alignment-shell-phase-03)

## Perubahan Phase 04

- Cakupan mengikuti KF-01, KNF-02, U01 dan U27 pada PRD. Tambahkan login administrator dari MySQL, sesi dengan dua batas waktu, middleware autentikasi dan tamu, CSRF, pembatas login persisten, serta logout POST.
- Gunakan shell Phase 03 untuk `/dashboard` dan komponen konfirmasi untuk tombol Keluar di sidebar, drawer, serta dropdown akun. Halaman login memakai formulir Phase 03, ilustrasi otomotif lokal, dan tema terang/gelap.
- Tambahkan regresi autentikasi HTTP dengan akun dummy terisolasi, uji konkurensi pembatas, dan skenario Chrome untuk login serta logout. Bukti pengujian dan langkah review tersedia di [TESTING](TESTING.md#phase-04--authentication--security).
- Seeder menerima nama tampilan opsional melalui `ADMIN_NAME` dan membuat akun baru sebagai aktif. Regresi skema dan seeder lulus. Pada 9 Desember 2026 pengguna mengonfirmasi pembuatan akun administrator lokal, login, akses ke dashboard sementara, dan logout. Phase 04 selesai ditinjau. [Bukti penyiapan akun](TESTING.md#penyiapan-akun-administrator-lokal)

Checkpoint penutupan Phase 04 tersimpan di commit lokal `03cfe50`.

## Perubahan Phase 05.1

- Implementasikan KF-03 dan bagian master pelanggan dari KF-31 pada `/pelanggan`. Daftar memakai MySQL aktual dengan ringkasan global, pencarian nama/WhatsApp, filter status, reset, dan paginasi server-side.
- Pisahkan request dan response di `CustomerController`, aturan validasi dan transaksi di `CustomerService`, serta query PDO di `CustomerRepository`. Gunakan template PHP dan Fetch API untuk tambah, edit, detail, perubahan status, serta konfirmasi hapus aman.
- Tampilkan jumlah dan daftar kendaraan saat ini, total transaksi, servis selesai, dan pengingat terkonfirmasi dari transaksi asal pelanggan. Penonaktifan mempertahankan relasi. Penghapusan bersyarat diuji dengan kendaraan atau transaksi terkait serta dengan penambahan referensi bersamaan.
- Regresi HTTP, MySQL, Phase 01–04, dan delapan kombinasi viewport/tema di Chrome lulus. Fixture hanya dijalankan pada `total_motor_service_2_test` dan dibersihkan. [Hasil aktual dan review manual](TESTING.md#phase-051--data-pelanggan)
- Implementasi modul kendaraan dan guard pemilihan pelanggan/kendaraan untuk transaksi baru mengikuti phase terkait setelah review pengguna. [Keputusan dan dampak](DECISIONS.md#keputusan-teknis-phase-051)

## Penyesuaian visual login

- Gunakan gambar lokal `public/assets/images/login-bg.webp` sebagai latar layar penuh. Posisi fokus berbeda pada desktop dan ponsel. Gradasi menggelapkan sisi kanan di sekitar form, sementara lapisan tipis di bagian atas menjaga keterbacaan wordmark. [Hasil pengujian](TESTING.md#latar-foto-halaman-login)
- Checkpoint gradasi terpisah tersimpan di commit lokal `fcacb0e`.

## Perubahan Phase 05.2

- Implementasikan daftar kendaraan, ringkasan status global, pencarian, filter, paginasi, tambah, detail, edit, transfer, perubahan status, dan hapus aman pada `/kendaraan`. Controller, service, repository, view dan Fetch memakai MySQL aktual serta shell Phase 03. Pemilih mencari pelanggan aktif berdasarkan nama atau WhatsApp.
- Transfer mengunci pelanggan tujuan dan kendaraan, lalu memperbarui pemilik dan menonaktifkan jadwal aktif dalam satu transaksi. Detail pelanggan membaca relasi pemilik terkini. Transaksi, snapshot dan riwayat pengingat tetap mengikuti catatan historis.
- Uji HTTP, MySQL, transfer dan hapus bersamaan, serta delapan kombinasi Chrome lulus. Regresi Phase 01–05.1 lulus. Skema tetap 15 tabel, 122 atribut dan 22 FK. Seluruh fixture dijalankan di skema uji. [Hasil aktual dan review manual](TESTING.md#phase-052--data-kendaraan)
- Kebijakan status kendaraan dan penyaringan pengingat mendatang tercatat untuk review. Penerapan guard pada form serta penyimpanan transaksi dan pengingat mengikuti phase pemakainya. [Keputusan teknis](DECISIONS.md#keputusan-teknis-phase-052)

## Perbaikan shell dan dropdown

- Pasang sidebar desktop pada viewport dengan area gulir navigasi tersendiri. Header logo dan topbar menggunakan tinggi 64 px pada lebar sidebar 256 dan 72 px.
- Komponen dropdown bersama memilih arah berdasarkan ruang yang tersedia dan memosisikan panel ulang saat viewport atau konten digulir. Panel aksi memakai lapisan atas browser agar dapat tampil melewati batas container tabel. Fokus kembali ke pemicu tanpa menggeser halaman saat menu atau modal aksi ditutup. [Hasil pengujian](TESTING.md#perbaikan-shell-dan-dropdown)

## Finalisasi UI dan nomor polisi Phase 05.2

- Field reusable menggunakan satu border Automotive Orange saat fokus pada tema terang dan gelap. Indikator validasi tetap tersedia.
- Kendaraan menyimpan nomor polisi pada format yang mudah dibaca. Pencarian dan duplikat tetap memakai representasi tanpa spasi. Tampilan kendaraan dan detail pelanggan merapikan format lama saat dibaca.
- Audit lokal baca-saja menemukan satu kendaraan yang perlu dirapikan dan nol konflik. Normalisasi massal menunggu persetujuan pengguna. [Hasil pengujian](TESTING.md#finalisasi-ui-dan-nomor-polisi-phase-052)

## Perubahan Phase 05.3

- Tambahkan `/suku-cadang` dengan daftar MySQL, ringkasan global, pencarian kode/nama, filter kategori, kondisi stok dan status, serta paginasi 10 hasil. Desktop memakai tabel 44 px. Tablet dan ponsel memakai kartu. Modal, badge dan dropdown memakai komponen bersama yang sudah diuji pada checkpoint `59b4e62`.
- Tambah master aktif dengan harga jual awal dan stok nol. Edit dibatasi pada identitas. Detail menampilkan kondisi stok, status, ketersediaan harga beli aktual dan ringkasan riwayat yang tersedia. Penonaktifan mempertahankan saldo dan riwayat. Hapus memerlukan saldo nol, konfirmasi, dan pemeriksaan referensi di bawah kunci baris.
- Uji HTTP dan MySQL membuktikan integritas stok, perlindungan snapshot, validasi dan konkurensi. Uji Chrome lulus pada empat viewport dengan dua tema. Fixture dimasukkan dan dibersihkan hanya di skema uji. [Hasil dan langkah review](TESTING.md#phase-053--data-suku-cadang)
- Phase 06 menangani Persediaan dan Pengelolaan Harga. Guard penjualan baru berlaku ketika POS diimplementasikan. [Aturan dan dependensi](DECISIONS.md#keputusan-teknis-phase-053)

## Perbaikan UI Phase 05.3

- Beri ruang tetap untuk kategori dan ruang minimum untuk nama suku cadang. Sejajarkan header dengan isi, pertahankan tinggi baris dan font, serta buat kolom Aksi tetap terlihat saat tabel perlu digulir horizontal.
- Ganti tombol Terapkan di tiga daftar master dengan pencarian otomatis dan filter langsung. Komponen bersama menangani reset, paginasi, indikator pemuatan, fokus, pembatalan request dan percobaan ulang. [Keputusan dan dampak](DECISIONS.md#perbaikan-ui-phase-053)
- Regresi HTTP/MySQL dan browser lulus di ketiga modul. Uji mencakup respons yang datang terbalik, fokus pencarian, gulir tabel dan dropdown di desktop sempit. [Hasil aktual](TESTING.md#perbaikan-ui-phase-053)

## Perubahan Phase 05.4

- Tambahkan `/jasa-servis` untuk daftar, ringkasan global, pencarian, filter status, paginasi 10 hasil, tambah, edit tarif, detail, status dan hapus aman. Gunakan layout, live filter POST, tabel/kartu, dropdown dan dialog bersama.
- Simpan nama dan tarif di tabel `jasa` baseline. Edit mempertahankan snapshot transaksi. Penghapusan memeriksa referensi transaksi dengan kunci baris dan FK. Jasa bersejarah dapat dinonaktifkan. Ketentuan pemilihan dan validasi jasa aktif pada transaksi baru dicatat untuk POS. [Keputusan dan dampak](DECISIONS.md#keputusan-teknis-phase-054)
- Uji HTTP dan MySQL lulus di skema uji. Seluruh fixture dibersihkan. Chrome lulus pada empat viewport di kedua tema untuk Jasa Servis, Pelanggan, Kendaraan, dan Suku Cadang. Regresi fondasi, keamanan, autentikasi dan nomor polisi lulus. [Bukti uji dan review manual](TESTING.md#phase-054--data-jasa-servis)

## Perubahan Phase 06.1

- Tambahkan `/persediaan` dengan ringkasan global, mutasi, daftar batch, detail dua arah, pencarian, filter tanggal dan paginasi. Tampilan desktop memakai tabel dengan gulir internal. Tablet dan ponsel memakai kartu. Form Stok Masuk memakai selector SKU aktif dengan dukungan keyboard, estimasi nilai dan saldo, serta status pemuatan.
- Pencatatan stok masuk menyimpan mutasi dan batch, memperbarui saldo dan mencatat perubahan harga beli di MySQL dalam satu transaksi. Sistem menggunakan kunci baris master dan memeriksa saldo sebelum menulis. Data Suku Cadang menampilkan saldo, kondisi stok, harga beli serta hitungan mutasi, batch, dan riwayat dari data yang sama. [Keputusan Phase 06.1](DECISIONS.md#keputusan-phase-061--persediaan-dan-stok-masuk)
- Uji penerimaan, rekonsiliasi, konkurensi, rollback, idempotensi, Chrome dan regresi Phase 01–05 lulus. Pemeriksaan baca-saja pada skema lokal menemukan nol SKU dengan selisih antara master dan total sisa batch. Fixture pengujian hanya memakai skema uji. [Hasil pengujian dan review](TESTING.md#phase-061--persediaan-dan-stok-masuk)
- Kelanjutan pengerjaan mengikuti cakupan Phase 06.2 dalam prompt pengembangan.

## Penyesuaian filter bar bersama

- Standarkan label filter menjadi 13 px medium serta kontrol dan Reset Filter menjadi 14 px. Kontrol setinggi 40 px memakai radius 8 px dan border fokus oranye 1 px. Field dan tombol berpindah baris sesuai ruang agar teks dan ikon tetap terbaca. [Bukti pengujian](TESTING.md#penyesuaian-filter-bar-bersama)

- Koreksi berikutnya mengembalikan tata letak filter dari checkpoint `a4e025c`. Perubahan CSS terhadap checkpoint tersebut sebatas ukuran teks 13 px di dalam kontrol filter. [Hasil verifikasi](TESTING.md#koreksi-layout-filter-bar)
- Khusus Persediaan, teks kontrol filter memakai 12 px dan warna yang sama dengan placeholder pencarian. Susunan filter tetap mengikuti tata letak awal. [Verifikasi](TESTING.md#tipografi-filter-persediaan)

## Perubahan Phase 06.2

- Kurangi jarak dalam filter Sumber Mutasi dan gunakan indikator dropdown yang lebih ringkas agar label **Pengeluaran Manual** muat. Font 12 px, warna placeholder, ukuran kotak dan satu baris desktop dipertahankan.
- Aktifkan Stok Keluar untuk pengeluaran manual. Form menampilkan SKU, status, satuan, saldo dan estimasi biaya FIFO. Setelah alokasi berubah server meminta konfirmasi ulang. Detail mutasi menampilkan total biaya dan alokasi, sedangkan detail batch menampilkan pemakaian dan pengembalian.
- Pakai engine FIFO bersama untuk estimasi, alokasi dan pengembalian ke batch asal. Cegah penerimaan bertanggal lampau yang akan mengubah alokasi historis. Pengujian fixture meliputi alokasi transaksi, sisa pemakaian, HPP neto serta pengembalian kumulatif. Integrasi alur transaksi dan pembatalan dijadwalkan untuk Phase 07 dan Phase 08. [Kontrak dan keputusan](DECISIONS.md#phase-062--stok-keluar-dan-fifo)
- Audit lokal baca-saja menemukan 2 SKU, 5 unit tersisa, senilai Rp250.000. Selisih saldo master, ledger batch dan jumlah alokasi semuanya nol. [Bukti uji dan review manual](TESTING.md#phase-062--stok-keluar-dan-fifo)

## Perubahan Phase 06.3

- Tambahkan Pengelolaan Harga dan Riwayat Harga, dengan empat KPI global, pencarian langsung, filter, reset, paginasi 10 baris di server, tabel ringkas dan kartu layar kecil. Modal membaca informasi harga dan riwayat langsung dari MySQL.
- Administrator dapat memperbarui harga jual SKU aktif dengan konfirmasi eksplisit di bawah harga beli. Perubahan master dan riwayat disimpan dalam satu transaksi. Versi formulir mencegah penimpaan harga dari sesi lain. Riwayat memuat perubahan beli dari Persediaan dan perubahan jual, termasuk histori SKU nonaktif. [Keputusan Phase 06.3](DECISIONS.md#phase-063--pengelolaan-harga)
- Data Suku Cadang dan Persediaan menampilkan harga jual berlaku dan menyediakan tautan menuju Pengelolaan Harga. Uji membuktikan integritas saldo, modal batch, alokasi FIFO, dan snapshot transaksi.
- Verifikasi ulang checkpoint implementasi `9de1e7d` mencakup uji modul harga, skema, proteksi HTTP dan regresi. Audit lokal baca-saja terbaru mencatat 2 SKU, 25 unit, dan nilai stok Rp650.000. Selisih saldo master, ledger batch, dan mutasi/alokasi masing-masing nol. [Hasil uji dan review manual](TESTING.md#phase-063--pengelolaan-harga)

## Perubahan Phase 06.4

- Verifikasi alur pembuatan SKU, stok awal, pembelian, perubahan harga jual dan pengeluaran manual melalui HTTP dan service yang dipakai aplikasi. Hasil akhir 4 unit senilai Rp240.000, HPP FIFO Rp160.000, kas keluar pembelian Rp300.000, dan tiga perubahan harga tercatat. Fixture dummy di skema uji sudah dibersihkan. [Bukti uji](TESTING.md#phase-064--integrasi-dan-audit-persediaan)
- Perluas audit baca-saja untuk memeriksa relasi, saldo dan nilai batch, alokasi, HPP detail, pengembalian dan harga. Audit lokal mencatat 2 SKU, 25 unit, Rp650.000, dan nol selisih di seluruh pemeriksaan. Baseline MySQL tetap 15 tabel, 122 atribut dan 22 FK.
- Selaraskan kontrol filter Data Suku Cadang menjadi 12 px dan memakai warna placeholder. Pengujian lintas modul dengan SKU yang sama lulus pada empat viewport serta kedua tema.
- Verifikasi penulisan yang bersaing memakai kunci master SKU. Tes caller FIFO membuktikan transaksi, detail, alokasi dan pengembalian ikut rollback bersama. Risiko hilangnya tanda terima harga setelah commit dan keputusan idempotensi, koreksi pemakaian, dan pengembalian untuk phase berikutnya dicatat. [Kontrak dan keputusan](DECISIONS.md#phase-064--integrasi-dan-audit-persediaan)
