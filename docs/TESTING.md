# Pengujian dan verifikasi lokal

## Dialog Pengingat dan keterangan lokal

Pemeriksaan 26 Desember 2026 WIB memakai MySQL lokal, PHP 8.3.37 dan Chrome 159.0.8154.113. Regresi dan tangkapan layar memakai fixture dummy pada skema uji terpisah.

| Pemeriksaan | Perintah dan hasil |
|---|---|
| Backup sebelum koreksi | `php storage/koreksi-pengingat/backup.php` menghasilkan dump 64.282 byte dengan 16 definisi tabel. Footer dump dan SHA-256 diverifikasi saat backup. Dump disimpan sebagai `total_motor_service_2-sebelum-koreksi-keterangan-20261226-160047.sql` di arsip privat `%LOCALAPPDATA%/TMS2-Archive`. |
| Pembersihan keterangan | `periksa.php` memeriksa kolom teks pada 16 tabel. `koreksi.php --apply` memperbarui 26 nilai teks, termasuk 11 keterangan menjadi `NULL`. `koreksi.php --verify` mencocokkan checksum isi dan struktur 16 tabel dengan hasil yang direncanakan. Pemeriksaan ulang menemukan penanda simulasi hanya pada catatan teknis idempotensi. |
| Transaksi, FIFO dan keuangan | `database/migrate.php --verify`, `database/audit-transactions.php`, `database/audit-inventory.php` dan audit privat sebelum/sesudah lulus. Semua 52 pemeriksaan audit privat menghasilkan nol selisih, termasuk ledger, stok, urutan FIFO, HPP dan rekonsiliasi laporan. Jumlah transaksi tetap 15, terdiri dari 11 selesai, 3 proses dan 1 batal. Jumlah baris pendukung dan identitas baris tetap sama. |
| Regresi Pengingat Servis | `node tests/authentication.mjs --reminders --browser` dan `node tests/authentication.mjs --phase10` lulus. Cakupan meliputi daftar, detail, riwayat, preview, konfirmasi eksplisit, kondisi negatif, retry, fokus, snapshot, serta integrasi jadwal, pembayaran dan FIFO. Navigasi `wa.me` dicegat oleh Chrome. Skema uji sementara dibersihkan setelah regresi. |
| Tampilan dan pesan panjang | Varian `TMS_REMINDER_LONG_LAYOUT=1` dengan runner yang sama lulus pada 1440 × 1024, 1366 × 768, 768 × 1024, 390 × 844, dan 320 × 568 dalam Light dan Dark Mode. Tiga dialog diverifikasi pada setiap kombinasi. Pengujian mencakup pesan multiline dengan token panjang, sepuluh kartu riwayat, nomor 15 digit dalam satu baris, lebar pesan dan keterangan, nol overflow horizontal, dan badan dialog bergulir dengan header serta footer tetap terlihat. |
| Build, lint dan smoke | `npm.cmd run build`, `npm.cmd run check:js`, `php -l` pada 191 sumber PHP, dan `git diff --check` lulus. Tujuh permintaan HTTP Apache memeriksa login, autentikasi halaman dan API, kedua aset serta proteksi manifest privat. |

Manifest perubahan, audit awal dan akhir, serta 30 tangkapan layar pesan panjang disimpan di `storage/koreksi-pengingat/`. Bukti tampilan memakai emulasi viewport Chrome.

## Navigasi Persediaan

| Pemeriksaan | Perintah dan hasil |
|---|---|
| Build dan lint | `npm.cmd run build`, `npm.cmd run check:js`, dan `php -l` pada sumber PHP di `app`, `config`, `database`, `public`, dan `routes` lulus. Build menghasilkan aset yang cocok dengan baseline Git. |
| Smoke HTTP Apache | Lima pemeriksaan HTTP lulus melalui `node storage/inventory-nav-check/check.mjs`. Halaman login dan dua aset merespons 200. Kedua URL Persediaan mengarahkan tamu ke halaman login dengan 302. |
| Visual dan navigasi | Chrome headless dengan fixture tampilan dummy di PHP loopback lulus pada 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 dalam Light dan Dark Mode. Kedua tab, penanda aktif, tautan kembali ke Mutasi Stok, serta kedua tombol stok terverifikasi. Posisi, dimensi, warna, nilai, dan tooltip empat KPI cocok dengan baseline tampilan. Matriks 16 tangkapan layar tersimpan di `storage/inventory-nav-check/matrix.png`. |

