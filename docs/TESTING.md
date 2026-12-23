# Pengujian dan verifikasi lokal

Gunakan PHP 8.3 dari Laragon, Node.js 24 dan Chrome. Chrome sudah terpasang pada target audit. Runner browser memakai `playwright-core` dari `storage/ui-testing/node_modules/` atau file `index.mjs` yang ditetapkan melalui `TMS_PLAYWRIGHT_PATH`. Gunakan `TMS_CHROME_PATH` untuk executable Chrome alternatif dan `TMS_PHP` untuk executable PHP alternatif.

Jika Playwright belum tersedia, pasang versi yang dipakai pada verifikasi dengan `npm.cmd install --prefix storage/ui-testing --save-exact playwright-core@1.65.2`.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp tests/environment.php
npm.cmd run check:js
npm.cmd run build
```

## Menjalankan uji dengan skema sementara

Isi `DB_TEST_*` di `.env` dengan koneksi yang dapat membuat dan menghapus skema uji. Prosedur ini memakai MySQL di `127.0.0.1:3306`. Sesuaikan lokasi klien dan port dengan profil DB_TEST. Siapkan Chrome dan Playwright sebelum menjalankan suite browser.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
$tmsMysql = 'C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe'
$tmsDbUser = Read-Host 'Akun MySQL untuk skema uji'
$tmsClient = @('--protocol=TCP', '--host=127.0.0.1', '--port=3306', "--user=$tmsDbUser", '--password')
& $tmsMysql @tmsClient --execute='CREATE DATABASE total_motor_service_2_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci'
if ($LASTEXITCODE -ne 0) { throw 'Skema uji baru gagal dibuat.' }

$tmsPreviousEnv = $env:APP_ENV
try {
    $env:APP_ENV = 'test'
    & $tmsPhp database/migrate.php
    if ($LASTEXITCODE -ne 0) { throw 'Migrasi skema uji gagal.' }
    & $tmsPhp tests/database.php
    if ($LASTEXITCODE -ne 0) { throw 'Pengujian database gagal.' }
    node tests/authentication.mjs --phase13-2-security
    if ($LASTEXITCODE -ne 0) { throw 'Pengujian rute gagal.' }
    # Jalankan suite lain dalam matriks secara serial di sini.
} finally {
    $env:APP_ENV = $tmsPreviousEnv
    & $tmsMysql @tmsClient --execute='DROP DATABASE total_motor_service_2_test'
    if ($LASTEXITCODE -ne 0) { throw 'Pembersihan skema uji gagal.' }
}
```

Runner tambahan `tests/migrations.php` dan `tests/phase13-2-restore.php` membuat skema terisolasi yang dikelola runner. Restore memerlukan `mysql.exe` dan `mysqldump.exe` pada PATH. Untuk audit operasional baca-saja, jalankan `database/migrate.php --verify`, `database/audit-inventory.php`, `database/audit-transactions.php`, serta `tests/dashboard-audit.php` dengan `APP_ENV=local`.

## Matriks 31 suite untuk Phase 14.3

Jalankan argumen pada `node tests/authentication.mjs`, kecuali baris yang memberi perintah lengkap. Jalankan satu suite per proses. Matriks ini merupakan daftar runner yang dipertahankan. Status eksekusi Phase 14.2 tercatat pada bagian berikutnya.

| # | Argumen atau runner | Cakupan |
|---:|---|---|
| 1 | `--browser` | Foundation, login, logout, sesi, layout login |
| 2 | `--customers --browser` | Pelanggan |
| 3 | `--vehicles --browser` | Kendaraan, pemilik dan transfer |
| 4 | `--spareparts --browser` | Suku Cadang |
| 5 | `--service-items --browser` | Jasa Servis |
| 6 | `--inventory --browser` | Persediaan, penerimaan, pengeluaran stok dan FIFO |
| 7 | `--inventory-integration --browser` | Integrasi mutasi, master dan harga |
| 8 | `--prices --browser` | Pengelolaan dan riwayat harga |
| 9 | `--transactions` | Transaction Engine, rollback, locking, retry dan idempotensi |
| 10 | `--service-pos` | POS Servis |
| 11 | `--retail-pos` | POS Retail dan barcode simulasi |
| 12 | `--payments` | Payment Engine |
| 13 | `--payment-ui` | DP, pelunasan, modal dan status pembayaran |
| 14 | `--cancellations` | Pembatalan, refund dan retur ke alokasi asal |
| 15 | `--cancellation-ui` | Aksi batal, pengembalian dan refund pada UI |
| 16 | `--receipts` | Nota 58 mm, preview, keyboard dan PDF |
| 17 | `--service-history` | Riwayat Servis dan snapshot tagihan |
| 18 | `--service-scheduling --browser` | Jadwal, pemilik, interval dan kondisi bersamaan |
| 19 | `--phase09` | Integrasi riwayat, jadwal dan kontrak eligibility |
| 20 | `--phase10` | Siklus pengingat dan konfirmasi pada integrasi lintas modul |
| 21 | `--reminders --browser` | Reminder Engine, pengingat UI, WhatsApp Preview dan Confirmation |
| 22 | `--expenses --browser` | Pengeluaran, konflik versi dan replay |
| 23 | `--financial-reports --browser` | Financial Reporting Engine dan Laporan UI |
| 24 | `--dashboard --browser` | Dashboard Engine, D3 Enhanced dan browser |
| 25 | `--dashboard-actions` | Navigasi enam Akses Cepat |
| 26 | `--financial-integration --browser` | Integrasi finansial Phase 11–12 |
| 27 | `--kpi` | KPI global dan presisi nominal |
| 28 | `--phase13-1` | Integrasi sistem A–E, kasus negatif dan navigasi |
| 29 | `--phase13-2-security` | Inventaris rute, autentikasi, metode, CSRF dan header |
| 30 | `--phase13-2-benchmark` | Dua volume fixture, rekonsiliasi checksum, query plan dan HTTP |
| 31 | `node tests/field-focus-browser.mjs --standalone` | Fokus login dan formulir operasional, smoke desktop/tablet/mobile |