Sesi autentikasi dan operasi stok pada database tidak dijalankan dalam pemeriksaan navigasi ini.

Phase 14.3 menjalankan ulang 31 suite Phase 13.3 dari baseline `a4240cb`. Pemeriksaan memakai PHP 8.3.37, MySQL 8.0.30, Node.js 24.18.0, npm 12.0.2, Tailwind 4.3.2 dan Chrome 159.0.8154.108.

## Matriks 31 suite Phase 14.3

Argumen pada tabel dijalankan melalui `node tests/authentication.mjs`, kecuali runner mandiri pada baris 31. Seluruh suite lulus. Waktu eksekusi gabungan sekitar 20 menit.

| # | Argumen atau runner | Cakupan | Hasil |
|---:|---|---|---|
| 1 | `--browser` | Foundation, login, logout, sesi, layout login | Lulus |
| 2 | `--customers --browser` | Pelanggan | Lulus |
| 3 | `--vehicles --browser` | Kendaraan, pemilik dan transfer | Lulus |
| 4 | `--spareparts --browser` | Suku Cadang | Lulus |
| 5 | `--service-items --browser` | Jasa Servis | Lulus |
| 6 | `--inventory --browser` | Persediaan, penerimaan, pengeluaran stok dan FIFO | Lulus |
| 7 | `--inventory-integration --browser` | Integrasi mutasi, master dan harga | Lulus |
| 8 | `--prices --browser` | Pengelolaan dan riwayat harga | Lulus |
| 9 | `--transactions` | Transaction Engine, rollback, locking, retry dan idempotensi | Lulus |
| 10 | `--service-pos` | POS Servis | Lulus |
| 11 | `--retail-pos` | POS Retail dan barcode simulasi | Lulus |
| 12 | `--payments` | Payment Engine | Lulus |
| 13 | `--payment-ui` | DP, pelunasan, modal dan status pembayaran | Lulus |
| 14 | `--cancellations` | Pembatalan, refund dan retur ke alokasi asal | Lulus |
| 15 | `--cancellation-ui` | Aksi batal, pengembalian dan refund pada UI | Lulus |
| 16 | `--receipts` | Nota 58 mm, preview, keyboard dan PDF | Lulus |
| 17 | `--service-history` | Riwayat Servis dan snapshot tagihan | Lulus |
| 18 | `--service-scheduling --browser` | Jadwal, pemilik, interval dan kondisi bersamaan | Lulus |
| 19 | `--phase09` | Integrasi riwayat, jadwal dan kontrak eligibility | Lulus |
| 20 | `--phase10` | Siklus pengingat dan konfirmasi pada integrasi lintas modul | Lulus |
| 21 | `--reminders --browser` | Reminder Engine, pengingat UI, WhatsApp Preview dan Confirmation | Lulus |
| 22 | `--expenses --browser` | Pengeluaran, konflik versi dan replay | Lulus |
| 23 | `--financial-reports --browser` | Financial Reporting Engine dan Laporan UI | Lulus |
| 24 | `--dashboard --browser` | Dashboard Engine, D3 Enhanced dan browser | Lulus |
| 25 | `--dashboard-actions` | Navigasi enam Akses Cepat | Lulus |
| 26 | `--financial-integration --browser` | Integrasi finansial Phase 11–12 | Lulus |
| 27 | `--kpi` | KPI global dan presisi nominal | Lulus |
| 28 | `--phase13-1` | Integrasi sistem A–E, kasus negatif dan navigasi | Lulus |
| 29 | `--phase13-2-security` | Inventaris rute, autentikasi, metode, CSRF dan header | Lulus |
| 30 | `--phase13-2-benchmark` | Dua volume fixture, rekonsiliasi checksum, query plan dan HTTP | Lulus |
| 31 | `node tests/field-focus-browser.mjs --standalone` | Fokus login dan formulir operasional, smoke desktop/tablet/mobile | Lulus |

## Pengujian tambahan dan isolasi

| Pemeriksaan | Perintah dan cakupan | Hasil |
|---|---|---|
| Lingkungan dan migrasi | `php tests/environment.php`, `php tests/database.php`, `php tests/migrations.php` melalui `run-regression.ps1` | Lulus pada skema uji sementara. Migrasi 001–004, upgrade, schema drift, constraint dan rollback diperiksa. |
| Chrome final | `run-regression.ps1 -Ui` | Lulus pada 24 kombinasi, meliputi tujuh viewport, Light dan Dark, sidebar desktop terbuka/ringkas serta drawer di tablet dan ponsel. Login, 16 halaman internal dan logout diperiksa dengan akun uji. |
| Nota 58 mm setelah keputusan D10 | `node tests/authentication.mjs --receipts` diulang melalui `run-regression.ps1 -Ui` | Lulus. Header hanya berisi nama bengkel ketika alamat dan WhatsApp kosong. Preview, navigasi keyboard dan PDF thermal diperiksa. |
| Build dan lint awal | `php -l` pada 219 PHP, `npm.cmd run check:js` pada 78 JavaScript, `npm.cmd run build` | Lulus. Build awal cocok dengan aset baseline Git. |
| Laragon | `smoke-http.ps1`, `httpd.exe -t -D DUMP_VHOSTS` dan curl melalui alamat LAN | 101 permintaan lulus. IPv4/IPv6 loopback, 44 aset, status 401 API tamu, host default 80/443, status 404 URL lama dan status 403 melalui LAN. |
| Audit operasional | `php database/migrate.php --verify`, audit persediaan, transaksi, Dashboard dan rekonsiliasi finansial baca-saja | Lulus. Nol selisih pada 22 metrik dan 44 pemeriksaan finansial. |
| Isolasi database | `database-check.php snapshot` sebelum/sesudah setiap rangkaian dan penjagaan nama skema melalui `database-check.php check` | Lulus. 16 checksum tabel, hash definisi, jumlah baris dan daftar skema identik. Satu administrator aktif dan nol data simulasi. Skema sementara dibersihkan. |
| Verifikasi setelah arsip | `post-archive.ps1`, mencakup lint 191 PHP, `npm.cmd run check:js` untuk 32 JavaScript, build Tailwind, `git diff --check`, smoke 101 HTTP, audit skema, nopol, transaksi, persediaan, Dashboard dan keuangan | Lulus. Build mempertahankan aset publik pada baseline Git. |
| Chrome setelah arsip | `run-regression.ps1 -FinalSmoke` melalui `post-archive.ps1` | Lulus untuk login, 16 halaman internal dan logout pada 1440×1024 serta 390×844 dengan dua tema. Dashboard menampilkan enam KPI nol. Skema sementara dibersihkan dan snapshot operasional identik. |
| Restart Laragon | Restart oleh pengguna, lalu `post-restart.ps1` | Lulus. Proses Apache dan MySQL baru aktif. Sebanyak 101 permintaan HTTP lulus. Verifikasi migration 001–004 dan snapshot setelah restart cocok dengan baseline awal Phase 14.3. |

Suite browser berjalan pada PHP loopback dengan database uji terisolasi. Smoke URL operasional melalui Apache memeriksa akses tamu dan aset publik. Panduan UAT dan pemeriksaan fisik memakai skema uji dengan konfirmasi pengguna. [Panduan UAT](UAT-PHASE-13-3.md)

## Menjalankan uji dengan skema sementara

Pulihkan toolkit mengikuti `workspace/storage/phase14-3/RESTORE.md` di arsip. Gunakan PHP 8.3, Chrome, Node.js 24 dan pengaturan `DB_TEST_*` untuk MySQL loopback. Runner `run-regression.ps1` membuat `total_motor_service_2_test`, melaksanakan migration 001–004 dan membersihkan skema yang dibuat setelah eksekusi. Gunakan `start-uat.ps1` untuk sesi penerimaan pengguna terisolasi. [Lokasi toolkit](../README.md#maintenance-toolkit-dan-status-penerimaan)

## Arsip historis

- Phase 14.3 memakai `%LOCALAPPDATA%\TMS2-Archive\phase14-3-20261224-a4240cb`. `manifest.json` berisi path relatif, ukuran dan SHA-256, sedangkan `manifest.sha256` berisi hash manifest.
- Phase 14.2 memakai `%LOCALAPPDATA%\TMS2-Archive\phase14-2-20261224-30de038`. Manifest 2.195 berkas diperiksa ulang. Riwayat Phase 13.1–14.2 dan laporan cleanup juga tersedia melalui Git di `a4240cb:docs/PHASE-14.2.md` dan arsip Phase 14.3.
- Phase 14.1 memakai `%LOCALAPPDATA%\TMS2-Archive\phase14-1-20261224-001952-ea61ac84`. Tiga dump diperiksa ulang terhadap SHA-256 pada `verification.json`.