## Phase 14.2 — Source Code & Project Structure Cleanup

Verifikasi dilakukan pada 24 Desember 2026 WIB dari baseline `30de038`. Runtime yang dipakai adalah PHP 8.3.37, MySQL 8.0.30, Node.js 24.18.0, npm 12.0.2 dan Chrome 159.0.8154.108.

| Pemeriksaan | Perintah atau cakupan | Hasil aktual |
|---|---|---|
| Lingkungan | `php tests/environment.php` memakai PHP 8.3 | Lulus 9/9. |
| Lint dan build | `php -l` pada sumber dan runner, `npm.cmd run check:js`, `npm.cmd run build`, `git diff --check` | 219 PHP dan 78 JavaScript lulus. Tailwind 4.3.2 membangun aset. Impor relatif JavaScript memiliki target, dan perubahan aset terbatas pada demo serta dependensinya. |
| Smoke Laragon | `curl.exe --noproxy '*'` terhadap vhost, host default port 80 dan listener HTTP 443 | 107 permintaan lulus, mencakup 44 aset publik, 16 halaman yang mengarahkan tamu ke login, 401 pada API tamu, serta penolakan akses privat. GET dan HEAD `/dev/ui` serta jalur aset demo mengembalikan 404. |
| Rute, metode dan CSRF | `node tests/authentication.mjs --phase13-2-security` | Lulus untuk 81 rute internal, 137 pasangan rute/metode dan 61 metode yang diperiksa CSRF, termasuk pemeriksaan header dan sesi kedaluwarsa. |
| Login dan fokus | `node tests/authentication.mjs --browser` dan `node tests/field-focus-browser.mjs --standalone` | Login, logout, rotasi dan invalidasi sesi, cookie dan CSRF lulus. Fokus diuji pada input, password, search, select, tanggal, nominal, textarea dan pesan error. Smoke login, Dashboard dan 15 halaman modul lulus pada 1440×1024, 768×1024 dan 390×844, masing-masing Light dan Dark. |
| Dashboard dan KPI | `--dashboard --browser`, `--dashboard-actions`, `--kpi` | Lulus untuk tampilan D3, enam KPI, enam Akses Cepat, batas lima transaksi, grafik/doughnut, posisi desktop, tooltip dan layout responsif Light/Dark. Matriks KPI mempertahankan margin 13 px, posisi nilai serta tinggi desktop sekitar 89 px. |
| Operasional dan UI bersama | `--customers --browser`, `--service-pos`, `--retail-pos`, `--receipts` | Lulus untuk filter dan menu aksi, dialog, toast, keyboard, POS serta nota dan PDF 58 mm. Uji POS mencakup layout responsif, validasi, snapshot, pemulihan, replay dan FIFO. |
| Migrasi dan database uji | `php tests/migrations.php` dan `php tests/database.php` | Lulus untuk instalasi kosong, upgrade 001–004, schema drift, constraint dan rollback fixture. Semua skema sementara dibersihkan. |
| Skema dan integritas operasional | `php database/migrate.php --verify`, audit transaksi, stok, Dashboard, serta `php tests/financial-reconciliation.php 1000-01-01 2026-12-24 --checksum` | Lulus. 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK. Satu akun administrator aktif dan nol data simulasi. Snapshot jumlah baris, checksum 16 tabel, hash definisi tabel dan daftar skema identik sebelum/sesudah. Rekonsiliasi 22 metrik dan 44 pemeriksaan menghasilkan nol selisih. |

Autentikasi dan smoke halaman berjalan pada server PHP dengan akun dummy serta skema sementara. Pemeriksaan vhost operasional dilakukan tanpa memakai kredensial administrator bengkel. Sepuluh suite regresi terarah lulus. Pengulangan lengkap 31 suite, UAT dan pengujian perangkat fisik berada pada Phase 14.3. [Inventaris dan batas verifikasi](PHASE-14.2.md)

## Arsip historis

Bukti sampai Phase 14.1 disimpan dengan struktur path asal di `%LOCALAPPDATA%\TMS2-Archive\phase14-2-20261224-30de038`. `manifest.json` mencatat sumber, salinan, ukuran dan SHA-256 setiap berkas. Laporan black-box Phase 13.1, log dan benchmark Phase 13.2, 31/31 hasil Phase 13.3, serta bukti verifikasi Phase 14.1 dapat ditelusuri melalui salinan `docs/TESTING.md` dalam arsip. `README.md` arsip menyimpan kontrak API dan panduan review per phase, dan `docs/PROGRESS.md` menyimpan riwayat pekerjaan. Arsip awal backup Phase 14.1 tetap di subfolder `phase14-1-20261224-001952-ea61ac84`.

Untuk membaca dokumen historis dari Git, gunakan perintah berikut dari root proyek.

```powershell
git show 30de038:README.md
git show 30de038:docs/PROGRESS.md
git show 30de038:docs/TESTING.md
git show 30de038:docs/TESTING-PHASE-13-1.md
```

`tests/development-simulation-audit.php` menerima path direktori arsip `storage/dashboard-d3-simulation/` sebagai argumen. Runner tersebut memeriksa dataset historis persis seperti manifest simulasi. Untuk database operasional sekarang, gunakan audit baca-saja yang disebut di atas.
