# Rencana dan hasil pengujian

## Hasil aktual Phase 01

Pengujian dilakukan 9 Desember 2026 (WIB) pada Windows/Laragon. `PASS` berarti hasil aktual sesuai lingkup uji. `FAIL` sebelum perbaikan disertakan agar perubahan keamanan dapat ditelusuri.

| ID | Pemeriksaan | Hasil aktual | Status |
|---|---|---|---|
| F01 | Versi PHP target | `PHP 8.3.37 (cli)` NTS x64, exit `0`. `Get-Command php -All` menunjukkan PATH ke PHP 8.1.10. | PASS |
| F02 | Environment test | 8/8 PASS, exit `0`. PHP 8.3.x, PDO, driver MySQL, WIB, bahasa/IDR, environment, autoload, dan izin folder log terkonfirmasi. Default `APP_ENV` terdeteksi sebagai `production`. | PASS |
| F03 | Lint seluruh PHP | 6 file, 0 error. | PASS |
| F04 | Struktur folder | 16 direktori wajib tersedia. `database/` berisi 2 penanda `.gitkeep`. `public/` berisi entry point, CSS, `.htaccess`, dan penanda JS. | PASS |
| F05 | Apache sebelum proteksi | `/public/` dan `/docs/PRD.md` lewat prefiks proyek pada `localhost` masing-masing `200`. | FAIL sebelum perbaikan |
| F06 | Apache sesudah proteksi | Halaman dan CSS pada vhost khusus `200`. Halaman penyiapan berbahasa Indonesia. Apache `2.4.54`, PHP HTTP `8.3.37`, header `nosniff`, `Cache-Control: no-store`, dan `Content-Type: text/html; charset=UTF-8` teramati. `localhost/` tetap `200`. | PASS |
| F07 | Akses internal dan listing | Prefiks proyek pada `localhost` menghasilkan `403`, termasuk rute publik lama, folder internal, `.env` dan `.git/HEAD`. Variasi loopback IPv4 dan huruf kapital juga `403`. Pada vhost khusus, `docs` dan `config` `404`, listing `assets/js/` serta file tersembunyi yang diuji `403`. | PASS |
| F08 | PHP error dan log | Warning dan `RuntimeException` dummy tercatat dengan waktu `+07:00`, jenis, nama file dan baris. CLI mencetak pesan generik dan berakhir dengan exit `1` pada exception. Pesan dummy mentah tidak ditemukan di log. | PASS |
| F09 | Konfigurasi environment | Pada salinan sementara, `.env` dari contoh memberi `APP_ENV=local`. `APP_ENV=test` dari proses mengunggulinya. Keduanya exit `0`. Nilai invalid menampilkan pesan generik dan exit `1`. | PASS |
| F10 | HTTP 500 terkontrol | Server development sementara dengan `APP_ENV` invalid memberi `500`, `Content-Type: text/plain; charset=UTF-8`, `nosniff`, `no-store`, dan pesan generik. | PASS |
| F11 | Git dan acuan | Git `2.49.0.windows.1`, branch `main` tanpa commit dan remote. `git check-ignore -v` cocok dengan pengecualian konfigurasi lokal, `.env`, log, backup, dependensi, serta negasi untuk contoh dan `.gitkeep`. Hash PRD dan DESIGN sama dengan audit awal. | PASS |
| F12 | Versi biner MySQL | `mysqld.exe --version` melaporkan `8.0.30` Community Server x64. Lingkup cek ini hanya versi biner. | PASS |
| F13 | Jalur Apache tambahan sebelum perubahan konfigurasi | `netstat` menunjukkan listener port 80 dan 443. `httpd.exe -S` hanya menampilkan vhost port 80. GET HTTP biasa ke dokumen internal melalui `localhost:443`, `127.0.0.1:443`, dan nama vhost pada port 443 menghasilkan `200`. | FAIL sebelum perbaikan |
| F14 | Backup, konfigurasi dan reload Apache | Backup diverifikasi dengan SHA-256. `httpd.exe -t` menghasilkan `Syntax OK` sebelum reload. Percobaan pertama `-k restart` gagal dengan `AH00436` karena service `Apache2.4` tidak terdaftar, lalu include baru dilepas. Percobaan kedua lulus `-t` dan graceful restart proses Laragon berhasil. Log Apache menampilkan `AH00424` dan pekerja baru `AH00354`. | PASS setelah rollback percobaan pertama dan reload ulang |
| F15 | Verifikasi akhir HTTP port 80/443 | 30/30 permintaan langsung ke prefiks proyek ditolak `403`. Vhost khusus, CSS, `localhost/`, serta dua vhost Laragon lain yang diperiksa menghasilkan `200`. | PASS |
| F16 | Verifikasi HTTPS sesudah reload | HTTPS ke vhost khusus dan `localhost:443` gagal pada handshake, curl exit `35` dan status `000` (`wrong version number`). Tidak ada vhost TLS untuk proyek, dan listener 443 melayani HTTP biasa. | FAIL untuk koneksi TLS lokal, konfigurasi TLS di luar Phase 01 |

### Command pengujian

Jalankan PowerShell dari root workspace. F01–F04, F11, dan F12 menggunakan perintah berikut.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
Get-Command php -All
& $tmsPhp -v
& $tmsPhp tests/environment.php
Get-ChildItem -LiteralPath . -Filter '*.php' -File -Force -Recurse | ForEach-Object { & $tmsPhp -l $_.FullName }

$tmsFolders = @('app/Controllers','app/Helpers','app/Middleware','app/Models','app/Repositories','app/Services','app/Views','config','database/migrations','database/seeders','docs','public/assets/css','public/assets/js','routes','storage/logs','tests')
@($tmsFolders | Where-Object { -not (Test-Path -LiteralPath $_ -PathType Container) }).Count
rg --files --hidden database public

git --version
git status --short --branch
git remote -v
git check-ignore -v -- .env .env.local .env.example config/local.php storage/logs/app.log storage/logs/.gitkeep storage/backups/dummy.sql vendor/autoload.php node_modules/test.js
Get-FileHash -Algorithm SHA256 docs/PRD.md,docs/DESIGN.md
& 'C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqld.exe' --version
```

Hash SHA-256 sebelum dan sesudah sama. PRD `85046520D0FA5A013628C2654EF0D7BFCBC9B422E5D8EDD65EABEA1BF5AF1809`. DESIGN `D188C60EC3C58B5E2FB3D49213EC683B909B1F130CA67C10BB81539EF66A47CD`.

F05 memakai `curl.exe --noproxy '*' -sS -I --max-time 4` ke kedua URL prefiks proyek sebelum `.htaccess` ditambahkan. F06–F07 memakai GET dengan status berikut setelah perbaikan.

```powershell
curl.exe --noproxy '*' -sS -i --max-time 5 http://total-motor-service-2.test/
$tmsUrls = @(
    'http://total-motor-service-2.test/assets/css/setup.css',
    'http://total-motor-service-2.test/assets/js/',
    'http://total-motor-service-2.test/assets/js/.gitkeep',
    'http://total-motor-service-2.test/docs/PRD.md',
    'http://total-motor-service-2.test/config/app.php',
    'http://total-motor-service-2.test/.env.example',
    'http://total-motor-service-2.test/.git/HEAD',
    'http://localhost/',
    'http://localhost/total-motor-service-2/',
    'http://localhost/total-motor-service-2/public/',
    'http://localhost/total-motor-service-2/app/bootstrap.php',
    'http://localhost/total-motor-service-2/config/app.php',
    'http://localhost/total-motor-service-2/database/migrations/',
    'http://localhost/total-motor-service-2/docs/PRD.md',
    'http://localhost/total-motor-service-2/routes/',
    'http://localhost/total-motor-service-2/storage/logs/',
    'http://localhost/total-motor-service-2/tests/environment.php',
    'http://localhost/total-motor-service-2/.env',
    'http://localhost/total-motor-service-2/.env.example',
    'http://localhost/total-motor-service-2/.git/HEAD',
    'http://127.0.0.1/total-motor-service-2/docs/PRD.md',
    'http://localhost/TOTAL-MOTOR-SERVICE-2/docs/PRD.md'
)
foreach ($tmsUrl in $tmsUrls) { curl.exe --noproxy '*' -sS --max-time 5 -o NUL -w '%{http_code} %{url_effective}\n' $tmsUrl }
```

F08 memakai PHP CLI melalui stdin. Error yang disengaja menambah baris pada log lokal.

```powershell
@'
<?php
require 'app/bootstrap.php';
trigger_error('dummy phase01 warning', E_USER_WARNING);
throw new RuntimeException('dummy phase01 exception');
'@ | & $tmsPhp
$LASTEXITCODE
Get-Content -LiteralPath storage/logs/app.log -Tail 3
Select-String -LiteralPath storage/logs/app.log -Pattern 'dummy phase01|invalid-phase01-test' -Quiet
```

F09 menyalin `app/autoload.php`, `app/bootstrap.php`, `app/Helpers/ErrorHandler.php`, `config/app.php`, `tests/environment.php`, dan `.env.example` ke folder sementara dengan struktur yang sama. `Copy-Item .env.example <folder-sementara>/.env` dan pembuatan `storage/logs/` dilakukan untuk fixture. Command uji adalah `& $tmsPhp <folder-sementara>/tests/environment.php`, lebih dulu tanpa variabel proses serta diulang dengan `$env:APP_ENV = 'test'`. Nilai invalid diuji pada CLI dengan `$env:APP_ENV = 'invalid-phase01-test'` dan `& $tmsPhp tests/environment.php` dalam proses uji.

F10 menjalankan `& $tmsPhp -S 127.0.0.1:18083 -t public` dalam proses sementara dengan `APP_ENV=invalid-phase01-http-test`. Respons diambil dengan `curl.exe --noproxy '*' -s -i --max-time 2 http://127.0.0.1:18083/`. Proses server uji dihentikan setelah permintaan selesai.

F13 memeriksa listener dan seluruh vhost Apache, lalu menguji dokumen internal tanpa menyalin isi respons.

```powershell
netstat.exe -ano -p TCP | Select-String -Pattern ':(80|443)\s+.*LISTENING'
& 'C:\laragon\bin\apache\httpd-2.4.54-win64-VS16\bin\httpd.exe' -S
& 'C:\laragon\bin\laragon\utils\curl.exe' --noproxy '*' -ksS -I --max-time 4 https://localhost/total-motor-service-2/docs/PRD.md
foreach ($tmsHost in @('localhost', '127.0.0.1', 'total-motor-service-2.test')) {
    curl.exe --noproxy '*' -sS --max-time 4 -o NUL -w '%{http_code} %{url_effective}\n' "http://${tmsHost}:443/total-motor-service-2/docs/PRD.md"
}
```

F14 mencadangkan `httpd.conf`, `httpd-ssl.conf`, `00-default.conf`, dan `auto.total-motor-service-2.test.conf` ke `%TEMP%\tms2-apache-20261209-161919`, di luar DocumentRoot. Include baru adalah `C:\laragon\etc\apache2\sites-enabled\total-motor-service-2-access.conf`. Setelah reload, `Get-FileHash` menunjukkan keempat file asli sama dengan backup dan file baru sama dengan salinan yang disiapkan. `httpd.exe -t -D DUMP_INCLUDES` mengonfirmasi pemuatan include baru. Hanya include tersebut yang ditambahkan.

Percobaan reload pertama memakai `httpd.exe -k restart`. Pemulihan dilakukan dengan melepas include baru dan menjalankan `httpd.exe -t` kembali. Setelah memasang ulang include dan lulus `-t`, percobaan kedua mengonfirmasi path executable proses induk dari `logs/httpd.pid` lalu mengirim event graceful restart Windows milik proses tersebut. Kode Apache 2.4.54 menangani event ini dengan memulai ulang worker. [Sumber Apache MPM WinNT](https://github.com/apache/httpd/blob/2.4.54/server/mpm/winnt/mpm_winnt.c)

F15–F16 diulang setelah reload. Uji PHP dan lint juga dijalankan ulang dengan hasil yang sama seperti F01–F03.

```powershell
$tmsPaths = @('','public/','app/bootstrap.php','config/app.php','database/migrations/','docs/PRD.md','routes/','storage/logs/','tests/environment.php','.env','.env.example','.git/HEAD','README.md','AGENTS.md')
foreach ($tmsPort in @(80, 443)) {
    foreach ($tmsPath in $tmsPaths) {
        curl.exe --noproxy '*' -sS --max-time 4 -o NUL -w '%{http_code} %{url_effective}\n' "http://localhost:${tmsPort}/total-motor-service-2/$tmsPath"
    }
}
foreach ($tmsHost in @('127.0.0.1','total-motor-service-2.test')) {
    curl.exe --noproxy '*' -sS --max-time 4 -o NUL -w '%{http_code} %{url_effective}\n' "http://${tmsHost}:443/total-motor-service-2/docs/PRD.md"
}
foreach ($tmsUrl in @('http://total-motor-service-2.test/','http://total-motor-service-2.test/assets/css/setup.css','http://localhost/','http://kkn-desa-paluh.test/','http://manajemen-bengkel.test/')) {
    curl.exe --noproxy '*' -sS --max-time 4 -o NUL -w '%{http_code} %{url_effective}\n' $tmsUrl
}
foreach ($tmsUrl in @('https://localhost/total-motor-service-2/docs/PRD.md','https://total-motor-service-2.test/')) {
    & 'C:\laragon\bin\laragon\utils\curl.exe' --noproxy '*' -ksS --max-time 5 -o NUL -w '%{http_code} %{url_effective}\n' $tmsUrl
}
```

## Kendala dan batas cakupan

- PATH ke PHP 8.1.10 diatasi dengan executable PHP 8.3.37. Konfigurasi PATH, PHP, dan MySQL tetap seperti sebelumnya.
- `.htaccess` proyek berlaku pada default vhost port 80. Untuk port 443, include proyek menolak akses pada server utama dengan `AllowOverride None`. Ulangi F15–F16 jika vhost, listener atau aturan akses Apache berubah. Panduan tersedia di [README](../README.md).
- Koneksi database, parser DBML, migrasi, locking dan integritas data belum diuji pada Phase 01. F02 menguji driver dan F12 memeriksa versi biner. Validasi D09 mengikuti Phase 02 dan modul terkait.

## Hasil aktual Phase 02

Pengujian pada 9 Desember 2026 (WIB) memakai Windows/Laragon, PHP CLI 8.3.37 NTS, MySQL Community Server 8.0.30 pada port 3306, dan Apache 2.4.54. Data fixture berada di `total_motor_service_2_test`. `PASS` untuk skenario negatif berarti operasi ditolak sesuai hasil yang diharapkan.

| ID | Hasil yang diharapkan | Hasil aktual dan batas uji | Status |
|---|---|---|---|
| DB01 | PHP target, PDO MySQL, dan fondasi valid | Lint 13 file PHP tanpa error. `tests/environment.php` 8/8 PASS. Koneksi PDO ke server aktual berhasil dengan native prepared statements, exception mode, sesi `+07:00`, utf8mb4, mode ketat dan FK aktif. | PASS |
| DB02 | Kedua skema tersedia dan migrasi dapat diulang | Awalnya kedua skema belum tersedia. DDL dijalankan pertama kali di skema uji dan diterima untuk 15 tabel. Runner membangun skema lokal dari kosong dengan 15 tabel baru. Pengulangan di kedua skema menghasilkan 0 tabel baru dan 15 sudah sesuai. `--verify` juga exit 0 sesudah fixture dan perubahan penghitung auto-increment. | PASS |
| DB03 | Skema yang berbeda ditolak sebelum penulisan | Salinan SQL dengan `users.username VARCHAR(51)` dibandingkan dengan skema uji aktual `VARCHAR(50)`. Runner keluar 1 dan melaporkan drift pada `users`. Runner asli memverifikasi ulang 15 tabel. Uji ini memakai salinan definisi tanpa mengubah skema aktual. | PASS |
| DB04 | Baseline MySQL, DBML dan dokumentasi selaras | 15 tabel, 122 kolom, 15 PK, 6 UNIQUE, 22 FK internal, 23 CHECK aktif, dan 35 indeks sekunder. Seluruh tabel InnoDB, `utf8mb4_0900_ai_ci`. Parser `@dbml/core 13.1.1` cocok dengan metadata MySQL, termasuk tipe, default, nullability, enum, kolom indeks, ekspresi CHECK, dan aksi FK. Nama tabel/kolom dan pasangan FK juga cocok dengan PRD dan DATABASE.md. DBML dipakai untuk ERD. | PASS |
| DB05 | UNIQUE, FK, NOT NULL, enum, dan CHECK menolak data invalid | Enam duplikasi ditolak `1062`. FK yang tidak tersedia ditolak `1452`, penghapusan induk bersejarah ditolak `1451`, NOT NULL ditolak `1048`, dan enum invalid ditolak `1265`. CHECK menolak qty invalid, stok negatif, sisa batch invalid, identitas transaksi/detail yang salah, diskon di luar rentang, kembalian transfer, dan sumber mutasi tidak konsisten dengan kode `3819`. Bukti per skenario dicetak oleh fixture. | PASS |
| DB06 | Relasi model data menyimpan kasus yang valid | Dua kendaraan untuk satu pelanggan, servis campuran, retail lunas tanpa kendaraan, dua pembayaran senilai Rp240.000, refund parsial, pengembalian ke alokasi asal, serta jadwal dan riwayat pengingat berhasil disimpan. Snapshot nama/nopol, harga jual Rp80.000 dan HPP Rp160.000 bertahan saat pemilik dan harga master berubah. Ini uji penyimpanan data. | PASS |
| DB07 | FIFO dan klasifikasi kas keluar dapat direkonsiliasi | Dua batch bertanggal sama dipilih menurut `id_batch`. Penjualan 3 unit menghasilkan omzet Rp240.000, HPP Rp160.000, laba kotor Rp80.000, dan sisa 4 unit bernilai Rp240.000. Rekonsiliasi menunjukkan qty yang belum dialokasikan kembali = 0. Kas keluar pembelian Rp300.000. Stok awal dan pengembalian memiliki sumber terpisah. | PASS |
| DB08 | Transaksi mencegah perubahan parsial dan mendukung locking | Dua sesi menguji row lock pada batch. Sesi kedua gagal dengan `1205` setelah batas tunggu 1 detik. Rollback mengembalikan jumlah baris pada seluruh 15 tabel. Pengujian ini memverifikasi mekanisme InnoDB. | PASS |
| DB09 | Seeder dapat diulang dan perintah aman untuk target lokal/uji | Fixture menyimpan hash yang lolos `password_verify()`. Seeder yang diulang mempertahankan akun dan hash. Migrasi, seeder, dan fixture menolak `APP_ENV=production`. Nama skema uji yang salah dan kredensial dummy tidak valid ditolak. Pesan kegagalan koneksi bebas username/password. Administrator lokal belum dibuat. | PASS |
| DB10 | Halaman dan CSS tetap dilayani. Berkas internal tertutup | GET halaman dan CSS `200`, dan isi memuat penanda yang diharapkan. 27/27 pemeriksaan internal ditolak. Vhost memberi `403` pada .env dan delapan `404` untuk berkas lainnya. Akses lewat prefiks proyek di localhost port 80 dan 443 masing-masing 9/9 `403`. Port 443 diperiksa melalui HTTP sesuai konfigurasi Phase 01. | PASS |
| DB11 | Bukti pengujian modul dan pemulihan DDL terpisah dari baseline | Injeksi kegagalan DDL parsial belum dijalankan. Pemulihan per tabel didukung oleh preflight dan eksekusi ulang, yang sudah diverifikasi pada skema yang cocok. Pengujian konkurensi alokasi, idempotensi request pada alur aplikasi, status pembayaran, pembatasan refund kumulatif, supersesi jadwal dan backup/restore mengikuti fase modul tersebut. | Belum dijalankan |

### Perintah Phase 02

Jalankan perintah inti dari root proyek dengan konfigurasi privat sebagaimana dijelaskan di README. Fixture mencetak **45/45 PASS** dengan exit `0`.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
$tmsMysql = 'C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe'
& $tmsPhp -v
& $tmsMysql --no-defaults --version
& $tmsPhp tests/environment.php
rg --files --hidden -g '*.php' -g '!storage/**' | ForEach-Object { & $tmsPhp -l $_ }

$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php
& $tmsPhp database/migrate.php --verify

$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php
& $tmsPhp tests/database.php
& $tmsPhp database/migrate.php --verify
Remove-Item Env:APP_ENV
```

DB03 menjalankan salinan `database/migrate.php` sebagai `storage/drift-test.php` dengan direktori migrasi `storage/drift-migrations/` dan perubahan panjang username pada salinan DDL. Guard DB09 diuji dengan mengulangi command CLI pada `APP_ENV=production`, memakai `DB_TEST_NAME=total_motor_service_2` untuk uji isolasi, serta memakai kredensial dummy invalid pada profil uji. Tiap uji negatif keluar 1.

DB04 memakai metadata `information_schema.COLUMNS`, `STATISTICS`, `TABLE_CONSTRAINTS`, `CHECK_CONSTRAINTS`, `KEY_COLUMN_USAGE` dan `REFERENTIAL_CONSTRAINTS`. Parser dan hasil export dipasang/disimpan di `storage/dbml-validation/`, di luar DocumentRoot dan Git. Bentuk parse minimum dapat diulang dengan perintah berikut. [Sintaks resmi DBML](https://dbml.dbdiagram.io/docs/)

```powershell
npm.cmd install --prefix storage/dbml-validation --no-save --ignore-scripts --no-audit --no-fund @dbml/core@13.1.1
@'
const fs = require('node:fs');
const { Parser } = require('./storage/dbml-validation/node_modules/@dbml/core');
const { tables, refs } = new Parser().parse(fs.readFileSync('database/schema.dbml', 'utf8'), 'dbmlv2').schemas[0];
console.log(tables.length, tables.reduce((sum, table) => sum + table.fields.length, 0), refs.length);
'@ | node.exe
```

DB10 memakai GET pada vhost khusus dan prefiks localhost. Pengecekan isi memakai penanda HTML `<h1>Penyiapan Proyek</h1>` dan selector `.brand{` di CSS. Isi respons internal diabaikan.

```powershell
$tmsOrigin = 'http://total-motor-service-2.test'
foreach ($tmsPath in @('', 'assets/css/setup.css')) {
    curl.exe --noproxy '*' -sS --max-time 5 -o NUL -w '%{http_code} %{url_effective}\n' "$tmsOrigin/$tmsPath"
}
$tmsPaths = @('.env', 'config/app.php', 'config/database.php', 'docs/PRD.md', 'database/migrations/001_baseline.sql', 'database/schema.dbml', 'database/seed-admin.php', 'storage/logs/app.log', 'tests/database.php')
foreach ($tmsPath in $tmsPaths) {
    curl.exe --noproxy '*' -sS --max-time 5 -o NUL -w '%{http_code} %{url_effective}\n' "$tmsOrigin/$tmsPath"
    foreach ($tmsPort in @(80, 443)) {
        curl.exe --noproxy '*' -sS --max-time 5 -o NUL -w '%{http_code} %{url_effective}\n' "http://localhost:${tmsPort}/total-motor-service-2/$tmsPath"
    }
}
```

## Phase 03 — Design System & Layout

Pengujian pada 9 Desember 2026 (WIB) memakai PHP 8.3.37 NTS dan MySQL 8.0.30 di Laragon, Node.js 24.18.0, npm 12.0.2, Playwright Core 1.65.2, dan Chrome 158.0.8127.108.

| ID | Pemeriksaan | Hasil aktual |
|---|---|---|
| UI01 | `node --version`, `npm.cmd --version`, `npm.cmd ci --no-audit --no-fund --cache storage/npm-cache --fetch-retries=0`, dan `npm.cmd ls --depth=0` | Lulus. Instalasi dari lockfile menambahkan 35 paket. npm memblokir skrip instalasi opsional `@parcel/watcher`. Aset berhasil dibangun dengan paket biner yang terpasang. Versi langsung adalah Tailwind CSS dan CLI 4.3.2, Poppins 5.3.1, dan Lucide Static 1.89.0. |
| UI02 | `npm.cmd run build`, `npm.cmd run check:js`, lint PHP, dan `tests/environment.php` | Lulus. Build menghasilkan CSS minified dan aset lokal. Semua berkas JavaScript aplikasi, 47 berkas PHP, dan 8 pemeriksaan environment lulus. `npm.cmd run dev` mencapai startup CLI. Mode watch kontinu belum diuji pada terminal interaktif. |
| UI03 | `APP_ENV=test`, `tests/database.php`, dan `database/migrate.php --verify` | Lulus. Constraint, snapshot, FIFO, locking dan rollback lulus pada `total_motor_service_2_test`. Verifikasi melaporkan `baru 0 \| sudah sesuai 15`. |
| UI04 | Smoke HTTP di vhost Laragon | GET `/`, `/dev/ui`, versi dengan trailing slash/query, CSS setup dan app, empat modul/script JS, empat font, sprite, serta favicon menghasilkan 200. POST showcase menghasilkan 405. |
| UI05 | Loopback server PHP port 18303 dan proteksi direktori internal | Mode `production` dan `test` memberi 200 untuk setup dan 404 untuk showcase, trailing slash, serta `/index.php/dev/ui`. Vhost Laragon memberi 403 untuk `.env` dan 404 untuk file privat yang diuji. Akses lewat prefiks proyek pada default `localhost` port 80 dan 443 memberi 403. |
| UI06 | Chrome headless, viewport 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 | Keempat ukuran lulus. Tema sistem, toggle, reload, Poppins/Lucide, skip link, fokus, modal/Escape/validasi, konfirmasi, dropdown, toast, filter/paginasi dan empty state diperiksa. Sidebar 256/72 px, tooltip, dan persistensi lulus di desktop/laptop. Drawer dan fokus bertingkat, navigasi bawah, peralihan ke kartu pada 390 px, serta jarak konten terakhir lulus pada tablet/mobile. Tidak ada overflow horizontal, request gagal, error konsol atau JavaScript pada rangkaian akhir. |
| UI07 | Kontras token, reduced motion, dan lebar tambahan 320 px | Lulus. Nilai minimum dari 12 pasangan teks/latar adalah 4,83:1 pada kedua tema. Chrome menerapkan satu iterasi animasi pada emulasi reduced motion. Halaman dan panel notifikasi berada dalam viewport 320 px. |
| UI08 | Tinjauan tangkapan layar dan pemeriksaan manual perangkat | Tangkapan layar kedua tema tersedia secara lokal di `storage/ui-testing/` dan ditinjau pada viewport desktop, laptop, tablet, dan mobile. Perangkat fisik, safe area perangkat berponi, date picker native lintas browser, dan pembaca layar belum diuji. |

Perintah CLI dan HTTP yang dipakai untuk verifikasi utama

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
rg --files -g '*.php' -g '!node_modules/**' -g '!storage/**' | ForEach-Object { & $tmsPhp -l $_ }
& $tmsPhp tests/environment.php
$env:APP_ENV = 'test'
& $tmsPhp tests/database.php
& $tmsPhp database/migrate.php --verify
Remove-Item Env:APP_ENV

curl.exe --noproxy '*' -sS -o NUL -w '%{http_code}' http://total-motor-service-2.test/dev/ui
curl.exe --noproxy '*' -sS -X POST -o NUL -w '%{http_code}' http://total-motor-service-2.test/dev/ui
curl.exe --noproxy '*' -sS -o NUL -w '%{http_code}' http://localhost:443/total-motor-service-2/frontend/app.css
node storage/ui-testing/phase03.mjs
node storage/ui-testing/contrast.mjs
```

Skrip browser dan tangkapan layar merupakan artefak lokal di `storage/ui-testing/`. npm memasang Playwright Core di direktori tersebut untuk mengendalikan Chrome yang sudah terpasang. Uji mode produksi memakai environment proses server PHP loopback agar konfigurasi Apache dan `.env` lokal tetap dapat dipakai selama pengujian.

### Perbaikan spinner Phase 03

| Pemeriksaan | Hasil aktual |
|---|---|
| `npm.cmd run build` dan `npm.cmd run check:js` | Lulus. CSS produksi berhasil dibangun ulang dan pemeriksaan sintaks JavaScript lulus. |
| `node storage/ui-testing/spinner.mjs` | Lulus pada 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844, masing-masing dalam tema terang dan gelap. Browser memverifikasi rotasi 360° hanya pada SVG, warna token `#EA580C`, durasi 900 ms, serta pengulangan linear. Pengukuran pada tujuh titik waktu menunjukkan pusat ikon tetap sejajar dengan pusat pembungkus dan posisi serta ukuran kedua komponen tetap sama. Reduced motion menonaktifkan animasi pada kedua ikon. |
| `node storage/ui-testing/phase03.mjs` dan `node storage/ui-testing/contrast.mjs` | Regresi showcase lulus pada empat viewport acuan. Pemeriksaan token teks/latar, reduced motion, dan dropdown notifikasi pada lebar 320 px juga lulus. |

Skrip uji spinner dijalankan di Chrome headless dan disimpan sebagai artefak lokal di `storage/ui-testing/`.

### Perbaikan alignment shell Phase 03

| Pemeriksaan | Hasil aktual |
|---|---|
| `npm.cmd run build` | Lulus. CSS produksi berhasil dibangun ulang. |
| `node storage/ui-testing/shell-alignment.mjs` | Lulus di Chrome pada 1440 × 1024 dan 1366 × 768 untuk tema terang/gelap dan sidebar 256/72 px. Kedua header diukur 64 px dengan batas bawah identik saat halaman di posisi awal dan setelah digulir. Ikon dan wordmark dua baris terpusat vertikal pada sidebar expanded. Ikon terpusat pada sidebar collapsed. |
| Perbandingan layout tablet/mobile dengan CSS dari `f79993f` | Lulus pada 768 × 1024 dan 390 × 844 untuk kedua tema. Posisi dan dimensi topbar, drawer, konten, dan navigasi bawah cocok dengan baseline. Tangkapan layar shell dan drawer ditinjau dari artefak lokal `storage/ui-testing/shell-*.png`. |
| `node storage/ui-testing/spinner.mjs` dan `node storage/ui-testing/phase03.mjs` | Lulus pada empat viewport acuan. Perbaikan spinner dan perilaku showcase lulus uji ulang setelah perubahan shell. |

### Review manual Phase 03

1. Buka `http://total-motor-service-2.test/dev/ui` pada perangkat fisik dengan `APP_ENV=local`. Ulangi di kedua tema dan muat ulang untuk memeriksa persistensi.
2. Pada perangkat berponi, putar layar dan gulir hingga **Kondisi Data**. Periksa jarak topbar, navigasi bawah, posisi toast, dan keyboard saat fokus pada input.
3. Buka drawer, pilih placeholder modul, tutup dialog, lalu tutup drawer. Coba tanggal di browser target dan amati keterbacaan kontrol asli perangkat.
4. Dengan pembaca layar, periksa nama tautan dan tombol ikon, fokus awal/kembali pada dialog, pembacaan kesalahan formulir, ringkasan paginasi, dan pengumuman toast.

## Phase 04 — Authentication & Security

Pengujian pada 9 Desember 2026 (WIB) memakai Windows/Laragon, PHP 8.3.37 NTS, MySQL 8.0.30, dan Node.js 24.18.0. Runner HTTP memakai proses PHP pada loopback, skema `total_motor_service_2_test`, dan fixture administrator dari seeder Phase 02. Runner menghapus akun serta direktori runtime uji setelah berjalan.

| ID | Perintah dan hasil yang diharapkan | Hasil aktual | Status |
|---|---|---|---|
| AU01 | `node tests/authentication.mjs`. Hanya kredensial akun aktif memberi akses. | Hash terverifikasi. Username di-trim dan password diuji dengan spasi awal serta akhir. Username salah, password salah, dan akun nonaktif memperoleh pesan generik. | PASS |
| AU02 | Runner HTTP. Input kosong, bentuk array, password terlalu panjang/NUL, metakarakter SQL dan markup harus ditangani aman. | Input invalid ditolak server dan diarahkan kembali ke pesan inline. Markup tampil ter-escape dalam atribut HTML. Password tidak muncul dalam respons. | PASS |
| AU03 | Runner HTTP. Akses dashboard memerlukan sesi aktif, redirect tetap internal, dan ID sesi harus diganti saat login. | Root dan dashboard tamu memberi 302 ke login. ID tak dikenal ditolak strict mode. Login memberi 303 ke dashboard, termasuk ketika parameter URL mengusulkan origin lain. ID sebelum login kehilangan akses. Dashboard menampilkan nama dummy dari database dan meng-escape markup di dalamnya. | PASS |
| AU04 | Runner HTTP. Timeout idle, masa absolut, penonaktifan akun, dan logout mencabut akses. | Idle 2 detik dan masa absolut 5 detik diuji terpisah. Permintaan berkala mempertahankan sesi sampai batas absolut. Akun yang dinonaktifkan terputus saat membuka dashboard. Logout menghapus cookie dan sesi. Pemakaian ulang cookie lama kembali ke login. | PASS |
| AU05 | Runner HTTP. CSRF login dan logout harus menerima token sah, menolak token hilang, salah, atau milik sesi lain, serta menolak metode yang tidak terdaftar. | Token sah berhasil melalui field login dan header Fetch untuk logout. Token salah atau kosong menghasilkan 403, termasuk respons JSON. GET logout, PUT login dan POST dashboard menghasilkan 405. Token berubah setelah login. | PASS |
| AU06 | Runner HTTP. Pembatas lintas sesi harus bertahan pada request paralel dan pulih setelah jendela berakhir. | Delapan permintaan gagal dari sesi berbeda pada dua proses PHP bersama menghasilkan empat 303 dan empat 429. Sesi baru, variasi kapitalisasi, serta header IP palsu tetap dibatasi. Login sah berhasil setelah `Retry-After`. Percobaan lintas username mencapai batas alamat terpisah. | PASS |
| AU07 | Runner HTTP. Verifikasi kebijakan cookie, kesalahan database, dan proteksi showcase. | Cookie HTTP memiliki HttpOnly dan SameSite=Lax. Sinyal HTTPS dari router uji menambahkan Secure. Mode produksi menolak HTTP dengan 403 walau header proxy diajukan. Showcase mengembalikan 404 pada test/production. Konfigurasi MySQL uji yang sengaja gagal memberi 500 generik. | PASS |
| AU08 | Lint PHP, `tests/environment.php`, `npm.cmd run check:js`, `node --check` untuk kedua skrip uji, dan `npm.cmd run build`. | 67 file PHP tanpa syntax error, 8 pemeriksaan environment PASS, sintaks JavaScript lulus, dan CSS produksi terbangun dengan Tailwind 4.3.2. | PASS |
| AU09 | `APP_ENV=test`, `tests/database.php`, dan `database/migrate.php --verify` pada test serta lokal. Baseline harus tetap valid. | Constraint, snapshot, rollback, locking, dan rekonsiliasi FIFO lulus. Verifikasi melaporkan 15 tabel cocok dan 0 tabel baru pada kedua skema. Pemeriksaan sesudah runner mendapati 0 akun fixture autentikasi tersisa. | PASS |
| AU10 | `curl.exe` ke vhost Laragon serta prefiks proyek pada default `localhost` port 80/443. | 21 URL sesuai ekspektasi. Root dan dashboard tamu 302, login, showcase lokal dan aset 200, GET logout 405. Berkas privat memberi 404, dotfiles terlarang 403, dan semua URL dengan prefiks proyek di default localhost yang diuji memberi 403. | PASS |
| AU11 | `node storage/ui-testing/phase03.mjs`. Showcase Phase 03 tetap berfungsi. | Chrome lulus pada 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844. Tema, navigasi, fokus, Poppins, Lucide, overlay, filter, tabel dan umpan balik berfungsi tanpa aset gagal. | PASS |
| AU12 | `node tests/authentication.mjs --browser`. Form harus lulus pemeriksaan tema, viewport, keyboard, loading, dan logout. | Chrome 158.0.8127.108 dan Playwright Core 1.65.2 lulus pada 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844 dalam tema terang serta gelap. Periksa overflow, aset, Poppins/Lucide, tab dan fokus, validasi inline, toggle password, spinner/button loading, nama akun, konfirmasi keluar, tombol Back, dan browser storage. | PASS |

Perintah untuk mengulang pemeriksaan utama

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
rg --files -g '*.php' -g '!node_modules/**' -g '!storage/**' | ForEach-Object { & $tmsPhp -l $_ }
& $tmsPhp tests/environment.php
npm.cmd run check:js
node --check tests/authentication.mjs
node --check tests/auth-browser.mjs
npm.cmd run build

$env:APP_ENV = 'test'
& $tmsPhp tests/database.php
& $tmsPhp database/migrate.php --verify
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
Remove-Item Env:APP_ENV
node tests/authentication.mjs --browser

$tmsOrigin = 'http://total-motor-service-2.test'
foreach ($tmsPath in @('/', '/login', '/dashboard', '/logout', '/dev/ui', '/assets/css/app.css', '/assets/js/login.js', '/app/bootstrap.php', '/config/auth.php', '/database/migrations/001_baseline.sql', '/docs/PRD.md', '/frontend/app.css', '/storage/auth/local/sessions/', '/tests/auth-fixture.php', '/.env', '/.git/config')) {
    curl.exe --noproxy '*' -sS -o NUL -w '%{http_code} %{url_effective}\n' "$tmsOrigin$tmsPath"
}
foreach ($tmsPath in @('public/', '.env', 'docs/PRD.md')) {
    curl.exe --noproxy '*' -sS -o NUL -w '%{http_code} %{url_effective}\n' "http://localhost/total-motor-service-2/$tmsPath"
}
foreach ($tmsPath in @('docs/PRD.md', 'storage/auth/local/sessions/')) {
    curl.exe --noproxy '*' -sS -o NUL -w '%{http_code} %{url_effective}\n' "http://localhost:443/total-motor-service-2/$tmsPath"
}
```

### Review manual Phase 04

1. Buat akun dengan prompt privat dari [README](../README.md#membuat-administrator-awal). Buka `/dashboard` melalui jendela privat di `http://total-motor-service-2.test` dan pastikan formulir login tampil.
2. Coba form kosong, password salah, dan tampilkan/sembunyikan password. Periksa fokus, pesan inline, dan indikator loading di kedua tema. Buka halaman pada perangkat mobile untuk memeriksa keterbacaan ketika keyboard tampil.
3. Masuk dengan akun aktif dan pastikan shell menampilkan nama pada tabel `users`. Pada Dashboard Phase 12.2, tunggu ringkasan enam KPI. Pilih **Keluar** lewat dropdown atau sidebar, batalkan sekali, lalu konfirmasi. Buka kembali `/dashboard` dan gunakan tombol Back untuk memastikan browser kembali ke login.
4. Tinjau `/dev/ui` dalam mode `local` untuk memeriksa komponen Phase 03. Gunakan runner untuk skenario rate limit dan timeout supaya percobaan uji terpisah dari akun Laragon.

Tangkapan layar delapan kombinasi viewport/tema tersimpan lokal di `storage/ui-testing/phase04/`. Pemeriksaan cookie Secure memakai sinyal server yang disimulasikan. TLS deployment, perangkat fisik, dan pembaca layar belum diuji pada Phase 04.

### Penyiapan akun administrator lokal

| Perintah | Hasil aktual | Status |
|---|---|---|
| PHP 8.3.37 `-l` pada `database/seed-admin.php`, `database/seeders/administrator.php`, dan `tests/database.php` | Ketiga berkas lolos lint. | PASS |
| `APP_ENV=test` dan `tests/database.php` | Fixture yang sudah ada membuktikan nama kustom tersimpan, password terverifikasi sebagai hash, akun aktif, dan pemanggilan ulang mempertahankan akun. Rollback mengembalikan jumlah baris. | PASS |
| `APP_ENV=local` dan `database/migrate.php --verify` | Skema `total_motor_service_2` memuat 15 tabel yang cocok dan 0 tabel baru. | PASS |
| `GET /login` dengan `curl.exe` | Halaman login merespons 200. | PASS |
| Review operator pada 9 Desember 2026 | Pengguna mengonfirmasi pembuatan akun lokal, login, akses ke dashboard sementara, dan logout. | PASS (konfirmasi pengguna) |

## Phase 05.1 — Data Pelanggan

Pengujian pada 9 Desember 2026 (WIB) memakai PHP 8.3.37 NTS, MySQL 8.0.30, Node.js 24.18.0, dan Chrome 158.0.8127.108 di Windows/Laragon. Runner membuka PHP loopback menggunakan `APP_ENV=test` dan `total_motor_service_2_test`. Fixture beridentitas acak dibersihkan dan tabel pelanggan uji kembali kosong.

| Pemeriksaan | Hasil aktual | Status |
|---|---|---|
| `node tests/authentication.mjs --customers --browser` | Guest dialihkan ke login atau memperoleh 401 untuk JSON. Akun administrator dummy membuka modul, ringkasan nol dan empty state. | PASS |
| Validasi dan keamanan HTTP | Nama kosong, tipe salah, panjang berlebih, WhatsApp kosong atau salah, alamat berkarakter kontrol, ID tidak valid atau pelanggan yang tidak ditemukan, metode salah, JSON rusak dan CSRF kosong/salah ditolak. Pengujian karakter SQL, wildcard literal dan markup membuktikan pencarian tetap literal serta output ter-escape. | PASS |
| Tambah, daftar, cari dan filter | Nama dinormalisasi. Format 08, 62 dan +62 menghasilkan nomor yang setara. Alamat kosong tersimpan sebagai `NULL`. Pelanggan baru aktif, nomor yang sama boleh dipakai, dan dua POST bersamaan dengan kunci sama menghasilkan satu ID. Ringkasan, pencarian nama/WhatsApp, filter status, reset dan paginasi konsisten. | PASS |
| Detail, edit dan perubahan status | Kendaraan aktual dan hitungan riwayat muncul. Edit dengan versi kedaluwarsa ditolak. Nonaktif dan aktif kembali memperbarui daftar dan ringkasan. Kendaraan, transaksi, serta snapshot nomor dan pesan pengingat fixture tetap identik. | PASS |
| Hapus dan konkurensi | Konfirmasi eksplisit wajib. Hapus tanpa referensi berhasil dan halaman kembali ke halaman terakhir yang valid. Kendaraan atau transaksi menghalangi hapus. Saat koneksi lain menyimpan kendaraan bersamaan, permintaan hapus menunggu lalu ditolak dengan 409. | PASS |
| Gangguan layanan | Koneksi uji ke port MySQL yang salah menghasilkan 500 generik. Simulasi respons 500 di Chrome mempertahankan nilai isian, menyediakan pesan kesalahan, dan hanya menampilkan toast setelah penyimpanan berikutnya berhasil. | PASS |
| Browser desktop, laptop, tablet dan ponsel | Chrome 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844, masing-masing light/dark. Delapan kombinasi lulus uji tabel 44 px atau kartu ponsel, sidebar/Menu, dropdown, fokus dan Escape, dialog scroll, spinner ikon, toast, submit tunggal, serta overflow. | PASS |
| `npm.cmd run build`, `npm.cmd run check:js`, `node --check` skrip tes, dan PHP `-l` | Aset Tailwind/Lucide berhasil dibangun, sintaks JavaScript lulus, dan 77 file PHP aplikasi dan tes lolos lint. | PASS |
| Phase 01, `tests/environment.php` dan smoke `curl.exe` | PHP, PDO, WIB, IDR dan direktori log lulus. Vhost memberi 302 menuju login dari root dan pelanggan untuk guest, 200 pada login dan JS pelanggan, 404 untuk controller internal. Jalur controller melalui default localhost port 80 dan 443 memberi 403. | PASS |
| Phase 02, `database/migrate.php --verify` dan `tests/database.php` | Skema lokal dan test cocok dengan 15 tabel baseline. Regresi seeder, relasi, FIFO, pembayaran, locking dan rollback lulus di skema test. | PASS |
| Phase 03, skrip showcase, spinner dan alignment di `storage/ui-testing/` | Showcase lulus di empat viewport. Spinner, pembungkus statis dan reduced motion lulus di kedua tema. Topbar/sidebar 64 px, sidebar 256/72 px, drawer dan navigasi bawah sesuai baseline. | PASS |
| Phase 04, `node tests/authentication.mjs --browser` | Regresi autentikasi, sesi, CSRF, rate limit, deployment, serta delapan kombinasi login/logout Chrome lulus. | PASS |

### Menjalankan ulang

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp tests/environment.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/database.php
Remove-Item Env:APP_ENV
npm.cmd run build
npm.cmd run check:js
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --browser
node storage/ui-testing/phase03.mjs
node storage/ui-testing/spinner.mjs
node storage/ui-testing/shell-alignment.mjs
```

### Review manual Phase 05.1

1. Masuk dengan akun administrator lokal, lalu pilih **Pelanggan** atau buka `http://total-motor-service-2.test/pelanggan`. Pada ponsel buka melalui **Menu**.
2. Periksa ringkasan, daftar atau empty state, filter dan Reset Filter. Gunakan daftar yang tersedia untuk meninjau nomor, status, detail kendaraan, dan riwayat. Bergerak dengan Tab dan tutup modal dengan Escape. Ganti tema melalui kontrol topbar.
3. Jalankan runner Chrome untuk mengulang tambah dengan validasi, edit, nonaktif, aktif kembali, dan hapus dengan fixture terisolasi. Untuk review hasil visual, gunakan tangkapan layar di `storage/ui-testing/phase05-1/`.

Perangkat fisik dan pembaca layar belum diuji. Kata kunci pencarian dikirim dalam badan permintaan dan filter direset saat halaman dibuka ulang. Validasi WhatsApp memeriksa format nomor. Penerapan guard pemilihan pelanggan dan kendaraan untuk transaksi baru mengikuti phase yang menyediakan transaksi.

## Latar foto halaman login

| Pemeriksaan pada 9 Desember 2026 (WIB) | Hasil aktual | Status |
|---|---|---|
| `npm.cmd run build`, `npm.cmd run check:js`, `node --check tests/auth-browser.mjs` dan PHP 8.3.37 `-l app/Views/pages/login.php` | Build Tailwind dan pemeriksaan sintaks lulus. | PASS |
| HTTP Laragon melalui `curl.exe` | `/login` merespons 200. `/assets/images/login-bg.webp` merespons 200 sebagai `image/webp` dengan 246.036 byte. | PASS |
| `node tests/authentication.mjs --browser` | Regresi HTTP dan browser lulus di skema test. Chrome memuat dan mendekode gambar, memverifikasi `cover`, tinggi latar, serta form di dalam viewport tanpa overflow horizontal. Empat viewport (1440 × 1024, 1366 × 768, 768 × 1024, 390 × 844) lulus dalam kedua tema. | PASS |

Tangkapan layar tersedia di `storage/ui-testing/phase04/login-background/`. Perangkat fisik belum diuji pada perubahan ini.

Penyesuaian gradasi horizontal lulus build Tailwind dan regresi `node tests/authentication.mjs --browser` pada kedelapan kombinasi viewport dan tema. Pemeriksaan visual pada 1440 × 1024 dan 390 × 844 menunjukkan foto tetap terlihat di kiri dan sisi kanan lebih gelap di sekitar form. Halaman login, CSS hasil build, dan WebP merespons HTTP 200 di Laragon.

## Phase 05.2 — Data Kendaraan

Pengujian pada 9 Desember 2026 (WIB) memakai PHP 8.3.37 NTS, MySQL 8.0.30, Node.js 24.18.0 dan Chrome 158.0.8127.108 pada Windows/Laragon. Runner memakai proses PHP loopback dan skema `total_motor_service_2_test`. Fixture memakai identitas acak dan dibersihkan setelah uji.

| Pemeriksaan | Hasil aktual | Status |
|---|---|---|
| Route, daftar dan pemilih | Guest mendapat 302 pada HTML dan 401 pada JSON. Administrator dapat membaca empty state. Ringkasan global tetap konsisten saat daftar difilter. Pencarian nomor polisi, merek, model, pemilik, dan pencarian pemilih dengan WhatsApp berhasil. Paginasi menampilkan 10 baris dan membatasi halaman berlebih. Pemilih menyaring pelanggan nonaktif dan pemilik asal pada alur transfer. | PASS |
| Tambah, edit, detail | Tahun opsional tersimpan NULL. Tahun di luar rentang, tipe salah, pemilik nonaktif/hilang dan field kosong ditolak. Nomor polisi unik terhadap kapitalisasi, whitespace dan data lama yang masih berspasi. Dua POST dengan kunci sama memakai satu ID. INSERT bersamaan yang menunggu indeks UNIQUE menghasilkan error inline. Edit mengabaikan ID pemilik dan status dari payload. Detail menampilkan jumlah transaksi, servis selesai, jadwal aktual, pemilik dan statusnya. | PASS |
| Transfer dan rollback | Tujuan sama, tidak aktif, atau hilang ditolak. Dua koneksi yang memakai versi awal sama menghasilkan satu transfer dan satu konflik 409. Penonaktifan tujuan yang mengunci baris lebih dulu membuat transfer ditolak setelah status terbaru terbaca. Penguncian satu baris jadwal memaksa timeout saat transfer dan membuktikan perubahan pemilik di-rollback. Transfer berhasil mengubah jadwal aktif menjadi nonaktif dan mempertahankan jadwal digantikan, FK pelanggan transaksi, snapshot nama/nomor polisi, dan pengingat historis. Transfer balik mempertahankan status jadwal. | PASS |
| Aktivasi, penghapusan dan integrasi pelanggan | Penonaktifan kendaraan mempertahankan jadwal aktif. Status kendaraan bisa aktif ketika pemiliknya nonaktif. Aktivasi ulang mempertahankan jadwal yang nonaktif. Hapus dengan konfirmasi berhasil pada kendaraan bebas transaksi. Hapus ditolak dengan 409 saat transaksi telah ada atau baru masuk secara bersamaan. Daftar dan jumlah kendaraan pelanggan lama/baru berubah sesuai transfer, atribusi transaksi tetap pada pelanggan asal, dan pelanggan yang masih memiliki kendaraan tidak dapat dihapus. | PASS |
| Keamanan HTTP | CSRF kosong atau salah ditolak pada POST, PATCH dan DELETE. Metode salah, ID di luar batas atau berbentuk array, dan JSON rusak ditolak. Kata kunci mirip SQL dan wildcard diperlakukan sebagai teks. Markup fixture ditampilkan ter-escape. | PASS |
| Browser kendaraan | Chrome 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844 pada kedua tema. Tabel 44 px atau kartu mobile, navigasi aktif, dropdown, fokus, Escape, selector dengan keyboard/mouse/sentuh, tautan saat pemilik kosong, validasi inline, modal yang dapat digulir, spinner dan toast lulus tanpa overflow. Simulasi 500 mempertahankan isian dan submit berulang saat loading menghasilkan satu POST. | PASS |
| Fondasi dan skema | PHP lint lulus untuk 88 file dan environment lulus 9/9. Build Tailwind, lint JavaScript dan sintaks runner lulus. `database/migrate.php --verify` mencocokkan 15 tabel pada skema lokal dan uji dengan 0 tabel baru. `tests/database.php` memverifikasi 15 tabel, 122 atribut, 22 FK, constraint, snapshot, locking, rekonsiliasi dan rollback fixture. | PASS |
| Regresi Phase 03–04 dan login | Showcase Chrome lulus di empat viewport. Regresi autentikasi HTTP mencakup login/logout, sesi, CSRF, pembatas percobaan dan respons error. Chrome lulus login/logout, aset latar dan gradasi pada delapan kombinasi viewport/tema. | PASS |
| Regresi Phase 05.1 | Modul pelanggan lulus kembali pengujian HTTP dan delapan kombinasi Chrome setelah berbagi fungsi daftar dan pencarian. Uji fokus menunggu dialog mengembalikan fokus ke menu aksi setelah Escape. Fixture pelanggan, kendaraan, transaksi dan pengingat dibersihkan. | PASS |
| Smoke Laragon | 19 URL sesuai ekspektasi. Root, dashboard, pelanggan, kendaraan, dan detail guest mengarahkan ke login. Aset, CSS dan WebP memberi 200. Berkas privat memberi 404 pada vhost aplikasi dan 403 pada prefiks proyek melalui default localhost di port 80 dan 443. | PASS |

Jalankan dari root workspace.

```powershell
npm.cmd run build
npm.cmd run check:js
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp tests/environment.php
& $tmsPhp database/migrate.php --verify
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/database.php
Remove-Item Env:APP_ENV
node tests/authentication.mjs --vehicles --browser
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --browser
node storage/ui-testing/phase03.mjs
```

Tangkapan layar daftar dan transfer dari delapan kombinasi viewport/tema tersimpan di `storage/ui-testing/phase05-2/`.

### Review manual Phase 05.2

1. Masuk dengan akun lokal lalu buka [Data Kendaraan](http://total-motor-service-2.test/kendaraan) melalui sidebar atau **Menu**. Tinjau ringkasan, filter, Reset Filter, tampilan tabel atau kartu, serta menu aksi pada kedua tema.
2. Buka **Tambah Kendaraan**. Cari pemilik aktif dengan nama atau WhatsApp dan gunakan tombol panah, Enter, Tab, serta Escape. Buka **Edit** dan pastikan pemilik saat ini tampil sebagai informasi.
3. Gunakan detail kendaraan yang tersedia untuk memeriksa pemilik, status masing-masing, riwayat dan jadwal. Jalankan runner dengan `--vehicles --browser` untuk mencoba penyimpanan, transfer, perubahan status dan hapus dengan fixture terisolasi.

Perangkat fisik dan pembaca layar belum diuji. Guard pemilihan kendaraan/pemilik untuk transaksi serta pengingat mengikuti phase saat fitur tersebut tersedia.

## Perbaikan shell dan dropdown

Pengujian pada 9 Desember 2026 (WIB) memakai Chrome 158.0.8127.108 dan Windows/Laragon. Pada reproduksi awal di 1440 × 1024, menu menambah tinggi gulir halaman dari 1.024 menjadi 1.062 px ketika dibuka. Pengukuran yang sama menjadi pemeriksaan regresi.

| Pemeriksaan | Hasil aktual | Status |
|---|---|---|
| Dropdown pelanggan dan kendaraan | Chrome menguji baris atau kartu pertama, tengah, serta terakhir pada 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 dalam kedua tema. Panel dapat membuka ke bawah atau ke atas dan mengikuti baris saat halaman digulir. Membuka atau menutup menu mempertahankan posisi gulir serta tinggi halaman dan tabel. Item tetap dapat diklik saat sel tabel diberi batas paint. | PASS |
| Fokus dan interaksi | Tab dan tombol panah dapat mencapai aksi. Escape menutup panel dan mengembalikan fokus tanpa menggeser halaman. Klik di luar menutup panel. Membuka Detail dari aksi baris terakhir dan menutupnya dengan Escape juga mengembalikan fokus dan posisi gulir. Perangkat emulasi sentuh dapat membuka menu. | PASS |
| Shell | Sidebar desktop memenuhi viewport pada lebar 256 dan 72 px. Logo dan topbar sejajar di y=0 dengan tinggi 64 px sebelum dan sesudah halaman digulir. Pengguliran navigasi terpisah dari posisi gulir halaman. Topbar, drawer, dan navigasi bawah pada tablet serta ponsel lulus regresi. | PASS |
| Regresi pelanggan, kendaraan, autentikasi, dan showcase | Pengujian HTTP dan Chrome untuk kedua modul lulus menggunakan fixture pada skema uji. Autentikasi HTTP dan delapan kombinasi Chrome lulus, termasuk logout dari dropdown akun. Showcase lulus pada empat viewport, termasuk dropdown aksi, dropdown topbar dan toast. | PASS |
| Build, sintaks, environment dan smoke HTTP | Build Tailwind, sintaks JavaScript dan PHP komponen, serta 9 pemeriksaan environment lulus. Aset CSS dan JS baru memberi 200. Daftar pelanggan dan kendaraan mengarahkan guest ke login. Template privat memberi 404 melalui vhost dan 403 melalui default localhost di port 80 dan 443. | PASS |

```powershell
npm.cmd run build
npm.cmd run check:js
node --check tests/dropdown-browser.mjs
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --vehicles --browser
node tests/authentication.mjs --browser
node storage/ui-testing/shell-alignment.mjs
node storage/ui-testing/phase03.mjs
```

Pengujian browser memakai emulasi tablet dan ponsel Chrome. Perangkat fisik, pembaca layar, dan browser selain Chrome belum diuji.

## Finalisasi UI dan nomor polisi Phase 05.2

Pengujian pada 9 Desember 2026 (WIB) menggunakan Laragon, PHP 8.3.37, MySQL 8.0.30 dan Chrome 158.0.8127.108.

| Pemeriksaan | Hasil aktual |
|---|---|
| Fokus field reusable | Chrome pada 1440 × 1024 dan 390 × 844 dalam kedua tema. Input biasa, search dengan ikon, textarea, select, nominal dengan awalan Rp, tanggal, dan password menampilkan border #EA580C saat fokus. Ketebalan 1 px, radius 8 px, dan posisi serta dimensi field tetap sama. Wrapper tanpa border tambahan dan tidak ada bayangan luar. Field invalid mempertahankan pesan dan atribut validasi. Tab memindahkan fokus dari username ke password. |
| Nomor polisi dan pilihan pemilik | HTTP MySQL memverifikasi kapitalisasi dan spasi, pola umum antarwilayah, awalan khusus, duplikat antarformat, pencarian dengan dan tanpa spasi serta format lama pada detail pelanggan. Dua koneksi bersamaan yang menggunakan variasi format berbeda menerima satu 201 dan satu 422. Perlindungan UNIQUE diuji terpisah. Chrome memverifikasi format input setelah fokus berpindah pada tambah dan edit, serta border fokus pemilih pelanggan. |
| Audit baca-saja | Pada database lokal ada 1 kendaraan yang perlu dirapikan, tanpa konflik atau nilai invalid. Pada skema uji, fixture ringkas dan berspasi terdeteksi sebagai konflik dan audit keluar dengan kode 1. Pembacaan ulang menunjukkan nilai ringkas fixture masih tersimpan. |
| Regresi | Modul pelanggan, kendaraan dan autentikasi lulus HTTP dan delapan kombinasi viewport/tema Chrome. Edit kendaraan mempertahankan snapshot transaksi. Verifikasi migrasi lokal dan uji mencocokkan 15 tabel dengan 0 tabel baru. Uji skema mengonfirmasi 122 atribut dan 22 FK. Smoke Laragon memberi 404 untuk audit CLI pada vhost aplikasi serta 403 melalui default localhost port 80 dan 443. |
| Build dan sintaks | Build Tailwind, pemeriksaan sintaks JavaScript aplikasi dan runner, serta lint 90 file PHP lulus. |

Perintah utama dari root workspace.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp database/audit-license-plates.php --dry-run
& $tmsPhp database/migrate.php --verify
npm.cmd run build
npm.cmd run check:js
node tests/field-focus-browser.mjs --standalone
node tests/authentication.mjs --vehicles --browser
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --browser
```

Perangkat fisik dan pembaca layar belum diuji.

## Phase 05.3 — Data Suku Cadang

Pengujian pada 9 Desember 2026 (WIB) memakai Windows/Laragon, PHP 8.3.37 NTS, MySQL 8.0.30, Node.js 24.18.0 dan Chrome 158.0.8127.108. Runner HTTP/Chrome memakai server loopback dengan `APP_ENV=test` pada `total_motor_service_2_test`. Fixture beridentitas acak dibersihkan setelah runner selesai.

| Pemeriksaan | Hasil aktual | Status |
|---|---|---|
| Autentikasi dan daftar | Guest memperoleh 302 untuk halaman atau 401 untuk JSON di seluruh rute. Administrator membuka empty state dari MySQL. Pencarian kode dan nama, filter kategori, kondisi stok dan status dapat digabung. Dua halaman filter berisi 10 dan 2 hasil. Permintaan halaman berlebih dibatasi dan Reset Filter mengembalikan daftar lengkap. | PASS |
| Validasi, harga dan konkurensi kode | Kode, nama dan satuan kosong ditolak. Kategori kosong menjadi `NULL`. Harga negatif, float JSON, nilai melewati kapasitas dan pembulatan yang melampaui kapasitas ditolak. `57500.50` tersimpan sebagai `57501.00`. Normalisasi menggabungkan varian kapitalisasi dan mendeteksi kode lama dengan spasi di tepi. INSERT menunggu indeks UNIQUE pada koneksi lain lalu mengembalikan error inline. Dua POST identik dengan kunci sama mendapat 201 dan 200 untuk satu ID. | PASS |
| Integritas stok dan histori | Master baru menyimpan stok 0 dan harga beli `0.00` tanpa baris mutasi, batch, alokasi, item transaksi atau riwayat harga. Detail membedakan harga beli belum tercatat dari penerimaan aktual Rp0. Saldo master 0, 1, 5 dan 6 cocok dengan jumlah sisa batch fixture. Edit menjaga stok dan harga. Atribut tambahan ditolak. Perubahan satuan pada SKU dengan mutasi atau item transaksi ditolak. Edit identitas menjaga snapshot item transaksi. | PASS |
| Status dan penghapusan | Nonaktif/aktif kembali hanya mengubah `is_active`. Ringkasan operasional mengecualikan SKU nonaktif, daftar tetap bisa menemukannya lewat filter. Saldo, batch, mutasi dan alokasi tetap identik. Hapus sah pada saldo nol tanpa referensi setelah konfirmasi. Referensi mutasi, transaksi dan harga masing-masing menolak hapus. Dua DELETE bersamaan menghasilkan 200 dan 404. DELETE yang menunggu kunci untuk insert referensi menghasilkan 409 dan referensi tersimpan. | PASS |
| Keamanan HTTP | CSRF kosong atau salah pada POST, PATCH dan DELETE ditolak. ID invalid, record hilang, metode salah, JSON rusak atau berbentuk array ditolak. Input mirip SQL dan wildcard literal tidak memperluas hasil pencarian. Markup HTML tampil ter-escape. Permintaan yang menyisipkan stok, status, harga atau ID di luar atribut sah ditolak. | PASS |
| Chrome | 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844, masing-masing light/dark. Tabel 44 px atau kartu tampil sesuai viewport. Dropdown baris/kartu pertama, tengah dan terakhir bisa naik/turun dengan posisi sidebar, topbar, gulir dan dimensi konten stabil. Filter, reset, paginasi, keyboard, dialog dengan ruang pendek, input Rp, validasi, toast, serta CRUD lulus. Simulasi 500 menjaga isian dan klik ulang saat loading tetap hanya mengirim sekali. | PASS |
| Fondasi, build dan smoke | PHP lint 101 file, environment 9/9, build Tailwind serta sintaks JavaScript lulus. Smoke Laragon 24/24 sesuai ekspektasi. Guest dialihkan dari modul, aset memberi 200, berkas internal memberi 404 di vhost dan 403 lewat default localhost port 80 dan 443. | PASS |
| Regresi Phase 02 | Verifikasi baca-saja lokal dan uji mencocokkan 15 tabel, 0 tabel baru. Uji database mencakup baseline 122 atribut dan 22 FK, constraint, rekonsiliasi, locking dan rollback. | PASS |
| Regresi Phase 03–05.2 | Showcase, spinner, alignment shell dan fokus field lulus. Autentikasi dan latar login lulus HTTP dan Chrome. Runner pelanggan dan kendaraan lulus kembali pada HTTP dan delapan kombinasi viewport/tema. | PASS |

Jalankan dari root workspace dengan konfigurasi browser yang sama seperti Phase 04.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
npm.cmd run build
npm.cmd run check:js
node --check tests/spareparts.mjs
node --check tests/sparepart-browser.mjs
rg --files app config database public routes tests -g '*.php' | ForEach-Object { & $tmsPhp -l $_ }
& $tmsPhp tests/environment.php
& $tmsPhp database/migrate.php --verify
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/database.php
Remove-Item Env:APP_ENV
node tests/authentication.mjs --spareparts --browser
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --vehicles --browser
node tests/authentication.mjs --browser
node storage/ui-testing/phase03.mjs
node storage/ui-testing/spinner.mjs
node storage/ui-testing/shell-alignment.mjs
node tests/field-focus-browser.mjs --standalone
```

Smoke HTTP memakai `curl.exe --noproxy '*' -sS --max-time 5 -o NUL -w '%{http_code}'` pada root, login, dashboard, pelanggan, kendaraan, modul suku cadang dan detail guest, aset CSS/JS/WebP, serta URL privat `app`, `config`, `tests`, `database`, dan `docs`. Prefiks proyek diuji pada `localhost` port 80 dan 443.

### Review manual Phase 05.3

1. Masuk sebagai administrator lokal. Pilih **Suku Cadang** dari sidebar atau **Menu** dan tinjau ringkasan, tabel/kartu, pencarian, filter serta Reset Filter pada kedua tema. [Data Suku Cadang](http://total-motor-service-2.test/suku-cadang)
2. Buka **Tambah Suku Cadang**. Periksa field wajib, awalan Rp, dan informasi pencatatan stok awal. Pada data yang tersedia, buka **Edit** untuk meninjau field identitas serta **Detail** untuk harga, saldo dan ringkasan riwayat. Periksa dropdown dan perpindahan fokus dengan Tab dan Escape.
3. Gunakan runner `--spareparts --browser` untuk meninjau tambah, edit, status dan hapus memakai fixture terisolasi. Tangkapan layar delapan kombinasi viewport/tema tersimpan di `storage/ui-testing/phase05-3/`.

Perangkat fisik, pembaca layar dan browser selain Chrome belum diuji. Pengujian seleksi dan penyimpanan penjualan baru menunggu POS. Persediaan, FIFO dan perubahan harga di luar master diuji pada phase terkait.

## Perbaikan UI Phase 05.3

Pengujian pada 9 Desember 2026 (WIB) memakai Chrome 158.0.8127.108, PHP 8.3.37 NTS dan MySQL 8.0.30. Runner memakai `total_motor_service_2_test` dan membersihkan fixture setelah selesai.

| Pemeriksaan | Hasil aktual | Status |
|---|---|---|
| Tabel suku cadang | Di 1440 × 1024 dan 1366 × 768, batas teks header berada di dalam kolom, header sejajar dengan isi, padding horizontal 10 px, font 13 px, baris 44 px, dan tabel muat tanpa gulir horizontal. Teks panjang memiliki judul lengkap. Pada lebar 1100 px, tombol panah menggulir tabel di dalam kontainer. Kolom Aksi tetap terlihat dan menu dapat diklik tanpa menggeser halaman atau sidebar. | PASS |
| Filter langsung | Pencarian berjalan saat mengetik. Status pada tiga modul dan kategori serta kondisi stok pada Suku Cadang langsung memperbarui daftar. Kombinasi filter dan paginasi server berjalan, perubahan kriteria kembali ke halaman pertama, Reset Filter mengosongkan filter dan memperbarui hasil tanpa navigasi, serta hasil kosong memakai empty state. | PASS |
| Request bersamaan dan fokus | Pengetikan cepat mengirim satu pencarian. Perubahan pilihan berulang menerapkan payload terakhir. Uji menunda respons lama, memastikan abort, lalu melepas respons lama setelah respons baru tampil. Daftar tetap menampilkan hasil terbaru. Fokus dan kursor pencarian bertahan. Indikator muncul tanpa mengubah posisi kontrol, dan `Coba Lagi` berhasil dengan kriteria yang sama setelah respons 503. | PASS |
| Regresi CRUD dan shell | Runner pelanggan, kendaraan dan suku cadang lulus pada HTTP/MySQL serta Chrome di 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 dalam light/dark. Dropdown, modal, pagination, dan perubahan status ikut diuji. Showcase Phase 03 lulus pada empat viewport. | PASS |
| Build dan fondasi | Build Tailwind dan pemeriksaan JavaScript lulus. Sembilan file PHP yang diubah atau ditambahkan lulus lint. Smoke Laragon lulus 8/8, termasuk proteksi komponen privat melalui vhost aplikasi dan default localhost di kedua port. Verifikasi migrasi lokal dan uji menghasilkan 15 tabel cocok dan 0 tabel baru. | PASS |

```powershell
npm.cmd run build
npm.cmd run check:js
node --check tests/customer-browser.mjs
node --check tests/vehicle-browser.mjs
node --check tests/sparepart-browser.mjs
node tests/authentication.mjs --spareparts --browser
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --vehicles --browser
node storage/ui-testing/phase03.mjs
```

Smoke memakai `curl.exe --noproxy '*' -sS --max-time 5 -o NUL -w '%{http_code}'` pada tiga rute modul, JS filter, CSS, dan template privat di vhost aplikasi. Template privat juga diuji dengan prefiks proyek pada `localhost:80` dan `localhost:443`.

Untuk review manual, ketik pada pencarian dan ubah pilihan filter di ketiga modul. Pindah halaman, ubah satu kriteria, lalu gunakan **Reset Filter**. Pada Suku Cadang, periksa header Nama Suku Cadang dan Kategori di laptop. Persempit jendela desktop untuk mencoba gulir tabel dan menu Aksi. Tangkapan layar terbaru tersedia di `storage/ui-testing/phase05-3/`. Pengujian viewport memakai emulasi Chrome. Perangkat fisik dan pembaca layar belum diuji pada perbaikan ini.

## Phase 05.4 — Data Jasa Servis

Pengujian pada 9 Desember 2026 (WIB) memakai PHP 8.3.37 NTS, MySQL 8.0.30 dan Chrome 158.0.8127.108. Fixture beridentitas acak hanya digunakan di `total_motor_service_2_test`. Runner memeriksa bahwa jumlah baris kembali ke kondisi awal setelah pembersihan.

| Pemeriksaan | Hasil aktual | Status |
|---|---|---|
| HTTP, akses dan validasi | Tamu dialihkan ke login dan ditolak pada rute JSON. Administrator mendapat daftar kosong awal dan data MySQL setelah tambah. Nama kosong atau >100 karakter, harga kosong, negatif, melebihi DECIMAL, pecahan JSON bertipe float, ID invalid, CSRF hilang/salah dan atribut tambahan ditolak. Harga maksimum dan Rp0 diterima. Kunci tambah yang diulang melalui dua proses menghasilkan satu ID. | PASS |
| Daftar dan keamanan output | Hasil nama diurutkan stabil, filter Aktif/Nonaktif, 10 baris per halaman, batas halaman, dan reset lulus. Pola SQL dan wildcard literal tidak memperluas hasil. HTML tersimpan sebagai teks ter-escape pada daftar dan detail. | PASS |
| Integritas MySQL | Konfirmasi wajib untuk hapus. Baris tanpa referensi dapat dihapus. DELETE menunggu insert dua referensi pada satu transaksi dan ditolak setelah commit. Detail menghitung satu transaksi. Dua edit bersamaan dengan versi awal menghasilkan 200 dan 409. Aktivasi dan penonaktifan lulus. Snapshot nama dan tarif tetap identik setelah edit dan perubahan status. Nilai pecahan lama tersimpan saat hanya nama diubah. Jumlah riwayat harga suku cadang tetap sama. | PASS |
| Fondasi dan skema | Environment lulus 9/9, PHP lint lulus untuk 113 file, build Tailwind dan lint JavaScript lulus. Verifikasi migrasi lokal dan uji melaporkan 15 tabel cocok dan 0 tabel baru. Uji database mengonfirmasi 122 atribut, 22 FK, constraint, locking dan rollback. | PASS |
| Smoke Laragon | 30/30 pemeriksaan HEAD. Rute internal mengalihkan tamu ke login, halaman login dan aset memberi 200, berkas internal memberi 404 atau 403 di vhost. Default localhost memberi 403 untuk prefiks `/public/` dan berkas internal pada port 80 dan 443. | PASS |
| Chrome Jasa Servis | Delapan kombinasi 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 dalam tema light/dark. Tabel 44 px dengan lima kolom atau kartu ponsel tampil tanpa overflow halaman. Menu Aksi mengambang. Modal detail, tambah, edit, status dan hapus lulus. Validasi inline, fokus 1 px, indikator pemuatan, satu submit dan toast setelah sukses lulus. | PASS |
| Live search dan filter | Perubahan status dan reset memperbarui hasil serta mengembalikan halaman ke 1 tanpa reload. Pengetikan cepat mengirim satu permintaan baru. Pada 1440 light dan 390 dark, respons lama dilepas sesudah respons baru tampil. Fokus, kursor, dan hasil terbaru bertahan, dengan posisi kontrol tetap selama loading. | PASS |
| Regresi Master Data dan autentikasi | Pelanggan, Kendaraan, dan Suku Cadang lulus HTTP/MySQL dan delapan kombinasi Chrome per modul. Verifikasi mencakup tabel/kartu, modal, dropdown, filter, paginasi, status, proteksi histori dan format nomor polisi. Autentikasi lulus HTTP dan delapan kombinasi Chrome. | PASS |
| Regresi design system | Showcase lulus pada empat viewport. Kontras, reduced motion, spinner, alignment shell dan fokus field lulus. | PASS |

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
npm run build
npm run check:js
node --check tests/service-items.mjs
node --check tests/service-item-browser.mjs
rg --files -g '*.php' -g '!storage/**' -g '!node_modules/**' | ForEach-Object { & $tmsPhp -l $_ }
& $tmsPhp tests/environment.php
& $tmsPhp database/migrate.php --verify
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/database.php
Remove-Item Env:APP_ENV
node tests/authentication.mjs --service-items --browser
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --vehicles --browser
node tests/authentication.mjs --spareparts --browser
node tests/authentication.mjs --browser
node storage/ui-testing/phase03.mjs
node storage/ui-testing/contrast.mjs
node storage/ui-testing/spinner.mjs
node storage/ui-testing/shell-alignment.mjs
node tests/field-focus-browser.mjs --standalone
```

Smoke memakai `curl.exe --noproxy '*' -sS --max-time 5 -I -o NUL -w '%{http_code}'` untuk 20 URL vhost aplikasi dan lima path melalui masing-masing port default localhost.

### Review manual Phase 05.4

1. Masuk dengan akun administrator lokal dan buka **Data Master → Jasa Servis** melalui sidebar atau Menu. Periksa ringkasan, tampilan tabel/kartu, serta tema terang dan gelap. [Data Jasa Servis](http://total-motor-service-2.test/jasa-servis)
2. Pada daftar berisi data, ketik nama, ubah filter status, pindah halaman bila tersedia, lalu gunakan **Reset Filter**. Buka menu Aksi dan modal Detail. Periksa fokus menggunakan Tab dan Escape.
3. Untuk review mutasi dengan data dummy, jalankan runner `--service-items --browser` pada skema uji. Periksa tambah, edit nama dan tarif, aktivasi, penonaktifan, serta penghapusan jasa yang bebas referensi.

Perangkat fisik, pembaca layar dan browser selain Chrome belum diuji. Jalur pemilihan dan validasi jasa aktif pada penyimpanan POS menunggu Phase 07.

## Phase 06.1 — Persediaan dan stok masuk

Pengujian pada 9 Desember 2026 (WIB) memakai PHP 8.3.37 NTS, MySQL 8.0.30 dan Chrome 158.0.8127.108. Runner membuat SKU dan akun dummy beridentitas acak hanya pada `total_motor_service_2_test`. Pembersihan fixture diverifikasi dengan jumlah baris awal dan akhir. Audit lokal menjalankan `InventoryRepository::summary()` dalam transaksi baca-saja dan menemukan 2 SKU dengan saldo 0, nilai persediaan Rp0, dan nol selisih saldo.

| Pemeriksaan | Hasil aktual | Status |
|---|---|---|
| Penerimaan dan validasi | Stok awal mencatat tanpa metode, sekali per SKU sebelum mutasi pertama. Pembelian Tunai dan Transfer lulus. Qty nol, negatif, pecahan, melebihi INT, atau menyebabkan saldo meluap ditolak. Harga negatif, tipe float JSON, harga atau total di luar DECIMAL, metode/sumber invalid, tanggal mustahil atau mendatang dan SKU hilang/nonaktif ditolak. Rp0 dan pembulatan Rp10,50 menjadi Rp11 diterima. | PASS |
| Batch dan harga | Batch A 2 × Rp50.000 dan B 5 × Rp60.000 menghasilkan stok 7, 2 batch, nilai Rp400.000 dan harga beli terbaru Rp60.000. Harga jual tetap Rp80.000. Kedua modal batch tetap sama. Pembelian historis dengan tanggal lebih lama mempertahankan harga master. Pembelian pertama menggantikan modal stok awal meski tanggal lebih lama. Pada waktu sama ID mutasi yang lebih besar berlaku. Harga sama melewati penulisan riwayat. | PASS |
| Batas pencatatan dan integrasi | Simulasi menghasilkan kas keluar pembelian Rp300.000, tanpa penambahan baris pengeluaran operasional dan tanpa alokasi. SKU yang dinonaktifkan tetap menyumbang nilai batch Rp400.000. Detail Data Suku Cadang menampilkan harga, kondisi dan ringkasan riwayat dari data aktual. Fixture dengan saldo master 3 dan sisa batch 0 ditolak, serta saldo tetap 3. | PASS |
| Rollback dan konkurensi | Injeksi kegagalan PDO pada insert batch, update master, insert riwayat, dan sebelum commit mengembalikan seluruh nilai awal pada MySQL. ID yang sempat dipersiapkan sebelum rollback dapat dipulihkan dengan percobaan ulang. Dua sesi menunggu kunci SKU yang sama dan menyimpan qty 2 dan 5 dengan saldo akhir 7. Dua pencatatan stok awal serentak dengan kunci berbeda menghasilkan satu mutasi. Dua proses dengan sesi dan kunci sama menghasilkan HTTP 201 dan 200 untuk satu ID. Kunci yang tergeser, dengan isi berbeda, atau dari sesi lain ditolak. | PASS |
| Daftar dan keamanan | Guest dialihkan pada halaman dan menerima 401 pada API. CSRF kosong/salah, ID invalid, serta atribut tambahan seperti ID administrator, total, harga jual, dan stok ditolak. Pencarian metakarakter SQL dan wildcard tetap literal. Nama dan catatan fixture ter-escape. Filter kode/nama, jenis, sumber, periode inklusif, empty state dan paginasi 10 hasil lulus. Batch diurutkan dengan tanggal masuk dan ID. | PASS |
| Chrome Persediaan | Empat viewport 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844 dalam dua tema. Tabel 44 px, kartu, menu aktif, fokus, pilihan dengan keyboard, dropdown mengambang, filter 350 ms, reset, paginasi, dialog, validasi inline, pemuatan dan toast setelah commit lulus. Uji sengaja memutus respons setelah MySQL commit. Tombol Coba Simpan Lagi memperoleh HTTP 200 dari kunci yang sama. | PASS |
| Fondasi dan proteksi Laragon | Environment 9/9, lint PHP 125/125, lint JavaScript dan build Tailwind lulus. Verifikasi migrasi lokal dan uji menemukan 15 tabel sesuai dan 0 tabel baru. Uji database mengonfirmasi 122 atribut, 22 FK, constraint dan locking. Smoke HEAD 32/32 di vhost serta default localhost port 80 dan 443. | PASS |
| Regresi Phase 01–05 | Autentikasi dan keempat modul Master Data lulus HTTP/MySQL serta Chrome pada delapan kombinasi viewport/tema per modul. Pengujian mencakup selector kendaraan, Rupiah pada master Suku Cadang/Jasa, dan perlindungan histori. Showcase, kontras, reduced motion, indikator pemuatan, alignment shell, dan fokus field lulus. | PASS |

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
npm.cmd run build
npm.cmd run check:js
node --check tests/inventory.mjs
node --check tests/inventory-browser.mjs
rg --files -g '*.php' -g '!storage/**' -g '!node_modules/**' | ForEach-Object { & $tmsPhp -l $_ }
& $tmsPhp tests/environment.php
& $tmsPhp database/migrate.php --verify
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/database.php
Remove-Item Env:APP_ENV
node tests/authentication.mjs --inventory --browser
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --vehicles --browser
node tests/authentication.mjs --spareparts --browser
node tests/authentication.mjs --service-items --browser
node tests/authentication.mjs --browser
node storage/ui-testing/phase03.mjs
node storage/ui-testing/contrast.mjs
node storage/ui-testing/spinner.mjs
node storage/ui-testing/shell-alignment.mjs
node tests/field-focus-browser.mjs --standalone
```

Smoke memakai `curl.exe --noproxy '*' -sS --max-time 5 -I -o NUL -w '%{http_code}'` untuk halaman login, rute internal, aset CSS/JS, dan berkas privat. Default localhost mengembalikan 403 untuk prefiks proyek yang diuji.

### Review manual Phase 06.1

1. Masuk sebagai administrator. Buka **Operasional → Persediaan**. Periksa ringkasan dan pilih tab **Batch Persediaan**. Coba pencarian, filter sumber dan periode, paginasi, lalu **Reset Filter**. [Persediaan](http://total-motor-service-2.test/persediaan)
2. Untuk mencoba penerimaan, gunakan akun dummy dan skema uji. Ikuti petunjuk seeder dengan `APP_ENV=test`. Dengan variabel itu aktif, jalankan `& $tmsPhp -S 127.0.0.1:8086 -t public` dari root proyek. Buka Persediaan melalui server uji. [Seeder administrator](../README.md#membuat-administrator-awal) · [Persediaan pada server uji](http://127.0.0.1:8086/persediaan)
3. Buat SKU dummy aktif dengan harga jual Rp80.000. Di Persediaan, pilih SKU tersebut melalui keyboard, catat stok awal 2 unit dengan modal Rp50.000, kemudian pembelian 5 unit dengan harga Rp60.000. Pilih Tunai atau Transfer untuk pembelian.
4. Buka **Aksi → Detail** untuk kedua mutasi dan telusuri ke detail batch. Periksa saldo SKU 7 unit, kontribusi nilai batch Rp400.000, harga beli Rp60.000 serta harga jual Rp80.000 di Data Suku Cadang. Periksa bahwa pengulangan stok awal ditolak.

Tangkapan layar Chrome tersedia di `storage/ui-testing/phase06-1/`. Perangkat fisik, pembaca layar dan browser selain Chrome belum diuji.

## Penyesuaian filter bar bersama

Pemeriksaan Chrome mengukur font dan bobot label/Reset Filter, tinggi, radius dan border input, ukuran ikon pencarian, serta ruang teks untuk seluruh opsi tetap di filter Persediaan. Regresi visual memakai 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 pada kedua tema, serta menguji pencarian, perubahan filter, periode, paginasi dan reset. Pemeriksaan awal di 390 px menemukan aturan font dan tinggi input mobile yang menimpa filter. Selektor aturan mobile diperbaiki agar berlaku pada field lain.

Pemeriksaan terfokus dengan Playwright pada `/dev/ui` di 320 px lulus dalam kedua tema. Kontrol membungkus ke beberapa baris tanpa overflow halaman dan border fokus cocok dengan warna oranye tema pada ketebalan 1 px.

Build Tailwind, lint JavaScript, dan regresi Chrome untuk Persediaan, Pelanggan, Kendaraan, Suku Cadang, dan Jasa Servis lulus. Skenario filter tetap berjalan pada seluruh kombinasi viewport dan tema yang diuji.

```powershell
npm.cmd run build
npm.cmd run check:js
node --check tests/inventory-browser.mjs
node tests/authentication.mjs --inventory --browser
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --vehicles --browser
node tests/authentication.mjs --spareparts --browser
node tests/authentication.mjs --service-items --browser
node storage/ui-testing/phase03.mjs
```

## Koreksi layout filter bar

`git diff a4e025c -- frontend/app.css` menunjukkan bahwa perbedaan terhadap tata letak awal sebatas deklarasi ukuran font 13 px. `npm.cmd run build`, `node --check tests/inventory-browser.mjs`, dan `node tests/authentication.mjs --inventory --browser` lulus. Chrome memverifikasi satu baris kontrol pada 1440 dan 1366 px, susunan awal tablet/ponsel pada 768 dan 390 px, serta pencarian, filter, reset, dan paginasi dalam kedua tema. **Semua Sumber** muat pada seluruh ukuran yang diuji. Estimasi lebar teks Chrome menunjukkan bahwa opsi **Pengeluaran Manual** saat terpilih dapat melebihi ruang teks dropdown pada 1440 px. Ukuran kotak dan padding mengikuti tata letak awal.

## Tipografi filter Persediaan

`npm.cmd run build`, `node --check tests/inventory-browser.mjs`, dan `node tests/authentication.mjs --inventory --browser` lulus. Chrome 158 memverifikasi ukuran 12 px dan kesamaan warna input, placeholder, pilihan select, serta teks tanggal pada empat ukuran layar dan dua tema. Desktop tetap satu baris, susunan mobile mengikuti layout awal, dan cari/filter/reset lulus. Estimasi teks untuk opsi Pengeluaran Manual masih melebihi ruang select pada 1366 px.

## Phase 06.2 — Stok keluar dan FIFO

Pengujian pada 10 Desember 2026 (WIB) memakai PHP 8.3.37 NTS, MySQL 8.0.30 dan Chrome 158.0.8127.108. Semua mutasi fixture berlangsung di `total_motor_service_2_test`. Runner memeriksa jumlah baris setelah pembersihan fixture. Audit skema lokal berjalan dalam transaksi baca-saja.

| Pemeriksaan | Hasil aktual | Status |
|---|---|---|
| FIFO dan saldo | 2 × Rp50.000 + 1 × Rp60.000 menghasilkan Rp160.000. Sisa batch 0 dan 4, stok master 4, nilai sisa Rp240.000. Harga beli Rp60.000 dan jual Rp80.000 bertahan. Satu batch, beberapa batch, saldo tepat habis, batch bertanggal sama dan urutan ID diuji. | PASS |
| Validasi dan keamanan | Rute tamu memperoleh 401, POST tanpa CSRF memperoleh 403. Qty nol, negatif, pecahan, di luar INT atau melebihi saldo, SKU kosong/hilang, saldo berselisih, alasan kosong, input waktu dan atribut biaya/admin ditolak. SKU nonaktif bersaldo dapat dikeluarkan. Modal historis Rp12,34 menghasilkan Rp24,68 untuk 2 unit. Subtotal yang melebihi kapasitas ditolak. Keterangan di-escape. | PASS |
| Konkurensi dan idempotensi | Koneksi berbeda menunggu SKU yang sama. Dua pengeluaran 2 dari saldo 5 berhasil, menyisakan 1. Dua pengeluaran 3 dari saldo 5 menghasilkan 201 dan 422. SKU berbeda dapat berjalan saat satu SKU dikunci. Penerimaan dan pengeluaran serentak menghasilkan saldo batch 3 dan 2. Dua submit dari sesi dan payload sama menghasilkan satu ID dengan 201 dan 200. Kunci dengan payload berbeda, sesi berbeda atau yang tergeser setelah 64 kunci ditolak. | PASS |
| Rollback | Kegagalan insert mutasi, insert alokasi pertama dan kedua, update batch dan master, serta sebelum commit memulihkan seluruh saldo dan riwayat. Retry dari ID tentatif yang di-rollback membuat satu mutasi baru dan replay membaca ID yang telah commit. | PASS |
| Pengembalian | Kembali 1 unit ke Batch A senilai Rp50.000, sehingga saldo batch menjadi 1 dan 4, saldo master 5, nilai stok Rp290.000 dan biaya bersih Rp110.000. Fixture membuktikan pengembalian penuh, bertahap, kumulatif, penolakan referensi salah dan kuantitas berlebih, replay, dua koneksi bersamaan, serta rollback. | PASS |
| Kronologi, transaksi dan batas keuangan | Penerimaan yang mendahului batch terpakai ditolak, tanggal sama dengan ID lebih besar dan tanggal setelah batch terpakai diterima. HPP lama bertahan. Fixture transaksi membuktikan alokasi nol saat baru dibuat, penggunaan bertahap, pembatasan qty, dan `total_hpp` Rp160.000 sebelum kembali dan Rp110.000 sesudah kembali. Pengeluaran manual mempertahankan jumlah penjualan, pembayaran, pengeluaran, pendapatan dan kas keluar pembelian. | PASS |
| Audit lokal | 2 SKU, 5 unit, Rp250.000. Selisih master, ledger batch dan jumlah alokasi mutasi masing-masing 0. | PASS |
| Fondasi dan proteksi | Environment 9/9. Lint PHP 128 file, lint JavaScript dan build Tailwind lulus. Kedua skema sama dengan baseline, 15 tabel dan nol tambahan. Uji database memverifikasi 122 atribut dan 22 FK, constraint, locking dan rollback. Smoke HEAD 36/36 mencakup vhost serta `localhost` port 80 dan 443. | PASS |
| Chrome Persediaan | Lulus pada 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844 dalam kedua tema. Label **Pengeluaran Manual** muat, teks 12 px berwarna sama dengan placeholder, kontrol desktop tetap satu baris. Form, selector keyboard, estimasi, validasi, detail mutasi/batch, toast, filter, reset dan paginasi lulus tanpa overflow halaman. Satu fixture menunjukkan estimasi berubah dari Rp160.000 menjadi Rp120.000, meminta konfirmasi ulang, lalu memperoleh 200 saat respons pertama diputus setelah commit. | PASS |
| Showcase, shell dan fokus | Showcase, kontras kedua tema dengan rasio minimum 4,83:1, reduced motion, spinner, alignment shell dan fokus field lulus. | PASS |
| Regresi Phase 04–06.1 | Autentikasi, Pelanggan, Kendaraan, Suku Cadang, Jasa Servis dan penerimaan stok lulus HTTP/MySQL dan Chrome pada keempat viewport dalam kedua tema. Uji FIFO HTTP/MySQL diulang setelah verifikasi batas qty neto pada kontrak detail. | PASS |

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
npm.cmd run build
npm.cmd run check:js
node --check tests/inventory-fifo.mjs
node --check tests/inventory-browser.mjs
node --check tests/inventory.mjs
rg --files -g '*.php' -g '!storage/**' -g '!node_modules/**' | ForEach-Object { & $tmsPhp -l $_ }
& $tmsPhp tests/environment.php
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-inventory.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/database.php
Remove-Item Env:APP_ENV
node tests/authentication.mjs --inventory
node tests/authentication.mjs --inventory --browser
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --vehicles --browser
node tests/authentication.mjs --spareparts --browser
node tests/authentication.mjs --service-items --browser
node tests/authentication.mjs --browser
node storage/ui-testing/phase03.mjs
node storage/ui-testing/contrast.mjs
node storage/ui-testing/spinner.mjs
node storage/ui-testing/shell-alignment.mjs
node tests/field-focus-browser.mjs --standalone
```

Smoke HEAD pada vhost menerima 200 untuk login dan aset JavaScript, 302 untuk halaman Persediaan tanpa sesi, 403 untuk berkas tersembunyi dan 404 untuk direktori internal. Default localhost menolak seluruh 12 jalur yang dicoba di setiap port.

### Review manual Phase 06.2

1. Gunakan skema dan akun dummy sesuai petunjuk pengujian Phase 06.1. Terima 2 unit seharga Rp50.000 dan 5 unit seharga Rp60.000 dengan tanggal masuk berurutan pada SKU berharga jual Rp80.000.
2. Di **Persediaan → Stok Keluar**, pilih SKU, isi 3 unit dan alasan. Periksa dua baris estimasi, total Rp160.000 dan sisa 4 unit. Simpan dan periksa toast serta ringkasan.
3. Pilih **Pengeluaran Manual** pada filter Sumber Mutasi pada lebar 1366 px. Buka **Aksi → Detail**, periksa biaya, jumlah dan administrator, lalu buka **Lihat Batch** untuk melihat pemakaian dan nilai sisa.
4. Jalankan runner Persediaan untuk simulasi perubahan estimasi, retry setelah respons hilang, pengembalian, konkurensi, dan rollback. Mekanisme pengembalian tersedia melalui fixture untuk Phase 06.2. [Kontrak integrasi](DECISIONS.md#phase-062--stok-keluar-dan-fifo)

Tangkapan layar Chrome tersedia di `storage/ui-testing/phase06-2/`. Pengujian pada perangkat fisik, pembaca layar, serta browser selain Chrome belum dijalankan.

## Phase 06.3 — Pengelolaan Harga

Uji 10 Desember 2026 WIB menggunakan PHP 8.3.37 NTS, MySQL 8.0.30, dan Chrome 158.0.8127.108. Fixture dummy memakai `total_motor_service_2_test`. Runner membandingkan jumlah baris awal dan akhir di skema uji.

| Pemeriksaan | Hasil aktual | Status |
|---|---|---|
| Daftar dan ringkasan | Auth admin, empat KPI dari data aktual, hasil 10 + 5, filter kategori/status/nama/kode, empty state dan detail lulus. SKU tanpa penerimaan dikeluarkan dari KPI biaya dan selisih. Penerimaan aktual Rp0 dihitung. Harga awal Rp50.000 diambil sebelum pembelian. Pembelian historis tidak menimpa pembelian terbaru. Pembelian bertanggal sama memakai ID mutasi terbesar. | PASS |
| Pembaruan harga | Input kosong, negatif, float JSON, array dan nilai di luar kapasitas ditolak. Rp0 diterima. Rp45.999,50 menjadi Rp46.000. Pada biaya aktual Rp62.000, perubahan meminta konfirmasi dan menolak konfirmasi untuk Rp60.000. Harga sama menghasilkan nol riwayat. Form dan update setelah dinonaktifkan sama-sama ditolak. | PASS |
| Riwayat | Perubahan Rp80.000 ke Rp46.000 menghasilkan satu baris jual, dengan ID admin sesi, waktu WIB dan keterangan yang di-escape. Riwayat beli dan jual ditelusuri melalui filter SKU, jenis dan tanggal. Paginasi riwayat menghasilkan 10 + 1. Urutan hasil diverifikasi dari baris terbaru. Riwayat SKU nonaktif dapat dibuka. | PASS |
| Konkurensi dan retry | Dua sesi di dua proses menunggu kunci master yang sama dan menghasilkan HTTP 200 serta 409. Versi formulir lama juga ditolak setelah harga sempat berubah dan kembali ke nilai awal. Perubahan harga jual dan penerimaan pembelian serentak berhasil dan menyimpan jual Rp85.000 serta beli Rp64.000. Submit ganda lintas proses dengan sesi dan isi yang sama mengembalikan ID riwayat yang sama. Kunci tersebut ditolak di sesi lain dan saat isi replay berbeda. | PASS |
| Rollback dan integritas | Fixture memaksa kegagalan INSERT riwayat setelah UPDATE master. Harga dan seluruh snapshot pulih. Update sukses mempertahankan saldo master, harga beli, baris mutasi, biaya dan saldo batch, alokasi FIFO, nilai stok dan snapshot transaksi. Detail Persediaan serta Data Suku Cadang membaca Rp46.000 setelah simpan. | PASS |
| Proteksi | Tamu memperoleh redirect atau 401. CSRF hilang/salah menghasilkan 403. ID array dan input ID bermetakarakter ditolak, pencarian literal di-escape, nominal dan keterangan divalidasi. Percobaan menulis harga beli, stok, admin atau modal melalui update ditolak. Rute riwayat menolak DELETE dengan 405. Smoke HEAD memblokir 36/36 permintaan berkas internal pada vhost serta HTTP localhost port 80 dan 443. Vhost mengembalikan 302 untuk kedua halaman harga tanpa sesi, serta 200 untuk login dan aset JS. | PASS |
| Browser | 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844 dalam tema terang dan gelap. Navigasi aktif, tabel/kartu, filter 12 px berwarna sama dengan placeholder, filter satu baris di desktop, dropdown dan fokus keyboard, modal, nominal lokal, konfirmasi, toast, paginasi dan detail riwayat lulus. Lebar halaman sesuai viewport. | PASS |
| Fondasi dan audit | PHP lint 138 file, lint JavaScript dan build Tailwind lulus. Environment 9/9, migrasi kedua skema terverifikasi, baseline 15 tabel, 122 atribut dan 22 FK. Audit baca-saja skema lokal menemukan 2 SKU, 5 unit, Rp250.000, dengan nol selisih master, ledger batch dan mutasi/alokasi. | PASS |
| Regresi Phase 01–06.2 | PHP, MySQL, proteksi DocumentRoot, showcase, kontras, reduced motion, spinner, alignment dan fokus lulus. Autentikasi, Pelanggan, Kendaraan, Suku Cadang, Jasa Servis dan Persediaan lulus HTTP/MySQL dan Chrome pada empat viewport serta kedua tema. FIFO, penerimaan, pengembalian batch asal dan helper Rupiah lulus pada fixture. | PASS |

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
npm.cmd run build
npm.cmd run check:js
node --check tests/prices.mjs
node --check tests/prices-browser.mjs
rg --files -g '*.php' -g '!storage/**' -g '!node_modules/**' | ForEach-Object { & $tmsPhp -l $_ }
& $tmsPhp tests/environment.php
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-inventory.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/database.php
Remove-Item Env:APP_ENV
node tests/authentication.mjs --prices --browser
node tests/authentication.mjs --inventory --browser
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --vehicles --browser
node tests/authentication.mjs --spareparts --browser
node tests/authentication.mjs --service-items --browser
node tests/authentication.mjs --browser
node storage/ui-testing/phase03.mjs
node storage/ui-testing/contrast.mjs
node storage/ui-testing/spinner.mjs
node storage/ui-testing/shell-alignment.mjs
node tests/field-focus-browser.mjs --standalone
```

Jalankan suite yang menulis ke skema uji secara bergiliran. Pemeriksaan jumlah baris sempat membaca fixture suite yang berjalan bersamaan dan lulus setelah diulang secara serial.

Verifikasi ulang checkpoint `9de1e7d` pada 10 Desember 2026 WIB menggunakan perintah di atas. Lint PHP 138/138, build Tailwind, lint JavaScript, environment 9/9, kedua verifikasi migrasi dan uji baseline lulus. Runner harga lulus HTTP/MySQL dan delapan kombinasi Chrome, lalu jumlah baris di skema uji kembali ke kondisi awal. Regresi Persediaan/FIFO, Pelanggan, Kendaraan, Suku Cadang, Jasa Servis, autentikasi, showcase, kontras, spinner, alignment dan fokus seluruhnya lulus. Smoke HEAD menolak 36/36 akses internal dan mengonfirmasi 302 untuk kedua halaman harga tanpa sesi serta 200 untuk login dan aset harga. Audit lokal baca-saja terbaru mencatat 2 SKU, 25 unit dan Rp650.000, dengan nol selisih saldo master, ledger batch, dan mutasi/alokasi. Seluruh fixture dijalankan di skema uji.

### Review manual Phase 06.3

1. Gunakan skema dan akun dummy. Terima stok dengan modal Rp62.000 di Persediaan. Buka **Pengelolaan Harga**, cari SKU dan periksa harga beli serta harga jual awal.
2. Dari **Aksi → Ubah Harga Jual**, masukkan `45.999,50` dan keterangan. Periksa preview Rp46.000 serta persetujuan di bawah harga beli. Konfirmasi, simpan, dan periksa toast, selisih negatif, serta KPI.
3. Buka **Detail Harga** dan **Riwayat Harga** dari SKU. Filter menurut jenis dan periode, lalu lihat harga lama/baru, admin, waktu dan keterangan. Gunakan **Reset Filter** untuk kembali ke semua SKU.
4. Buka Detail Suku Cadang dan Detail Persediaan untuk memeriksa harga jual berlaku. Bandingkan saldo, modal batch dan alokasi dengan kondisi sebelum simpan. Ulangi dengan form dari dua sesi untuk melihat konflik versi.

Tangkapan layar kelulusan tersimpan di `storage/ui-testing/phase06-3/`. Pengujian pada perangkat fisik, pembaca layar dan browser selain Chrome belum dijalankan.

## Phase 06.4 — Integrasi dan audit persediaan

Verifikasi 10 Desember 2026 WIB pada PHP 8.3.37, MySQL 8.0.30, Tailwind 4.3.2, dan Chrome 158.0.8127.108. Semua operasi pengujian yang menulis data memakai `total_motor_service_2_test`. Audit skema lokal dijalankan baca-saja.

| Pemeriksaan | Hasil aktual | Status |
|---|---|---|
| Alur lintas modul | `POST /suku-cadang` membuat SKU stok 0 dan jual Rp80.000. Stok awal 2 × Rp50.000 dan pembelian 5 × Rp60.000 menghasilkan 7 unit senilai Rp400.000. Perubahan jual ke Rp90.000 mempertahankan batch, modal, saldo dan beli. Pengeluaran 3 unit memakai 2 unit batch pertama dan 1 unit batch kedua, dengan biaya Rp160.000. Sisa 4 unit senilai Rp240.000, beli terbaru Rp60.000 dan jual Rp90.000. Skenario kedua menjalankan ketiga service langsung dan menghasilkan stok, harga, HPP, kas keluar, dan relasi yang sama. | PASS |
| Relasi, histori dan kas keluar | Histori beli Rp0 → Rp50.000 → Rp60.000 dan jual Rp80.000 → Rp90.000 tercatat dengan akun fixture. Rute mutasi, batch, detail master dan riwayat cocok dengan ID terkait. Kas keluar Rp300.000 hanya berasal dari pembelian. Jumlah transaksi, detail, pembayaran, pengeluaran dan agregat pendapatan tetap sama selama skenario manual. | PASS |
| Invariant dan audit lokal | `database/audit-inventory.php` mengembalikan kode 0. Hasil lokal 2 SKU, 25 unit, Rp650.000. Kelima belas penghitung selisih bernilai nol, mencakup saldo master, saldo dan nilai batch terhadap ledger, penerimaan, alokasi, pengembalian, HPP detail, relasi, dan harga. Uji negatif menyimpangkan stok, modal dan riwayat beli pada fixture dalam transaksi yang di-rollback. Audit mendeteksi selisih tersebut. Uji kronologi mencakup pembelian pertama yang bertanggal sebelum stok awal, pembelian lebih lama yang tidak memindahkan harga master, dua pembelian pada waktu efektif yang sama dan harga beli Rp0. | PASS |
| Penulisan bersamaan dan rollback | Dua proses/koneksi menunggu lock SKU yang sama. Uji meliputi harga dengan penerimaan, FIFO dan pengembalian, dua pengeluaran atas stok terbatas, pengembalian bersaing terhadap alokasi asal, serta penerimaan dengan nonaktif/hapus. Stok, nilai dan harga direkonsiliasi setelah operasi, dan SKU bersejarah ditolak saat dihapus. Injeksi kegagalan penerimaan, FIFO, dan insert riwayat harga membuktikan rollback utuh. | PASS |
| Kontrak FIFO pemanggil | Satu transaksi fixture menambah transaksi/detail, mencatat pemakaian, menolak pemakaian di atas qty detail, mengembalikan sebagian ke alokasi asal, dan memeriksa HPP neto. Rollback pemanggil mengembalikan saldo, alokasi dan jumlah baris ke kondisi semula. Nilai snapshot di luar HPP tetap sama. Regresi FIFO juga memeriksa alokasi lintas batch, tie-break ID, pecahan historis, kapasitas penyimpanan dan replay pengembalian. | PASS |
| Idempotensi | Receipt dan issue mengembalikan 201 pada simpan dan 200 dengan ID yang sama saat replay. Sesudah commit harga, fixture melewati penulisan tanda terima sesi dengan memanggil service secara langsung memakai versi formulir yang sudah ada. Ulang melalui HTTP mengembalikan 409 dan riwayat jual tetap satu baris. Ini menguji keadaan pascacommit tersebut. Cakupan jaminan sesi dan opsi persistensi dicatat di DECISIONS. | PASS |
| Chrome lintas modul | Satu SKU ditelusuri melalui Data Suku Cadang, Persediaan, Pengelolaan Harga, dan Riwayat Harga pada 1440 × 1024, 1366 × 768, 768 × 1024, serta 390 × 844 dalam tema terang dan gelap. Font 12 px, warna kontrol sesuai placeholder, ukuran kontrol saat fokus, border oranye 1 px, debounce pencarian 350 ms, filter langsung, reset, pembungkus spinner statis, dan dropdown yang menjaga posisi sidebar lulus. Awalnya Chrome membaca 13 px pada kontrol Data Suku Cadang. CSS sekarang memakai aturan tipografi yang sama dengan Persediaan dan Harga. | PASS |
| Regresi Phase 01–05 dan 06.1–06.3 | Environment 9/9. PHP lint 139/139, `npm.cmd run check:js`, sintaks 19 skrip uji JS, dan build Tailwind lulus. Autentikasi/CSRF, Pelanggan, Kendaraan, Suku Cadang, Jasa Servis, Persediaan/FIFO dan Harga lulus HTTP serta Chrome. Showcase, kontras, spinner, alignment dan fokus lulus. Baseline kedua skema cocok, 15 tabel, 122 atribut dan 22 FK. Fixture database di-rollback atau dibersihkan sesuai runner. | PASS |
| Smoke dan proteksi Laragon | 37 URL diperiksa. Root dan empat halaman internal tanpa sesi memberi 302. Login, CSS dan showcase memberi 200. Sembilan URL privat di vhost aplikasi memberi 403/404. Dua puluh permintaan dengan prefiks proyek via default `localhost` HTTP port 80/443 memberi 403. | PASS |

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp tests/environment.php
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-inventory.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/database.php
Remove-Item Env:APP_ENV

npm.cmd run build
npm.cmd run check:js
rg --files app config database public routes tests -g '*.php' | ForEach-Object { & $tmsPhp -l $_ }
rg --files tests -g '*.mjs' | ForEach-Object { node --check $_ }
node tests/authentication.mjs --browser
node tests/authentication.mjs --customers --browser
node tests/authentication.mjs --vehicles --browser
node tests/authentication.mjs --spareparts --browser
node tests/authentication.mjs --service-items --browser
node tests/authentication.mjs --inventory --browser
node tests/authentication.mjs --prices --browser
node tests/authentication.mjs --inventory-integration --browser
node storage/ui-testing/phase03.mjs
node storage/ui-testing/contrast.mjs
node storage/ui-testing/spinner.mjs
node storage/ui-testing/shell-alignment.mjs
```

Jalankan runner dummy bergantian agar pembandingan jumlah baris akurat. Perintah smoke Laragon mengikuti README dan memakai URL privat pada vhost aplikasi serta prefiks proyek pada `localhost` kedua port. Cakupan uji HTTP Phase 06 melalui server PHP loopback dengan profil test. Audit konsistensi snapshot tidak dapat membuktikan bahwa beberapa nilai historis tidak pernah diubah bersama. Tes POS produksi, pembayaran, pembatalan, dan cetak nota masih tercatat untuk phase berikutnya. [Kontrak FIFO dan keputusan operasional](DECISIONS.md#phase-064--integrasi-dan-audit-persediaan)

## Phase 07.1 — Transaction Engine

Verifikasi 11 Desember 2026 WIB memakai Windows/Laragon, PHP 8.3.37 NTS dan MySQL 8.0.30. Fixture bisnis memakai `total_motor_service_2_test`. Runner transaksi melaporkan 24 kelompok uji service dan 8 kelompok uji HTTP lulus. Fixture database melaporkan 49 PASS. Lima uji DDL lulus pada dua skema scratch acak dengan guard `APP_ENV=test`.

| Skenario | Hasil aktual | Status |
|---|---|---|
| Migration 001 → 002 | Skema test dan skema lokal menerima satu tabel baru serta satu revisi CHECK. Instalasi kosong, upgrade dari baseline 15 tabel, pemulihan saat 002 parsial, pengulangan dan `--verify` lulus. Drift `users.username VARCHAR(51)` pada scratch menghentikan DDL lanjutan. Baris bisnis sentinel dan checksum 15 tabel bisnis bertahan. | PASS |
| Metadata fisik | `SHOW CREATE TABLE` dari skema lokal dan test cocok dengan hasil urutan migrasi. `@dbml/core` memvalidasi nama/tipe kolom, enum, nullability, default, indeks, CHECK, dan FK terhadap metadata MySQL. Aktual 16 tabel, 130 atribut, 24 FK, 38 indeks sekunder dan 24 CHECK aktif. Tabel bisnis tetap 15/122/22, tabel teknis 1/8/2. | PASS |
| Pembuatan dan nominal | Servis jasa, barang dan campuran lulus. Retail pelanggan dan anonim Proses lulus. Input kosong, qty tidak sah, master hilang/nonaktif, kendaraan milik pelanggan lain, retail jasa dan manipulasi uang diuji. Rp210.000 menjadi Rp200.000 setelah diskon nominal dan Rp189.000 setelah diskon 10%. Diskon nominal Rp0,50 menjadi Rp1. Uji mencakup 100%, harga nol, harga historis Rp105,51, batas subtotal dan overflow. Sebanyak 250 kombinasi subtotal dan persentase desimal cocok dengan `ROUND` MySQL. | PASS |
| Snapshot dan penguncian | Harga oli lama Rp80.000 dan baris baru Rp90.000 tampil bersamaan. Konflik harga stale memberi 409 dengan harga terbaru. Nama master, nomor polisi dan perpindahan pemilik tidak menimpa snapshot yang sudah disimpan. Edit bebas hanya tersedia sebelum alokasi atau pembayaran dan saat status Proses. | PASS |
| FIFO dan koreksi | Proses mempertahankan 7 unit senilai Rp400.000. Pemakaian 2 unit meninggalkan 5 unit, HPP Rp100.000. Completion mengalokasikan 1 unit tersisa dengan HPP kumulatif Rp160.000, stok akhir 4 senilai Rp240.000. Estimasi basi, stok kurang, alokasi berlebih dan kegagalan SKU kedua ditolak. Retur dengan dua alokasi asal, koreksi HPP neto, serta pemeriksaan histori lulus. | PASS |
| Penyelesaian dan pembayaran | Selesai mencatat tanggal WIB dan menjaga status pembayaran terpisah. Retail anonim tanpa pelunasan ditolak sebelum pemakaian dan completion. Fixture retail anonim dengan pembayaran aktual positif tepat dapat selesai. Total Rp0 Lunas tanpa baris pembayaran. Serah retail anonim Rp0 ditahan sesuai keputusan pengguna. | PASS |
| Replay persisten | Dua proses dan sesi berbeda dengan satu kunci menghasilkan satu transaksi. Isi lain dan admin lain atau dicabut ditolak. Tanda terima tetap tersedia setelah commit teramati, koneksi HTTP diputus sebelum respons, proses server dihentikan dan admin masuk di proses baru. Replay pemakaian, koreksi, completion, dan kunci baru sebagai operasi baru diuji. | PASS |
| Konkurensi dan rollback | Dua pembuatan paralel menerima nota unik. Edit dan completion dengan versi yang bersaing menghasilkan satu perubahan. Pengeluaran manual dan transaksi atau dua transaksi pada stok terbatas hanya mengurangi saldo sekali. Pengubahan harga, penonaktifan pelanggan/kendaraan/SKU dan penghapusan jasa memerlukan pemeriksaan sesudah kunci master tersedia. Lock timeout habis memberi 409 dan kunci dapat dipakai ulang. Deadlock MySQL 1213 mengulang callback. Kegagalan SKU kedua dan exception sebelum commit mengembalikan saldo, HPP, status dan hasil kunci. | PASS |
| Kontrak HTTP | Otorisasi, CSRF, metode, JSON bermasalah, perlindungan koreksi sebagai operasi internal, pembacaan detail, filter periode/status/jenis, pencarian snapshot dan paginasi server-side lulus. | PASS |
| Regresi Phase 01–06.4 | Delapan runner HTTP/Chrome lulus untuk autentikasi/CSRF, pelanggan, kendaraan, suku cadang, jasa, penerimaan/FIFO/retur, harga, dan integrasi/audit persediaan. Showcase, kontras, spinner dan alignment shell lulus pada Chrome 158.0.8127.108. Environment 9/9, PHP lint 153/153, `npm.cmd run check:js`, sintaks 20 skrip uji JS dan build Tailwind 4.3.2 lulus. | PASS |
| Audit lokal dan smoke | Checksum gabungan 15 tabel bisnis sama sebelum dan sesudah penerapan migration 002. Audit inventori membaca 2 SKU, 25 unit senilai Rp650.000 dengan nol selisih. Audit nomor polisi baca-saja menunjukkan satu kandidat format lama tanpa konflik. Vhost memberi 302 pada root, 200 pada login, CSS, dan showcase, serta 401 pada API daftar dan detail tanpa sesi. Seluruh 36 akses berkas privat via vhost dan prefiks proyek localhost port 80/443 diblokir. | PASS |

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp tests/environment.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/migrations.php
& $tmsPhp tests/database.php
node tests/authentication.mjs --transactions
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-inventory.php
& $tmsPhp database/audit-license-plates.php --dry-run
Remove-Item Env:APP_ENV
```

Regresi browser mengikuti perintah Phase 06.4 dan dijalankan bergantian pada skema uji yang sama. Audit upgrade lokal membandingkan SHA-256 agregat `CHECKSUM TABLE … EXTENDED` dari 15 tabel bisnis berurutan berdasarkan nama. Uji putus respons memakai router fixture pada `cli-server` dengan `APP_ENV=test` untuk menahan respons setelah commit. Uji anonim lunas memakai ledger pembayaran fixture. Pengujian alur pencatatan pembayaran, refund, pembatalan, dan cetak nota dilakukan pada Phase 08. [Perintah regresi](#phase-064--integrasi-dan-audit-persediaan) · [Kontrak dan keputusan](DECISIONS.md#phase-071--transaction-engine)

## Phase 07.2 — POS Servis

Verifikasi 11 Desember 2026 WIB memakai PHP 8.3.37 NTS, MySQL 8.0.30 dan Chrome 158.0.8127.108. Runner POS keluar dengan kode 0 setelah delapan kombinasi viewport/tema dan lima kelompok alur transaksi lulus. Fixture transaksi, pelanggan, kendaraan, item, akun, pembayaran uji, dan stok hanya dibuat di `total_motor_service_2_test`. Runner mencocokkan jumlah baris seluruh 16 tabel sebelum menambah fixture dan setelah pembersihan.

| Cakupan | Bukti |
|---|---|
| Daftar dan detail | Daftar aktual menampilkan KPI, 10 transaksi per halaman, pagination berdasarkan tanggal dan ID, cari nota/pelanggan/nopol, filter jenis/status transaksi/status pembayaran/tanggal, reset dan hasil kosong. Fixture retail Batal bisa dibaca melalui detail dan status pembayarannya tampil tersendiri. |
| Pelanggan dan kendaraan | Selector menerima pilihan dengan keyboard, menampilkan WA dan ID pembeda pelanggan, dan memuat kendaraan aktif berdasarkan pemilik. Mengganti pelanggan mengosongkan kendaraan. Skenario tanpa kendaraan, master nonaktif, ID kendaraan milik orang lain dan perubahan master juga mencakup regresi engine. Snapshot nopol lama tetap tampil setelah master diubah. |
| Cart, diskon dan snapshot | Jasa saja, barang saja dan kombinasi dapat disimpan. Tambah, hapus, ubah jumlah, validasi qty, cart kosong, master nonaktif, diskon di luar batas, harga Rp0 dan diskon 100% diuji. Dua oli @Rp80.000 dan satu jasa Rp50.000 menghasilkan subtotal Rp210.000. Diskon Rp10.000 menghasilkan Rp200.000. Diskon 10% menghasilkan Rp189.000. Harga konflik Rp80.000 → Rp90.000 memerlukan persetujuan, lalu simpan dengan kunci baru. Dua baris SKU yang sama mempertahankan harga dan ID snapshot masing-masing. |
| Pemulihan operasi | Submit ganda dicoba melalui tombol. Putus respons setelah commit dibuktikan dengan hasil MySQL dan dipulihkan setelah reload melalui **Periksa Hasil**. Timeout sebelum commit menghasilkan status belum tercatat. Login ulang di tab sama dan retry memakai kunci serta body yang identik. Pemeriksaan endpoint menguji kepemilikan, CSRF, penutupan paralel, dan tanda terima yang tetap tersedia bila sudah commit. |
| Edit dan lock | Edit diskon dan penambahan baris baru mempertahankan ID detail historis. Konflik versi menjaga cart dan memberi akses ke detail terbaru. Edit langsung memberi 409 setelah pemakaian dan catatan pembayaran. Engine menolak edit transaksi Selesai dan Batal. |
| Pemakaian dan penyelesaian | Rencana tiga unit membuat stok tetap 7. Pemakaian dua unit menyisakan 5 dengan HPP Rp100.000. Completion dengan konfirmasi satu unit terakhir menghasilkan stok 4 bernilai Rp240.000 dan HPP Rp160.000. Replay completion mempertahankan saldo itu. Kekurangan stok mempertahankan input. Bukti mencakup konfirmasi belum lengkap, pemakaian melebihi sisa, penyelesaian servis Belum Bayar dan jasa Rp0, serta nol baris pembayaran atau jadwal baru. Konflik pengeluaran manual, kegagalan SKU berikutnya dan rollback diuji melalui regresi engine. |
| Antarmuka | Matrix Chrome desktop 1440 × 1024, laptop 1366 × 768, tablet 768 × 1024 dan ponsel 390 × 844. Kedua tema mencakup KPI, live filter, selector keyboard, cart, ringkasan, dialog, dropdown, batas viewport dan navigasi bawah. |
| Audit lokal | Verifikasi skema dan DBML cocok untuk 16 tabel, 130 atribut dan 24 FK. Audit persediaan baca-saja menemukan 2 SKU, 25 unit, nilai Rp650.000, serta nol selisih pada 15 pemeriksaan. SHA-256 atas checksum 15 tabel bisnis sama pada dua audit. Audit nomor polisi baca-saja menemukan satu kandidat format lama tanpa konflik. |
| HTTP Laragon | Empat halaman Transaksi mengarahkan tamu HTML ke login. Permintaan JSON tanpa sesi memberi 401. GET pada tiga endpoint POST baru memberi 405. Login, CSS dan JS merespons 200. Berkas privat diblokir pada vhost serta prefiks proyek di default localhost port 80 dan 443. |
| Regresi | PASS untuk environment 9/9, migrasi DDL 5/5, dan fixture database 49/49. Engine transaksi lulus 24 kelompok service dan 9 kelompok HTTP termasuk status/penutupan kunci. Delapan runner HTTP dan Chrome lulus untuk autentikasi, pelanggan, kendaraan, suku cadang, jasa, stok masuk/keluar dan FIFO, harga, serta integrasi persediaan. Showcase, kontras, spinner dan alignment shell lulus. PHP lint 162/162, lint sintaks 43 file JavaScript, dan build Tailwind 4.3.2 berhasil. |

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp tests/environment.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/migrations.php
& $tmsPhp tests/database.php
node tests/authentication.mjs --service-pos --browser
node tests/authentication.mjs --transactions
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-inventory.php
& $tmsPhp database/audit-license-plates.php --dry-run
Remove-Item Env:APP_ENV
npm.cmd run build
npm.cmd run check:js
rg --files app config database public routes tests -g '*.php' | ForEach-Object { & $tmsPhp -l $_ }
rg --files tests -g '*.mjs' | ForEach-Object { node --check $_ }
```

Jalankan runner yang memutasi skema uji secara bergantian. Bukti PNG dengan data dummy tersimpan di `storage/ui-testing/phase07-2/`, termasuk `daftar-1440-light.png`, `pos-390-dark.png`, `detail-768-light.png`, `pemakaian-1366-dark.png`, `selesai-390-dark.png`, dan `konflik-harga-1440-light.png`. [Perintah regresi bersama](#phase-064--integrasi-dan-audit-persediaan)

### Review manual

1. Masuk ke lingkungan uji dan buka **Transaksi**. Cari nomor nota, pilih filter transaksi dan pembayaran, lalu reset. Uji satu aksi dari tabel dan satu dari kartu pada layar sempit.
2. Buka **Transaksi Baru**. Pilih pelanggan, pilih kendaraan, lalu ganti pelanggan dan pastikan kendaraan dikosongkan. Tambahkan dua oli @Rp80.000 dan satu jasa Rp50.000. Bandingkan total nominal dan 10% dengan tabel di atas.
3. Simpan sebagai Proses dan buka edit. Ubah kuantitas atau diskon sebelum ada pemakaian. Untuk konflik harga, gunakan sesi admin kedua pada skema uji untuk mengubah harga master setelah item masuk keranjang, lalu simpan.
4. Pada transaksi dummy dengan rencana tiga oli, catat pemakaian dua dan periksa saldo serta HPP. Buka penyelesaian dan verifikasi konfirmasi satu unit akhir. Periksa kedua badge pada detail.
5. Jika menguji koneksi terputus, gunakan tab awal dan akun uji yang sama. Buka **Periksa Hasil** sebelum mencoba ulang dengan kunci yang sama.

Matrix memakai emulasi viewport Chrome. Pemeriksaan perangkat fisik dan pembaca layar masih terbuka. Review visual mengacu pada DESIGN.md dan komponen yang tersedia di repositori.

## Phase 07.3 — POS Retail

Lingkungan uji menggunakan PHP 8.3.37 NTS, MySQL 8.0.30, WIB dan Chrome 158. Runner HTTP/Chrome membuat akun dan data dummy di `total_motor_service_2_test`, kemudian membersihkan fixture. Jalankan suite secara bergantian.

| Pemeriksaan | Perintah dan hasil |
|---|---|
| Fondasi | `tests/environment.php` lulus 9/9. Verifikasi migrasi mengonfirmasi 16 tabel. `tests/migrations.php` menguji instalasi, upgrade, deteksi perubahan dan pengulangan. `tests/database.php` mengonfirmasi 130 atribut, 24 FK, constraint, locking dan rollback. |
| Engine | `node tests/authentication.mjs --transactions` lulus. Uji mencakup master nonaktif, jenis item, kendaraan, snapshot historis, input qty dan nominal invalid, versi basi, penguncian, FIFO, rollback beberapa SKU, serta replay. Dua koneksi memperebutkan stok yang sama untuk penyerahan retail versus pemakaian servis dan penyerahan versus pengeluaran manual. |
| Pelunasan | Retail anonim Proses tanpa pembayaran tertahan. Simulasi badge Lunas dengan pembayaran kosong atau sebagian ditolak melalui pemakaian maupun penyelesaian dan saldo tetap. Pembayaran neto penuh dari fixture mengizinkan penyelesaian. CHECK 002 membatasi penyimpanan badge Sebagian pada retail anonim. SKU Rp0 dengan pelanggan selesai tanpa baris pembayaran. Retail anonim Rp0 tertahan. |
| Pencarian exact | Fixture legacy dengan dua kode sama setelah normalisasi menghasilkan 409. Bentuk array dan karakter kontrol di tengah kode menghasilkan 422. |
| Chrome POS Retail | `node tests/authentication.mjs --retail-pos --browser` lulus pada 1440×1024, 1366×768, 768×1024, dan 390×844 dalam kedua tema. Uji mencakup navigasi, selector keyboard, scan berurutan saat respons pertama ditahan, kode nol di awal, kode parsial dan nonaktif, fokus, keranjang, diskon, konflik harga dan dialog penyerahan. Dua oli dan satu filter menghasilkan subtotal Rp200.000, total Rp190.000 sesudah diskon nominal Rp10.000, atau Rp180.000 sesudah diskon 10%. |
| Pemulihan dan penyelesaian retail | Respons pembuatan diputus setelah commit. Setelah reload dan login ulang di tab yang sama, **Periksa Hasil** menemukan satu transaksi. Replay penyerahan tercatat satu kali. Tiga oli mempertahankan stok 7 saat Proses dan menyisakan stok 4 bernilai Rp240.000 dengan HPP Rp160.000 setelah penyerahan. Pembayaran tetap Belum Bayar. |
| Regresi POS Servis | `node tests/authentication.mjs --service-pos --browser` lulus pada keempat viewport dan dua tema. Pilihan jenis menuju POS Servis, daftar dapat dirender, dan alur servis mencakup pemakaian bertahap, konflik harga, timeout, login ulang, serta retry dengan kunci dan payload semula. |
| Regresi 01–06.4 | `node tests/authentication.mjs --browser` dan varian `--customers`, `--vehicles`, `--spareparts`, `--service-items`, `--inventory`, `--prices`, `--inventory-integration` lulus. Termasuk penerimaan, pengeluaran, return FIFO, harga, CSRF dan sesi. Pengulangan suite pelanggan lulus setelah satu timeout pada penantian dropdown lama. |
| Design system | `node storage/ui-testing/phase03.mjs`, `contrast.mjs`, `spinner.mjs`, `shell-alignment.mjs` di direktori yang sama serta `node tests/field-focus-browser.mjs --standalone` lulus. |
| Build dan akses HTTP | `npm.cmd run build`, `npm.cmd run check:js`, lint 163 file PHP dan pemeriksaan sintaks 22 runner JS lulus. Smoke HEAD mengonfirmasi 11 rute/aset sesuai status yang diharapkan dan 36 URL privat diblokir di vhost serta prefiks localhost port 80/443. |
| Audit pengembangan | Pada 12 Desember 2026 WIB, `database/migrate.php --verify` mengonfirmasi skema sesuai. Kueri `information_schema` dalam transaksi baca-saja mengonfirmasi 16 tabel, 130 atribut, dan 24 FK. `database/audit-inventory.php` membaca 2 SKU, 25 unit, nilai Rp650.000, seluruh penghitung selisih nol. `database/audit-license-plates.php --dry-run` melaporkan satu format lama, nol konflik. |

### Review manual retail

1. Gunakan lingkungan uji. Dari daftar dan navigasi bawah, buka Transaksi Baru dan coba kedua pilihan. Pada retail, cari pelanggan, pilih berdasarkan identitas pembeda, lalu gunakan **Tanpa Pelanggan**.
2. Fokuskan barcode, masukkan kode oli dua kali dan kode filter satu kali. Bandingkan kuantitas, diskon dan total. Coba Enter, tombol **Tambahkan**, kode parsial serta kode nonaktif. Pada tablet atau ponsel, periksa keterjangkauan tombol simpan dan penutupan dialog lewat Escape.
3. Simpan sebagai Proses dan periksa saldo, snapshot dan detail. Gunakan transaksi berpelanggan dengan tiga oli untuk penyerahan. Buka dialog, cocokkan kuantitas, total dan pembayaran, lalu konfirmasi serah aktual dan bandingkan stok serta HPP.
4. Untuk respons terputus gunakan **Periksa Hasil** dari tab awal. Untuk hasil belum tercatat gunakan **Coba Lagi dengan Kunci Sama**. Jika tab hilang, telusuri daftar dan periksa nota sebelum memutuskan membuat transaksi lain.

Validasi HID memakai simulasi keyboard Enter dan input manual. Verifikasi scanner fisik, suffix perangkat dan keyboard layar sentuh asli memerlukan perangkat bengkel.

Bukti Chrome memakai data dummy di `storage/ui-testing/phase07-3/`. Log verifikasi akhir tersimpan di `storage/ui-testing/final07-3--retail-pos.log` dan `storage/ui-testing/final07-3--transactions.log`.

## Phase 07.4 — Integrasi dan audit transaksi

Verifikasi 12 Desember 2026 WIB pada Windows/Laragon, PHP 8.3.37 NTS, MySQL 8.0.30, Tailwind CSS 4.3.2 dan Chrome 158.0.8127.108. Checkpoint awal `87fc485`. Runner yang menulis data memakai profil `test` dan dijalankan bergantian agar pemeriksaan jumlah baris fixture akurat.

| Pemeriksaan | Hasil aktual |
|---|---|
| Integrasi HTTP pada satu SKU | PASS. Stok awal 2 × Rp50.000 dan pembelian 5 × Rp60.000 membentuk dua batch. Servis dengan harga snapshot Rp80.000 menyimpan subtotal Rp290.000, diskon Rp10.000, dan total Rp280.000. Stok tetap 7 saat Proses. Setelah pemakaian dua unit, stok 5 dan HPP Rp100.000. Saat selesai, stok 4 senilai Rp240.000 dan HPP Rp160.000. Retail memakai harga baru Rp90.000 tanpa mengubah snapshot servis. Stok tetap 4 saat Proses dan menjadi 2 senilai Rp120.000 saat barang diserahkan. Retail tercatat Rp180.000 dengan HPP Rp120.000. |
| Rekonsiliasi fixture | PASS. Kedua transaksi Selesai dan Belum Bayar, masing-masing memiliki nomor nota unik dan tanggal selesai. Jumlah transaksi selesai Rp460.000, HPP neto Rp280.000, dan selisih penjualan–HPP Rp180.000. Kas keluar pembelian Rp300.000, kas masuk Rp0, nol baris pembayaran dan nol jadwal servis. Audit fixture yang sengaja dibuat tidak konsisten menemukan selisih pada snapshot, tagihan, status pembayaran, qty penyelesaian, dan HPP. Rollback memulihkan seluruh penghitung. |
| Engine dan pembatasan retail | PASS. Dua puluh sembilan kelompok service dan 13 kelompok HTTP. Retail menolak jasa dan kendaraan. Retail anonim Proses bernilai positif memerlukan pelunasan aktual. Badge Lunas tanpa ledger atau dengan pembayaran sebagian gagal. Payload yang memalsukan pembayaran atau pelanggan dan pengiriman ulang di sesi kedua gagal pada pemakaian maupun completion. Pembayaran penuh fixture memungkinkan penyerahan. Retail anonim Rp0 tetap Lunas tanpa baris pembayaran, dengan penyerahan tertunda. Snapshot identitas dan harga, diskon, tanggal selesai, serta edit terkunci teruji. |
| Idempotensi dan konkurensi | PASS. Replay lintas sesi/proses, konflik payload dan versi, hasil commit setelah soket terputus, edit dan completion paralel, serta perebutan stok servis/retail/pengeluaran manual. Pemakaian paralel dengan kunci sama membukukan satu mutasi. Rollback pada SKU kedua mempertahankan saldo/ledger SKU pertama serta kunci belum terpakai. InnoDB deadlock dan lock timeout teruji. Jumlah baris semua tabel uji kembali ke kondisi awal fixture. |
| Chrome POS Servis dan Retail | PASS untuk masing-masing 8 kombinasi. Viewport 1440×1024, 1366×768, 768×1024 dan 390×844 dalam tema terang dan gelap. Cakupan daftar, pilihan jenis, dua POS, edit, detail, barcode, pemakaian dan penyerahan, penyelesaian, selector keyboard, filter 12 px, kotak 40 px, warna teks, dropdown, spinner, dan navigasi bawah. |
| Pemulihan browser | PASS. Respons putus setelah commit, `Periksa Hasil`, reload, login ulang, retry dengan kunci sama, dan penolakan stok setelah timeout. Setelah perbaikan, dialog menampilkan kesalahan dengan kuantitas semula dan meminta konfirmasi baru. Tab baru dapat menemukan nota tersimpan melalui daftar, dengan pemulihan kunci tersedia dari penyimpanan tab asal. |
| Regresi Phase 01–06.4 | PASS untuk autentikasi/CSRF, pelanggan, kendaraan, suku cadang, jasa servis, persediaan/FIFO, harga, dan integrasi persediaan dalam delapan runner HTTP/Chrome. |
| Desain dan lint | PASS untuk showcase, kontras, spinner, alignment shell dan fokus. PHP lint 165/165, `npm.cmd run check:js`, sintaks runner JS 22/22, dan build Tailwind lulus. |
| Fondasi dan skema | Environment 9/9, migrasi DDL 5/5, dan uji database 49/49. `migrate.php --verify` lulus pada skema lokal dan test. Metadata lokal mengonfirmasi 16 tabel, 130 atribut dan 24 FK. |
| Smoke Laragon | Dua belas URL memberi hasil yang diharapkan. Root dan halaman internal tanpa sesi memberi 302, login/aset/showcase 200, API daftar/detail 401. Seluruh 36 permintaan berkas privat mendapat 403 atau 404 di vhost dan prefiks proyek pada `localhost` HTTP port 80/443. |
| Audit pengembangan baca-saja | `audit-transactions.php` keluar dengan kode 0. Nol transaksi, detail, baris pembayaran dan jadwal. Persediaan berisi 2 SKU, 25 unit, dan nilai Rp650.000. Seluruh penghitung selisih transaksi dan inventori bernilai nol. Audit nomor polisi dry-run menunjukkan satu format lama tanpa konflik atau format invalid. |
| Audit skema uji setelah regresi | `APP_ENV=test` dengan `audit-transactions.php` keluar dengan kode 0. Nol transaksi, detail, pembayaran, jadwal, SKU dan selisih setelah pembersihan fixture. |

### Menjalankan ulang

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp tests/environment.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/migrations.php
& $tmsPhp tests/database.php
node tests/authentication.mjs --transactions
node tests/authentication.mjs --service-pos --browser
node tests/authentication.mjs --retail-pos --browser
node tests/authentication.mjs --browser
foreach ($tmsSuite in @('customers', 'vehicles', 'spareparts', 'service-items', 'inventory', 'prices', 'inventory-integration')) {
    node tests/authentication.mjs "--$tmsSuite" --browser
}
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-license-plates.php --dry-run
Remove-Item Env:APP_ENV

rg --files app config database public routes tests -g '*.php' | ForEach-Object { & $tmsPhp -l $_ }
rg --files tests -g '*.mjs' | ForEach-Object { node --check $_ }
npm.cmd run check:js
npm.cmd run build
```

Uji showcase, kontras, spinner dan alignment menjalankan `node storage/ui-testing/phase03.mjs` dan skrip `contrast.mjs`, `spinner.mjs` serta `shell-alignment.mjs` dalam direktori yang sama. Uji fokus memakai `node tests/field-focus-browser.mjs --standalone`. Smoke `curl.exe --noproxy '*' -I` memakai vhost Laragon serta jalur berprefiks proyek pada `localhost` port 80 dan 443. Cara menjalankan smoke tersedia di [README](../README.md#documentroot-dan-perlindungan-localhost).

### Batas verifikasi

Audit basis data lokal mengembalikan jumlah dan selisih agregat. Audit historis pada hasil nyata menunggu sampai tersedia transaksi lokal untuk diperiksa. Penjagaan snapshot, edit terkunci dan integritas ledger dibuktikan lewat fixture. Matriks Chrome memakai viewport emulasi dan scanner HID berupa input keyboard dengan Enter. Scanner fisik, perangkat fisik, dan pembaca layar belum diuji. Bukti dummy terdiri dari 41 tangkapan layar servis dan 17 tangkapan layar retail di `storage/ui-testing/phase07-4/`. Keputusan pembayaran, pembatalan, refund, dan nota untuk tahap berikutnya tercatat di [DECISIONS](DECISIONS.md#phase-074--audit-dan-kesiapan-phase-08).

## Phase 08.1 — Payment Engine

Pengujian 12 Desember 2026 (WIB) memakai PHP 8.3.37 NTS, MySQL 8.0.30, Node.js 24.18.0, npm 12.0.2 dan Chrome 158.0.8127.108. Semua fixture pembayaran, stok, transaksi dan akun memakai `total_motor_service_2_test` serta dibersihkan per tag. Pengujian migration memakai dua skema scratch.

| Perintah atau skenario | Hasil aktual | Status |
|---|---|---|
| `node tests/authentication.mjs --payments` · Tunai | Tagihan Rp500.000 menerima DP Rp200.000 dan pelunasan Rp300.000. Uang diterima terakhir Rp350.000 dan kembalian Rp50.000. Dua baris menghasilkan kas neto Rp500.000, saldo Rp0 dan status Lunas. Detail, HPP, saldo stok dan status Proses bertahan. | PASS |
| `--payments` · Transfer, presisi dan validasi | Transfer DP/lunas, kombinasi metode, tunai langsung lunas, penagihan setelah Selesai, half-up, batas DECIMAL, dan presisi historis. Saldo pecahan kecil, transaksi Batal, riwayat refund, pelunasan berlebih dan tambahan setelah lunas ditolak. | PASS |
| `--payments` · HTTP dan keamanan | Guest, CSRF, metode, tipe media, JSON invalid, ID dan kunci invalid ditolak. Nilai administrator, tanggal, total, jenis dan status dari klien tidak memengaruhi hasil. SQL metakarakter ditolak di field numerik. Keterangan berupa teks JSON dan tidak menjadi markup pada halaman detail. | PASS |
| `--payments` · Idempotensi | Satu kunci paralel menghasilkan HTTP 201 dan 200 dengan satu ID pembayaran. Kunci dengan isi berbeda atau administrator lain ditolak. Setelah putus koneksi pascacommit, sesi lain dapat replay. Setelah pelunasan, hasil lama tetap tersedia dan GET menampilkan saldo terbaru. | PASS |
| `--payments` · Konkurensi dan rollback | Dua pelunasan Rp100.000 menghasilkan satu sukses dan satu 409. DP 60.000 + 60.000 menghasilkan satu 422, sementara 30.000 + 70.000 menghasilkan dua sukses. Race dengan edit, pemakaian dan completion menjaga versi serta pembukuan FIFO. Injeksi kegagalan pada INSERT pembayaran, UPDATE status dan penyimpanan hasil membatalkan seluruh operasi. Lock timeout mengembalikan 409 dengan kunci dapat dicoba ulang. Deadlock InnoDB setelah INSERT menyebabkan satu retry dan satu pembayaran final. | PASS |
| `--payments` · Penyerahan | Retail anonim Rp240.000 menerima DP Rp100.000 dan pelunasan Rp140.000. Setelah konfirmasi tiga unit, stok turun 7 → 4, HPP FIFO Rp160.000 dan transaksi Selesai. Replay menjaga kas Rp240.000 dan stok 4. Pada penyerahan berikutnya untuk retail Rp0, FIFO menghasilkan HPP Rp180.000 dengan kas Rp0 dan nol baris pembayaran. Badge Lunas palsu ditolak. Retail berpelanggan dan servis dapat selesai sebelum lunas. Audit fixture konsisten. | PASS |
| `node tests/authentication.mjs --transactions`, `--inventory-integration` dan runner autentikasi tanpa flag | Regresi Transaction Engine, FIFO lintas modul, harga, audit, locking, pemulihan, autentikasi dan CSRF. | PASS |
| `node tests/authentication.mjs --service-pos --browser` dan `--retail-pos --browser` | Regresi Chrome pada empat viewport dalam light/dark. Deep link penyerahan retail anonim Rp0 membuka dialog dan konfirmasi eksplisit mencatat FIFO dengan riwayat pembayaran kosong. Bukti dummy di `storage/ui-testing/phase08-1/`. | PASS |
| `APP_ENV=test` · `database/migrate.php --verify`, `tests/migrations.php`, `tests/database.php` dan `tests/environment.php` | Instalasi baru, upgrade 002 → 003, verifikasi ulang, deteksi drift dan penjagaan header lama. CHECK menerima Sebagian hanya selama Proses untuk retail anonim. Skema 16 tabel, 130 atribut, 24 FK dan 24 CHECK. | PASS |
| `php -l`, `npm run check:js`, `node --check` pada runner yang berubah dan `npm run build` | Lint 163 file PHP, sintaks JS dan build Tailwind lulus. | PASS |
| Smoke `curl.exe --noproxy '*' -I` | Root 302, login dan CSS 200, pembayaran tanpa sesi 401. Jalur langsung proyek dan dokumen di localhost port 80/443 menghasilkan 403. | PASS |
| `APP_ENV=local` · `database/migrate.php`, `--verify` dan `CHECKSUM TABLE … EXTENDED` | Migration 003 menerapkan satu penggantian CHECK. Verifikasi 16 tabel lulus. Hash gabungan checksum data 15 tabel bisnis identik sebelum dan sesudah DDL. | PASS |
| `APP_ENV=local` · `database/audit-transactions.php`, `database/audit-inventory.php` dan cek metadata | Audit sebelum dan sesudah migration 003 memakai mode baca-saja. Nol transaksi dan pembayaran lokal, 25 unit senilai Rp650.000, seluruh kategori selisih nol. Metadata memuat 16 tabel, 130 atribut, 24 FK dan 24 CHECK. | PASS |

Pengujian browser memakai Chrome headless dengan viewport emulasi dan scanner HID simulasi. Pengujian perangkat fisik, Payment UI Phase 08.2, operasi refund/pembatalan Phase 08.3 dan regresi menyeluruh Phase 08.5 belum dijalankan.

## Phase 08.2 — Payment UI

Pengujian 12 Desember 2026 (WIB) menggunakan Chrome 158.0.8127.108 headless, PHP 8.3.37 NTS, MySQL 8.0.30, Node.js 24.18.0 dan Tailwind 4.3.2. Fixture pembayaran, akun dan stok memakai `total_motor_service_2_test`. Runner memeriksa jumlah baris setelah pembersihan fixture.

| Perintah atau skenario | Hasil aktual | Status |
|---|---|---|
| `node tests/authentication.mjs --payment-ui` · Browser | 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844, masing-masing light/dark. Menu aksi, pembukaan modal, kedua metode, format Rupiah, preview, fokus input 1px, fokus kembali setelah Escape, perangkap fokus, dan batas viewport lulus. Ketinggian viewport mobile diperkecil ke 430 px untuk mensimulasikan ruang di atas keyboard. | PASS |
| `--payment-ui` · DP dan pelunasan | Tagihan Rp500.000 menerima DP Rp200.000. Status Sebagian dan sisa Rp300.000. **Bayar Lunas** mengisi Rp300.000. Uang diterima Rp350.000 menghasilkan kembalian Rp50.000, sisa Rp0, dua baris riwayat, dan badge Lunas di daftar serta detail. Aksi bayar hilang dan pembayaran pertama mengunci edit. Submit ganda mengirim satu POST yang menerima HTTP 201. | PASS |
| `--payment-ui` · Validasi dan konflik | Isian kosong, nol, negatif, overflow, nominal di atas saldo, uang kurang dan pergantian metode diuji. Request pesaing mengubah saldo Rp100.000 menjadi Rp80.000 saat nominal semula masih muat. POST lama mendapat HTTP 409, modal memuat saldo Rp80.000 dan mempertahankan nominal, uang diterima, serta keterangan. Pelunasan oleh request lain menonaktifkan submit. Transaksi Selesai menerima pembayaran, Batal menolaknya, dan saldo historis Rp0,51 terbaca persis sebagai Sebagian. | PASS |
| `--payment-ui` · Idempotensi frontend | Timeout 12 detik, HTTP 401 saat sesi hilang, putus koneksi setelah commit, reload dan login ulang pada tab asal, **Periksa Hasil**, serta retry dengan kunci dan payload identik. Perubahan keterangan ditolak. Replay HTTP 200 setelah pembayaran berikutnya menampilkan saldo terbaru Rp0 dengan dua baris riwayat. Storage tidak memuat teks keterangan. | PASS |
| `--payment-ui` · Retail dan FIFO | Retail anonim Rp240.000 menerima DP transfer Rp100.000, lalu pelunasan. Selama belum lunas, aksi serah tertahan. Setelah lunas, nilai, snapshot, alokasi, stok, batch dan HPP tetap sama hingga administrator mengonfirmasi penyerahan. Stok kemudian turun dari 7 ke 4, nilai sisa Rp240.000 dan HPP Rp160.000. Retail anonim Rp0 menyerahkan barang dengan nol baris pembayaran. Retail berpelanggan dan servis dapat selesai dengan piutang. | PASS |
| `node tests/authentication.mjs --payments` dan `--transactions` | Payment Engine, Transaction Engine, validasi HTTP, rollback, locking, deadlock, replay lintas sesi, dan rekonsiliasi lulus. Detail historis menampilkan Refund · Transfer sebesar −Rp1,25 dan menahan pembayaran baru. | PASS |
| `node tests/authentication.mjs --service-pos` dan `--retail-pos` | Chrome pada empat viewport dan dua tema untuk masing-masing POS. Pemulihan setelah login, konflik harga dan versi, snapshot, konfirmasi pemakaian/penyerahan, replay FIFO, dan scanner HID simulasi lulus. | PASS |
| `node tests/authentication.mjs` | Login dan logout, CSRF, regenerasi dan penghentian sesi, pencabutan akses, rate limit, kedaluwarsa sesi, dan perilaku mode production lulus. | PASS |
| `APP_ENV=test` · `database/migrate.php --verify` dan `tests/database.php` | Migration 001–003 terverifikasi. Skema berisi 16 tabel, 130 atribut, 24 FK dan 24 CHECK aktif. Constraint transaksi, pembayaran, idempotensi, dan pembukuan FIFO lulus. | PASS |
| `php -l`, `npm.cmd run check:js`, `node --check` untuk runner dan `npm.cmd run build` | Lint 171 file PHP, lint modul JS dan runner, serta build Tailwind berhasil. | PASS |
| Smoke HTTP Laragon | Root 302, login, CSS dan modul UI 200. Endpoint pembayaran tanpa sesi mengembalikan 401 untuk Accept JSON. Akses dokumen proyek dari default localhost mengembalikan 403. | PASS |
| `APP_ENV=local` · `database/migrate.php --verify`, `database/audit-transactions.php` dan `database/audit-inventory.php` | Verifikasi skema cocok untuk 16 tabel. Audit baca-saja mencatat nol transaksi dan pembayaran lokal, stok 25 unit senilai Rp650.000, dan nol selisih. | PASS |

Bukti Chrome berisi 18 tangkapan layar data dummy di `storage/ui-testing/phase08-2/`. Pengujian perangkat fisik dan keyboard virtual asli belum dijalankan. Regresi menyeluruh dijadwalkan pada Phase 08.5. [Langkah review manual](../README.md#payment-ui-phase-082)

## Phase 08.3 — Pembatalan, refund, dan koreksi

Pengujian 12 Desember 2026 WIB memakai PHP 8.3.37 NTS, MySQL 8.0.30, Chrome 158.0.8127.108 headless, dan Tailwind 4.3.2. Runner HTTP/MySQL dan Chrome dijalankan bergantian pada `total_motor_service_2_test`. Runner membandingkan jumlah baris untuk memverifikasi pembersihan fixture.

| Perintah atau skenario | Hasil aktual | Status |
|---|---|---|
| `node tests/authentication.mjs --cancellations` · Pembatalan | Proses tanpa alokasi atau dana menjadi Batal dengan alasan, tanggal, dan kesepakatan Rp0. Stok tetap dan ledger kosong. Selesai/Batal menolak pembatalan baru. Batal menolak edit, pembayaran, pemakaian, penyelesaian, dan koreksi. Rute memerlukan autentikasi dan CSRF. | PASS |
| `--cancellations` · Retur FIFO | Alokasi 3 unit menghasilkan HPP Rp160.000 dan stok 4 unit/Rp240.000. Retur satu unit ke batch Rp50.000 menghasilkan HPP Rp110.000 dan stok 5 unit/Rp290.000. Retur lintas batch, penuh, tanpa retur, alokasi asing, retur melebihi sisa, histori asal dan replay diperiksa. | PASS |
| `--cancellations` · Refund | Dari pembayaran Rp200.000, kesepakatan Rp150.000 menghasilkan kewajiban Rp150.000 dan dana ditahan Rp50.000. Tunai Rp100.000 dan transfer Rp50.000 menyisakan Rp0. Kas bersih berurutan Rp200.000, Rp100.000, dan Rp50.000. Saldo historis Rp0,51 dipertahankan setelah pengembalian Rp105 dari Rp105,51. Kesepakatan nol/penuh, metode invalid, nominal berlebih, konfirmasi, dan retail anonim Belum Bayar/Sebagian lulus. | PASS |
| `--cancellations` · Koreksi | Tambah pemakaian, retur parsial, histori tagihan sebelum/sesudah dan alasan, harga snapshot, HPP neto, penyesuaian setelah DP, penolakan lebih bayar dan qty tagihan nol, serta retur fisik neto nol dengan tagihan dipertahankan lulus. | PASS |
| `--cancellations` · Idempotensi, konkurensi dan rollback | Dua proses PHP menguji kunci sama dan berbeda, replay lintas sesi, payload berubah, dan dua refund yang akan melebihi kewajiban. Pembatalan bersaing dengan pembatalan, pembayaran, penyelesaian, dan pemakaian. Injeksi gagal saat retur kedua, pembaruan header, insert refund, atau simpan tanda terima mengembalikan keadaan sebelum operasi. | PASS |
| `node tests/authentication.mjs --cancellation-ui` | Chrome 1440×1024, 1366×768, 768×1024 dan 390×844, masing-masing light/dark. Uji menu aksi, modal, fokus, batas viewport dan isi seluruh sisa. Konflik mempertahankan isian. Putus respons setelah commit, pemeriksaan hasil, replay dan pembaruan saldo dari server lulus. Bukti dummy di `storage/ui-testing/phase08-3/`. | PASS |
| `node tests/authentication.mjs --transactions`, `--payments`, `--payment-ui`, `--service-pos`, `--retail-pos`, `--inventory` dan tanpa flag | Regresi Transaction Engine, Payment Engine, Payment UI, POS Servis/Retail, FIFO/Persediaan, autentikasi dan CSRF. | PASS |
| `APP_ENV=test` · `database/migrate.php --verify`, `tests/migrations.php`, `tests/database.php`, `tests/environment.php` | Instalasi baru dan upgrade 001–004, deteksi drift, CHECK pembatalan retail anonim, penolakan penyerahan anonim belum lunas, integritas data, rollback, dan metadata 16 tabel, 130 atribut, 24 FK serta 24 CHECK. | PASS |
| `php -l`, `npm.cmd run check:js`, `node --check` dan `npm.cmd run build` | 174 file PHP lulus lint, modul UI dan kedua runner JS lulus sintaks, build Tailwind berhasil. | PASS |
| Smoke HTTP Laragon | Root 302, login/CSS 200, keempat rute JSON baru tanpa sesi 401, dan akses langsung proyek/dokumen melalui default localhost 403. | PASS |
| `APP_ENV=local` · `database/audit-transactions.php` dan `database/audit-inventory.php` | Baca-saja. Nol transaksi, detail, pembayaran dan jadwal. Persediaan 2 SKU, 25 unit senilai Rp650.000. Seluruh penghitung selisih nol. | PASS |
| `APP_ENV=local` · `database/migrate.php --verify` | Pemeriksaan awal mengonfirmasi skema cocok hingga migration 003. Setelah finalisasi, runner memverifikasi 16 tabel sesuai migration 001–004. | PASS |

Perangkat fisik dan pembaca layar belum diuji. Pengujian menyeluruh Phase 08.5 mengikuti jadwal fase tersebut. [Panduan review manual](../README.md#pembatalan-refund-dan-koreksi-phase-083)

### Finalisasi migration 004 di pengembangan

Finalisasi 12 Desember 2026 WIB dimulai dari checkpoint `cf483e0`. Backup privat dengan `mysqldump --single-transaction` selesai sebelum DDL. Berkas SQL berukuran 25.007 byte, memuat 16 definisi tabel dan penanda akhir dump. SHA-256 backup diverifikasi terhadap manifest di `storage/backups/`. Backup dan manifest diabaikan Git. Uji restore tidak dijalankan pada finalisasi ini.

| Pemeriksaan | Hasil |
|---|---|
| `APP_ENV=local` · `database/migrate.php`, lalu `--verify` | Satu perubahan pada `transaksi`, nol tabel baru. Verifikasi akhir mencocokkan seluruh 16 tabel dengan migration 001–004 tanpa schema drift. `ck_transaksi_identitas` aktif dan cocok dengan migration 004. |
| `CHECKSUM TABLE … EXTENDED` sebelum dan sesudah | Seluruh checksum per tabel untuk 15 tabel bisnis identik. SHA-256 gabungan atas peta JSON yang diurutkan berdasarkan nama tabel adalah `f287384677b3aa7396fd7025a8e5e6f4928da869c02246d7f24a3414b2c9fd5f` pada kedua pemeriksaan. |
| Metadata MySQL | 16 tabel, 130 atribut, 24 FK, dan 24 CHECK. |
| `database/audit-inventory.php` dan `database/audit-transactions.php` | Semua penghitung selisih nol. Persediaan 2 SKU, 25 unit senilai Rp650.000. Nol transaksi, pembayaran, detail, dan jadwal. |
| Smoke HTTP Apache | Root 302, login/CSS/modul penyesuaian 200, keempat endpoint mutasi Phase 08.3 tanpa sesi 401, dan akses langsung proyek melalui default localhost 403. Bukti regresi Phase 08.3 tetap berlaku. |

## Phase 08.4 — Receipt dan thermal printing

Pengujian 12 Desember 2026 WIB memakai PHP 8.3.37 NTS, MySQL 8.0.30, Node.js 24.18.0, Chrome 158.0.8127.108 headless dan Tailwind 4.3.2. Fixture bisnis dan akun dummy memakai `total_motor_service_2_test`.

| Perintah atau skenario | Hasil aktual | Status |
|---|---|---|
| `node tests/authentication.mjs --receipts` · Akses dan kelayakan | Tamu mendapat redirect login atau 401 sesuai format, POST ditolak, ID invalid mendapat 422, ID tidak ditemukan 404, dan Proses 409. Selesai dan Batal dapat membuka preview. HEAD menghasilkan respons tanpa badan. Preview memakai `Cache-Control: no-store`. | PASS |
| `--receipts` · Isi dan snapshot | Servis jasa, suku cadang dan kombinasi, retail berpelanggan dan anonim, diskon nominal/persen, serta tagihan Rp0 lulus. Nota memakai administrator transaksi saat dibuka oleh akun lain. Perubahan harga master untuk item Rp80.000 tidak mengubah harga nota lama. HPP, FIFO, harga modal, laba, dan keterangan internal tidak muncul pada lembar pelanggan. | PASS |
| `--receipts` · Ledger | Tagihan Rp120.000 berubah dari Belum Bayar ke Sebagian setelah tunai bersih Rp20.000. Uang diterima Rp25.000 dan kembalian Rp5.000 terikat pada baris tunai. Transfer Rp100.000 memperbarui saldo menjadi Rp0 dan status Lunas. Retail anonim Rp0 memiliki nol pembayaran. Saldo historis Rp0,51 tetap terlihat pada tagihan. | PASS |
| `--receipts` · Batal dan refund | Kesepakatan Rp105,51 berawal dengan realisasi Rp0. Setelah refund Rp105, kewajiban Rp0,51 tetap terlihat. Penanda BATAL dan status pembayaran saat batal tampil. Sisa tagihan penjualan tidak muncul. | PASS |
| `--receipts` · Integritas data | `CHECKSUM TABLE … EXTENDED` untuk semua tabel uji identik sebelum dan sesudah preview, klik cetak dengan dialog disimulasikan batal, render PDF, dan cetak ulang. Runner memverifikasi jumlah baris kembali ke baseline setelah cleanup. | PASS |
| `--receipts` · Chrome dan cetak | 1440×1024, 1366×768, 768×1024 dan 390×844 pada kedua tema. Menu aksi, keyboard, tombol Kembali, dan dua pemanggilan print lulus. Print media tetap hitam putih, menyembunyikan shell dan toolbar serta menunjukkan area isi 48 mm tanpa overflow. Stress mencakup 25 item, pelanggan dan item panjang, nomor nota 30 karakter, dan Rp9.999.999.999.999,99. PDF 58 mm dibuat sebagai bukti uji. | PASS |
| `pdftotext.exe -layout` · PDF layout final | Enam PDF 58 mm pada kedua tema. Nota panjang berisi 25 item dan nominal maksimal dalam lima halaman. Nota pembayaran tunai/transfer dan nota refund masing-masing satu halaman. Seluruh halaman berisi teks, footer terbaca, dan toolbar aplikasi tidak muncul. | PASS |
| `node tests/authentication.mjs --transactions`, `--service-pos`, `--retail-pos`, `--payments`, `--payment-ui`, `--cancellations` dan `--cancellation-ui` | Transaction Engine, kedua POS, Payment Engine dan UI, pembatalan, koreksi dan refund lulus pada rangkaian Phase 08.4. Bukti terbaru UI pembatalan/refund mencakup delapan kombinasi viewport dan tema serta saldo sesudah replay di `storage/ui-testing/phase08-3/`. | PASS |
| `node tests/authentication.mjs` | Login/logout, validasi sesi, CSRF HTML dan Fetch, pembatasan percobaan, pencabutan akses, kedaluwarsa, dan penjagaan rute production lulus. | PASS |
| `APP_ENV=test` · `database/migrate.php --verify`, `tests/database.php` dan `tests/environment.php` | Migration 001–004 cocok. MySQL memverifikasi 16 tabel, 130 atribut, 24 FK, 24 CHECK dan constraint transaksi serta ledger. Rollback fixture memulihkan jumlah baris semua tabel. PHP 8.3.37, PDO, zona Asia/Jakarta, locale dan autoload lulus. | PASS |
| `php -l`, `npm.cmd run check:js`, `node --check` dan `npm.cmd run build` | Lint 178 file PHP, sintaks JS receipt dan runner, serta build Tailwind berhasil. | PASS |
| Smoke HTTP Apache | Root dan preview tanpa sesi 302, login serta CSS dan JS nota 200. Akses langsung dokumen melalui default localhost pada port 80 dan 443 mendapat 403. | PASS |
| `APP_ENV=local` · `database/migrate.php --verify`, `database/audit-transactions.php`, `database/audit-inventory.php` dan metadata `information_schema` | Migration 001–004 cocok untuk 16 tabel, 130 atribut, 24 FK dan 24 CHECK. Nol transaksi, detail, pembayaran dan jadwal. Persediaan 2 SKU, 25 unit dengan nilai Rp650.000. Seluruh penghitung selisih nol. | PASS |

Bukti dummy tersimpan di `storage/ui-testing/phase08-4/`. Runner receipt diulang untuk memverifikasi perubahan terakhir pada layout pasangan label dan nilai serta PDF pembayaran. Regresi modul lain memakai hasil rangkaian pengujian sebelumnya. Dialog native Chrome dan pembatalannya disimulasikan pada pengujian browser. Sebelum deployment, uji dialog dan cetak pada printer thermal fisik, konfirmasi identitas resmi bengkel (D10), serta uji pemulihan backup pada lingkungan terisolasi. [Panduan review](../README.md#preview-dan-cetak-nota-phase-084)

## Phase 08.5 — Integrasi pembayaran dan pengujian akhir

Regresi 12 Desember 2026 WIB berangkat dari checkpoint `61a58d9`. Lingkungan uji memakai PHP 8.3.37 NTS, MySQL 8.0.30, Node.js 24.18.0, npm 12.0.2, Tailwind CSS 4.3.2 dan Chrome 158.0.8127.108 headless. Runner yang menulis fixture dijalankan bergantian pada `total_motor_service_2_test`. Semua nominal skenario berasal dari fixture dummy.

### Fondasi, skema dan audit pengembangan

| Pemeriksaan | Hasil aktual |
|---|---|
| `tests/environment.php`, `tests/database.php` dan `tests/migrations.php` | PASS 9/9 environment, 49/49 database dan 11/11 migration. Instalasi bersih, upgrade 001–004, validasi ulang CHECK, deteksi drift, integritas historis dan rollback lulus. Skema memuat 15 tabel bisnis dan satu tabel teknis, 130 atribut, 24 foreign key serta 24 CHECK. |
| `database/migrate.php --verify` pada profil `local` dan `test` | PASS. Masing-masing 16 tabel cocok dengan baseline dan nol perubahan. |
| Lint PHP, `node --check`, `npm.cmd run check:js` dan `npm.cmd run build` | PASS. Lint 177 file PHP dan 27 file runner JS, sintaks aset aplikasi serta build Tailwind lulus. |
| Smoke HEAD Apache Laragon | PASS 12/12 rute dan aset. Root, halaman terlindungi dan nota HTML tanpa sesi memberi 302. Login, showcase dan aset memberi 200. API dengan `Accept: application/json` memberi 401 tanpa sesi. Jalur privat diblokir 36/36 pada vhost dan jalur proyek di `localhost` HTTP port 80/443. |
| `APP_ENV=local` · `database/audit-transactions.php` dan `database/audit-inventory.php` | PASS dengan kode keluar 0. Snapshot baca-saja mencatat 2 SKU dengan 25 unit senilai Rp650.000. Jumlah transaksi, detail, pembayaran, jadwal dan seluruh penghitung selisih bernilai nol. Ledger aktif dibuktikan di skema uji. |
| `APP_ENV=local` · `database/audit-license-plates.php --dry-run` | PASS. Satu nomor polisi berformat lama, nol konflik dan nol format invalid. Pemeriksaan memakai dry-run. |
| Fondasi browser | PASS untuk showcase, kontras, spinner, alignment shell dan indikator fokus. |

### Regresi HTTP dan browser

| Runner | Hasil aktual |
|---|---|
| Autentikasi `--browser` | PASS. Login dan logout, penjagaan sesi, CSRF, pembatasan percobaan login, kedaluwarsa dan perilaku mode production. |
| `--customers`, `--vehicles`, `--spareparts`, `--service-items` | PASS. Validasi, pengelolaan CRUD yang aman dan snapshot histori pada modul data master. |
| `--inventory`, `--prices`, `--inventory-integration` | PASS. Mutasi masuk/keluar, retur asal, FIFO, perubahan harga, harga snapshot, saldo, valuasi, rollback dan integrasi data. |
| `--service-pos`, `--retail-pos` | PASS. Daftar, selector, keranjang, penggunaan/penyerahan, konfirmasi, konflik harga dan versi, reload serta pemulihan setelah respons putus. Retail Rp0 menyerahkan barang dengan FIFO dan ledger kosong. |
| `--payment-ui`, `--cancellation-ui` | PASS. Modal pembayaran dan refund, konflik saldo dan versi, retensi isian, pemulihan setelah timeout dan respons putus, replay dan pembaruan saldo server. |
| `--receipts` | PASS. Preview Selesai dan Batal memakai nomor dan snapshot yang sama serta saldo terkini. Nota Batal memisahkan kesepakatan, realisasi dan kewajiban refund. Saldo historis Rp0,51 ditampilkan dengan presisi aktual. HPP dan alokasi FIFO tetap internal. Chrome memvalidasi area 48 mm, kertas PDF 58 mm dan respons keyboard. Enam PDF mencakup nota pembayaran, refund dan nota panjang pada kedua tema. Preview, simulasi pembatalan cetak, PDF dan cetak ulang menghasilkan checksum 16 tabel yang identik. |

Matriks Chrome mencakup 1440×1024, 1366×768, 768×1024 dan 390×844 dalam tema terang dan gelap. Log semua runner regresi tersedia di `storage/ui-testing/phase08-5/`.

### Hasil integrasi keuangan pada fixture

| Skenario | Hasil aktual |
|---|---|
| A · Servis Selesai | PASS. Subtotal Rp290.000, diskon Rp10.000, total Rp280.000. Stok 7 unit saat Proses dan setelah DP Rp100.000. Status Sebagian, sisa Rp180.000 dan edit bebas ditolak. Pemakaian dan penyelesaian membukukan HPP FIFO Rp160.000 dan menyisakan 4 unit senilai Rp240.000. Pelunasan Rp180.000 dengan uang diterima Rp200.000 menghasilkan kembalian Rp20.000 dan saldo tagihan Rp0. Penjualan selesai dan kas masuk bersih masing-masing Rp280.000, dengan selisih penjualan dan HPP Rp120.000. |
| B · Pembatalan dan refund | PASS. Fixture terpisah menerima pembayaran Rp200.000 dan pemakaian tiga unit ber-HPP Rp160.000. Satu unit kembali ke alokasi dan batch asal Rp50.000, sehingga stok menjadi 5 unit senilai Rp290.000 dan HPP neto Rp110.000. Refund yang disepakati Rp150.000 direalisasikan Rp100.000 lalu Rp50.000. Kewajiban Rp150.000 → Rp50.000 → Rp0. Penjualan normal Rp0, dana ditahan dan kas bersih pelanggan masing-masing Rp50.000, dengan hasil pembatalan sebelum biaya operasional −Rp60.000. |
| C · Retail anonim | PASS. Stok tetap 7 unit saat Proses. Penyerahan ditolak sesudah DP Rp100.000. Setelah pelunasan Rp140.000, konfirmasi penyerahan membukukan FIFO satu kali, HPP Rp160.000 dan stok 4 unit senilai Rp240.000. Status Selesai dan Lunas, kas masuk Rp240.000, preview nota serta replay pembayaran dan penyerahan lintas sesi lulus. Pembatalan retail anonim Belum Bayar dan Sebagian mempertahankan stok. Retail anonim Rp0 dapat diserahkan dengan konfirmasi dan ledger kosong. |
| Audit fixture | PASS. Probe menambah pasangan pembayaran dan refund yang membuat neto tetap sama, menyisakan informasi tunai kosong dan memberi tanggal sebelum transaksi. Probe juga menurunkan kesepakatan salah satu refund Batal di bawah realisasi. Audit menemukan kelebihan pembayaran bruto, refund tanpa pembatalan, ketidaksesuaian data tunai, tanggal dan ledger pembatalan. Rollback mengembalikan setiap penghitung ke kondisi semula. Rekonsiliasi transaksi dan inventori pada fixture konsisten. |
| Ledger dan koreksi | PASS. Pembayaran di atas tagihan, pembayaran sesudah batal dan refund berlebih ditolak. Nominal kas masuk tunai mengikuti uang diterima dikurangi kembalian. Transfer mencatat kembalian Rp0. Qty fisik neto nol dapat dicatat dengan tagihan historis tetap tersimpan. Koreksi tagihan ke nol atau yang memicu lebih bayar ditolak. Sisa tagihan dan kewajiban refund historis di bawah Rp1 dipertahankan. |

### Idempotensi, konkurensi dan rollback

| Pemeriksaan | Hasil aktual |
|---|---|
| `--transactions`, `--payments`, `--cancellations` | PASS. Replay identik lintas sesi/proses dan konflik payload teruji pada pembuatan, edit, pemakaian, penyelesaian, pembayaran, pembatalan, refund, koreksi tambah dan koreksi retur. Uji juga mencakup konflik versi dan saldo pada operasi terkait. Respons yang putus sesudah commit dapat dipulihkan dengan kunci asal. Regresi browser memeriksa reload, login ulang dan pemeriksaan hasil. |
| Race dua proses PHP | PASS. Pembayaran lawan pembayaran, pembatalan dan penyelesaian. Refund lawan refund. Pembatalan lawan pemakaian. Alokasi transaksi lawan pengeluaran persediaan manual. Penghitung ledger, mutasi, saldo, versi dan tanda terima mengonfirmasi satu hasil untuk operasi yang saling meniadakan. |
| Injeksi kegagalan, lock timeout dan deadlock | PASS. Kegagalan pada detail, alokasi SKU, retur, header, INSERT pembayaran/refund dan penyimpanan tanda terima membatalkan transaksi terkait. Retry dengan kunci asal hanya menyimpan hasil yang sah. |
| Audit akhir skema uji | PASS dengan kode keluar 0. Setelah fixture dibersihkan, audit baca-saja mencatat nol transaksi, pembayaran, jadwal, SKU dan selisih. |

### Menjalankan ulang

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp tests/environment.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/migrations.php
& $tmsPhp tests/database.php
node tests/authentication.mjs --browser
foreach ($tmsSuite in @('customers', 'vehicles', 'spareparts', 'service-items', 'inventory', 'prices', 'inventory-integration', 'service-pos', 'retail-pos', 'payment-ui', 'cancellation-ui')) {
    node tests/authentication.mjs "--$tmsSuite" --browser
}
foreach ($tmsSuite in @('receipts', 'payments', 'cancellations', 'transactions')) {
    node tests/authentication.mjs "--$tmsSuite"
}
& $tmsPhp database/audit-transactions.php
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
& $tmsPhp database/audit-license-plates.php --dry-run
Remove-Item Env:APP_ENV

rg --files app config database public routes tests -g '*.php' | ForEach-Object { & $tmsPhp -l $_ }
rg --files tests -g '*.mjs' | ForEach-Object { node --check $_ }
npm.cmd run check:js
npm.cmd run build
```

Regresi fondasi browser memakai `phase03.mjs`, `contrast.mjs`, `spinner.mjs` dan `shell-alignment.mjs` di `storage/ui-testing/`, serta `node tests/field-focus-browser.mjs --standalone`. Untuk smoke, gunakan `curl.exe --noproxy '*' -I`. Kirim header `Accept: application/json` saat memeriksa API. [Daftar alamat smoke](../README.md#documentroot-dan-perlindungan-localhost)

### Pemeriksaan yang belum dijalankan

Pengujian browser memakai emulasi viewport, tema dan scanner HID. Barcode scanner fisik, printer thermal fisik, perangkat fisik dan pembaca layar masih perlu diuji. Alamat dan WhatsApp resmi bengkel serta pemulihan backup database pada lingkungan terisolasi masih menjadi pemeriksaan sebelum deployment. [Register keterbatasan](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Rencana pengujian phase berikutnya

Gunakan data dummy, skema uji terisolasi dan fixture yang dapat diulang. Rekam perintah, versi lingkungan, output, status dan kendala untuk setiap skenario.

| Phase | Fokus verifikasi |
|---|---|
| 05–08 | Validasi master serta histori, stok dan FIFO, jalur servis/retail, konkurensi/rollback, DP dan refund, nota dan cetak 58 mm. |
| 09–12 | Clamp kalender, H-7 dan overdue, pindah pemilik, konfirmasi WhatsApp, laporan historis, rekonsiliasi kas/HPP/piutang, dan sumber angka dashboard. |
| 13–15 | Regresi dan penerimaan PRD U01–U30, restore backup dummy, smoke deployment, validasi identitas resmi, dan kecocokan evidensi laporan KP dengan hasil aktual. |
## Perbaikan filter daftar Transaksi

| Perintah atau pemeriksaan | Hasil |
|---|---|
| `npm.cmd run build` | PASS. Tailwind CSS 4.3.2 membangun ulang aset frontend. |
| `node tests/authentication.mjs --service-pos --browser` | PASS. Chrome 158 menguji 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 dalam Light dan Dark Mode. Pemeriksaan mencakup lebar label dan isi kontrol, teks 12 px dengan warna placeholder, tinggi minimum 40 px, dan overflow halaman. Pada kedua ukuran desktop, posisi label dan kontrol sejajar serta titik tengah Reset Filter sama dengan titik tengah kontrol. Live search, pilihan filter, tanggal, reset, dan paginasi diuji dengan fixture dummy. |

Bukti visual tersimpan pada `storage/ui-testing/phase08-1/servis/daftar-*.png`.

Verifikasi koreksi checkpoint `6a47d25` memakai Chrome 158. Pada 1440 × 1024 dan 1366 × 768 dalam kedua tema, pengujian mengukur enam label dan tujuh elemen kontrol, termasuk Reset Filter. Keenam label memiliki satu baris dan koordinat atas yang sama. Keenam kotak setinggi 40 px memiliki koordinat atas yang sama, dan Reset Filter memiliki titik tengah vertikal yang sama. Ketujuh elemen berurutan dari kiri ke kanan dan berada di dalam batas form. Pemeriksaan ini dijalankan dengan sidebar terbuka dan ringkas. Tangkapan layar kedua kondisi tersedia dalam folder bukti visual yang sama.

## Phase 09.1 — Riwayat Servis

Pengujian 12 Desember 2026 WIB memakai PHP 8.3.37, MySQL 8.0.30, Node.js 24.18.0, Chrome 158.0.8127.108, dan Tailwind CSS 4.3.2. Runner memakai `total_motor_service_2_test`. Jalankan runner yang memakai skema uji secara berurutan karena modul ini membandingkan checksum tabel bisnis.

| Perintah atau skenario | Hasil |
|---|---|
| `node tests/authentication.mjs --service-history --browser` · HTTP dan eligibility | PASS. Empat dari tujuh fixture masuk daftar. Proses, Batal dan Retail Selesai mendapat 404 pada detail. Sesi, CSRF, `no-store`, batas badan JSON, parameter, dan metode HTTP terverifikasi. |
| Pencarian, tanggal, dan paginasi | PASS. Nota, nama dan nopol snapshot, pencarian nopol dengan serta tanpa spasi, wildcard literal, kendaraan, empty state, tanggal invalid, awal dan akhir hari WIB, dan urutan deterministik lulus. Paginasi 10+2 mengikuti ID menurun saat tanggal sama. KPI bulan berjalan menghitung batas awal inklusif dan batas bulan berikutnya eksklusif. |
| Snapshot, detail, pembayaran, dan checksum | PASS. Nama, nopol, item, harga, qty, subtotal, diskon dan total bertahan setelah perubahan master, transfer dan penonaktifan. Pembayaran tambahan Rp60.000 sesudah servis selesai memperbarui status menjadi Sebagian dengan sisa Rp100.000. Ringkasan, tautan detail transaksi, preview nota dan kontrak jadwal existing terverifikasi. Checksum mencakup transaksi, rincian, ledger pembayaran/refund, persediaan, FIFO, jadwal, pengingat, master dan idempotensi. |
| Matriks Chrome Riwayat Servis | PASS 8/8. Viewport 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 pada tema terang/gelap. Kontrol 40 px, teks 12 px senada placeholder, satu baris desktop dengan Reset Filter di titik tengah, dan sidebar terbuka/ringkas. Tabel/kartu, debounce 350 ms, filter tanggal langsung, reset kendaraan, fokus paginasi, keyboard/dropdown, navigasi dan overflow lulus. Checksum sebelum/sesudah browser dan sesudah pembersihan fixture identik. Bukti 16 tangkapan layar berada di `storage/ui-testing/phase09-1/`. |
| `node tests/authentication.mjs --transactions` · `--service-pos --browser` | PASS. Transaction Engine dan POS Servis, termasuk konkurensi, rollback, pemakaian FIFO dan filter daftar Transaksi pada matriks 4×2. |
| `node tests/authentication.mjs --customers --browser` · `--vehicles --browser` | PASS. HTTP, relasi, snapshot, transfer, aktif/nonaktif, modal dan matriks Chrome 4×2. |
| `node tests/authentication.mjs --payments` · `--payment-ui --browser` · `--receipts` | PASS. Ledger, status, ringkasan, DP, pelunasan, rollback, refund pada nota, serta preview dan simulasi cetak/PDF 58 mm. |
| `node tests/authentication.mjs` | PASS. Autentikasi, CSRF, sesi, batas percobaan dan perilaku deployment. |
| Lint lingkungan, PHP dan JavaScript · `npm.cmd run check:js` · `npm.cmd run build` | PASS. `tests/environment.php`, lint PHP pada `app config database public routes tests`, `node --check` pada runner dan aset JS baru, serta build Tailwind berjalan. |
| `APP_ENV=test` · `database/migrate.php --verify` · `tests/database.php` · `database/audit-transactions.php` | PASS. Skema uji cocok dengan migration 001–004, constraint, FIFO, locking dan rollback terverifikasi. Audit akhir mencatat nol transaksi, detail, pembayaran, jadwal, SKU dan selisih. |
| Smoke Laragon | PASS. HEAD daftar dan detail sebagai tamu memberi 302 ke `/login`, JS Riwayat Servis memberi 200, dan akses prefiks proyek melalui `localhost` memberi 403 untuk `public/index.php` dan PRD. |
| Audit pengembangan baca-saja | PASS. `APP_ENV=local` dengan `database/migrate.php --verify` mengonfirmasi migration 001–004. Metadata MySQL melaporkan 16 tabel, 130 atribut, 24 FK dan 24 CHECK aktif. Audit awal membaca nol transaksi dan 25 unit stok senilai Rp650.000. Audit akhir membaca 2 transaksi servis, 4 detail, 1 baris pembayaran, 0 jadwal, serta 2 SKU dengan 22 unit senilai Rp500.000. Seluruh penghitung selisih transaksi dan persediaan nol pada kedua audit. Pembacaan akhir lewat `ServiceHistoryService::listing([])` mengembalikan 1 servis selesai berstatus Lunas. Audit nopol dry-run melaporkan satu format lama, nol konflik dan nol nilai invalid. Seluruh fixture memakai database uji. |

Pengujian perangkat fisik dan pembaca layar, printer thermal dan scanner fisik, verifikasi identitas resmi bengkel, dan pemulihan backup tetap tercatat dalam register Phase 08. [Keterbatasan Phase 08](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Penyelarasan tombol Detail Transaksi

- `npm.cmd run build`, `npm.cmd run check:js`, `node --check tests/service-pos-browser.mjs` dan PHP 8.3.37 `-l` untuk kedua template lulus.
- `node tests/authentication.mjs --service-pos --browser` memeriksa kedua header pada 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844 di Chrome 158 dalam tema terang dan gelap. Kedua ukuran desktop diuji dengan sidebar terbuka dan ringkas. Urutan tombol, kesejajaran vertikal, batas card, kelas merah pembatalan, dan pembukaan serta penutupan empat dialog lulus di seluruh kombinasi. Bukti visual berada di `storage/ui-testing/phase08-1/servis/detail-*.png`.
- Regresi POS Servis, `node tests/authentication.mjs --payment-ui --browser` dan `node tests/authentication.mjs --cancellation-ui --browser` lulus. Skenario mencakup konfirmasi, pemakaian dan penyelesaian, DP dan pelunasan, pembatalan dan refund, serta pemulihan hasil setelah respons terputus dan replay idempotensi.

## Pemilih jenis item POS Servis

- `npm.cmd run build`, `npm.cmd run check:js`, `node --check tests/service-pos-browser.mjs`, dan PHP 8.3.37 `-l app/Views/pages/transaction-pos.php` lulus.
- `node tests/authentication.mjs --service-pos --browser` lulus pada 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 dalam tema terang dan gelap. Pengujian mencakup dua segmen sama lebar dalam satu baris, tinggi kontrol, warna aktif, fokus dan tombol panah, pilihan awal Jasa, reset input dan hasil pencarian, placeholder, keranjang campuran, dan penyimpanan dari Edit Servis. Bukti visual POS berada di `storage/ui-testing/phase08-1/servis/`.
- `node tests/authentication.mjs --retail-pos --browser` lulus pada matriks yang sama. POS Retail tetap langsung mencari suku cadang dan tidak merender pemilih jenis item.

## KPI Card Modern Industrial Pro Compact

Pengujian 12 Desember 2026 WIB dimulai dari checkpoint `6b2ac9e`. Regresi memakai fixture dummy pada `total_motor_service_2_test`.

| Pemeriksaan | Perintah dan hasil aktual | Status |
|---|---|---|
| Build dan lint | `npm run build`, `npm run check:js`, dan `node --check` pada `tests/authentication.mjs`, `tests/kpi-browser.mjs`, dan `tests/service-history.mjs` selesai dengan exit 0. PHP 8.3.37 `-l` pada 10 view PHP selesai tanpa galat sintaks. | PASS |
| Matriks Chrome | `node tests/authentication.mjs --kpi` lulus 80 kombinasi pada Chrome headless 158.0.8127.108. Viewport 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844 diuji dalam tema terang dan gelap. Cakupan meliputi 10 tampilan dengan KPI, termasuk kedua tab Persediaan dan `/dev/ui`. Dashboard terverifikasi sebagai placeholder. | PASS |
| Posisi, tinggi, dan keterbacaan | Semua kartu berada dalam satu baris di kedua viewport desktop dengan sidebar terbuka, tinggi 111–119 px. Tinggi dalam setiap baris tetap seragam pada tablet dan ponsel. Fixture `Rp19.999.999.999.998` berada dalam satu baris di desktop dan membungkus pada pemisah ribuan di layar sempit. Kartu Persediaan mencapai 138 px saat nominal dan deskripsi membungkus. Rangka kartu, alignment, ikon, indikator semantik, satuan dan batas viewport lolos pemeriksaan. | PASS |
| Regresi data | `node tests/authentication.mjs --<modul>` lulus untuk `customers`, `vehicles`, `spareparts`, `service-items`, `inventory`, `prices`, `transactions`, dan `service-history`. Termasuk nilai stok dan harga, cakupan KPI global, tanggal transaksi hari ini WIB, serta batas bulan tanggal selesai WIB pada halaman dan respons filter yang relevan. | PASS |

Screenshot grid dan log pengujian lokal tersimpan di `storage/ui-testing/kpi-compact/`, `storage/ui-testing/kpi-compact-results.log`, dan `storage/ui-testing/kpi-regression-*.log`. Pengujian perangkat fisik berada di luar matriks Chrome ini.

## Penyelarasan tampilan nomor polisi

- PHP 8.3.37 `-l` pada seluruh PHP yang berubah dan `node --check tests/service-history.mjs` lulus. Aset frontend tidak berubah.
- `node tests/authentication.mjs --service-history --browser` lulus pada matriks empat viewport dan dua tema. Fixture memeriksa satu hingga empat digit, akhiran opsional, kapitalisasi, nilai kosong dan format khusus bertanda baca. Pencarian dengan dan tanpa spasi lulus pada selector kendaraan, daftar Transaksi dan Riwayat Servis. Detail Transaksi, Edit Servis, Riwayat Servis, preview dan media cetak menggunakan tampilan berformat. Checksum data bisnis serta nilai snapshot mentah tetap sama setelah akses baca.
- `node tests/authentication.mjs --vehicles --browser` lulus untuk format tampilan dan pencarian, daftar, modal, dropdown, dan perubahan status maupun pemilik kendaraan.
- `node tests/authentication.mjs --service-pos --browser` lulus untuk selector, POS Baru, Edit Servis dan snapshot setelah perubahan master. `node tests/authentication.mjs --receipts` lulus untuk preview serta enam PDF thermal 58 mm di Chrome. Printer fisik tetap tercatat untuk verifikasi perangkat.

## Phase 09.2 — Penjadwalan Servis

Verifikasi 12 Desember 2026 (WIB) memakai PHP 8.3.37 NTS, MySQL 8.0.30 dan Chrome headless 158.0.8127.108. Pengujian penulisan menggunakan data dummy di `total_motor_service_2_test`. Runner membandingkan jumlah baris di seluruh tabel sebelum membuat dan setelah membersihkan fixture.

| Pemeriksaan | Hasil aktual |
|---|---|
| Kalender | PASS. Sembilan contoh mencakup penambahan lintas tahun, hari 31 dan 30, Februari biasa/kabisat, tahun setelah kabisat, dan pergantian tanggal WIB. Semua enam hasil contoh brief cocok. Interval kosong setara interval absen. Nol, negatif, pecahan, teks, boolean, array, dan nilai yang melampaui kapasitas penyimpanan ditolak. |
| Siklus jadwal | PASS. Servis belum lunas dan Rp0 membuat jadwal, dengan status pembayaran tetap sesuai ledger. Servis berinterval mengganti jadwal aktif. Tanpa interval mempertahankan jadwal dan tanggal lama. Retail, servis Proses, dan Batal tidak memiliki jadwal baru. |
| Histori dan transfer | PASS. Nomor polisi historis dan snapshot pelanggan tetap terbaca. Transfer menonaktifkan jadwal aktif. Transaksi Proses pemilik lama ditolak dengan 422 jika membawa interval, lalu dapat selesai tanpa interval. Transfer kembali mengizinkan jadwal baru saat kecocokan pemilik tervalidasi. |
| Eligibility Phase 10 | PASS. Jadwal tampil mulai H-7, pada hari H, dan setelah tanggal target. H-8, nomor WhatsApp tidak sah, kendaraan nonaktif, dan pelanggan nonaktif dikecualikan. Pengaktifan ulang master mengembalikan eligibility untuk jadwal yang masih Aktif. Tanggal servis asal dan tanggal servis terakhir dibedakan ketika servis berikutnya tanpa interval. |
| Idempotensi dan konkurensi | PASS. Submit paralel lintas sesi menghasilkan satu alokasi FIFO, satu jadwal dan replay identik. Interval berbeda pada kunci yang sama ditolak 409. Replay jadwal lama tidak mengganti jadwal baru. Dua servis kendaraan yang sama meninggalkan satu jadwal aktif. Transfer yang menang lebih dulu menolak interval lama, dan transfer yang menang setelah completion menonaktifkan jadwal yang baru tersimpan. |
| Rollback | PASS. Injeksi kegagalan INSERT jadwal dan UPDATE supersesi mengembalikan status transaksi, detail/HPP, ledger FIFO, saldo dan jadwal aktif sebelumnya. Kunci belum mempunyai hasil tersimpan setelah rollback dan dapat dipakai ulang. |
| Browser | PASS. Modal, input kosong, preview akhir Februari di WIB, koreksi nilai invalid, keyboard, pengembalian fokus, detail transaksi, detail riwayat, status Digantikan, dan luapan horizontal diperiksa pada 1440×1024, 1366×768, 768×1024 dan 390×844, masing-masing light/dark. Kasus mobile pascatransfer memeriksa fokus setelah respons 422, kirim ulang tanpa interval, dan histori Nonaktif. Bukti dummy berada di `storage/ui-testing/phase09-2/`. |
| Audit lokal | PASS. `database/migrate.php --verify` menemukan 16 tabel sesuai migration 001–004. `information_schema` pada kedua skema memuat 16 tabel, 130 atribut, 24 FK dan 24 CHECK. Audit baca-saja lokal menemukan 2 transaksi servis, 4 detail, 1 pembayaran, nol jadwal, 2 SKU dengan 22 unit senilai Rp500.000, serta nol selisih pada seluruh pemeriksaan. |
| Smoke HTTP Laragon | PASS. Root 302, login dan JavaScript 200. Detail transaksi, detail riwayat dan API transaksi dengan `Accept: application/json` tanpa sesi menghasilkan 401. Berkas bootstrap tidak dapat diakses melalui vhost (404) maupun jalur proyek pada localhost port 80 dan 443 (403). |
| Regresi operasional | PASS. Transaction Engine dan idempotensi persisten, FIFO lintas modul, Payment Engine, Cancellation, dan Data Pelanggan lulus. POS Servis, POS Retail, Data Kendaraan, dan Riwayat Servis juga lulus matriks Chrome empat viewport dan dua tema. Uji mencakup replay lintas sesi, lock timeout, deadlock InnoDB, penyerahan retail, dan transfer atomik. |
| Autentikasi, skema, lint dan build | PASS. HTTP autentikasi/CSRF dan Chrome aksesibilitas dasar login lulus. `tests/migrations.php` memeriksa instalasi dan upgrade pada skema temporer, `tests/database.php` memeriksa constraint, satu jadwal per transaksi, relasi histori, lock dan rollback. PHP lint 189 file, lint JavaScript, Tailwind build, dan `tests/environment.php` lulus. Audit akhir di skema test menunjukkan nol transaksi, pembayaran, jadwal, SKU dan selisih. |

Perintah verifikasi dan lint dari root workspace.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
node tests/authentication.mjs --service-scheduling --browser
foreach ($tmsSuite in @('transactions', 'inventory-integration', 'payments', 'cancellations', 'customers')) {
    node tests/authentication.mjs "--$tmsSuite"
}
foreach ($tmsSuite in @('service-pos', 'retail-pos', 'vehicles', 'service-history')) {
    node tests/authentication.mjs "--$tmsSuite" --browser
}
node tests/authentication.mjs --browser
& $tmsPhp tests/environment.php
rg --files app tests database public config routes -g '*.php' | ForEach-Object { & $tmsPhp -l $_ }
npm.cmd run check:js
npm.cmd run build
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/migrations.php
& $tmsPhp tests/database.php
& $tmsPhp database/audit-transactions.php
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
```

Pada putaran browser awal, satu permintaan menerima 500 saat dua file PHP terkait diperbarui. Putaran dengan versi file yang konsisten lulus. Review visual menemukan pesan validasi yang masih tampil setelah input dikoreksi. Perbaikan diuji pada matriks final.

Review perangkat fisik dan pembaca layar masih terbuka. Langkah review tersedia di README. [Panduan review manual](../README.md#penjadwalan-servis-phase-092) · [Register keterbatasan](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## KPI Card Modern Industrial Pro — Clean Compact

Verifikasi 12 Desember 2026 (WIB) dimulai dari checkpoint `1c3426e`. Chrome headless 158.0.8127.108 menjalankan 80 kombinasi pada 10 tampilan, empat viewport, dan dua tema. Empat puluh pemeriksaan desktop tambahan mencakup sidebar ringkas.

| Pemeriksaan | Hasil aktual |
|---|---|
| Desktop 1440 × 1024 dan 1366 × 768 | PASS. Kartu standar 89 px dan seluruh kelompok tetap satu baris dengan sidebar terbuka maupun ringkas. |
| Tablet 768 × 1024 dan ponsel 390 × 844 | PASS. Grid modul bertahan. Tinggi standar 89 px, Persediaan dan Batch 93 px dengan nominal uji, serta Harga 102 px pada tablet saat judul panjang membungkus. Tinggi seragam dalam masing-masing kelompok. |
| Tampilan dan nominal | PASS. Titik 6 px sejajar dengan judul dan berjarak 7 px. Ikon 16 px di kotak netral 30 × 30 px. Deskripsi dan satuan redundan hilang dari kartu. Fixture Rp19.999.999.999.998 tetap utuh dan satu baris pada desktop. |
| Tooltip | PASS. Hover dan fokus keyboard membuka penjelasan, Escape menutupnya, dan ketuk membuka atau menutupnya pada viewport sentuh emulasi. Tooltip terhubung melalui `aria-describedby`. |
| Build dan lint | PASS. `npm.cmd run build`, `npm.cmd run check:js`, lint runner JavaScript, dan PHP 8.3.37 `-l` pada 10 view yang berubah. |
| Regresi nilai dan definisi | PASS. Varian `tests/authentication.mjs` untuk `--customers`, `--vehicles`, `--spareparts`, `--service-items`, `--inventory`, `--prices`, `--transactions`, dan `--service-history` lulus. Dua pemeriksaan HTML Kendaraan dan Suku Cadang awalnya mencocokkan struktur judul lama. Keduanya lulus setelah assertion disesuaikan, dengan angka harapan yang sama. |

Perintah matriks adalah `node tests/authentication.mjs --kpi`. Bukti visual dummy tersimpan di `storage/ui-testing/kpi-clean-compact/`. Interaksi sentuh diuji melalui emulasi Chrome. Perangkat fisik dan pembaca layar belum diuji.

Penyesuaian alignment dari checkpoint `a5f20da` lulus `npm.cmd run build`, `node --check tests/kpi-browser.mjs` dan `node tests/authentication.mjs --kpi`. Chrome 158.0.8127.108 memverifikasi margin 13 px dan posisi angka sejajar teks judul pada 80 kombinasi halaman, viewport dan tema. Kartu desktop tetap satu baris dengan tinggi 89 px. Tablet dan ponsel bebas overflow. Nominal `Rp19.999.999.999.998` tetap terbaca dan muat satu baris pada desktop. Regresi menyeluruh mengikuti bukti Phase 09.3.

## Phase 09.3 — Integrasi dan pengujian

Checkpoint awal `5aba896`, verifikasi 12 Desember 2026 WIB. PHP 8.3.37 NTS, Node.js 24.18.0/npm 12.0.2, MySQL 8.0.30, Tailwind 4.3.2 dan Chrome headless 158.0.8127.108. Mutasi HTTP, probe integritas dan fixture hanya memakai `total_motor_service_2_test`. Pemeriksaan metadata dan audit pengembangan membaca agregat. Patch penyesuaian KPI lokal disimpan di `storage/kpi-local-before-phase09-3.patch` sesuai arahan pengguna dan perintah `git apply --check` mengonfirmasi patch dapat dipakai kembali pada baseline.

### Skenario lintas modul

| Skenario `--phase09` | Hasil aktual |
|---|---|
| A — Siklus servis | PASS. Master dan penerimaan stok dibuat melalui HTTP. Servis gabungan menerima DP Rp80.000 dan memakai tiga unit dari dua batch, dengan HPP Rp160.000. Detail riwayat menampilkan saldo Rp210.000 dan jadwal Aktif. Pelunasan memperbarui daftar, detail dan ledger tanpa mengubah snapshot atau jadwal. |
| B — Penggantian | PASS. Servis tanpa interval mempertahankan jadwal asal. Servis ketiga berinterval menyebabkan jadwal sebelumnya Digantikan. Detail transaksi dan riwayat masing-masing menampilkan jadwal yang terkait dengan transaksi tersebut. |
| C — Perpindahan pemilik | PASS. Kegagalan UPDATE jadwal membatalkan transfer. Transfer yang berhasil membuat jadwal lama Nonaktif dan histori tetap utuh. Completion berinterval milik pelanggan sebelumnya ditolak 422 dengan checksum identik, kemudian selesai tanpa interval dengan kunci yang sama. Transfer kembali mengizinkan jadwal baru dan jadwal lama tetap Nonaktif. |
| D — Pembatalan dan retail | PASS. Transaksi Proses, Batal dan Retail dikecualikan. Pembatalan dan realisasi refund Rp20.000 menjaga jadwal servis lain. Servis Rp0 tercatat Lunas tanpa baris pembayaran dan menghasilkan jadwal. |
| E — Integritas historis | PASS. Nama, nomor polisi mentah, identitas historis, item, harga dan pembayaran dipertahankan setelah edit master, transfer dan penonaktifan. Pencarian dan detail menampilkan format nopol yang konsisten dengan checksum identik. |
| Kontrak `eligibleReminders()` | PASS. Batas H-8/H-7 diuji satu milidetik sebelum dan tepat tengah malam WIB. H-1, hari H dan lewat jatuh tempo eligible. Digantikan, Nonaktif, Selesai, master nonaktif, pemilik berbeda dan nomor WhatsApp invalid dikecualikan. Panggilan membaca kondisi terbaru setelah transfer atau perubahan status. Nilai ID, interval, tanggal target, tanggal servis asal dan terakhir, identitas pelanggan historis dan pemilik, serta hasil normalisasi WhatsApp cocok. Checksum sebelum dan sesudah pembacaan identik. |
| Audit fixture | PASS. MySQL menolak jadwal ganda per transaksi, referensi yatim dan interval nol. Probe terisolasi mendeteksi jadwal yatim, tiga sumber tidak layak, target salah, interval melampaui rentang `DATE`, dua jadwal aktif, pemilik tidak cocok, tanda terima berubah dan status kunci tidak konsisten. Clamp 31 Januari ke 29 Februari pada tahun kabisat dan jadwal Aktif dengan master nonaktif lolos audit. Probe ledger pembayaran/refund dan alokasi/HPP dari runner transaksi dan nota lulus. Rollback dan pembersihan mengembalikan checksum. |

### Temuan regresi

- Judul daftar Persediaan tertimpa oleh label KPI terakhir sejak perubahan komponen Clean Compact. Perbaikan memakai variabel terpisah untuk judul daftar. Runner tetap menuntut judul **Mutasi Stok** dan **Batch Persediaan** saat tab terkait dipilih.
- Fixture dropdown awal mengasumsikan daftar sepuluh baris selalu dapat digulir di tablet. Setelah KPI dipadatkan, daftar Pelanggan dan Kendaraan bisa muat penuh. Runner kini menyediakan ruang gulir sementara bila diperlukan dan tetap memeriksa perubahan koordinat serta preservasi fokus, scroll dan dimensi shell.
- Runner integrasi baru sempat mengharapkan properti ringkasan pemilik dalam JSON detail master. Endpoint mengembalikan ringkasan tersebut dalam fragmen `html`. Pemeriksaan diubah untuk membaca render endpoint dan tetap membandingkan jumlah histori serta status jadwal sebelum dan sesudah transfer.

### Penjadwalan, mesin transaksi, dan browser

| Pemeriksaan | Hasil aktual |
|---|---|
| `--service-scheduling --browser` | PASS. Sembilan contoh kalender mencakup Februari biasa/kabisat, lintas tahun dan tengah malam WIB. Replay lintas sesi membuat satu jadwal dan satu alokasi FIFO. Payload interval berbeda dengan kunci yang sama ditolak 409. Replay lama mempertahankan jadwal pengganti. Dua completion paralel meninggalkan satu jadwal aktif. Kedua urutan persaingan completion dan transfer menghasilkan kepemilikan jadwal yang sah. Injeksi kegagalan INSERT dan UPDATE mengembalikan detail, status, HPP, stok, jadwal serta hasil idempotensi. |
| `--transactions` | PASS. Lock timeout menghasilkan 409 tanpa tanda terima, lalu retry berhasil. Deadlock InnoDB memicu pengulangan callback satu kali. Perubahan harga, status master dan pengeluaran stok yang bersaing direkonsiliasi. Urutan kunci Phase 09.2 tetap kompatibel dengan FIFO. |
| `--service-history --browser` dan browser `--service-scheduling --browser` | PASS pada masing-masing matriks Chrome 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844, tema terang dan gelap. Riwayat, detail, filter 40 px/12 px, nopol, navigasi, dialog, interval opsional, preview, validasi dan status teruji. Kasus mobile tambahan memeriksa respons 422 setelah transfer, fokus interval, kirim ulang tanpa interval dan jadwal lama Nonaktif. |
| `--receipts` | PASS. Preview, pembayaran, refund, nilai pecahan, layar dan media cetak lulus. Enam PDF thermal 58 mm dirender dan checksum tabel tetap sama setelah pencetakan simulasi. |
| `--kpi` | PASS 80 kombinasi halaman, viewport dan tema termasuk Riwayat Servis; 40 pemeriksaan desktop tambahan dengan sidebar ringkas. Kartu desktop satu baris, 89 px. Titik semantik, ikon monokrom kanan atas, tooltip keyboard/sentuh dan nominal panjang lulus. |
| Regresi modul lain | PASS. Autentikasi/CSRF, Pelanggan, Kendaraan, Suku Cadang, Jasa Servis, Persediaan, Batch/FIFO, Harga, POS Servis, POS Retail, Payment Engine/UI, Cancellation dan Refund/UI lulus. POS Servis juga memeriksa Segmented Control serta posisi aksi pada header kartu Detail Transaksi. Putaran ulang Pelanggan, Kendaraan dan Persediaan lulus setelah perbaikan terarah. |

### Skema, audit pengembangan, dan smoke

| Pemeriksaan | Hasil aktual |
|---|---|
| `database/migrate.php --verify`, metadata dan `tests/migrations.php` | PASS. Kedua skema cocok dengan migration 001–004, masing-masing 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK aktif. Instalasi baru, upgrade, deteksi drift dan kompatibilitas retail anonim lulus pada skema temporer. |
| `tests/database.php` | PASS. Constraint, histori, FIFO, saldo dan HPP, pembayaran/refund, lock timeout InnoDB, dan rollback fixture lulus. |
| Audit akhir skema uji | PASS. Nol transaksi, detail, pembayaran, jadwal, kunci idempotensi, SKU dan selisih setelah fixture dibersihkan. |
| Audit pengembangan | PASS. `database/audit-transactions.php` dan `database/audit-inventory.php` menghasilkan nol selisih. Terdapat 2 transaksi servis, 4 detail, 1 pembayaran, 0 jadwal, 5 baris idempotensi, serta 2 SKU dengan 22 unit bernilai Rp500.000. Audit nopol dry-run menemukan satu format lama yang masih diterima, tanpa konflik atau format invalid. |
| Smoke HTTP Laragon | PASS. Root `302` ke login. Login, CSS dan JS Riwayat Servis `200`. Riwayat, detail dan API tanpa sesi dengan `Accept: application/json` memberi `401`. Bootstrap melalui vhost `404`. Jalur proyek melalui `localhost` pada port 80 dan 443 memberi `403`. |
| Lingkungan, lint dan build | PASS. `tests/environment.php`, PHP lint 190 file, `npm.cmd run check:js`, lint Node 58 file proyek dan Tailwind build selesai. |

### Perintah reproduksi

Jalankan suite bergantian pada skema uji. Runner menghapus fixture yang dibuatnya dan memeriksa kembali kondisi tabel.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
npm.cmd run build
npm.cmd run check:js
node tests/authentication.mjs --browser
foreach ($tmsSuite in @('customers', 'vehicles', 'spareparts', 'service-items', 'inventory', 'inventory-integration', 'prices')) {
    node tests/authentication.mjs "--$tmsSuite" --browser
}
foreach ($tmsSuite in @('transactions', 'service-pos', 'retail-pos', 'payments', 'payment-ui', 'cancellations', 'cancellation-ui', 'receipts', 'service-history', 'service-scheduling')) {
    node tests/authentication.mjs "--$tmsSuite" --browser
}
node tests/authentication.mjs --kpi
node tests/authentication.mjs --phase09
& $tmsPhp tests/environment.php
rg --files app tests database public config routes -g '*.php' | ForEach-Object { & $tmsPhp -l $_ }
rg --files tests public/assets/js frontend -g '*.mjs' -g '*.js' -g '!**/vendor/**' | ForEach-Object { node --check $_ }
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/migrations.php
& $tmsPhp tests/database.php
& $tmsPhp database/audit-transactions.php
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
& $tmsPhp database/audit-license-plates.php --dry-run
```

Untuk smoke Laragon, gunakan `curl.exe --noproxy '*' -I` pada rute root, login, CSS, JS Riwayat Servis, detail, API dan jalur internal. Pakai `Accept: application/json` saat memeriksa respons autentikasi rute internal. [Daftar alamat smoke](../README.md#documentroot-dan-perlindungan-localhost)

Log putaran regresi, uji ulang, skenario akhir dan audit JSON tersedia di `storage/ui-testing/phase09-3/`. Screenshot Riwayat Servis ada di `storage/ui-testing/phase09-1/`, penjadwalan di `storage/ui-testing/phase09-2/`, KPI di `storage/ui-testing/kpi-clean-compact/`, dan PDF nota di `storage/ui-testing/phase08-5/`. Cakupan fisik dan aksesibilitas perangkat menunggu verifikasi sesuai register. [Panduan review manual](../README.md#review-integrasi-phase-093) · [Register keterbatasan](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Phase 10.1 — Reminder Engine dan query data

Pengujian 12 Desember 2026 WIB dimulai dari `de733a4`. Fixture khusus memakai `total_motor_service_2_test` dan administrator dummy unik.

| Pemeriksaan | Status dan bukti aktual |
|---|---|
| Batas kalender dan eligibility | PASS. H-8 ditolak. H-7, H-1, hari H, serta keterlambatan 1 dan 4.000 hari lolos dengan selisih bertanda dan klasifikasi yang sesuai. Satu milidetik sebelum tengah malam WIB masih memakai tanggal sebelumnya dan tepat tengah malam memakai tanggal baru. |
| Eligibility negatif dan sumber | PASS. Digantikan, Nonaktif, Selesai, pelanggan nonaktif, kendaraan nonaktif, pemilik berbeda, nomor invalid, serta sumber Proses, Batal dan Retail ditolak. Kandidat mengikuti perubahan nomor, penggantian jadwal dan transfer. Servis selesai tanpa interval mengubah tanggal servis terakhir, dengan jadwal dan tanggal servis asal tetap. |
| Pencarian dan KPI | PASS. Nama pemilik terkini, nopol terformat dan kanonis, merek/model, karakter literal `%_!`, ketiga filter, hasil kosong, dan 15 hasil terbagi 10+5 terverifikasi. Target sama diurutkan menurut ID terkecil. Halaman melebihi rentang dibatasi. KPI global untuk fixture bertambah 2 Akan Jatuh Tempo, 1 Jatuh Tempo Hari Ini dan 12 Lewat Jatuh Tempo, konsisten lintas filter dan halaman. |
| Detail dan riwayat | PASS. Ringkasan jumlah dan catatan terbaru cocok dengan urutan tanggal/ID. Snapshot nomor, pesan, admin dan keterangan bertahan setelah nomor dan nama berubah, jadwal digantikan, transfer, penonaktifan pelanggan/kendaraan, serta penonaktifan jadwal pengganti. Pembacaan detail yang diselingi commit pada koneksi lain memakai satu snapshot dan permintaan selanjutnya membaca perubahan yang sudah commit. |
| Keamanan HTTP | PASS. Tamu JSON dan sesi administrator yang dicabut mendapat 401. Permintaan HTML tanpa sesi diarahkan ke login. GET/HEAD baca tersedia, metode lain ditolak dengan 405 dan HEAD tanpa badan respons. POST pencarian memeriksa CSRF, tipe konten, objek JSON dan batas 8192 byte. Parameter yang salah menghasilkan 422, ID sah yang tidak ditemukan 404, dan respons memakai `no-store`. |
| Integritas baca | PASS. `CHECKSUM TABLE … EXTENDED` untuk seluruh tabel identik sebelum dan sesudah blok baca, termasuk setelah perubahan master. Pembersihan fixture mengembalikan checksum skema uji ke baseline. |
| Regresi terarah | PASS. Service Scheduling termasuk konkurensi, rollback dan eligibility, Riwayat Servis termasuk snapshot dan checksum, Pelanggan, Kendaraan termasuk transfer atomik, serta autentikasi termasuk CSRF dan pencabutan sesi. |
| Verifikasi skema dan audit | PASS. `database/migrate.php --verify` memeriksa 16 tabel yang sudah sesuai pada setiap skema dengan nol perubahan. Metadata MySQL mengonfirmasi 16 tabel InnoDB, 130 atribut, 24 FK, 24 CHECK aktif. Kolom `riwayat_pengingat` sesuai baseline. Skema uji kembali memiliki 0 transaksi, jadwal, riwayat pengingat, dan kunci idempotensi. Audit transaksi/persediaan pengembangan mencatat nol selisih. Hitungan pengembangan 2 transaksi, 5 kunci idempotensi, 0 jadwal, 0 kandidat, dan 0 riwayat pengingat. |
| Smoke Lokal dan lint | PASS. Laragon mengembalikan 302 pada root, 200 pada login, 401 pada empat rute JSON pengingat tanpa sesi, 404 untuk bootstrap melalui vhost, dan 403 untuk dokumen privat melalui default localhost. Environment test, lint sembilan file PHP yang berubah, dan `node --check` untuk kedua runner Node lulus. |

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
node tests/authentication.mjs --reminders
foreach ($tmsSuite in @('service-scheduling', 'service-history', 'customers', 'vehicles')) {
    node tests/authentication.mjs "--$tmsSuite"
}
node tests/authentication.mjs
node --check tests/authentication.mjs
node --check tests/reminders.mjs
& $tmsPhp tests/environment.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
```

Untuk audit metadata, periksa `information_schema.TABLES`, `COLUMNS` dan `TABLE_CONSTRAINTS` dengan `TABLE_SCHEMA` atau `CONSTRAINT_SCHEMA = DATABASE()`. Gunakan `COUNT(*)` untuk jadwal dan riwayat, lalu hitung kandidat dengan kontrak eligibility dalam transaksi baca-saja. Untuk smoke vhost, jalankan `curl.exe --noproxy '*' -I` dengan `Accept: application/json`. Tambahkan `-X POST` untuk `/api/pengingat-servis/cari`.

Regresi menyeluruh, antarmuka pengingat dan alur konfirmasi manual mengikuti fase penanggung jawabnya. Matriks Chrome KPI Phase 09 dan verifikasi perangkat tetap tercatat. [KPI Clean Compact](#kpi-card-modern-industrial-pro--clean-compact) · [Register keterbatasan](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Phase 10.2 — Reminder Management UI

Pengujian pada 12 Desember 2026 (WIB) memakai Chrome 158.0.8127.108, PHP 8.3.37 dan MySQL 8. Fixture dibuat dan dibersihkan melalui runner pada `total_motor_service_2_test`.

| Pemeriksaan | Hasil aktual |
|---|---|
| Matriks Chrome | **PASS**. 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844 pada tema Light dan Dark. Sidebar desktop terbuka dan ringkas, navigasi bawah dan drawer mobile, tiga KPI, tooltip, filter, pagination, tabel atau kartu, serta dialog detail dan riwayat terverifikasi. Tidak ada luapan horizontal. Kontrol desktop sejajar dan setinggi 40 px dengan isi 12 px. Nilai KPI desktop 28 px dengan margin kiri 13 px. |
| Daftar dan pencarian | **PASS**. 15 kandidat terurut berdasarkan tanggal target dan seri ID, dari H-7 sampai terlambat. Halaman berisi 10 + 5 kandidat dan nomor urut berlanjut pada halaman kedua. Semua klasifikasi, reset, nama pemilik, kendaraan, dan nopol dengan serta tanpa spasi diuji. Kata pencarian dikirim melalui POST JSON. KPI tetap global. Setelah tiga kandidat keluar, permintaan halaman kedua dikoreksi menjadi halaman pertama dengan 9 kandidat. |
| Status interaksi | **PASS**. Indikator awal, indikator saat pencarian tertahan, pembedaan dua empty state, pemulihan kesalahan jaringan daftar dan dialog, fokus input, pengembalian fokus dengan Escape, serta respons pencarian usang terverifikasi. |
| Detail dan riwayat | **PASS**. Servis asal jadwal dan servis terakhir berbeda pada fixture. Nomor terkini dimuat ulang. Setelah transfer, dialog menunjukkan pemilik terkini, identitas transaksi asal dan status Nonaktif. Daftar menghapus kandidat itu setelah dialog ditutup. Riwayat kosong, urutan catatan, waktu WIB, identitas admin, nomor dan pesan historis serta keterangan terverifikasi. Tautan dari detail Riwayat Servis membuka riwayat setelah kandidat keluar. |
| HTTP dan keamanan | **PASS**. PHP loopback menguji akses tamu, HEAD administrator, `no-store`, dan metode halaman. Reminder Engine menguji CSRF, ID dan input invalid, akses setelah pencabutan sesi, serta checksum baca-saja. Laragon memberi 302 untuk halaman HTML tamu, 401 untuk halaman dan API JSON tamu, serta 200 untuk aset JS dan CSS. Template privat mendapat 404 via vhost dan 403 via prefiks proyek pada listener `localhost` port 80 dan 443. |
| Build, lint dan regresi | **PASS**. Tailwind, pemeriksaan sintaks JavaScript, lint 11 file PHP, environment test, Reminder Engine, Service Scheduling, Riwayat Servis, Pelanggan, Kendaraan, dan Authentication. |
| Database | **PASS**. Migration 001–004 memverifikasi 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK aktif pada skema uji dan pengembangan. Audit transaksi dan persediaan pengembangan melaporkan nol selisih. Pengembangan memiliki nol jadwal, kandidat dan riwayat pengingat. |

```powershell
npm run build
npm run check:js
node --check tests/authentication.mjs
node --check tests/reminder-browser.mjs
node tests/authentication.mjs --reminders --browser
foreach ($tmsSuite in @('service-scheduling', 'service-history', 'customers', 'vehicles')) {
    node tests/authentication.mjs "--$tmsSuite"
}
node tests/authentication.mjs
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp tests/environment.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
```

Pemeriksaan metadata memakai `information_schema` untuk skema aktif dan smoke Laragon memakai `curl.exe --noproxy '*' -I`. Tangkapan layar daftar, detail, dan riwayat disimpan di `storage/ui-testing/reminders/`. Matriks menggunakan emulasi viewport pada Chrome desktop. Perangkat fisik, pembaca layar, browser lain, dan seluruh 19 runner belum diuji ulang pada tahap ini. [Panduan review](../README.md#pengingat-servis-phase-102) · [Register teknis](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Phase 10.3 — WhatsApp dan riwayat konfirmasi

Pengujian pada 13 Desember 2026 (WIB) memakai PHP 8.3.37, MySQL 8, dan Chrome 158.0.8127.108. Fixture dummy hanya digunakan di `total_motor_service_2_test`.

| Pemeriksaan | Hasil aktual |
|---|---|
| Click to Chat | **PASS**. Format 08, +62 dan 62 menghasilkan jalur digit internasional pada `https://wa.me`. Nomor tidak valid dan pesan melebihi kapasitas `TEXT` ditolak. Unicode, baris baru, ampersand, plus, tanda tanya, persen dan tanda pagar kembali utuh setelah URL diurai. |
| Eligibility dan preview | **PASS**. H-8, Digantikan, Nonaktif, Selesai, pemilik berbeda, nomor invalid dan master nonaktif ditolak. H-7, hari H dan terlambat memakai template yang sama. Perubahan nomor setelah preview menahan navigasi WhatsApp. Preview membaca nama, nomor dan jadwal terbaru dari server. |
| Konfirmasi dan riwayat | **PASS**. Preview, pembukaan, pembatalan dan konfirmasi tanpa pernyataan menghasilkan nol tambahan riwayat. Konfirmasi sah menyimpan snapshot nomor/pesan, ID admin sesi, waktu di antara dua pembacaan `NOW()` WIB dan keterangan opsional. Snapshot tetap setelah master berubah. Checksum tabel bisnis selain riwayat tetap identik, termasuk jadwal, transaksi, stok, HPP dan pembayaran. |
| Idempotensi dan konkurensi | **PASS**. Dua server PHP mengirim konfirmasi identik dan menghasilkan satu baris. Replay mengembalikan ID yang sama, termasuk setelah perubahan master. Isi berbeda dengan kunci sama ditolak. Pemulihan lintas sesi membaca hasil yang commit saat respons hilang. Pengiriman ulang melalui preview baru menambah satu riwayat baru. Kegagalan INSERT dan kegagalan penulisan hasil memulihkan kedua penulisan. Konfirmasi menunggu kunci perubahan nomor, transfer, supersesi, serta penonaktifan pelanggan dan kendaraan, lalu menolak konteks yang sudah usang. |
| Keamanan | **PASS**. Empat rute menolak tamu, sesi dicabut, metode dan CSRF invalid. ID jadwal, nomor tujuan, ID admin dan pesan dari client, konteks yang dimodifikasi atau kedaluwarsa, kunci admin lain, serta panjang keterangan berlebih ditolak. Markup pada nama/pesan dan keterangan tampil sebagai teks di Chrome. Pemulihan tab menyimpan identitas operasi tanpa nomor tujuan, nama, pesan, atau keterangan. |
| Browser | **PASS**. 1440 × 1024, 1366 × 768, 768 × 1024 dan 390 × 844 pada tema Light dan Dark. Fokus keyboard, tombol Batal, ringkasan pesan, modal konfirmasi dan akses tindakan diperiksa. Semua navigasi `wa.me` dicegat. Uji respons hilang, retry, konteks usang, penyegaran riwayat dan retensi pencarian, filter, serta halaman kedua lulus. Bukti tersimpan di `storage/ui-testing/reminders/`. |
| Regresi dan smoke | **PASS**. Reminder Engine dan Reminder Management UI, Service Scheduling, Riwayat Servis, Pelanggan, Kendaraan, Transaction Engine/persistent idempotency, Authentication/CSRF, Tailwind, lint delapan file PHP, cek sintaks JS dan environment test. Laragon memberi 302 untuk halaman tamu, 401 untuk empat rute API POST tamu, 200 untuk aset dan 404/403 untuk file internal via vhost/`localhost`. |
| Database | **PASS**. Migrasi 001–004 terverifikasi pada skema pengembangan dan uji. Metadata mengonfirmasi 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK aktif. Audit transaksi dan persediaan baca-saja pada pengembangan melaporkan nol selisih. Pengembangan memiliki nol jadwal dan nol riwayat pengingat. Runner mengembalikan checksum skema uji ke kondisi awal setelah fixture integrasi. |

```powershell
npm run build
npm run check:js
node --check tests/authentication.mjs
node --check tests/reminder-whatsapp.mjs
node --check tests/reminder-browser.mjs
node tests/authentication.mjs --reminders --browser
foreach ($tmsSuite in @('service-scheduling', 'service-history', 'customers', 'vehicles', 'transactions')) {
    node tests/authentication.mjs "--$tmsSuite"
}
node tests/authentication.mjs
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp tests/environment.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
```

Click to Chat pada perangkat fisik, pembaca layar dan rangkaian regresi menyeluruh Phase 10.4 belum dijalankan. Browser diotomasi dengan emulasi viewport dan respons WhatsApp dummy. [Panduan review](../README.md#whatsapp-dan-konfirmasi-manual-phase-103) · [Register teknis](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Penyelarasan ikon Aksi Pengingat Servis

Baseline `ff79055`. Build frontend, lint PHP template, dan `node --check tests/reminder-browser.mjs` lulus. `node tests/authentication.mjs --reminders --browser` keluar 0 pada empat viewport dalam Light dan Dark Mode. Chrome memverifikasi ikon `ellipsis` berukuran 19 px pada tabel dan kartu, termasuk fungsi menu dan fokus. Navigasi WhatsApp memakai intersep.

## Dropdown aksi Pengingat Servis

Baseline `c77c598`. `npm.cmd run build`, `npm.cmd run check:js`, `node --check tests/reminder-browser.mjs`, dan lint PHP pada komponen dropdown serta template sel lulus.

`node tests/authentication.mjs --reminders --browser` menguji empat viewport standar di Light dan Dark Mode pada `total_motor_service_2_test`. Urutan menu, pembukaan ke atas dan ke bawah, posisi panel, dimensi gulir, klik di luar, Escape, navigasi keyboard, pengembalian fokus, serta ketiga tindakan dan penutupan menu terverifikasi. Seluruh navigasi WhatsApp dicegat.

## Penyempurnaan template Pengingat Servis

Baseline `c38ec15`. Fixture hanya memakai `total_motor_service_2_test`. Browser mencegat semua navigasi WhatsApp.

- Lint PHP 8.3.37 pada service dan fixture serta `node --check` pada kedua skrip uji yang berubah lulus.
- `node tests/authentication.mjs --phase10` lulus. Preview dan URL memuat merek, model, nopol terformat, dan tanggal WIB. Konfirmasi menyimpan snapshot yang sama dan mempertahankan checksum tabel bisnis.
- Uji HTTP `--reminders` lulus untuk ketiga klasifikasi, encoding Unicode dan multiline, fingerprint, konfirmasi, serta perubahan merek dan model secara terpisah. Konteks lama ditolak saat pembukaan dan konfirmasi. Replay dan snapshot lama tetap identik. Preview baru serta URL memakai identitas terbaru.
- `node tests/authentication.mjs --reminders --browser` keluar 0. Delapan kombinasi viewport dan tema Chrome lulus, termasuk pembatalan, pemulihan respons hilang, dan penyegaran riwayat.

## Phase 10.4 — Integrasi, audit, dan pengujian

Pengujian 13 Desember 2026 WIB dimulai dari `a90defd` dengan working tree bersih. Lingkungan memakai PHP 8.3.37 NTS, MySQL 8.0.30, Node.js 24.18.0, npm 12.0.2, Tailwind 4.3.2, dan Chrome 158.0.8127.108. Mutasi, simulasi waktu, dan probe data hanya memakai fixture dummy pada skema uji. Kueri metadata dan audit skema pengembangan memakai transaksi baca-saja.

### Integrasi dan integritas data

| Skenario | Hasil aktual |
|---|---|
| A — Siklus servis | **PASS**. Master dan penerimaan dibuat melalui HTTP. Servis memakai tiga unit dari dua batch, HPP Rp160.000, DP Rp80.000, dan pelunasan Rp210.000. Penyelesaian menghasilkan jadwal Aktif. Pada Chrome, preview memuat penerima, nopol terformat, tanggal dan template yang sesuai. Setelah navigasi `wa.me` terintersep, konfirmasi simulasi menghasilkan satu riwayat dan memperbarui **Konfirmasi Terakhir**. Checksum seluruh tabel selain riwayat dan idempotensi identik, termasuk jadwal, transaksi, stok, alokasi, HPP dan pembayaran. |
| B — Eligibility dan klasifikasi | **PASS**. H-8 ditolak satu milidetik sebelum tengah malam WIB. Tepat tengah malam sampai H-1 menghasilkan Akan Jatuh Tempo, hari H menghasilkan Jatuh Tempo Hari Ini, dan target terlewati menghasilkan Lewat Jatuh Tempo. Jadwal Digantikan, Nonaktif, Selesai, master nonaktif, pemilik berbeda, dan nomor invalid dikecualikan. Checksum menunjukkan klasifikasi dihitung saat baca. |
| C — Konfirmasi manual | **PASS**. Preview, tab WhatsApp, pembatalan, dan kembali dari tab tanpa pernyataan mempertahankan jumlah riwayat. API menolak pernyataan yang belum disetujui. Konfirmasi menyimpan snapshot nomor dan pesan, ID administrator sesi, waktu dalam rentang dua pembacaan server WIB dan keterangan kosong atau valid. UI mencatat konfirmasi administrator. |
| D — Pengiriman ulang | **PASS**. Jadwal tetap eligible setelah konfirmasi. Preview baru dapat segera dipakai dan menghasilkan ID riwayat baru. Preview yang sudah selesai menolak pembukaan ulang. Replay identik mempertahankan ID lama dengan satu entri untuk setiap operasi. Audit menerima dua pengiriman yang berbeda pada jadwal yang sama. |
| E — Histori setelah perubahan | **PASS**. Snapshot nomor, pesan, waktu dan keterangan identik setelah nama pelanggan, WhatsApp dan nopol berubah, jadwal diganti, pelanggan dan kendaraan dinonaktifkan, dan kendaraan ditransfer. Nama admin mengikuti akun terkini. Detail Riwayat Servis menautkan riwayat jadwal asal. |
| Audit dengan data fixture | **PASS**. Audit menerima jadwal historis yang sah dan mendeteksi nomor invalid, pesan kosong, keterangan 501 karakter, waktu sebelum servis atau di masa depan, referensi jadwal dan admin yatim, hasil idempotensi ganda, dan enam bentuk tanda terima yang rusak. Probe memakai rollback dan mengembalikan checksum awal. Regresi Phase 09 menguji klaim sumber, clamp Februari kabisat, satu jadwal aktif, kepemilikan, dan FK. Regresi transaksi, persediaan, pembayaran dan refund menguji rekonsiliasi ledger. |
| Batas Unicode | **PASS**. Probe Chrome dengan atribut lama `maxlength="500"` memasukkan 250 emoji dari 500. Browser dengan perbaikan menolak 501 karakter dan menyimpan tepat 500 emoji secara utuh. API menolak keterangan di atas batas, dan riwayat menerima keterangan opsional kosong. |

### Konkurensi, keamanan, dan regresi

| Pemeriksaan | Hasil aktual |
|---|---|
| Preview dan konteks usang | **PASS**. Masa berlaku 1.800 detik diverifikasi terhadap jam server. Token kedaluwarsa yang ditandatangani dengan rahasia fixture ditolak saat membuka WhatsApp dan saat konfirmasi. Pembukaan tanpa token, dari sesi lain, dari administrator lain, atau dengan jadwal, nomor, dan pesan yang diubah ditolak. Lima perubahan konteks diuji sebelum pembukaan, sebelum konfirmasi, dan setelah konfirmasi sebelum replay. Konflik menjaga jumlah riwayat serta menjelaskan bahwa pesan yang sudah dikirim tetap ada di WhatsApp. |
| Idempotensi dan kunci | **PASS**. Dua proses HTTP mendapat satu hasil tersimpan. Kunci terikat administrator dan `pengingat.konfirmasi`. Fingerprint SHA-256 cocok dengan JSON payload ternormalisasi. FK memakai transaksi servis asal dan JSON menunjuk ID riwayat yang tersimpan. Perubahan isi dengan kunci sama ditolak. Respons yang hilang dipulihkan dan replay identik lintas sesi mengembalikan hasil awal. Kegagalan pada INSERT riwayat dan UPDATE hasil me-rollback kedua penulisan. |
| Konkurensi perubahan master | **PASS**. Konfirmasi menunggu commit perubahan nomor, transfer, supersesi, penonaktifan pelanggan dan penonaktifan kendaraan, lalu menolak konteks usang. Replay konfirmasi yang sudah commit mempertahankan hasil awal pada kelima kasus. Saat konfirmasi memegang kunci lebih dahulu, transfer dan supersesi menunggu lalu commit dengan histori utuh. Review urutan kunci menunjukkan konfirmasi mengikuti transaksi asal, pelanggan, kendaraan, lalu jadwal. Scheduling dan transfer mengunci baris jadwal saat transisi. |
| Keamanan aplikasi | **PASS**. Autentikasi, admin aktif, pencabutan akses, CSRF, metode, input invalid, batas panjang dan `no-store` teruji. Review kode memeriksa PDO prepared statements serta log galat yang berisi metadata. Pesan dan keterangan dengan markup dirender sebagai teks di Chrome. URL internal tindakan memakai badan JSON. `wa.me` adalah origin tetap, nomor memakai digit yang tervalidasi, dan parser mengembalikan pesan Unicode multiline utuh. Tab eksternal baru dibuka setelah tindakan administrator. Semua akses WhatsApp dalam uji browser memakai respons dummy. |
| Browser Pengingat Servis | **PASS**. 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 pada Light dan Dark. Tiga KPI global, susunan desktop satu baris, tinggi sekitar 89 px, margin nilai 13 px, Poppins, Lucide, nopol, filter 40 px dengan font 12 px, dan navigasi responsif terverifikasi. Live search, filter, pagination, dialog detail/riwayat/preview, pembatalan, fokus keyboard, error, pemulihan, konteks usang, dan penyegaran setelah konfirmasi lulus. |
| Regresi lintas modul | **PASS**. Seluruh 21 suite existing melalui `tests/authentication.mjs`, skenario baru `--phase10`, dan pemeriksaan fokus standalone keluar 0. Cakupan meliputi autentikasi/CSRF, empat master, persediaan dan FIFO, harga, Transaction Engine dan kedua POS, Payment Engine/UI, pembatalan dan refund/UI, idempotensi, nota 58 mm, Riwayat Servis, penjadwalan, KPI, Reminder Engine, Reminder Management UI dan WhatsApp. |
| Database dan fondasi | **PASS**. Migration 001–004 cocok pada kedua skema dengan 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK aktif. `tests/migrations.php` lulus untuk instalasi baru, upgrade, dan drift. `tests/database.php` lulus untuk constraint, FK, histori, pembayaran, FIFO, locking dan rollback. Audit akhir transaksi dan persediaan keluar 0 pada kedua skema. Pengembangan dan skema uji setelah pembersihan memiliki nol transaksi, jadwal, riwayat pengingat, kunci idempotensi dan SKU. Verifikasi dengan data bisnis dilakukan pada fixture. Audit nopol lokal melaporkan nol konflik dan nol format invalid. |
| Build, lint dan smoke | **PASS**. Environment 9/9, lint 198 file PHP dan 62 file JavaScript, `npm.cmd run check:js`, dan Tailwind build keluar 0. Laragon memberi 302 untuk root dan halaman pengingat tamu, 200 untuk login, CSS dan JS, 401 untuk keempat rute WhatsApp JSON tamu, serta 404 untuk berkas privat via vhost dan 403 via `localhost` port 80 dan 443. |

Log runner, status keluar dan audit agregat tersimpan di `storage/ui-testing/phase10-4/`. Bukti browser fixture ada di `storage/ui-testing/reminders/`. Printer thermal, barcode scanner dan perangkat mobile fisik, pembaca layar, browser selain Chrome, dan Click to Chat nyata masih perlu diverifikasi. [Register teknis](DECISIONS.md#phase-104--integrasi-audit-dan-pengujian)

### Perintah reproduksi

Jalankan suite penulisan secara bergantian agar checksum sebelum dan sesudah pengujian dapat dibandingkan.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
npm.cmd run build
npm.cmd run check:js
node tests/authentication.mjs --browser
foreach ($tmsSuite in @('customers', 'vehicles', 'spareparts', 'service-items', 'inventory', 'inventory-integration', 'prices',
    'transactions', 'service-pos', 'retail-pos', 'payments', 'payment-ui', 'cancellations', 'cancellation-ui',
    'receipts', 'service-history', 'service-scheduling', 'kpi', 'phase09', 'phase10', 'reminders')) {
    node tests/authentication.mjs "--$tmsSuite" --browser
}
node tests/field-focus-browser.mjs --standalone
& $tmsPhp tests/environment.php
rg --files -g '*.php' -g '!storage/**' -g '!node_modules/**' | ForEach-Object { & $tmsPhp -l $_ }
rg --files tests public/assets/js frontend -g '*.mjs' -g '*.js' -g '!**/vendor/**' | ForEach-Object { node --check $_ }
$env:APP_ENV = 'test'
& $tmsPhp tests/migrations.php
& $tmsPhp tests/database.php
foreach ($tmsEnv in @('test', 'local')) {
    $env:APP_ENV = $tmsEnv
    & $tmsPhp database/migrate.php --verify
    & $tmsPhp database/audit-transactions.php
    & $tmsPhp database/audit-inventory.php
}
$env:APP_ENV = 'local'
& $tmsPhp database/audit-license-plates.php --dry-run
```

Periksa `information_schema` untuk hitungan tabel InnoDB, atribut, FK dan CHECK aktif. Smoke HTTP menggunakan `curl.exe --noproxy '*'` pada vhost aplikasi dan listener `localhost`, termasuk POST dengan header `Accept: application/json` pada keempat endpoint WhatsApp. URL dan profil server mengikuti README. [Smoke Laragon](../README.md#documentroot-dan-perlindungan-localhost)

## Phase 11.1 — Expense Management

Pengujian 13 Desember 2026 WIB memakai baseline `5b3dd15`, PHP 8.3.37, MySQL 8.0.30, Node.js 24.18.0, Tailwind 4.3.2, dan Chrome 158.0.8127.108. Fixture dan injeksi kegagalan penyimpanan hanya berjalan di `total_motor_service_2_test`. Runner menghapus baris dummy milik fixture dan trigger uji setelah pemakaian.

| Pemeriksaan | Hasil aktual |
|---|---|
| Tambah, edit dan konflik | **PASS**. Tunai dan Transfer tersimpan, keterangan kosong menjadi NULL, keterangan berisi bisa dibaca, dan edit nama, kategori, tanggal, nominal serta metode memakai ID rekaman yang sama. Edit oleh admin lain mempertahankan ID pencatat awal. Dua proses dengan kunci tambah yang sama menghasilkan 201 dan 200 dengan satu ID. Replay edit mengembalikan hasil awal. Payload berbeda atau kunci dari sesi lain mendapat 409. Dua edit versi sama menghasilkan satu simpan dan satu 409. ID invalid mendapat 400 dan formulir rekaman yang tidak ditemukan mendapat 404. |
| Nominal dan tanggal | **PASS**. `100.50` → `101.00`, `0.50` → `1.00`, dan `9999999999999.49` → `9999999999999.00`. Nol, negatif, nonnumerik, angka JSON pecahan, nominal yang membulat ke nol, dan overflow ditolak. Nilai lama `9999999999999.99` dan jam historis bertahan saat nama serta keterangan diedit. Tanggal default mengikuti WIB, 29 Februari pada tahun kabisat diterima, dan tanggal invalid atau tanggal baru di masa depan ditolak. |
| Kegagalan dan validasi | **PASS**. Trigger fixture menolak INSERT dengan 500 generik, tanpa baris tersimpan dan tanpa pesan berhasil. Kunci yang sama berhasil setelah pemicu dilepas. Input atribut ID di luar kontrak, enum salah, teks wajib kosong, batas nama/kategori Unicode dan batas byte keterangan ditolak. |
| Query dan kontrak periode | **PASS**. Filter gabungan nama/kategori, tanggal awal dan akhir inklusif, kategori dan metode. Wildcard pencarian diperlakukan sebagai teks. Halaman 1 memuat 10 dari 11 rekaman bertanggal sama dengan ID menurun, halaman 2 memuat sisanya. KPI global bertahan ketika daftar difilter. Batas akhir periode WIB eksklusif. Total uji `10000000000000.99` mempertahankan pecahan dan direkonsiliasi ke dua subtotal kategori dan metode. |
| Akses dan XSS | **PASS**. Halaman tamu diarahkan ke login, API tamu dan akun nonaktif menerima 401, CSRF invalid 403, dan DELETE 405. Payload mentah invalid ditolak. Data berisi markup disajikan sebagai teks pada tabel dan field, dan handler yang disisipkan tidak berjalan di Chrome. |
| Isolasi finansial | **PASS**. Checksum dan jumlah baris transaksi, detail/HPP, pembayaran termasuk refund, master stok, mutasi, batch, alokasi, jadwal, riwayat pengingat, dan ledger idempotensi sama sebelum dan sesudah operasi. Fixture berisi pembelian stok, alokasi FIFO, penerimaan, refund, jadwal dan pengingat. |
| Chrome | **PASS**. 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 pada Light dan Dark. Sidebar terbuka dan ringkas diuji pada kedua desktop. KPI dan filter desktop satu baris dengan tinggi KPI terukur 88,8 px (89 px setelah dibulatkan), margin nilai 13 px, kontrol filter 40 px, isi 12 px, dan tanpa overflow horizontal. Nominal panjang, ellipsis horizontal 19 px, navigasi dari menu, pembukaan modal melalui keyboard, dan pemulihan fokus lulus. Uji interaksi memeriksa debounce, respons usang, loading, empty, error, retry, filter, reset, paginasi, simpan dan edit. Bukti desktop, tablet dan mobile tersedia di `storage/ui-testing/expenses/`. |
| Regresi terarah dan fondasi | **PASS**. Suite autentikasi dan CSRF termasuk Chrome, `tests/database.php`, lint 11 file PHP serta JavaScript yang berubah, `npm.cmd run check:js` dan Tailwind build lulus. Verifikasi migration 001–004 lulus pada kedua skema, masing-masing 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK aktif. |
| Audit pengembangan dan smoke | **PASS**. Audit transaksi dan persediaan membaca snapshot lokal dengan nol selisih. Query agregat baca-saja menemukan pasangan pelanggan/kendaraan simulasi yang diminta, satu transaksi servis, satu jadwal dan satu pengingat. Pengembangan memiliki nol catatan pengeluaran. Vhost memberi 302 untuk halaman tamu, 401 untuk POST formulir dengan Accept JSON, 200 untuk aset JS dan 404 untuk path privat. `localhost` port 80 memberi 403 pada path privat berprefiks proyek. |

### Perintah reproduksi

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
npm.cmd run build
npm.cmd run check:js
node --check public/assets/js/expenses.js
node --check tests/authentication.mjs
node --check tests/expenses.mjs
node --check tests/expense-browser.mjs
node tests/authentication.mjs --expenses --browser
node tests/authentication.mjs --browser
$env:APP_ENV = 'test'
& $tmsPhp tests/database.php
& $tmsPhp database/migrate.php --verify
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
```

Gunakan PHP 8.3 dengan `-l` untuk file PHP yang berubah. Smoke menggunakan `curl.exe --noproxy '*'` pada `/pengeluaran`, POST JSON tamu ke `/pengeluaran/formulir`, aset `/assets/js/expenses.js`, dan path privat `/app/Controllers/ExpenseController.php` melalui vhost dan prefiks proyek di `localhost`. Pengujian fisik, pembaca layar, browser selain Chrome, dan pengulangan seluruh suite Phase 11 belum dijalankan pada tahap ini. [Panduan review](../README.md#pengeluaran-operasional-phase-111) · [Batas idempotensi](DECISIONS.md#phase-111--expense-management)

## Phase 11.2 — Financial Reporting Engine

Checkpoint awal `d52a319`. Fixture dummy pada `total_motor_service_2_test` memakai nilai acuan yang dihitung dari tanggal kejadian, kuantitas, modal per batch dan ledger. Tes membandingkan angka yang diharapkan, hasil laporan, dan catatan sumber. Fixture mengembalikan checksum semua tabel ke keadaan awal pada akhir pengujian.

| Pemeriksaan | Hasil aktual |
|---|---|
| Pendapatan | **PASS**. Omzet Februari 2024 sebesar Rp331,45, terdiri dari servis Rp170,55 dan retail Rp160,90. Subtotal jasa Rp120,25, suku cadang Rp241,20, diskon Rp30,00, empat transaksi termasuk retail Rp0. Servis dengan DP Januari diakui pada 29 Februari dan pelunasan 1 Maret tidak menambah omzet. Retail anonim lunas, retail teridentifikasi belum lunas, dan retail Proses dengan DP diuji. |
| HPP dan laba rugi | **PASS**. FIFO selesai Rp163,70, termasuk retail dua batch Rp92,15. Laba kotor Rp167,75 − pengeluaran Rp39,40 − kerugian manual Rp50,50 + dana ditahan Rp40,40 − HPP batal neto Rp40,80 = laba bersih Rp77,45. Kas refund senilai Rp10,10 pada Februari serta Rp32,50 pada Maret tidak mengurangi laba lagi. Laba Januari −Rp8,80. |
| Arus kas | **PASS**. Kas Februari masuk Rp238,70 dan keluar Rp200,00, terdiri dari pembelian Rp150,50, operasional Rp39,40 dan refund Rp10,10. Kas bersih Rp38,70 dengan Tunai Rp175,15 dan Transfer −Rp136,45. DP Januari Rp50,25 mengecualikan kembalian Tunai Rp10,00. Kas Januari bersih −Rp80,95. Pelunasan Maret Rp120,30. |
| Piutang dan refund | **PASS**. Pada akhir Februari piutang Rp160,80 (2 transaksi) dan kewajiban refund Rp45,50 (kesepakatan Rp55,60 − realisasi Rp10,10). Dua transaksi masih Proses dengan pembayaran Rp22,30 dan saldo tagihan historis tidak tersedia. Setelah peristiwa 1–3 Maret, piutang Rp40,50 dan kewajiban refund Rp25,25. Uji mencakup batal tanpa bayar, kesepakatan sebagian dan penuh, refund belum dibayar dan lintas periode, serta filter transaksi berdasarkan status cutoff. |
| Persediaan historis | **PASS**. 31 Desember 2023 memiliki 10 unit/Rp102,50. 31 Januari memiliki 15 unit/Rp205,15. Pada 6 Februari sebelum retur 7 unit/Rp161,50, lalu 8 unit/Rp181,90 setelah retur. Akhir Februari 6 unit/Rp131,40, termasuk dua unit SKU nonaktif Rp11,00. Fixture mencakup stok awal, pembelian Tunai dan Transfer, master yang mengikuti pembelian baru, FIFO multibatch, retur ke batch asal, dan keluar manual. |
| Pengeluaran | **PASS**. Februari tiga entri, kategori Air Rp3,30 dan Listrik Rp36,10, metode Tunai Rp28,25 dan Transfer Rp11,15. Edit melalui ExpenseService mengubah Rp11,15 menjadi Rp13,00 dan tanggalnya ke Maret. Snapshot berikutnya menghasilkan biaya Februari Rp28,25, laba Februari Rp88,60 dan kas bersih Februari Rp49,85. |
| Rekonsiliasi dan presisi | **PASS**. Omzet, HPP, pembayaran, refund, biaya operasional, pembelian dan nilai stok akhir sesuai query independen ke kolom sumber. Audit transaksi dan persediaan melaporkan nol selisih. Angka piutang, kewajiban refund, arus kas dan laba cocok dengan hitungan fixture. Agregat 1.025 pengeluaran `10239999999999989.77` dan 64 transaksi `639999999999999.36` dikirim dengan dua desimal utuh. JSON berhasil dibaca sebagai string dan tetap tepat saat dikonversi ke `BigInt` dalam satuan sen. |
| Kalender, konsistensi, dan performa | **PASS**. Periode kosong, satu hari, akhir bulan, tengah malam WIB, ganti tahun, dan 29 Februari tervalidasi. Alokasi dan pembayaran multibaris tidak menggandakan total. MySQL menolak UPDATE (1792) dari koneksi laporan. Commit dari koneksi terpisah terjadi setelah query pertama, dan seluruh hasil awal memakai snapshot sebelum edit. Checksum seluruh 16 tabel sama sebelum/sesudah baca. Dua laporan pada fixture beban selesai dalam 38 ms pada percobaan final lokal. `EXPLAIN` lokal menunjukkan penggunaan indeks status/tanggal selesai dan batal, tanggal transaksi, ledger per transaksi, tanggal mutasi serta indeks relasi batch/alokasi sesuai query. Kinerja pada volume produksi belum diukur. |
| Akses, lint, dan skema | **PASS**. GET/HEAD aktif, JSON tanpa sesi mendapat 401, sesi yang dicabut tidak dapat membaca, mutasi mendapat 405 dan respons `no-store`. GET/HEAD mengikuti pengecualian CSRF untuk metode baca router. Periode, tipe, bentuk array, filter tidak dikenal dan paginasi invalid mendapat 422. Lint PHP 8.3 untuk 7 file serta pemeriksaan sintaks 2 file JavaScript lulus. `tests/database.php` dan verifikasi skema kedua profil lulus dengan 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK. Smoke vhost memberi 401 untuk GET tamu, 405 untuk POST, 404 untuk path privat. Path privat dengan prefiks proyek di `localhost` memberi 403. |
| Regresi dan audit pengembangan | **PASS**. Transaction Engine, Payment Engine, Cancellation & Refund, FIFO, persediaan, pengeluaran, dan autentikasi lulus. Audit pengembangan sesi baca-saja pada 16 September 2026 menemukan satu transaksi servis simulasi, satu pembayaran, satu jadwal dan satu pengingat. Tagihan, omzet, laba bersih dan kas bersih masing-masing Rp1.500.000. HPP, piutang, pengeluaran dan nilai stok Rp0. Audit transaksi dan persediaan tanpa selisih dan checksum 16 tabel sama. |

### Perintah reproduksi

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
node tests/authentication.mjs --financial-reports
node tests/authentication.mjs --transactions
node tests/authentication.mjs --payments
node tests/authentication.mjs --cancellations
node tests/authentication.mjs --inventory-integration
node tests/authentication.mjs --inventory
node tests/authentication.mjs --expenses
node tests/authentication.mjs
$env:APP_ENV = 'test'
& $tmsPhp tests/database.php
& $tmsPhp database/migrate.php --verify
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
```

Jalankan `php -l` dengan PHP 8.3 untuk file PHP yang berubah dan `node --check` untuk `tests/authentication.mjs` serta `tests/financial-reports.mjs`. Smoke memakai `curl.exe --noproxy '*'` dengan header `Accept: application/json` terhadap `/api/laporan` dan mengecek path pengendali privat. Uji Reports UI, browser dan regresi menyeluruh Phase 11 belum dijalankan pada tahap backend ini. [Kontrak](../README.md#financial-reporting-engine-phase-112) · [Keputusan](DECISIONS.md#phase-112--financial-reporting-engine)

## Phase 11.3 — Financial Reports UI

Pengujian 14 Desember 2026 WIB dari checkpoint `6d129b9` memakai PHP 8.3.37, Node.js 24.18.0, Tailwind 4.3.2, MySQL 8.0.30 dan Chrome 158.0.8127.108. Pengujian UI dan HTTP menggunakan `total_motor_service_2_test`. Skenario Chrome membaca fixture mesin laporan dan membandingkan KPI dengan angka acuan Phase 11.2. Tanggal agregat besar pada fixture browser ditempatkan pada Januari dan Februari 2025 agar tersedia melalui filter tanggal UI.

| Pemeriksaan | Hasil aktual |
|---|---|
| Chrome dan navigasi | **PASS**. Viewport 1440×1024, 1366×768, 768×1024, 390×844 pada Light dan Dark Mode. Desktop menguji sidebar terbuka dan ringkas. Delapan tab dapat dibuka dari tautan Laporan di sidebar atau drawer mobile. KPI dan filter desktop masing-masing tetap satu baris. Tinggi kontrol 40 px, font 12 px, margin nilai KPI 13 px dan tidak ada overflow horizontal halaman. Rincian memakai tabel desktop dan kartu tablet/mobile. Tab menerima navigasi panah, Home/End, serta aktivasi keyboard. Tooltip dapat dibuka dengan fokus atau sentuhan. |
| Periode, permintaan, dan daftar nota | **PASS**. Default awal bulan sampai hari ini WIB, rentang kosong, satu hari, lintas bulan/tahun, tanggal invalid, tanggal akhir sebelum awal serta tanggal masa depan, periode antar-tab dan reset. Loading, kegagalan HTTP, retry dan respons usang diuji melalui intersepsi permintaan. Nota memakai filter jenis dan status pada cutoff, termasuk dua retail masih Proses pada akhir Februari. Halaman pertama berisi 20 dari 64 nota dan halaman kedua mulai dari nomor 21. |
| Ringkasan dan rekonsiliasi fixture | **PASS**. Februari 2024 menampilkan Rp331,45 pendapatan (servis Rp170,55 dan retail Rp160,90), HPP Rp163,70 pada mesin laporan, laba kotor Rp167,75 dan laba bersih Rp77,45. Kas masuk Rp238,70 dan arus bersih Rp38,70. Pengeluaran Rp39,40 dari tiga entri. Stok historis 6 unit, nilai FIFO Rp131,40, dan kerugian stok manual Rp50,50. Pembacaan Januari menampilkan laba −Rp8,80 dan kas bersih −Rp80,95. |
| Piutang, refund dan presisi | **PASS**. Piutang Selesai Rp160,80 dan kewajiban refund Rp45,50 disajikan terpisah. Dua transaksi Proses memiliki pembayaran Rp22,30, dengan tagihan dan sisa tagihan historis ditampilkan sebagai `—` dan tooltip. Nol ditampilkan sebagai `Rp0`. Tampilan agregat Rp10.239.999.999.999.989,77 dan Rp639.999.999.999.999,36 cocok dengan nilai fixture serta tidak mengakibatkan overflow halaman. |
| Engine, sintaks dan build | **PASS**. Regresi `--financial-reports` lulus, termasuk checksum, rekonsiliasi independen, penolakan mutasi MySQL dan snapshot baca-saja. Lint PHP 8.3 untuk enam file, `npm run check:js`, pemeriksaan sintaks JS laporan dan runner, serta `npm run build` lulus. |
| Autentikasi, Pengeluaran dan skema uji | **PASS**. Runner autentikasi lulus termasuk sesi, CSRF dan mode produksi. Runner `--expenses --browser` lulus pada delapan kombinasi Chrome dan mencatat checksum modul sumber identik. `database/migrate.php --verify` mencocokkan 16 tabel pada profil uji. `tests/database.php` lulus untuk constraint, rollback, locking dan FIFO. |
| Smoke HTTP dan otorisasi | **PASS**. Runner memeriksa GET/HEAD dengan sesi aktif, penolakan mutasi 405, `Cache-Control: no-store`, akses tanpa sesi dan sesi dicabut. Smoke vhost mengembalikan 302 untuk `/laporan` tanpa sesi, 401 untuk GET JSON, 405 untuk POST API, 200 untuk kedua modul JS, 404 untuk view privat dan 403 melalui prefiks proyek pada `localhost`. Chrome hanya mengirim GET ke API. Checksum skema uji tetap sama selama browser berjalan dan pulih setelah fixture dibersihkan. |
| Audit skema pengembangan baca-saja | **PASS**. Migration 001–004 sesuai, dengan 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK aktif. Audit transaksi dan persediaan menghasilkan nol selisih. Relasi simulasi yang diminta masih memiliki masing-masing satu transaksi servis, satu pembayaran, satu jadwal dan satu riwayat pengingat. Checksum agregat 16 tabel sama sebelum dan sesudah matriks UI. |

### Perintah reproduksi

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
npm.cmd run check:js
npm.cmd run build
node tests/authentication.mjs --financial-reports --browser
node tests/authentication.mjs
node tests/authentication.mjs --expenses --browser
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/database.php
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
```

Tangkapan layar fixture ada di `storage/ui-testing/financial-reports/`. Browser selain Chrome, perangkat fisik, pembaca layar dan volume produksi belum diuji pada phase ini. Regresi menyeluruh serta audit finansial akhir dijadwalkan untuk Phase 11.4. [Review manual](../README.md#laporan-phase-113) · [Register teknis](DECISIONS.md#keterbatasan-dan-verifikasi-perangkat)

## Phase 11.4 — Integrasi, audit finansial, dan pengujian

Checkpoint awal `db1fcb8`. Kriteria mengikuti PRD §5.7, U23–24, U27–28 dan kontrak Phase 11.1–11.3. Runner penulisan menggunakan `total_motor_service_2_test`. Audit pengembangan menggunakan snapshot baca-saja. Tanggal bukti 14 Desember 2026 WIB.

### Nilai acuan end-to-end

Pembelian 10 unit × Rp50.000 membentuk satu batch senilai Rp500.000. Servis memakai empat unit × Rp150.000 dan jasa Rp175.000 dengan diskon terpisah Rp25.000. Retail memakai dua unit × Rp150.000. Sisa batch 10 − 4 − 2 = 4 unit dengan modal Rp50.000 per unit.

| Metrik | Nilai acuan | Hasil API |
|---|---:|---:|
| Pendapatan servis | Rp750.000 | Rp750.000 |
| Pendapatan retail | Rp300.000 | Rp300.000 |
| Total pendapatan | Rp1.050.000 | Rp1.050.000 |
| HPP servis + retail | Rp200.000 + Rp100.000 | Rp300.000 |
| Laba kotor | Rp750.000 | Rp750.000 |
| Pengeluaran operasional | Rp150.000 | Rp150.000 |
| Laba bersih sederhana | Rp600.000 | Rp600.000 |
| Kas masuk (DP, pelunasan, retail) | Rp250.000 + Rp500.000 + Rp300.000 | Rp1.050.000 |
| Kas keluar (pembelian dan pengeluaran) | Rp500.000 + Rp150.000 | Rp650.000 |
| Arus kas bersih | Rp400.000 | Rp400.000 |
| Piutang dan kewajiban refund | Rp0 dan Rp0 | Rp0 dan Rp0 |
| Persediaan FIFO | 4 unit, Rp200.000 | 4 unit, Rp200.000 |

Chrome mencocokkan angka yang disajikan pada delapan tab, termasuk dua nota Selesai dengan pembayaran sesuai tagihan, rincian HPP dan teks pengeluaran. Rekonsiliasi independen menggunakan subtotal detail, diskon header, HPP detail, ledger, penerimaan batch dan saldo batch. Hasil skenario utama dan gabungan memiliki nol selisih.

### Nilai acuan lintas periode

Stok awal dua unit @Rp50.000 diterima pada Desember 2020. Pembelian lima unit @Rp60.000 terjadi pada Januari 2021. Servis bertagihan Rp255.000 menerima DP Rp100.000 pada Januari, selesai pada Februari dengan HPP Rp50.000, lalu lunas Rp155.000 pada Maret. Transaksi lain menerima DP Rp180.000 pada Januari dan memakai satu unit @Rp50.000 serta dua unit @Rp60.000 pada Februari. Retur satu unit @Rp60.000 menghasilkan HPP batal Rp110.000. Dari kesepakatan refund Rp120.000, pelanggan menerima Rp50.000 pada Februari dan Rp70.000 pada Maret. Stok keluar manual satu unit @Rp60.000 pada Februari. Pengeluaran Rp20.000 pada Maret. Pembelian April dua unit @Rp90.000 dan SKU dinonaktifkan setelah masih memiliki saldo.

| Periode | Omzet | HPP selesai | Laba bersih sederhana | Kas masuk | Kas keluar | Piutang cutoff | Kewajiban refund cutoff | Saldo historis |
|---|---:|---:|---:|---:|---:|---:|---:|---|
| Desember 2020 | Rp0 | Rp0 | Rp0 | Rp0 | Rp0 | Rp0 | Rp0 | 2 unit / Rp100.000 |
| Januari 2021 | Rp0 | Rp0 | Rp0 | Rp280.000 | Rp300.000 | Rp0 | Rp0 | 7 unit / Rp400.000 |
| Februari 2021 | Rp255.000 | Rp50.000 | Rp95.000 | Rp0 | Rp50.000 | Rp155.000 | Rp70.000 | 3 unit / Rp180.000 |
| Maret 2021 | Rp0 | Rp0 | −Rp20.000 | Rp155.000 | Rp90.000 | Rp0 | Rp0 | 3 unit / Rp180.000 |
| April 2021 | Rp0 | Rp0 | Rp0 | Rp0 | Rp180.000 | Rp0 | Rp0 | 5 unit / Rp360.000 |

Semua nilai aktual cocok dengan tabel. Pada akhir Januari kedua nota masih Proses. Pembayaran masing-masing Rp100.000 dan Rp180.000 tersedia, sedangkan tagihan dan sisa historis bernilai `null`. Sebelum retur terdapat 3 unit senilai Rp180.000, lalu 4 unit senilai Rp240.000 pada tanggal retur. Akhir April batch tersisa 0 @Rp50.000, 3 @Rp60.000 dan 2 @Rp90.000. Kesepakatan refund menyisakan Rp120.000 saat batal, Rp70.000 setelah refund Rp50.000 dan Rp0 setelah refund Rp70.000. Dana ditahan Rp60.000 dan HPP batal Rp110.000 tercatat pada Februari. Refund aktual memengaruhi kas pada tanggal realisasi. Pembatalan retail anonim Rp0 mempertahankan status bayar Lunas dengan ledger kosong.

Edit pengeluaran Januari 2022 dari Rp150.000 Tunai ke Rp160.000 Transfer pada Februari mempertahankan administrator pencatat awal. Omzet Januari tetap Rp1.050.000. Laba bersih dan kas bersih Januari menjadi Rp750.000 dan Rp550.000. Februari mencatat beban dan kas keluar Rp160.000 sesuai metode Transfer. Pengulangan kunci pada sesi asal mengembalikan ID awal. Kunci lintas sesi dan versi edit usang mendapat 409.

Probe audit mengubah subtotal/tagihan, status bayar, kesepakatan refund, tanggal mutasi dan nama pengeluaran di dalam transaksi uji. Kelima indikator terkait bertambah satu. Rollback memulihkan checksum dan indikator. Skenario valid, pembacaan API dan Chrome, serta pembersihan fixture memulihkan checksum 16 tabel uji.

### Presisi, keamanan, dan Chrome

| Pemeriksaan | Hasil aktual |
|---|---|
| Presisi | **PASS**. Input Rp149.999,50 tersimpan Rp150.000. Runner pengeluaran memverifikasi nol ditolak, half-up, batas DECIMAL dan pecahan lama tidak berubah saat mengedit keterangan. Laporan mempertahankan nol sah, laba/kas negatif, nilai pecahan lama dan agregat di atas satu record sebagai string dua desimal. `10239999999999989.77` tampil `Rp10.239.999.999.999.989,77` melalui `BigInt`. |
| Snapshot dan keamanan | **PASS**. MySQL menolak UPDATE pada transaksi baca-saja dengan 1792. Commit pengeluaran dari koneksi lain terlihat pada permintaan berikutnya dan ringkasan serta rincian permintaan pertama tetap konsisten. Banyak detail, ledger dan alokasi tidak menggandakan nominal. HTTP memeriksa tamu, akun nonaktif, sesi dicabut, GET/HEAD, 405, tanggal/rute tidak valid, input SQL pada enum, 500 generik saat koneksi MySQL gagal dan `no-store`. Chrome merender markup rekaman sebagai teks. |
| Chrome Laporan dan Pengeluaran | **PASS**. Chrome 158.0.8127.108 pada 1440×1024, 1366×768, 768×1024 dan 390×844, Light dan Dark. Pada desktop, sidebar terbuka dan ringkas, KPI dan filter satu baris, tinggi KPI standar sekitar 89 px, margin nilai 13 px dan filter 40 px dengan font 12 px. Pengeluaran memeriksa ikon Aksi horizontal 19 px, fokus, modal, keadaan data dan paginasi 10. Laporan memeriksa delapan tab, periode bawaan WIB dan reset, perubahan langsung dan retensi periode, filter status cutoff, paginasi 20, loading, empty, error/retry, respons usang, tooltip, keyboard, tabel/kartu dan nominal panjang tanpa overflow halaman. |
| Percobaan ulang | Uji laporan pertama mengasumsikan penolakan login akun nonaktif memakai kode selain 303. Kontrak memakai 303 ke `/login`. Assertion diperbaiki untuk memeriksa tujuan redirect dan 401 pada API. Runner Laporan kemudian lulus termasuk matriks Chrome. |

### Performa lokal

MySQL 8.0.30 pada Laragon, dengan 73 transaksi, 74 baris pembayaran/refund, 1.029 pengeluaran, 651 mutasi, 388 batch dan 393 alokasi dummy. Angka adalah durasi satu eksekusi per skenario dari putaran final melalui `FinancialReportService`, di luar HTTP, Chrome dan pengambilan `EXPLAIN`.

| Skenario | Durasi | Query SELECT | Baris detail |
|---|---:|---:|---:|
| Ringkasan satu bulan | 24,5 ms | 6 | — |
| Ringkasan rentang 68 tahun | 52,5 ms | 6 | — |
| Ringkasan + halaman 52 pengeluaran | 67,5 ms | 8 | 9 |
| Persediaan + halaman kedua batch historis | 32,9 ms | 4 | 20 |

`EXPLAIN` menunjukkan pemakaian indeks `ix_transaksi_status_selesai`, `ix_transaksi_status_batal`, indeks tanggal pengeluaran/pembayaran/persediaan dan `ix_batch_urutan_fifo` sesuai skenario. Optimizer memilih scan pada beberapa agregasi dan rentang lebar. Detail memakai query hitung dan query halaman. Jumlah query ringkasan tetap enam pada rentang sempit dan lebar. Rekonstruksi historis mengagregasi alokasi dan posisi batch sampai cutoff. Uji ini mengukur fixture lokal. Volume, konkurensi, dan latensi produksi masih perlu diukur.

### Regresi penuh dan lingkungan

**26 suite aplikasi lulus pada hasil akhir**, terdiri atas 25 mode `tests/authentication.mjs` dan satu runner mandiri fokus. Pemeriksaan fondasi `tests/environment.php`, `tests/migrations.php` dan `tests/database.php` juga lulus.

| Runner atau mode | Status akhir | Runner atau mode | Status akhir |
|---|---|---|---|
| Autentikasi `--browser` | PASS | `--cancellations` | PASS |
| `--customers` | PASS | `--cancellation-ui` | PASS |
| `--vehicles` | PASS | `--receipts` | PASS |
| `--spareparts` | PASS | `--service-history` | PASS |
| `--service-items` | PASS | `--service-scheduling` | PASS |
| `--inventory` | PASS | `--kpi` | PASS |
| `--inventory-integration` | PASS | `--phase09` | PASS |
| `--prices` | PASS | `--phase10` | PASS |
| `--transactions` | PASS | `--reminders` termasuk UI dan WhatsApp dummy | PASS |
| `--service-pos` | PASS | `--expenses` | PASS |
| `--retail-pos` | PASS | `--financial-reports` | PASS |
| `--payments` | PASS | `--financial-integration` | PASS |
| `--payment-ui` | PASS | `field-focus-browser.mjs --standalone` | PASS |

| Pemeriksaan | Hasil aktual |
|---|---|
| Environment, lint, build | **PASS** pada PHP 8.3.37 dan Node.js 24.18.0. Environment 9/9, lint 213 file PHP dan 70 file JavaScript, `npm.cmd run check:js`, serta Tailwind 4.3.2 sukses. |
| Skema, migrasi dan audit | **PASS**. Kedua skema cocok dengan migration 001–004, 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK aktif. Uji migrasi mencakup instalasi baru, upgrade, drift dan pengulangan. Uji database mencakup constraint, locking, snapshot dan rollback. Audit transaksi dan persediaan akhir memiliki nol selisih. |
| Laragon | **PASS**. Root, Laporan dan Pengeluaran tamu 302. Login, CSS dan JS 200. GET `/api/laporan` tanpa sesi 401 dan POST 405. Path privat vhost 404, path privat berprefiks proyek melalui `localhost` port 80 dan 443 mendapat 403. |
| Database pengembangan | **PASS**. Simulasi pasangan pelanggan/kendaraan yang diminta memiliki satu transaksi servis, satu detail, satu pembayaran, satu jadwal dan satu riwayat pengingat. Pada 16 September 2026 omzet, laba kotor, laba bersih, kas masuk dan arus kas bersih masing-masing Rp1.500.000. HPP, biaya, kas keluar, nilai persediaan, piutang dan kewajiban refund Rp0. Rekonsiliasi tanggal tersebut dan seluruh rentang memiliki nol selisih. Checksum 16 tabel identik sebelum dan sesudah audit. |

Log hasil dan query plan ada di `storage/ui-testing/phase11-4/`. Tangkapan layar Laporan dan Pengeluaran ada di `storage/ui-testing/financial-reports/` dan `storage/ui-testing/expenses/`. WhatsApp diuji dengan intersepsi Chrome dan respons dummy. Browser selain Chrome, perangkat fisik, pembaca layar, volume produksi, backup/restore dan deployment tercatat dalam register teknis. [Keputusan dan batas teknis](DECISIONS.md#phase-114--integrasi-audit-finansial-dan-pengujian)

### Perintah reproduksi

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
npm.cmd run build
npm.cmd run check:js
& $tmsPhp tests/environment.php
node tests/authentication.mjs --browser
foreach ($tmsSuite in @('customers', 'vehicles', 'spareparts', 'service-items', 'inventory', 'inventory-integration', 'prices',
    'transactions', 'service-pos', 'retail-pos', 'payments', 'payment-ui', 'cancellations', 'cancellation-ui', 'receipts',
    'service-history', 'service-scheduling', 'kpi', 'phase09', 'phase10', 'reminders', 'expenses', 'financial-reports', 'financial-integration')) {
    node tests/authentication.mjs "--$tmsSuite" --browser
}
node tests/field-focus-browser.mjs --standalone
$env:APP_ENV = 'test'
& $tmsPhp tests/migrations.php
& $tmsPhp tests/database.php
foreach ($tmsProfile in @('test', 'local')) {
    $env:APP_ENV = $tmsProfile
    & $tmsPhp database/migrate.php --verify
    & $tmsPhp database/audit-transactions.php
    & $tmsPhp database/audit-inventory.php
}
$env:APP_ENV = 'local'
& $tmsPhp tests/financial-reconciliation.php --checksum
& $tmsPhp tests/financial-reconciliation.php 2026-09-16 2026-09-16
& $tmsPhp tests/financial-reconciliation.php 1000-01-01 9999-12-30
& $tmsPhp tests/financial-reconciliation.php --checksum
```

Lint PHP 8.3 mencakup sumber PHP di luar dependensi dan penyimpanan runtime. Periksa sintaks `.mjs` dan `.js` dalam `tests`, `frontend` dan `public/assets/js` di luar vendor. Smoke Laragon memakai `curl.exe --noproxy '*'` pada vhost aplikasi dan URL privat yang memakai prefiks proyek melalui `localhost` port 80 dan 443. [Panduan DocumentRoot](../README.md#documentroot-dan-perlindungan-localhost)

## Phase 12.1 — Dashboard Engine & Data Integration

Checkpoint awal `c071d7d`. Pengujian pada 14 Desember 2026 WIB memakai PHP 8.3.37, Node.js 24.18.0, MySQL 8.0.30, dan `total_motor_service_2_test` untuk fixture. Kriteria mengikuti KF-02, PRD §5.7, DESIGN, dan keputusan periode Phase 12.1.

| Pemeriksaan | Hasil aktual |
|---|---|
| Keuangan | **PASS**. Dashboard dan Laporan sama pada periode harian, bulanan, kosong, historis dan lintas tahun. Februari dummy menghasilkan omzet Rp331,45, HPP Rp163,70, laba kotor Rp167,75, laba bersih Rp77,45, biaya Rp39,40, kas masuk Rp238,70, kas keluar Rp200,00, kas bersih Rp38,70, piutang Rp160,80 dan persediaan Rp131,40. DP Januari Rp50,25 menambah kas Januari. Penyelesaian Rp170,55 masuk omzet Februari dan pelunasan Rp120,30 masuk kas Maret. |
| Operasional | **PASS**. Hitungan Servis Proses 1, dengan Retail Proses, Selesai dan Batal di luar hitungan. Stok habis 1 dan menipis 2. SKU nonaktif diabaikan pada perhatian stok. Pengingat 1 H-7, 1 hari H dan 1 overdue. H-8, nomor invalid, jadwal nonaktif dan kepemilikan yang berubah dikecualikan. Piutang 2 nota senilai Rp160,80 dan refund 2 nota senilai Rp45,50. |
| Grafik dan presisi | **PASS**. Bucket tersusun kronologis, tanpa duplikasi, diisi nol pada hari kosong, dan terpotong sesuai periode. Uji mencakup 29 Februari, pergantian bulan/tahun, batas 31/32 hari, rentang 366 hari dengan 13 bulan kalender, dan kejadian 23.59.59/00.00.00 WIB. Jumlah bucket cocok dengan seluruh seri periode. Laba negatif dan nol terjaga. JSON mempertahankan `10239999999999989.77` untuk biaya dan `-10239999999999989.77` untuk laba pada bucket terkait. |
| Transaksi terbaru | **PASS**. Lima dari sembilan nota dengan waktu yang sama dipilih berdasarkan ID menurun, di luar periode historis terpilih. Cakupan Servis, Retail, Proses, Selesai, Batal, snapshot nama dan pelat setelah master berubah, pelat `null`, status bayar, total `20.25` setelah diskon, nomor nota dan URL detail. |
| Keamanan dan snapshot | **PASS**. GET/HEAD aktif, tamu dan admin nonaktif 401 dengan Accept JSON, penonaktifan mencabut akses sesi lama, metode lain 405, parameter invalid termasuk teks menyerupai SQL 422, serta kegagalan koneksi 500 generik dan `no-store`. Commit dari koneksi lain mengubah biaya dan snapshot nama pada fixture uji. Pembacaan pertama tetap konsisten antara KPI, grafik dan nota; pembacaan berikutnya melihat commit. MySQL menolak UPDATE dengan 1792. Checksum 16 tabel identik setelah pembacaan dan pulih setelah cleanup. |
| Lingkungan dan skema | **PASS**. Environment 9/9, lint PHP dan pemeriksaan sintaks JS pada file terkait, serta verifikasi migration 001–004 pada skema uji/pengembangan. MySQL melaporkan 16 tabel InnoDB, 130 atribut, 24 FK, 24 CHECK aktif pada kedua skema. |
| Regresi terarah | **PASS**, 11 suite. Laporan Keuangan, Integrasi Keuangan, Pengeluaran, Transaksi, Persediaan/FIFO, Integrasi Persediaan, Pengingat, Integrasi Phase 10, Penjadwalan, Riwayat Servis, dan Autentikasi. Log lokal tersedia di `storage/ui-testing/phase12-1/`. |
| Smoke Laragon | **PASS**. Halaman dan API tanpa `Accept` JSON memberi 302 untuk tamu, API dengan `Accept: application/json` memberi 401 dan POST memberi 405. Path privat vhost 404 serta path privat berprefiks `localhost` port 80 dan port 443 melalui HTTP 403. Listener lokal port 443 memakai HTTP, sehingga percobaan TLS melaporkan kegagalan handshake sesuai konfigurasi lokal yang tercatat. |
| Audit pengembangan | **PASS**. Checksum 16 tabel sebelum/sesudah identik. Simulasi pelanggan dan kendaraan yang diminta memiliki satu servis, satu detail, satu pembayaran, satu jadwal dan satu riwayat pengingat. Dashboard dan rekonsiliasi untuk 16 September 2026 menunjukkan omzet, laba kotor, laba bersih, kas masuk dan kas bersih Rp1.500.000. HPP, pengeluaran, kas keluar, piutang, refund dan persediaan Rp0. Audit transaksi, FIFO dan rekonsiliasi memiliki nol selisih. |

Percobaan awal fixture menggunakan diskon pecahan pada kolom yang mensyaratkan pembulatan diskon ke rupiah utuh. Fixture disesuaikan agar total historis tetap pecahan dengan diskon valid. Probe performa juga memverifikasi jumlah aktual sepuluh SELECT, termasuk kueri khusus Servis Proses.

### Performa lokal

Fixture mencakup 89 transaksi, 74 pembayaran/refund, 1.029 pengeluaran, 651 mutasi, 388 batch, 393 alokasi, 133 SKU, dan 7 jadwal. Pengukuran melalui `DashboardService` di luar HTTP, koneksi, autentikasi dan `EXPLAIN`.

| Skenario | Durasi satu eksekusi | SELECT | Bucket |
|---|---:|---:|---:|
| Februari 2024 | 24,6 ms | 10 | 29 harian |
| Januari 2025–1 Januari 2026 | 27,0 ms | 10 | 13 bulanan |

Enam SELECT finansial membaca empat kelompok aktivitas dan dua posisi cutoff. Empat SELECT operasional membaca suku cadang, Servis Proses, kandidat pengingat dan nota terbaru. Grafik dan KPI memakai hasil kelompok aktivitas yang sama. Jumlah query tetap saat jumlah bucket berubah. `EXPLAIN` memakai antara lain indeks penyelesaian transaksi, tanggal ledger, tanggal pengeluaran, batch FIFO, rentang jadwal, dan urutan tanggal transaksi terbaru. Optimizer memilih scan pada beberapa kelompok dan histori cutoff. Validasi nomor pengingat berbagi fungsi modul Pengingat dan tetap linear terhadap kandidat. Hasil ini mengukur fixture lokal. Volume dan latensi produksi belum terukur.

### Reproduksi

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
node tests/authentication.mjs --dashboard
foreach ($tmsSuite in @('financial-reports', 'financial-integration', 'expenses', 'transactions',
    'inventory', 'inventory-integration', 'reminders', 'phase10', 'service-scheduling', 'service-history')) {
    node tests/authentication.mjs "--$tmsSuite"
}
node tests/authentication.mjs
& $tmsPhp tests/environment.php
foreach ($tmsProfile in @('test', 'local')) {
    $env:APP_ENV = $tmsProfile
    & $tmsPhp database/migrate.php --verify
}
$env:APP_ENV = 'local'
& $tmsPhp tests/financial-reconciliation.php --checksum
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
& $tmsPhp tests/financial-reconciliation.php 2026-09-16 2026-09-16
& $tmsPhp tests/financial-reconciliation.php --checksum
```

Matriks browser khusus Dashboard dijadwalkan untuk Phase 12.2. Regresi penuh dijadwalkan untuk penutupan Phase 12. [Kontrak](../README.md#dashboard-engine-phase-121) · [Keputusan](DECISIONS.md#phase-121--dashboard-engine--data-integration)

## Phase 12.2 — Dashboard UI & Data Visualization

Pengujian 14 Desember 2026 WIB, dari checkpoint `d071fb2`. PHP 8.3.37, Node 24.18.0, MySQL 8.0.30, Chart.js 4.5.1, dan Chrome headless 158.0.8127.108. Fixture menggunakan `total_motor_service_2_test`.

| Pemeriksaan | Hasil aktual |
|---|---|
| Dashboard Engine dan smoke HTTP | **PASS**. GET/HEAD, 401, 405, 422, `no-store`, rute detail/modul, rekonsiliasi finansial, snapshot konsisten saat commit bersamaan, dan penolakan UPDATE pada snapshot baca-saja. |
| Periode dan scope | **PASS**. Default Bulan, Hari Ini, Senin untuk Minggu, dan Periode yang diterapkan dari input tanggal. Rentang 31/32 dan 366/367, akhir sebelum awal, tanggal masa depan, serta zona perangkat Honolulu teruji. Piutang 2 nota dengan Rp160,80 pada cutoff Februari dan Rp40,50 pada cutoff terkini. Servis Proses, stok, pengingat dan nota terbaru tetap mengikuti snapshot terkini. |
| Angka fixture dan visualisasi | **PASS**. KPI Februari Rp331,45, Rp77,45, Rp238,70, Rp160,80, 1 servis proses, 4 selesai. Enam seri berjumlah Rp331,45, Rp163,70, Rp77,45, Rp238,70, Rp39,40, dan Rp200. Uji mencakup harian, bulanan, bucket nol, komposisi kosong/servis/retail/campuran, angka negatif, detail keyboard, dan tooltip. Nominal presisi positif dan negatif `Rp10.239.999.999.999.989,77` tampil utuh pada nilai yang relevan. |
| Operasional dan transaksi | **PASS**. Servis Proses 1, stok habis 1 SKU, stok menipis 2 SKU, pengingat 3 (H-7, hari H, lewat). Lima ID nota dalam urutan fixture, mencakup Batal, snapshot nama dan nopol setelah master berubah, total setelah diskon, pelanggan anonim dan badge transaksi/pembayaran. Tautan detail, daftar, perhatian dan Transaksi Baru memakai rute existing. |
| Keadaan dan siklus grafik | **PASS**. Loading awal, kosong, error HTTP 503, retry periode aktif, respons lama yang tiba setelah periode baru, sesi tanpa cookie menuju Login, tema tanpa reload dan perubahan ukuran. Instance grafik berjumlah dua ketika komposisi kosong dan tiga ketika terisi. Tidak ada JavaScript page error atau console error tak terduga. |
| Matriks Chrome | **PASS**. 12 kombinasi. 1440 × 1024 dan 1366 × 768 dengan sidebar expanded/collapsed pada kedua tema, plus 768 × 1024 dan 390 × 844 pada kedua tema. Filter 40 px dan 12 px, enam KPI satu baris pada desktop yang diuji, focus keyboard, tooltip sentuh, kartu nota dan navigasi mobile, serta tanpa overflow halaman. Screenshot tersimpan di `storage/ui-testing/phase12-2/`. |
| Regresi terarah, lint dan build | **PASS**. Financial Reporting Engine dan Reports UI, Integrasi Keuangan, Authentication dan browser Authentication, serta matriks KPI. PHP lint untuk empat file, pemeriksaan sintaks JS, build Tailwind/aset, dan environment 9/9. |
| Skema dan audit baca-saja | **PASS**. Migration 001–004 cocok di kedua skema, dengan 16 tabel InnoDB, 130 atribut, 24 FK, 24 CHECK aktif. Checksum 16 tabel pengembangan identik selama audit. Simulasi yang diminta memiliki satu transaksi servis, satu detail, satu pembayaran, satu jadwal, dan satu riwayat pengingat. Dashboard 16 September 2026 cocok dengan catatan Phase 12.1. Audit transaksi, FIFO dan rekonsiliasi finansial melaporkan nol selisih. Checksum fixture UI juga identik selama pembacaan. |
| Smoke Laragon | **PASS untuk HTTP**. Root, Dashboard dan Dashboard API tamu 302, API dengan `Accept: application/json` tanpa sesi 401, Login dan aset Dashboard 200, path privat 404 pada vhost, dan prefiks proyek 403 melalui HTTP localhost port 80/443. TLS lokal belum aktif sesuai Phase 01. Percobaan HTTPS gagal saat handshake. |

### Reproduksi

```powershell
npm.cmd run build
npm.cmd run check:js
node tests/authentication.mjs --dashboard --browser
node tests/authentication.mjs --financial-reports --browser
node tests/authentication.mjs --financial-integration
node tests/authentication.mjs --browser
node tests/authentication.mjs --kpi
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
foreach ($tmsFile in @('app/Controllers/DashboardController.php', 'app/Views/pages/dashboard.php', 'tests/dashboard.php', 'tests/financial-reports.php')) {
    & $tmsPhp -l $tmsFile
}
& $tmsPhp tests/environment.php
foreach ($tmsProfile in @('test', 'local')) {
    $env:APP_ENV = $tmsProfile
    & $tmsPhp database/migrate.php --verify
}
$env:APP_ENV = 'local'
& $tmsPhp tests/financial-reconciliation.php --checksum
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
& $tmsPhp tests/financial-reconciliation.php 2026-09-16 2026-09-16
& $tmsPhp tests/financial-reconciliation.php --checksum
```

Smoke HTTP memakai `curl.exe --noproxy '*'` pada root, login, Dashboard, API, dua modul JavaScript Dashboard, vendor Chart.js, path privat, serta URL prefiks proyek pada localhost port 80/443. [Panduan DocumentRoot](../README.md#documentroot-dan-perlindungan-localhost)

### Review manual

1. Masuk melalui vhost Laragon, buka **Dashboard**, dan periksa bulan berjalan. Pilih **Hari Ini**, **Minggu**, lalu **Periode**. Gunakan 16 September 2026 pada data simulasi pengembangan untuk mencocokkan pendapatan dan kas masuk Rp1.500.000 dengan Laporan. Tekan **Muat Ulang** dan periksa rentang yang sama.
2. Buka tooltip KPI untuk memeriksa cakupan. Arahkan pointer atau ketuk grafik dan bandingkan dengan **Rincian** pada bucket yang sama. Gunakan rentang historis kosong untuk melihat komposisi nol.
3. Buka tautan perhatian, detail nota, **Lihat Semua**, dan **Transaksi Baru**. Periksa kembali lewat tema terang/gelap, kedua keadaan sidebar desktop, dan navigasi bawah pada perangkat kecil.

Perangkat fisik dan browser lain belum diuji pada tahap ini. Koordinat grafik bersifat aproksimasi IEEE 754. Regresi penuh menjadi bagian Phase 12.3 setelah review pengguna. [Keputusan](DECISIONS.md#phase-122--dashboard-ui--data-visualization)

### Koreksi pemilih periode Dashboard

Dari checkpoint `14c08df`, `npm.cmd run build`, `npm.cmd run check:js`, lint PHP view Dashboard, dan `node tests/authentication.mjs --dashboard --browser` lulus. Chrome 158 menguji empat viewport standar dalam kedua tema dan kedua posisi sidebar desktop. Empat segmen sama lebar dan satu baris tanpa overflow. Uji mencakup warna aktif, pilihan dengan tombol panah, tanggal panjang termasuk tanggal tunggal, input kustom seimbang, tooltip Muat Ulang, batas tanggal, retry, dan respons usang. Checksum fixture tetap identik selama pembacaan. Screenshot tersedia di `storage/ui-testing/phase12-2/period-selector/`.

### Koreksi Dashboard D3

Dari checkpoint `794936d`, build `npm.cmd run build`, lint `npm.cmd run check:js` dan `node --check public/assets/js/expenses.js`, lint PHP view Dashboard, serta `node tests/authentication.mjs --dashboard --browser` lulus. Chrome headless 158 mencakup 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 dalam dua tema serta kedua kondisi sidebar desktop.

- Enam CTA dibuka dengan keyboard. POS Servis dan Retail membuka formulir yang sesuai. Stok Masuk, Stok Keluar, dan Pengeluaran membuka modal dan memperoleh kunci formulir dari endpoint existing. Pengingat Servis membuka halaman daftar. Pengujian CTA berhenti pada pembukaan formulir dan pembatalan.
- Matriks memeriksa dua grafik seimbang pada desktop, panel 312 px, CTA 40 px dengan enam baris desktop atau tiga baris tablet/ponsel, tooltip, komposisi kosong, perubahan tema dan ukuran, filter, loading, refresh, serta overflow area dokumen dan tabel.
- Fixture memakai `total_motor_service_2_test` dan checksum tetap identik selama uji Dashboard. Audit pengembangan baca-saja memverifikasi baseline skema, relasi simulasi, dan checksum 16 tabel. Bukti visual tersedia di `storage/ui-testing/phase12-2/d3/`.
- Regresi `node tests/authentication.mjs --inventory` dan `node tests/authentication.mjs --expenses` lulus, termasuk validasi stok masuk/keluar, estimasi FIFO, otorisasi, CSRF, dan rollback.
- Verifikasi lanjutan `node tests/authentication.mjs --dashboard-actions` lulus untuk klik keenam CTA. Ketiga modal ditutup dengan klik dan fokus kembali ke tombol pembuka di halaman tujuan. Pada modal stok, tombol tutup mempertahankan fokus pada kolom pencarian hingga klik selesai agar modal tidak bergeser saat daftar hasil pencarian mengempis. Checksum fixture tetap identik.

### Koreksi doughnut Dashboard D3

Dari checkpoint `1f38684`, build frontend, lint JS dan PHP view, serta `node tests/authentication.mjs --dashboard --browser` lulus. Chrome memverifikasi komposisi nol, hanya Servis, hanya Retail, dan campuran pada kedua tema, termasuk perpindahan kosong ke berisi dan sebaliknya. Pada total nol, keempat sisi cincin terisi seragam, Chart.js menerima `[0, 0]`, dan tooltip mati. Loading dan error tetap menyembunyikan konten Dashboard. Matriks empat viewport dan checksum fixture juga lulus. Screenshot kartu kosong dan berisi tersimpan di `storage/ui-testing/phase12-2/d3/doughnut/`.

### Koreksi layout responsif Dashboard D3

Dari checkpoint `03cc106`, regresi awal mereproduksi panel di atas grafik pada viewport 1280 CSS px dengan sidebar terbuka. Sidebar 256 px dan padding horizontal 48 px menyisakan 976 px, di bawah ambang kontainer lama 980 px. Uji tambahan memakai viewport efektif 1242 CSS px untuk mewakili penyempitan area akibat zoom. Uji 1366 CSS px memakai DPR 1,25 agar perubahan kepadatan piksel terpisah dari perubahan lebar CSS.

`npm.cmd run build`, `npm.cmd run check:js`, dan `node tests/authentication.mjs --dashboard --browser` memeriksa enam viewport pada kedua tema dan status sidebar. Assertion desktop membandingkan bounding rectangle Akses Cepat, Arus Kas, Perlu Perhatian, Komposisi, dan Transaksi Terbaru, termasuk susunan CTA dan perataan angka KPI. Pada tablet dan ponsel, kedua preferensi sidebar memakai navigasi bawah. Screenshot tersimpan di `storage/ui-testing/phase12-2/d3/responsive/`.

### Koreksi tabel Transaksi Terbaru D3

Dari checkpoint `202651d`, `npm.cmd run build`, `npm.cmd run check:js`, dan `node tests/authentication.mjs --dashboard --browser` memverifikasi tabel tujuh kolom di 1920, 1440, 1366, 1280, dan 1242 CSS px dalam kedua tema. Uji membuka dan menutup sidebar berulang kali di dokumen yang sama, memeriksa tautan nota dan Lihat Semua serta memastikan gulir tabel dapat bergerak secara lokal saat lebar kurang dari 720 px. Pada 768 dan 390 px, daftar nota tetap berupa kartu. Screenshot tersimpan di `storage/ui-testing/phase12-2/d3/recent-transactions/`.

### Dashboard D3 Enhanced

Pengujian 15 Desember 2026 WIB dari checkpoint `25885e5`. PHP 8.3.37, MySQL 8.0.30, dan Chrome headless 158.0.8127.108. Runner menulis fixture dummy hanya pada `total_motor_service_2_test` dan memeriksa checksum sebelum dan sesudah uji.

| Pemeriksaan | Cakupan |
|---|---|
| Dashboard Engine | **PASS**. Rincian 3/5/3 dari kondisi terkini, hitungan keseluruhan, snapshot historis nota, identitas kendaraan dan pemilik terkini untuk pengingat, urutan deterministik, skala desimal, kelayakan H-7 hingga terlambat, dan rekonsiliasi dengan Laporan. Probe mencatat 12 SELECT untuk 29 bucket harian maupun 13 bucket bulanan. |
| Chrome desktop | 1920 × 1080, 1440 × 1024, 1366 × 768, 1280 × 800, dan 1242 × 800 CSS px. Dua tema, dua posisi sidebar, dan lima keadaan isi panel (kosong, satu, sedikit, tepat batas, serta jumlah hasil di atas batas). Setiap sampel memakai `getBoundingClientRect()` untuk mengukur kesejajaran tepi atas, selisih tinggi kartu, dan tepi bawah tiga panel. |
| Hasil pengukuran desktop | **PASS**, 100 sampel. Selisih maksimum tepi atas Kinerja Keuangan, Arus Kas, dan Akses Cepat adalah 0 CSS px. Selisih tinggi kedua grafik dan kedua kartu operasional kiri masing-masing 0 CSS px. Selisih tepi bawah Servis Proses, Stok Perlu Restok, dan Pengingat Servis adalah 0 CSS px dari toleransi 2 CSS px. |
| Chrome tablet dan ponsel | **PASS**. 768 × 1024 dan 390 × 844 pada kedua tema. Panel mengikuti tinggi konten, Akses Cepat mendahului kolom kerja, kartu nota dapat dibaca tanpa overflow halaman, dan navigasi bawah tersedia. |
| Interaksi | **PASS**. Nama panjang, nomor polisi dan nota panjang, nominal penuh, badge, gulir lokal tabel, perubahan sidebar tanpa reload, periode, loading, error, retry, respons usang, cincin kosong dan berisi, enam CTA, tautan detail, dan daftar Transaksi terfilter. Keenam CTA lulus uji keyboard dan klik. |
| Build, lint, dan smoke HTTP | **PASS**. Build Tailwind, sintaks JS aplikasi dan runner, lint PHP untuk 11 file, dan environment 9/9. Vhost Laragon memberi 302 untuk halaman dan API tamu, 401 untuk API tamu dengan `Accept: application/json`, serta 200 untuk aset Dashboard. Runner memverifikasi 422 untuk filter Transaksi berbentuk array. |
| Regresi terarah | **PASS**. Transaksi, Persediaan/FIFO, Suku Cadang, Pengingat Servis, integrasi Phase 10, Laporan Keuangan, Pengeluaran, dan Autentikasi. Log tiap suite tersimpan bersama screenshot. |
| Audit pengembangan | **PASS**. 13 nota (9 Servis dan 4 Retail), 4 SKU, dan 1 jadwal. Pembacaan Dashboard per 15 Desember menghasilkan 2 Servis Proses, 4 SKU restok, 1 pengingat eligible, serta 5 nota terbaru. Rincian sama ketika memilih periode historis. Audit transaksi, persediaan, dan rekonsiliasi keuangan untuk 16 September–15 Desember 2026 menemukan nol selisih. Skema lokal dan uji terverifikasi. Checksum semua 16 tabel lokal identik sebelum dan sesudah. |

Screenshot fixture, termasuk contoh kosong, sedikit, dan penuh, tersedia di `storage/ui-testing/phase12-2/d3-enhanced/`. Pemeriksaan visual mencakup contoh 1920 px gelap, 1280 px terang, kondisi kosong dan sedikit di 1242 px, serta tampilan ponsel 390 px. Log `dashboard-browser.log` memuat hasil pengukuran per viewport dan tema dengan prefix `[ALIGN]`.

```powershell
npm.cmd run build
npm.cmd run check:js
node tests/authentication.mjs --dashboard --browser
node tests/authentication.mjs --dashboard-actions
foreach ($tmsSuite in @('transactions', 'inventory', 'spareparts', 'reminders', 'phase10', 'financial-reports', 'expenses')) {
    node tests/authentication.mjs "--$tmsSuite"
}
node tests/authentication.mjs
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
$tmsChangedPhp = git diff --name-only 25885e5 HEAD -- '*.php'
foreach ($tmsFile in $tmsChangedPhp) { & $tmsPhp -l $tmsFile }
node --check tests/dashboard.mjs
& $tmsPhp tests/environment.php
$env:APP_ENV = 'local'
$tmsBefore = & $tmsPhp tests/financial-reconciliation.php --checksum
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
& $tmsPhp tests/financial-reconciliation.php 2026-09-16 2026-12-15
& $tmsPhp database/migrate.php --verify
$tmsAfter = & $tmsPhp tests/financial-reconciliation.php --checksum
$tmsBefore -ceq $tmsAfter
```

Uji perangkat fisik dan browser selain Chrome belum dijalankan. Review visual pengguna menjadi gerbang Phase 12.3. [Desain](DESIGN.md#dashboard) · [Keputusan](DECISIONS.md#dashboard-d3-enhanced)

### Koreksi ratakan bawah KPI global

Chrome 158 pada checkpoint `eb2a902` mereproduksi Piutang dua baris di 1440 CSS px dengan sidebar terbuka. `getComputedStyle()` melaporkan 26,52 px untuk Rp200.000 dan 21,70 px untuk tiga nominal yang lebih panjang. Rumus per kartu `155cqi / panjang teks` memberi ukuran lebih besar untuk teks yang lebih pendek. Perhitungan tersebut memakai panjang karakter dan lebar kontainer sebelum indentasi 13 px.

- `node tests/authentication.mjs --kpi` mengukur kotak kartu, judul, ikon, dan nilai di seluruh halaman pengguna komponen bersama, termasuk tab Laporan yang memiliki KPI. Matriks Chrome mencakup 1920 × 1080, 1440 × 1024, 1366 × 768, 768 × 1024, dan 390 × 844 pada dua tema dan kedua posisi sidebar desktop. Posisi bawah nilai diukur dengan toleransi 1 CSS px, dengan inset 13 px yang mencakup padding 12 px dan border 1 px.
- Fixture Dashboard memeriksa font aktual yang sama, nominal normal satu baris, nol, pecahan, dan nilai ekstrem positif serta negatif sampai Rp10.239.999.999.999.989,77. Pada 1440 CSS px dengan sidebar terbuka, keempat nominal normal memakai 22 px. Pada 1920 CSS px, keempatnya memakai 28 px. Pada ruang sempit, nilai ekstrem dapat membungkus di pemisah ribuan dengan semua digit tetap tersedia.
- `node tests/authentication.mjs --dashboard --browser` mengulang regresi tata letak D3 Enhanced. `npm.cmd run build`, `npm.cmd run check:js`, dan `node --check tests/kpi-browser.mjs` memverifikasi aset serta sintaks. Bukti KPI tersimpan di `storage/ui-testing/kpi-bottom-alignment/` dan log di `storage/kpi-bottom-alignment.log` serta `storage/kpi-d3-regression.log`.

Semua perintah tersebut lulus. Pada 100 pengukuran desktop D3 Enhanced, selisih maksimum tepi atas maupun bawah tetap 0 CSS px. Checksum 16 tabel pengembangan identik dengan audit checkpoint sebelumnya.
## Phase 12.3 — Integrasi, audit, dan pengujian Dashboard

Checkpoint awal `432b18b`. Kriteria mengikuti KF-02, PRD §5.7, dan Dashboard D3 Enhanced pada DESIGN. Pengujian menggunakan PHP 8.3.37, Node.js 24.18.0, MySQL 8.0.30, Chart.js 4.5.1 lokal, serta Chrome 158.0.8127.108. Fixture aplikasi memakai `total_motor_service_2_test` secara bergantian. Bukti lokal ada di `storage/ui-testing/phase12-3/` dan tidak mengandung data pelanggan pengembangan.

| Kriteria | Hasil aktual |
|---|---|
| Dashboard dan Laporan | **PASS**. Dashboard Engine cocok dengan Laporan pada periode harian, bulanan, kosong, historis, dan lintas tahun. Integrasi Phase 12 mengulang 7 periode/cutoff dengan fixture HTTP Phase 11, mencakup DP, pelunasan, piutang, pembatalan, refund, stok awal, pembelian, HPP FIFO, kerugian stok manual, dan pengeluaran. Checksum fixture tetap identik selama pembacaan. |
| Periode dan grafik | **PASS**. Default Bulan hingga hari WIB, Hari Ini, Minggu mulai Senin, kustom 366 hari, penolakan 367 hari dan tanggal mendatang. Bucket 1–31 hari harian, 32–366 hari bulanan, termasuk bucket parsial dan kosong. Enam seri visual merekonsiliasi ke total periode. Tooltip dan rincian membaca string desimal untuk nol, nilai negatif, pecahan lama, dan agregat `Rp10.239.999.999.999.989,77`. |
| Komposisi | **PASS**. Nol, hanya Servis, hanya Retail, campuran, dan perpindahan periode kosong/berisi. Dataset nol tetap `[0, 0]`, dengan cincin netral dan angka 0. Warna Servis/Retail mengikuti oranye/biru dan tooltip nol dinonaktifkan. Loading dan error berada pada keadaan UI tersendiri. |
| Rincian operasional | **PASS**. Kondisi kosong, satu, tepat batas, dan lebih dari batas. Hitungan mencakup semua hasil, rincian dibatasi 3/5/3. Urutan mengikuti tanggal dan ID untuk Servis Proses dan pengingat, serta stok terkecil dan ID untuk restok. Snapshot pelanggan dan nopol servis, kondisi stok 0–5 dari SKU aktif, identitas pengingat terkini, H-7, hari H, lewat, dan jadwal yang dikecualikan sesuai data fixture. Lihat Semua dan detail menuju modul asal. |
| Transaksi terbaru | **PASS**. Lima nota lintas periode, jenis, dan status termasuk Batal, diurutkan tanggal pembuatan lalu ID menurun. Snapshot, pembayaran, detail nota, dan Lihat Semua benar. Tabel tujuh kolom bertahan saat sidebar dibuka/diringkas tanpa reload. Gulir horizontal berada di tabel. Nominal, nota, nopol, dan badge tetap utuh. Tablet dan ponsel memakai kartu. |
| Enam Akses Cepat | **PASS**. Servis Baru dan Retail Baru membuka POS yang sesuai, Stok Masuk dan Stok Keluar membuka dialog Persediaan, Pengeluaran membuka dialog Tambah, dan Pengingat Servis membuka daftar. Klik, Enter, penutupan, Batal, pemulihan fokus dan navigasi langsung dengan fragmen lulus. Checksum 16 tabel fixture identik selama navigasi. Penyimpanan dan validasi diuji lewat suite modul asal. Navigasi `wa.me` dicegat pada Chrome. |
| Chrome D3 Enhanced | **PASS**. 24 kombinasi viewport, tema, dan sidebar desktop. Resolusi 1920×1080, 1440×1024, 1366×768, 1280×800, 1242×800, 768×1024, dan 390×844 CSS px. Dalam 100 sampel desktop, selisih maksimum tepi atas, tepi bawah panel operasional, serta tinggi kedua grafik dan pasangan panel kiri masing-masing 0 CSS px. Rincian grafik terbuka/tertutup, tinggi natural tablet dan ponsel, prioritas Akses Cepat, dan overflow dokumen terverifikasi. Tangkapan layar desktop dan ponsel, termasuk rincian terbuka, data sedikit, penuh, dan nol, ditinjau secara visual. |
| KPI global | **PASS**. Seluruh halaman pengguna komponen KPI diuji, termasuk Dashboard, Showcase, dua tab Persediaan, dan enam ringkasan Laporan. Computed style dan bounding rectangle memverifikasi nilai rata bawah, indentasi 13 px, padding bawah 12 px, tinggi minimum desktop 89 px, serta judul utuh per kata. Empat nominal Dashboard memiliki ukuran font aktual sama dalam 48 pengukuran. Nominal normal satu baris pada matriks uji, termasuk 28 px pada 1920 CSS px dan 20 px pada 390 CSS px. Nominal ekstrem tetap memuat tanda, semua digit dan pecahan saat membungkus. |
| Keamanan dan konsistensi baca | **PASS**. GET/HEAD, `no-store`, 401 tamu/akun nonaktif/sesi yang kehilangan akses, 405, parameter invalid 422, pesan 500 generik, dan escaping markup literal. Loading, refresh, retry, respons usang, serta redirect sesi diuji. Dashboard membaca satu `REPEATABLE READ READ ONLY`, menolak UPDATE dengan 1792, konsisten saat commit koneksi lain, dan melihat commit pada pengambilan berikutnya. Chart.js mempertahankan tiga instance saat tampil, melepaskan kanvas dan konteks lama pada tema dan refresh, serta memakai instance yang sama saat resize. |

### Audit pengembangan baca-saja

`database/migrate.php --verify` mencocokkan 16 tabel dengan migration 001–004 pada kedua skema. Skema pengembangan memiliki 16 tabel InnoDB, 130 atribut, 24 FK, dan 24 CHECK aktif. Audit transaksi dan persediaan menemukan 13 nota (9 Servis dan 4 Retail), 13 detail, 12 baris ledger pembayaran, satu jadwal, dan satu riwayat pengingat. Dua belas nota cocok dengan ID dan nomor nota manifest simulasi. Satu nota lainnya cocok dengan periode transaksi simulasi awal pada 16 September 2026. Seluruh pengecekan integritas transaksi, ledger, FIFO, nilai saldo, dan histori menghasilkan nol selisih.

| Periode WIB | Omzet selesai | Laba bersih sederhana | Kas masuk aktual | Piutang pada cutoff | Selesai Servis/Retail |
|---|---:|---:|---:|---:|---:|
| 16 September 2026 | Rp1.500.000 | Rp1.500.000 | Rp1.500.000 | Rp0 | 1/0 |
| 1–15 Desember 2026 | Rp4.300.000 | Rp3.910.000 | Rp4.250.000 | Rp200.000 | 6/4 |
| 16 September–15 Desember 2026 | Rp5.800.000 | Rp5.410.000 | Rp5.750.000 | Rp200.000 | 7/4 |

Dashboard dan Laporan cocok pada ketiga periode, termasuk agregat grafik. Untuk rentang terluas, HPP Rp390.000, biaya operasional Rp0, kas keluar Rp1.170.000, arus kas bersih Rp4.580.000, kewajiban refund Rp0, dan nilai 8 unit stok Rp780.000. Kondisi terkini memuat 2 Servis Proses, 4 SKU aktif perlu restok, dan 1 pengingat eligible berklasifikasi Akan Jatuh Tempo. Pembandingan eligibility memakai daftar Pengingat Servis. Checksum 16/16 tabel identik sebelum dan sesudah audit. Pisahkan data simulasi sebelum deployment produksi.

### Performa Dashboard Engine

Fixture berisi 89 transaksi, 74 pembayaran/refund, 1.029 pengeluaran, 651 mutasi, 388 batch, 393 alokasi, 133 SKU, dan 7 jadwal. Setiap rentang memakai dua pembacaan pemanasan dan 12 sampel melalui `DashboardService` langsung. Durasi mencakup snapshot, eksekusi, pembacaan hasil, dan pemetaan data. Sampel dimulai setelah koneksi siap dan berakhir sebelum `EXPLAIN`.

| Granularitas dan periode | Bucket | SELECT per permintaan | Median | Min–maks |
|---|---:|---:|---:|---:|
| Harian, 1–29 Februari 2024 | 29 | 12 | 36,128 ms | 32,669–40,449 ms |
| Bulanan, 1 Januari 2025–1 Januari 2026 | 13 | 12 | 40,205 ms | 33,363–46,008 ms |

| Kueri operasional | Median `PDOStatement::execute()` harian | Median `PDOStatement::execute()` bulanan |
|---|---:|---:|
| Hitung Servis Proses | 0,471 ms | 0,466 ms |
| Rincian Servis Proses | 1,000 ms | 0,939 ms |
| Hitung stok untuk restok | 0,586 ms | 0,619 ms |
| Rincian stok perlu restok | 0,642 ms | 0,585 ms |
| Kandidat pengingat untuk hitungan dan rincian | 1,145 ms | 1,235 ms |

Phase 12.1 mencatat 10 SELECT dan 24,6/27,0 ms dari satu eksekusi untuk dua rentang yang sama. Tambahan dua SELECT berasal dari daftar terbatas Servis Proses dan restok. Jumlah tetap 12 ketika semua panel melebihi batas rincian. Pengingat memakai satu SELECT kandidat, sehingga validasi nomor di PHP tumbuh seiring jumlah kandidat. `EXPLAIN` menampilkan `ix_transaksi_tanggal` untuk nota dan rincian Servis Proses, `ix_jadwal_status_tanggal` pada rentang pengingat, join identitas melalui primary key, dan scan 133 SKU untuk agregat serta rincian restok pada fixture. Agregasi dan cutoff historis juga dapat memindai ledger dan batch. Hasil lokal mengukur beban fixture tersebut. Performa produksi masih perlu diukur.

### Fondasi dan lingkungan

| Pemeriksaan | Hasil aktual |
|---|---|
| Environment, sintaks dan build | **PASS**. Environment 9/9, lint 220 file PHP dan 74 file JS, `npm.cmd run check:js`, serta build Tailwind 4.3.2. |
| Migrasi dan schema | **PASS**. `tests/migrations.php` lulus 11 pemeriksaan instalasi baru dari kosong, drift, upgrade bertahap 001–004, status retail anonim, dan pengulangan. Kedua skema utama terverifikasi dengan 0 tabel baru atau diperbarui. `tests/database.php` lulus 49 pemeriksaan baseline, constraint, FIFO, locking, snapshot, dan rollback. |
| Smoke Laragon | **PASS** 33/33. Rute internal tamu 302, Dashboard API tamu JSON 401, POST Dashboard API 405, Login dan aset 200. Berkas privat di vhost memberi 404 atau 403. Prefiks proyek di HTTP `localhost` port 80 dan 443 memberi 403. |
| Showcase dan shell tambahan | **PASS** pada showcase Phase 03, kontras, loading dan alignment shell. Skrip lokal alignment lama membandingkan tinggi seluruh konten Showcase dengan CSS `f79993f` dan menemukan tinggi konten tablet berbeda setelah perubahan komponen yang disetujui. Pengulangan memakai acuan `432b18b` lulus 8 kombinasi desktop dan 4 kombinasi tablet/ponsel. |

### Regresi penuh dan Definition of Done

**28/28 suite aplikasi lulus pada 15 Desember 2026 WIB.** Jumlah mencakup 27 mode `tests/authentication.mjs` dan satu runner fokus mandiri. Dashboard Engine dan matriks Chrome digabung dalam mode `--dashboard --browser`, sedangkan integrasi Phase 11 dan 12 berbagi mode `--financial-integration --browser`.

| Cakupan | Suite | Status |
|---|---|---|
| Autentikasi, layout, KPI, dan fokus | `--browser`, `--kpi`, `field-focus-browser.mjs --standalone` | 3/3 PASS |
| Master Data | `--customers`, `--vehicles`, `--spareparts`, `--service-items` | 4/4 PASS |
| Persediaan, FIFO, dan harga | `--inventory`, `--inventory-integration`, `--prices` | 3/3 PASS |
| Transaksi, POS, pembayaran, pembatalan, refund, dan nota | `--transactions`, `--service-pos`, `--retail-pos`, `--payments`, `--payment-ui`, `--cancellations`, `--cancellation-ui`, `--receipts` | 8/8 PASS |
| Riwayat, penjadwalan, pengingat dan WhatsApp | `--service-history`, `--service-scheduling`, `--phase09`, `--phase10`, `--reminders` | 5/5 PASS |
| Pengeluaran, Laporan, dan integrasi finansial Phase 11–12 | `--expenses`, `--financial-reports`, `--financial-integration` | 3/3 PASS |
| Dashboard Engine, Dashboard Browser, D3 Enhanced, dan Akses Cepat | `--dashboard`, `--dashboard-actions` | 2/2 PASS |

Seluruh kriteria teknis Phase 12 terpenuhi. Pemeriksaan dan perbaikan diarahkan pada cakupan runner, acuan shell, serta bukti audit. Review pengguna menjadi gerbang Phase 13. Perangkat fisik, browser selain Chrome, pembaca layar, printer thermal, scanner fisik, WhatsApp Click to Chat nyata, performa produksi, backup/restore, dan TLS deployment berada dalam register teknis. [Register dan keputusan](DECISIONS.md#phase-123--integrasi-audit-dan-pengujian-dashboard)

### Reproduksi

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
npm.cmd run build
npm.cmd run check:js
rg --files -g '*.php' app config database public routes tests | ForEach-Object { & $tmsPhp -l $_ }
rg --files -g '*.js' -g '*.mjs' frontend public/assets/js tests | ForEach-Object { node --check $_ }
& $tmsPhp tests/environment.php
node tests/authentication.mjs --browser
foreach ($tmsSuite in @('customers', 'vehicles', 'spareparts', 'service-items', 'inventory', 'inventory-integration', 'prices',
    'transactions', 'service-pos', 'retail-pos', 'payments', 'payment-ui', 'cancellations', 'cancellation-ui', 'receipts',
    'service-history', 'service-scheduling', 'phase09', 'phase10', 'reminders', 'expenses', 'financial-reports',
    'dashboard', 'dashboard-actions', 'financial-integration', 'kpi')) {
    node tests/authentication.mjs "--$tmsSuite" --browser
}
node tests/field-focus-browser.mjs --standalone
$env:APP_ENV = 'test'
& $tmsPhp tests/migrations.php
& $tmsPhp tests/database.php
& $tmsPhp database/migrate.php --verify
$env:APP_ENV = 'local'
& $tmsPhp tests/financial-reconciliation.php --checksum
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
& $tmsPhp tests/dashboard-audit.php
& $tmsPhp tests/financial-reconciliation.php --checksum
```

Smoke Laragon memakai `curl.exe --noproxy '*'` pada vhost dan pada prefiks proyek melalui HTTP `localhost:80` dan `localhost:443`. Bukti status kode ada di `smoke.log`. Port 443 lokal memakai HTTP sesuai konfigurasi Laragon yang tercatat. Verifikasi TLS dan deployment produksi mengikuti roadmap. [Panduan DocumentRoot](../README.md#documentroot-dan-perlindungan-localhost)

## Phase 13.1 — System-wide Testing & Business Workflow Validation

Checkpoint awal `9995b27`, 15 Desember 2026 WIB. Kriteria mengikuti PRD §4, §5, §10 dan DESIGN §3, §6, §8. Skenario HTTP memakai satu fixture pada `total_motor_service_2_test`, periode keuangan 1–31 Januari 2024 WIB, dan capture Chrome 158.0.8127.108. Expected disusun dari harga, kuantitas, dan ledger per tindakan. Bukti untuk BAB IV tersedia dalam [matriks 24 kasus fungsional dan 16 kasus negatif](TESTING-PHASE-13-1.md).

### Hasil skenario terpadu

| ID | Expected | Actual |
|---|---|---|
| SYS-A | 2 × Rp50.000 dan 5 × Rp60.000 masuk. Servis 3 × Rp80.000 + jasa Rp50.000 − diskon Rp10.000 = Rp280.000. HPP 2 × Rp50.000 + Rp60.000, stok 4 unit di batch kedua. DP Rp80.000 dan piutang Rp200.000 sebelum lunas. | **Lulus.** HPP Rp160.000. Piutang Rp200.000 → Rp0 dan nota Lunas. Riwayat dan jadwal 5 Februari 2024 muncul. H-8 dikecualikan dan H-7 eligible. Preview dan intersep `wa.me` menghasilkan tepat satu entri histori simulasi. |
| SYS-B | Retail anonim lunas, retail teridentifikasi dapat diserahkan dengan sisa Rp50.000, retail Rp0 hasil input barcode memakai FIFO tanpa kas. | **Lulus.** Masing-masing HPP Rp60.000 dan nota bisa dibuka. Retail teridentifikasi lunas setelah pelunasan. Retail Rp0 berstatus Lunas tanpa baris ledger. Ketiga ID retail memberi 404 pada detail Riwayat Servis. |
| SYS-C | DP Rp150.000, pakai 3 unit dengan modal Rp60.000/Rp70.000/Rp70.000, retur satu unit Rp70.000 ke alokasi asal. HPP batal Rp130.000 dan dana ditahan Rp50.000. | **Lulus.** Pembatalan menyimpan alasan dan kesepakatan Rp100.000. Refund Rp40.000 lalu Rp60.000. Kewajiban Rp60.000 → Rp0, tanpa omzet transaksi selesai atau penghitungan kembali biaya/neto pada refund. |
| SYS-D | Edit Rp15.000 Tunai pada 16 Januari menjadi Rp20.000 Transfer pada 17 Januari. Stok keluar manual Rp70.000, harga jual menjadi Rp90.000 dan snapshot lama Rp80.000. | **Lulus.** Biaya Rp20.000 muncul satu kali pada periode dan metode baru. FIFO dan harga modal batch tetap. Saldo 2 unit senilai Rp140.000 dan HPP manual tersaji terpisah. |
| SYS-E | 4 transaksi selesai, 5 nota terbaru, 1 Servis Proses, 1 SKU restok, 1 pengingat. Dashboard dan Laporan sesuai sumber dan angka independen. | **Lulus.** Empat transaksi selesai terdiri dari 1 servis dan 3 retail. Seluruh rincian operasional, urutan nota, dan penjumlahan bucket cocok. Dua puluh satu metrik finansial cocok, 44 pemeriksaan sumber nol selisih, 16/16 checksum tetap selama baca dan kembali ke baseline setelah pembersihan. |

| Metrik Januari 2024 WIB | Expected dan actual |
|---|---:|
| Omzet Servis / Retail / total | Rp280.000 / Rp160.000 / Rp440.000 |
| HPP selesai / laba kotor | Rp340.000 / Rp100.000 |
| HPP batal / dana ditahan / kerugian stok manual | Rp130.000 / Rp50.000 / Rp70.000 |
| Pengeluaran operasional / laba bersih sederhana | Rp20.000 / −Rp70.000 |
| Kas masuk / pembelian / refund aktual | Rp590.000 / Rp680.000 / Rp100.000 |
| Kas keluar / arus kas bersih | Rp800.000 / −Rp210.000 |
| Piutang dan kewajiban refund pada cutoff | Rp0 dan Rp0 |
| Stok akhir | 2 unit / Rp140.000 |

### Navigasi, keluaran dan batas

- Chrome menelusuri 12 tautan modul, 12 judul, status aktif dan overflow dokumen pada masing-masing kombinasi 1366×768 Light/Dark dengan sidebar expanded/collapsed, 768×1024 Light/Dark dan 390×844 Light/Dark. Empat tautan bottom navigation lulus pada tablet dan ponsel. Buka drawer dan form Tambah Pelanggan lewat Enter, tutup lewat Escape, uji pemulihan fokus dan batas dialog. Nota terisi terbuka di semua viewport. Barcode disimulasikan dengan pengetikan kode dan Enter. Bukti PNG lokal disimpan di `storage/ui-testing/phase13-1/`.
- Review visual sampel screenshot mencakup daftar Transaksi desktop, mutasi Persediaan tablet, pemilih jenis transaksi dan POS retail ponsel, serta nota servis ponsel. Tanggal pada nomor nota berasal dari penerbitan melalui server. Tanggal transaksi pada screenshot mengikuti cutoff fixture Januari 2024.
- Desktop Dashboard D3 Enhanced dan KPI global memakai bukti yang berlaku dari 12.3. Enam CTA, lima nota, batas rincian 3/5/3, doughnut nol, dan alignment maksimum 0 CSS px pada 100 sampel desktop. KPI rata bawah, margin kiri 13 px, tinggi minimum desktop 89 px, empat font moneter Dashboard konsisten, dan nominal ekstrem tetap memiliki digit dan pecahan lengkap.
- Penolakan ulang pada fixture A–E mencakup kelebihan pembayaran dan refund, pembatalan servis selesai, penyerahan anonim belum lunas, versi pengeluaran usang, periode terbalik, serta batas H-8/H-7. Tidak ada perubahan checksum pada 15 tabel bisnis akibat penolakan tulis. Suite 12.3 melengkapi bukti field wajib, ID hilang, master nonaktif, unik, batas nominal/kuantitas, stok kurang, transfer pemilik, konkurensi, rollback, pencarian, filter, reset, paginasi, dropdown dan loading/error/retry.
- Perangkat fisik, printer thermal, scanner fisik, browser selain Chrome, pembaca layar, WhatsApp nyata, UAT, keamanan/reliabilitas/performa mendalam, dan regresi penuh 28 suite tertunda sesuai roadmap. Bukti UAT atau persetujuan bengkel belum dikumpulkan.

### Register temuan Phase 13.1

| ID | Kategori dan severity | Reproduksi | Expected | Actual | Bukti | Status dan penanganan |
|---|---|---|---|---|---|---|
| NAV-01 | Bug aplikasi · Low | Pada 768×1024 atau 390×844, buka **Baru** dari bottom navigation. Periksa tab aktif pada `/transaksi/baru`. | **Baru** aktif. Kelompok **Transaksi** aktif pada sidebar/drawer. | Sebelum perbaikan, **Transaksi** aktif pada bottom navigation dan tab **Baru** kehilangan `aria-current`. | `navigation-before-fix.log`, `transaksi-baru-390-*.png`, SYS-NAV | Diperbaiki di status navigasi pemilih jenis dan lulus uji ulang. |
| POS-01 | Bug aplikasi · Low | Buka POS Retail di Chrome 390×844. Lihat petunjuk kolom barcode saat kosong. | Kalimat petunjuk terlihat utuh. | Petunjuk panjang terpotong di tepi kanan input. | `pos-barcode-before-fix.png`, `retail-barcode-390-dark.png`, pengukuran lebar teks SYS-B | Diperbaiki dengan teks ringkas dan dicek pada layar uji. |
| QA-01 | Assertion fixture · Di luar severity aplikasi | Jalankan pemeriksaan awal checksum pada operasi negatif atau cocokkan kendaraan di manifest retail langsung dengan kendaraan pada nota. | Kolom teknis diperhitungkan sesuai kontrak. | Checksum memakai nama tabel berkualifikasi. Manifest juga menyediakan kendaraan master untuk retail teridentifikasi, sedangkan FK kendaraan nota retail kosong. | `system-workflow.mjs`, `development-simulation-audit.php` | Assertion disesuaikan dengan nama skema dan relasi PRD. Nol selisih pada uji ulang. |
| TD-12.3 | Technical debt dan keterbatasan yang sudah tercatat | Ikuti cakupan verifikasi perangkat dan lingkungan di register sebelumnya. | Pengujian lanjutan pada perangkat dan lingkungan yang relevan. | Hasil Phase 13.1 tersedia dari runner lokal, Chrome headless dan review screenshot. | [Register Phase 12.3](DECISIONS.md#phase-123--integrasi-audit-dan-pengujian-dashboard) | Tetap terbuka sesuai roadmap. |

Temuan aplikasi berjumlah 0 Critical, 0 High, 0 Medium, dan 2 Low pada cakupan yang diuji. Kedua temuan Low diperbaiki. Audit pengembangan tidak menemukan record yang memerlukan tindakan.

### Audit pengembangan baca-saja

MySQL 8.0.30. Migration 001–004 terverifikasi pada database uji dan pengembangan. Skema pengembangan memiliki 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK aktif. Semua primary key dan hash snapshot dasar sesuai manifest. Dua belas dari 13 nota cocok dengan manifest, termasuk relasi pelanggan, kendaraan master, jenis, item, pembayaran dan waktu transaksi. Satu nota dari 16 September 2026 berada pada snapshot awal.

| Tabel | Baris | Tabel | Baris |
|---|---:|---|---:|
| users | 1 | pelanggan | 12 |
| kendaraan | 12 | jasa | 9 |
| sparepart | 4 | riwayat_harga | 4 |
| transaksi | 13 | transaksi_detail | 13 |
| pembayaran | 12 | persediaan | 8 |
| batch_stok | 4 | alokasi_stok | 4 |
| jadwal_servis | 1 | riwayat_pengingat | 1 |
| pengeluaran | 0 | idempotency_keys | 39 |

Dari 16 September hingga 15 Desember 2026 WIB, 13 nota terdiri dari 9 Servis dan 4 Retail, dengan 11 selesai. Omzet Rp5.800.000, HPP Rp390.000, laba bersih sederhana Rp5.410.000, kas masuk Rp5.750.000, kas keluar Rp1.170.000, kas bersih Rp4.580.000, piutang Rp200.000, kewajiban refund Rp0, dan 8 unit bernilai Rp780.000. Audit Dashboard dan Laporan cocok pada tiga periode, termasuk komposisi, enam seri grafik, dan eligibility satu pengingat. Audit transaksi, persediaan, ledger, dan histori menghasilkan nol selisih. Seluruh 16 checksum identik terhadap bukti Phase 12.3 serta sebelum dan sesudah rangkaian audit ini. Manifest tetap identik selama pemeriksaan dan SHA-256 backup cocok dengan manifest.

### Eksekusi dan reproduksi

| Pemeriksaan | Hasil |
|---|---|
| `--phase13-1` | A–E, navigasi, checksum fixture dan pengujian gabungan HTTP/Chrome lulus. |
| `--financial-integration --browser` | Tujuh periode Dashboard/Laporan, delapan tab Chrome, pembersihan fixture dan lima probe anomali lulus. |
| `--phase10` | Siklus pengingat, batas eligibility, snapshot, intersep dan integritas lulus. |
| `--retail-pos --browser` | Regresi POS dan navigasi lulus di delapan kombinasi Chrome, termasuk pemindai simulasi, pemulihan setelah login, konflik harga dan penyerahan Rp0. |
| Lingkungan dan aset | Environment 9/9 pada PHP 8.3.37, Node 24.18.0, npm 12.0.2, Git 2.49.0.windows.1. Build Tailwind 4.3.2, `npm.cmd run check:js`, lint file PHP/JS terdampak, dan `git diff --check` lulus. |
| Smoke Laragon | 10/10 lulus. Login dan aset 200, rute tamu 302, API tamu JSON 401, file tes 404, dan prefiks proyek localhost port 80/443 diblokir 403. |
| Skema dan audit lokal | Verifikasi migration 16/16 di kedua skema, audit transaksi, persediaan, Dashboard, dan manifest simulasi lulus. |

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
& $tmsPhp tests/environment.php
npm.cmd run build
npm.cmd run check:js
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
node tests/authentication.mjs --phase13-1
node tests/authentication.mjs --financial-integration --browser
node tests/authentication.mjs --phase10
node tests/authentication.mjs --retail-pos --browser
$env:APP_ENV = 'local'
$tmsBefore = & $tmsPhp tests/financial-reconciliation.php --checksum
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
& $tmsPhp tests/dashboard-audit.php
& $tmsPhp tests/development-simulation-audit.php
$tmsAfter = & $tmsPhp tests/financial-reconciliation.php --checksum
if ($tmsBefore -cne $tmsAfter) { throw 'Checksum pengembangan berubah.' }
```

Kriteria teknis Phase 13.1 tercapai. Matriks, register temuan, bukti lokal dan hasil audit tersedia untuk review pengguna sebelum Phase 13.2.

## Phase 13.2 — Security, Reliability & Performance Audit

Audit 15 Desember 2026 WIB dimulai dari `396d4c2`. Kriteria penerimaan mengikuti KNF-02, KNF-03, KNF-05 dan KNF-07 serta aturan finansial PRD. Lingkungan lokal memakai PHP 8.3.37, MySQL 8.0.30, Node 24.18.0, npm 12.0.2, dan Apache Laragon 2.4.54. Operasi tulis memakai fixture dummy di `total_motor_service_2_test` dan restore memakai skema baru. Bukti privat tersedia di `storage/ui-testing/phase13-2/`.

### Autentikasi, otorisasi, input dan output

| Pemeriksaan | Hasil dan bukti |
|---|---|
| Login dan penyimpanan password | Seeder mengonfirmasi hash dan `password_verify()` terhadap password dummy. Runner `auth.log` menolak password salah dan akun nonaktif. Rate limit per akun+alamat dan per alamat diuji lintas dua proses serta kembali normal setelah jendela habis. |
| Lifecycle sesi | Mode cookie-only dan strict mode, penggantian ID cookie lama dan ID setelah login, logout, pencabutan ketika akun dinonaktifkan, idle timeout dan absolute lifetime lulus. Cookie HTTP Laragon memakai HttpOnly, SameSite=Lax dan path `/`. Sinyal HTTPS yang berasal dari server mengaktifkan Secure dalam runner. Handshake, konfigurasi TLS, HSTS dan atribut cookie pada deployment nyata masih perlu dibuktikan. |
| Inventaris rute | `routes/web.php` mencakup Dashboard, master pelanggan/kendaraan/suku cadang/jasa, persediaan dan harga, transaksi/POS/nota/pembayaran/refund, riwayat/jadwal/pengingat, pengeluaran dan laporan. Tiga entri eksplisit adalah `/`, `/login`, dan showcase `/dev/ui` yang dibatasi ke `local`. Runner `phase13-2-security.log` mengecek 81 rute internal, 137 pasangan metode autentikasi, 61 metode nonbaca dengan CSRF, serta `405` dan `Allow` pada setiap rute internal. Tamu menerima redirect halaman dan `401` untuk permintaan JSON. |
| Validasi dan mass assignment | JSON tidak valid dan array untuk pengeluaran ditolak `400`, field identitas yang tidak diizinkan `422`, dan ID transaksi di luar domain `422`. Uji Phase 13.1 NEG-01–16 serta runner modul membuktikan validasi kepemilikan pelanggan/kendaraan, penolakan status nonaktif, operasi terkunci, batas pembayaran/refund dan konflik versi. Review source menunjukkan beberapa parser memproyeksikan field yang dikenal dan beberapa skema menolak field tambahan secara eksplisit. |
| Query dan escaping | Repository memakai placeholder PDO native. Kolom dan operator SQL dinamis dipilih dari konstanta atau pemetaan yang tetap. Uji pencarian modul menangani wildcard literal. Template pelanggan, kendaraan, suku cadang, jasa, transaksi, pengeluaran, hasil pencarian dan catatan direview pada jalur render. `View::e()` dipakai untuk nilai template, dan titik `innerHTML` memuat fragmen server yang dirender melalui template. Bukti escaping literal berasal dari runner Dashboard, Persediaan, Pengeluaran dan Phase 13.1. |
| URL, akses file dan error | Redirect diarahkan ke rute internal tetap atau ID tervalidasi. URL WhatsApp dibentuk dari host `wa.me` yang tetap, nomor dinormalisasi dan teks di-URL-encode. Browser mengosongkan `opener` sebelum navigasi dan uji mengintersep navigasi. Akses path privat dicek melalui smoke Apache. Handler mencatat tipe, basename dan nomor baris. Uji kegagalan DB mengembalikan `500` generik tanpa SQLSTATE atau stack trace. |
| Header dan cache | Login, halaman internal, respons GET/HEAD API, 401 dan error menggunakan `Cache-Control: no-store` dan `nosniff`. Front controller menambah `DENY`, `frame-ancestors 'none'` dan `no-referrer`, serta menghapus identitas PHP dari header. Apache Laragon memperlihatkan header server sendiri. |

Uji input/output memakai validasi defensif, fixture dummy, pemeriksaan source dan bukti regresi. Pemindaian atau reproduksi eksploit baru, pemeriksaan TLS produksi, dan pengiriman WhatsApp nyata berada di luar bukti audit ini.

### Konfigurasi dan dependensi

- `tests/environment.php` lulus pada PHP 8.3.37 melalui path eksplisit. `APP_ENV` default ke `production`. `display_errors=0`, handler aplikasi menyaring pesan mentah dan `APP_ENV=production` menolak HTTP serta menghilangkan showcase. `.env`, log, dump dan manifest lokal diabaikan Git. Kedua konfigurasi DB menuju loopback dengan akun yang sama, password kosong, dan grant global. Isolasi fixture bergantung pada pemeriksaan nama skema dan guard runner. Verifikasi hak akun produksi, pengelolaan rahasia, permission file runtime dan format access log dilakukan saat target tersedia.
- Vhost khusus menggunakan `public/`. HTTP memberi 302 untuk root, 200 untuk Login/CSS, dan 403 untuk listing `/assets/`. `.env` mendapat 403. File dan direktori dari `app`, `config`, `storage`, `database`, `docs`, `tests`, manifest simulasi dan dump drill mendapat 404 pada vhost khusus. Jalur proyek melalui HTTP `localhost` port 80 dan 443 masing-masing menolak dengan 403. Pemeriksaan menggunakan HEAD pada file dan direktori yang diketahui. Listener lokal port 443 menerima HTTP sesuai konfigurasi Laragon.
- `npm.cmd audit --include=dev` berhasil menghubungi registry setelah akses jaringan disetujui. Registry melaporkan nol advisori untuk 70 entri dependensi yang dihitung. Composer tidak digunakan. Pemeriksaan advisory runtime terpisah menemukan MySQL 8.0 telah mencapai EOL, Apache 2.4.54 tertinggal perbaikan publisher, dan OpenSSL 1.1.1q termasuk seri yang telah berakhir dukungan publik. [npm audit](https://docs.npmjs.com/cli/commands/npm-audit/) · [MySQL 8.0](https://docs.oracle.com/cd/E17952_01/mysql-8.0-relnotes-en) · [Advisori Apache](https://httpd.apache.org/security/vulnerabilities_24) · [OpenSSL EOL](https://mirror.openssl-library.org/post/2023-09-11-eol-111/)

### Reliabilitas operasi dan konsistensi pembacaan

| Operasi | Bukti terarah |
|---|---|
| Penerimaan stok, FIFO dan retur | `inventory.log` mencakup kegagalan parsial batch, master, riwayat harga dan jurnal sebelum commit, rollback, verifikasi ID tertunda, SKU sama/berbeda, stok awal serentak, replay dan penolakan overselling. Alokasi dan retur memakai batch asal serta DECIMAL historis. |
| Pembuatan, edit dan penyelesaian transaksi | `transactions.log` mencakup rollback header/detail, perubahan SKU kedua, stok/HPP/status, versi edit, lock timeout, deadlock InnoDB dan retry. `phase13-1.log` membuktikan skenario bisnis A–E, pemulihan checksum 16/16 dan kondisi negatif. |
| Pembayaran, pembatalan dan refund | `payments.log` dan `cancellations.log` memeriksa double submit, replay, payload berbeda pada kunci sama, rollback ledger dan FIFO, race dua koneksi serta timeout/deadlock. `transactions.log` memverifikasi commit sebelum respons dikirim, lalu koneksi diputus, proses PHP ditutup dan hasil dapat diambil ulang dari sesi baru. Bukti Chrome Phase 12.3 dan Phase 13.1 mencakup pemulihan pada POS. |
| Jadwal dan pengingat | `service-scheduling.log`, `phase10.log` dan `reminders.log` meliputi kegagalan INSERT/UPDATE jadwal yang me-rollback FIFO dan completion, penyelesaian bersaing dengan transfer, H-7 WIB, nonaktif/supersesi, versi konteks, rollback konfirmasi, dan tepat satu histori untuk replay kunci yang sama. Uji tidak mengirim pesan. |
| Pengeluaran | `expenses.log` memeriksa rollback, half-up, konflik edit, replay dan dua proses dengan kunci sesi. Saat koneksi memegang lock akun, request yang sudah diotorisasi menyelesaikan commit satu kali setelah melewati idle timeout. Request berikutnya melalui sesi yang sama ditolak `401`. Pengukuran ini mencakup timeout sesi saat operasi masih berlangsung. |
| Laporan, Dashboard dan histori | `financial-integration.log` dan `dashboard.log` mengonfirmasi transaksi baca-saja `REPEATABLE READ`, snapshot saat koneksi lain commit, batas waktu WIB, presisi DECIMAL, histori dan tujuh periode/cutoff bersama. Rekonsiliasi mencakup omzet, kas, pembayaran dan refund, piutang dan kewajiban refund, HPP, ledger, alokasi FIFO dan nilai persediaan. |

Kunci transaksi dan konfirmasi pengingat menyimpan hasil di MySQL. Bukti stok manual dan pengeluaran berlaku untuk jurnal sesi yang masih tersedia. Crash persis antara commit pengeluaran dan penyimpanan tanda terima sesi tetap menjadi batas jaminan. Gangguan daya serta pemulihan setelah kegagalan infrastruktur belum diuji.

### Backup dan restore terisolasi

`tests/phase13-2-restore.php` memakai fixture `total_motor_service_2_test` dan memverifikasi target baru `total_motor_service_2_restore_test_ecdb0f429b7e` melalui PDO serta klien import. Dump dicek sebelum import untuk akhir berkas dan ketiadaan `USE` atau perintah perubahan skema. Berkas `storage/phase13-2-restore-ecdb0f429b7e3f62d7e34676/fixture.sql` berukuran **171.440 byte**. Dump memerlukan **359,800 ms** dan import **1.369,054 ms**, termasuk startup klien. SHA-256 `139e4c5a3e7900523163f8bfe8f7e249cb5b932330334d0f7b169b20df37d460`.

Migration 001–004 terverifikasi. Target memiliki **16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK aktif**. Jumlah dan checksum 16/16 tabel identik dengan sumber. Inventaris baris adalah `alokasi_stok` 9, `batch_stok` 4, `idempotency_keys` 1, `jadwal_servis` 1, `jasa` 1, `kendaraan` 1, `pelanggan` 1, `pembayaran` 74, `pengeluaran` 1.029, `persediaan` 11, `riwayat_harga` 4, `riwayat_pengingat` 1, `sparepart` 2, `transaksi` 73, `transaksi_detail` 74 dan `users` 1.

Rekonsiliasi independen menghasilkan nol selisih pada 22 metrik dan 44 pemeriksaan integritas. Fixture memuat HPP selesai Rp163,70, refund Rp42,60, piutang Rp40,50, kewajiban refund Rp25,25, serta 6 unit stok senilai Rp131,40. Respons Laporan dan Dashboard untuk Februari 2024 dan tahun 2025, daftar pengingat dan satu histori cocok dengan hasil sumber. SHA-256 gabungan respons `0e2ee6ad2a4a70bfc8bf8ff98fea5c88803cc097864ab6b9a1d5e25d59a45d45`. Pembacaan dan pembersihan fixture sumber lulus pemeriksaan checksum. Dump fixture berhasil direstore. Backup simulasi pengembangan memiliki verifikasi checksum terhadap manifest. Pemulihan produksi belum dijalankan. [Prosedur pengulangan](../README.md#audit-dan-latihan-pemulihan-phase-132)

### Benchmark performa

Setiap kasus memakai dua pemanasan dan 20 sampel serial per volume. Median memakai dua sampel tengah. p95 memakai nearest rank. Waktu HTTP memakai server PHP test loopback dan mencakup autentikasi, koneksi, render fragmen atau serialisasi, hingga body diterima. Waktu service memakai koneksi PDO yang sudah siap. `Com_select` menghitung statement SELECT yang dikirim service ke koneksi tersebut. Subquery dalam satu statement ikut dihitung sebagai satu. Memori adalah kenaikan peak PHP maksimum selama sampel dalam KiB. EXPLAIN diambil di luar pengukuran. Filter pencarian dan paginasi memakai jalur normal. Kedua level fixture dibersihkan dan lolos pembandingan checksum 16 tabel.

| Tabel | Ringan | Lebih besar | Tabel | Ringan | Lebih besar |
|---|---:|---:|---|---:|---:|
| `users` | 3 | 3 | `transaksi_detail` | 42 | 510 |
| `pelanggan` | 20 | 408 | `pembayaran` | 38 | 474 |
| `kendaraan` | 20 | 408 | `persediaan` | 71 | 651 |
| `jasa` | 17 | 49 | `batch_stok` | 40 | 388 |
| `sparepart` | 17 | 133 | `alokasi_stok` | 45 | 393 |
| `pengeluaran` | 45 | 1.029 | `riwayat_harga` | 40 | 388 |
| `transaksi` | 57 | 525 | `jadwal_servis` | 19 | 407 |
| `idempotency_keys` | 0 | 0 | `riwayat_pengingat` | 0 | 0 |

Durasi median/p95 dalam ms. Kolom SELECT dan memori masing-masing berisi level ringan/lebih besar.

| Jalur | HTTP ringan | HTTP lebih besar | Service ringan | Service lebih besar | SELECT | Peak Δ KiB |
|---|---:|---:|---:|---:|---:|---:|
| Dashboard harian | 131,814 / 155,126 | 151,586 / 184,787 | 42,519 / 50,102 | 63,511 / 66,606 | 12 / 12 | 155 / 155 |
| Dashboard bulanan | 134,937 / 152,074 | 160,441 / 192,942 | 39,908 / 41,529 | 71,730 / 79,554 | 12 / 12 | 119 / 120 |
| Laporan panjang | 102,221 / 118,775 | 130,958 / 247,506 | 26,537 / 28,834 | 43,075 / 46,832 | 6 / 6 | 75 / 75 |
| Pelanggan cari | 167,286 / 226,328 | 179,333 / 206,642 | 5,361 / 6,183 | 7,675 / 8,383 | 3 / 3 | 54 / 54 |
| Kendaraan cari | 164,730 / 192,745 | 175,217 / 201,537 | 6,183 / 6,830 | 10,406 / 12,412 | 3 / 3 | 59 / 59 |
| Suku Cadang cari | 171,481 / 188,334 | 205,925 / 222,785 | 6,802 / 7,574 | 8,130 / 8,953 | 4 / 4 | 57 / 60 |
| Jasa cari | 133,941 / 170,444 | 152,768 / 191,786 | 4,837 / 5,526 | 5,034 / 5,391 | 3 / 3 | 51 / 53 |
| Transaksi Selesai | 244,043 / 275,601 | 241,314 / 285,152 | 8,426 / 9,159 | 10,198 / 10,855 | 4 / 4 | 65 / 68 |
| Transaksi Proses | 190,564 / 205,770 | 324,198 / 352,072 | 40,870 / 42,110 | 91,265 / 93,865 | 24 / 54 | 64 / 72 |
| Batch cari | 190,736 / 202,536 | 186,144 / 212,481 | 6,900 / 7,567 | 13,886 / 14,429 | 3 / 3 | 60 / 60 |
| FIFO detail | 77,099 / 92,501 | 74,721 / 90,219 | 3,848 / 4,650 | 3,957 / 4,608 | 2 / 2 | 47 / 47 |
| Riwayat Servis | 199,884 / 219,231 | 207,338 / 217,176 | 10,369 / 11,270 | 17,215 / 20,602 | 5 / 5 | 74 / 82 |
| Pengingat Servis | 79,481 / 93,371 | 129,490 / 224,815 | 7,308 / 7,837 | 40,691 / 46,192 | 2 / 2 | 81 / 1.285 |
| Pengeluaran | 161,774 / 189,496 | 172,460 / 199,091 | 7,524 / 8,160 | 21,985 / 27,797 | 4 / 4 | 60 / 60 |

- Uji ulang Dashboard dengan **fixture dan periode yang sama** dengan Phase 12.3 mempertahankan 12 SELECT, dengan median 48,358 ms harian dan 52,913 ms bulanan pada `dashboard-baseline-match.log`. Putaran awal lokal juga mencatat 34,374 dan 39,387 ms. Angka Phase 12.3 adalah 36,128 dan 40,205 ms. Perbedaan antarputaran menunjukkan variabilitas lingkungan. Dua level pada tabel berbeda volume dari baseline, termasuk 19/407 jadwal dibanding 7 dan 57/525 nota dibanding 89.
- `EXPLAIN` volume besar menggunakan `ix_transaksi_tanggal`, `ix_transaksi_status_selesai`, `ix_pembayaran_tanggal` dan `ix_batch_urutan_fifo` pada jalur yang relevan. Agregat Laporan panjang memindai pengeluaran, pembayaran dan alokasi tertentu. Pencarian nama pelanggan berbasis substring memindai tabel pelanggan. Rencana batch pencarian mencakup scan SKU dan tabel batch serta lookup mutasi melalui primary key. Riwayat Servis membatasi 10 baris, lalu mengambil preview dan ledger halaman secara batch. N+1 tampak pada Transaksi Proses dengan 24 dan 54 SELECT, sesuai 4 SELECT dasar dan 5 SELECT lanjutan untuk setiap 4 dan 10 baris yang diperiksa untuk aksi batal.
- Pengingat memproses 15 dan 403 kandidat eligible untuk menghasilkan halaman berisi paling banyak 10 baris. Pada volume lebih besar, plan menggabungkan kendaraan, transaksi melalui `ix_transaksi_riwayat_kendaraan`, jadwal melalui `uq_jadwal_transaksi`, dan subquery histori transaksi yang berkorelasi. Versi Dashboard memakai proyeksi ringkas. `phase13-2-benchmark.log` memuat volume, durasi dan plan. Hasil lokal ini masih perlu dilengkapi pengukuran target produksi.

### Register temuan Phase 13.2

| ID dan severity | Lokasi dan verifikasi | Dampak | Tindakan dan status |
|---|---|---|---|
| SEC-13.2-01 · High | Runtime MySQL 8.0.30, Apache 2.4.54 dan OpenSSL 1.1.1q teridentifikasi melalui `SELECT VERSION()`, header HTTP dan dokumen vendor. | Versi Laragon mencakup komponen yang sudah melewati dukungan publik atau tertinggal perbaikan keamanan. Status patch target belum tersedia. | **Blocker produksi**. Tetapkan dan verifikasi stack yang didukung beserta patch keamanan pada target. [MySQL Release Notes](https://docs.oracle.com/cd/E17952_01/mysql-8.0-relnotes-en) · [Apache Security](https://httpd.apache.org/security/vulnerabilities_24) · [OpenSSL 1.1.1 EOL](https://mirror.openssl-library.org/post/2023-09-11-eol-111/) |
| SEC-13.2-02 · High | `public/index.php`, `WebRouter`, listener Laragon, dan `auth.log`. PHP menerima sinyal HTTPS simulasi. Pengujian Laragon memakai HTTP. Konfigurasi DB lokal dan uji memakai akun yang sama dengan password kosong dan hak global pada loopback. | Kerahasiaan data, transport sesi dan pembatasan hak akun DB target belum terverifikasi. | **Blocker deployment**. Verifikasi TLS dan Secure pada target, konfigurasi proxy bila dipakai, mode produksi, kebijakan cookie, serta kredensial dan hak akun DB khusus. |
| SEC-13.2-03 · Medium | Front controller sebelum perubahan dan respons HEAD setelah perubahan. | Halaman internal dapat dirender dalam frame jika hosting juga tidak membatasi framing. Navigasi meninggalkan referrer sesuai default browser. | **Diperbaiki**. `DENY`, `frame-ancestors 'none'`, dan `no-referrer` terverifikasi pada PHP test dan Apache Laragon. |
| SEC-13.2-04 · Low | Header `X-Powered-By` terlihat pada respons login Apache sebelum perubahan. `Server` berasal dari lapisan web server. | Fingerprint versi layanan tersedia di header. | **Diperbaiki untuk PHP**. Evaluasi banner `Server` pada target deployment. |
| SEC-13.2-05 · Low | Konfigurasi access log Apache memakai `%r`. `ServiceHistoryController` menerima filter GET, sementara pencarian UI menggunakan POST. | Parameter pribadi yang dikirim lewat URL dapat disalin ke access log. | **Terbuka untuk deployment**. Evaluasi pencatatan path tanpa query dan kontrol akses/retensi log pada target. Audit ini memeriksa format, tanpa memasukkan data pribadi ke log. |
| REL-13.2-01 · Medium | `ExpenseController::save()` dan `ExpenseService::save()`. Review urutan commit kemudian penyimpanan file sesi. Runner pengeluaran membuktikan replay saat jurnal sesi tersedia. | Kerusakan sesi/proses pada interval tersebut dapat membuat hasil simpan tidak diketahui. Percobaan pembuatan ulang dapat menggandakan pengeluaran. | **Technical debt terbuka**. Nilai penyimpanan tanda terima yang atomik melalui keputusan tersendiri. Uji crash pada interval spesifik tersebut belum dijalankan. |
| PERF-13.2-01 · Medium | `TransactionService::page()` memanggil `state()` dan evaluasi pembatalan untuk setiap nota Proses dengan item. Bandingkan hasil benchmark `transaksi_proses` dan `transaksi_selesai`. | Lima SELECT tambahan per nota yang memerlukan evaluasi aksi batal menghasilkan pola N+1. | **Terbuka**. Evaluasi pemuatan state secara batch dan verifikasi ulang aturan aksi batal jika diprioritaskan. |
| PERF-13.2-02 · Medium | `ServiceScheduleRepository::reminderCandidates()` dan `ReminderService::listing()`. Ukur dua volume kandidat dan cek `EXPLAIN`. | Subquery tanggal servis terakhir berkorelasi per kandidat. Normalisasi nomor, pemfilteran dan pengurutan daftar dikerjakan sebelum mengambil halaman. Jumlah query tetap kecil sementara biaya baca meningkat dengan jumlah kandidat. | **Terbuka**. Evaluasi strategi pemilihan kandidat dan agregasi tanggal dengan menjaga aturan eligibility. |
| TD-12.3 · Technical debt dan keterbatasan | Register 12.3 dan 13.1, perangkat fisik, aksesibilitas, printer, scanner, WhatsApp nyata, presisi historis dan koreksi khusus, serta volume produksi. | Bukti runner lokal hanya mencakup lingkungan dan data yang diuji. | **Tetap terbuka**. Bagian restore fixture lokal lulus. Pemulihan produksi masih menunggu target. [Register sebelumnya](#register-temuan-phase-131) |

Audit tidak mengonfirmasi temuan Critical aplikasi. Temuan High merupakan gerbang sebelum deployment produksi.

### Perlindungan database pengembangan dan regresi

`development-before.json`, `development-after.json` dan `development-comparison.log` mengonfirmasi semua **16 checksum pengembangan** sama sebelum dan setelah rangkaian audit, serta sama dengan Phase 13.1. Ada **13 nota** dengan 9 Servis, 4 Retail, 13 detail, 12 baris ledger, satu jadwal dan satu riwayat pengingat. Seluruh snapshot awal dan 12 nota simulasi cocok dengan manifest. SHA-256 manifest stabil pada pemeriksaan silang dan SHA-256 backup sesuai manifest. Migrasi, audit transaksi, persediaan dan Dashboard lulus secara baca-saja. Omzet Rp5.800.000, HPP Rp390.000, kas masuk Rp5.750.000, piutang Rp200.000, kewajiban refund Rp0 dan nilai 8 unit stok Rp780.000 sesuai sumber.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
$env:APP_ENV = 'local'
& $tmsPhp tests/environment.php
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/development-simulation-audit.php
& $tmsPhp database/audit-inventory.php
& $tmsPhp database/audit-transactions.php
& $tmsPhp tests/dashboard-audit.php
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
node tests/authentication.mjs
foreach ($tmsSuite in @('phase13-2-security', 'phase13-1', 'inventory', 'transactions', 'payments', 'cancellations',
    'expenses', 'service-scheduling', 'phase10', 'reminders', 'financial-integration', 'phase13-2-benchmark')) {
    node tests/authentication.mjs "--$tmsSuite"
    if ($LASTEXITCODE -ne 0) { throw "Runner $tmsSuite gagal." }
}
node tests/authentication.mjs --dashboard --browser
& $tmsPhp tests/phase13-2-restore.php
& $tmsPhp -l public/index.php
npm.cmd run check:js
npm.cmd audit --include=dev
git diff --check
```

Lint PHP 8.3 pada seluruh file PHP yang diubah, `node --check` untuk runner JS, lint aset existing dan smoke Laragon lulus. Aset dan pipeline build memakai keluaran baseline. Regresi terarah mencakup Dashboard D3 Enhanced di Chrome 158 pada tujuh viewport, kedua tema dan kedua posisi sidebar desktop. Checksum fixture tetap sama selama pengujian browser. Regresi akhir mengikuti inventaris runner pada Phase 13.3. Audit, pengukuran performa, restore terisolasi, rekonsiliasi dan perlindungan data memenuhi kriteria teknis Phase 13.2. Kesiapan produksi menunggu gerbang di register temuan.

## Phase 13.3 — Bug Fixing, Final Regression & UAT

Verifikasi dimulai dari checkpoint `b22002e` dengan working tree bersih. Kriteria penerimaan mengikuti PRD §5, §7 dan §10 serta komponen pada DESIGN. Jalur daftar Transaksi Proses dan Pengingat harus mempertahankan tindakan yang diizinkan, eligibility, angka, urutan, filter, pagination dan kontrak respons. Regresi juga memeriksa desain yang disetujui serta skema dan integritas data. Pengujian tulis memakai `total_motor_service_2_test`. Audit pengembangan dan pembacaan ulang hasil restore memakai jalur baca-saja. Bukti privat ada di `storage/ui-testing/phase13-3/`. [Matriks black-box Phase 13.1](TESTING-PHASE-13-1.md)

### Register temuan dan keterbatasan akhir

| Item | Status dan dasar |
|---|---|
| SEC-13.2-01 dan SEC-13.2-02 · High pada lingkungan deployment | Runtime yang didukung, patch web server/DB/TLS, HTTPS nyata, Secure Cookie, konfigurasi rahasia, dan akun DB khusus dengan hak minimum masih menjadi gerbang target. |
| SEC-13.2-03 · Medium dan SEC-13.2-04 · Low | Perbaikan framing, referrer dan identitas PHP dipertahankan dan diperiksa ulang. Identitas Apache pada header Server masuk checklist lingkungan target. |
| PERF-13.2-01 · Medium | N+1 daftar Transaksi Proses ditangani. Baseline memakai empat SELECT dasar dan lima SELECT per nota yang diperiksa untuk aksi batal. Ledger halaman sekarang dipakai ulang untuk validasi pembayaran dan waktu bayar terakhir. Header, detail dan agregat pemakaian diambil dalam batch hanya untuk baris Proses dengan item. Aturan pembatalan tetap memakai validator bersama. |
| PERF-13.2-02 · Medium | Untuk seluruh kandidat yang lolos pemeriksaan relasi, status, tanggal dan normalisasi WA, daftar menghitung KPI global dan filter dari proyeksi ringkas. Detail dan tanggal servis terakhir baru diambil per halaman di snapshot yang sama. Biaya pemeriksaan tetap linear terhadap jumlah kandidat dan harus diukur pada volume produksi. |
| REL-13.2-01 · Medium | Tanda terima pengeluaran berbasis sesi tetap terbuka. Jika proses terputus setelah commit dan sebelum jurnal sesi tersimpan, operator perlu memeriksa hasil simpan sebelum mengulang pembuatan. Perubahan ke penyimpanan persisten memerlukan keputusan. Batas tanda terima stok manual juga mengikuti register sebelumnya. |
| Dua bug Low Phase 13.1 | Perbaikan status aktif tab Baru pada pemilih jenis transaksi dan petunjuk barcode POS Retail pada lebar 390 CSS px tetap tercakup oleh suite Phase 13.1 dan POS Retail. |
| SEC-13.2-05 · Low | Format access log dan retensi pada target harus mencegah data pelanggan tersalin dari query string. Bukti lokal memakai data dummy, pemeriksaan konfigurasi dan status respons saja. |
| Settlement pecahan dan koreksi khusus | Batas yang disetujui tetap berlaku untuk saldo tagihan/refund historis di bawah Rp1, koreksi sampai qty tagihan nol dan koreksi yang menyebabkan kelebihan bayar. Nilai historis dipertahankan pada presisi aktual. |
| Laporan keuangan sederhana D08 | Pajak, depresiasi, biaya jasa langsung dan saldo awal kas tetap berada di luar sumber perhitungan yang disetujui. |
| Perangkat, printer, scanner dan aksesibilitas | Printer thermal 58 mm, scanner USB HID fisik, Android serta interaksi sentuh fisik dan pembaca layar menunggu pemeriksaan pengguna. Simulasi viewport, keyboard, HID dan hasil preview/PDF otomatis dicatat menurut cakupannya. |
| Browser dan WhatsApp | Browser otomatis menggunakan perangkat lunak desktop headless. Perangkat/browsers lain dapat diverifikasi dengan checklist UAT. Click to Chat nyata dan pengiriman WA menunggu uji yang memang diizinkan pengguna. Runner browser mencegat `wa.me`. |
| Identitas D10, backup dan deployment | Identitas resmi bengkel, kurasi data, backup/restore produksi, rollback, smoke dan UAT target tetap terbuka. Restore fixture lokal lulus pada Phase 13.2 dan diverifikasi ulang secara baca-saja. |

### Benchmark sebelum dan sesudah

Dua pemanasan dan 20 sampel serial per volume, metode, kasus dan fixture sama dengan Phase 13.2. Jalankan `node tests/authentication.mjs --phase13-2-benchmark` pada checkpoint awal dan kode final. Lingkungan uji memakai PHP 8.3.37, MySQL 8.0.30, Node 24.18.0 dan HTTP loopback PHP. Durasi adalah median / p95 dalam ms. SELECT dihitung melalui `Com_select` pada service. Waktu HTTP mencakup render/serialisasi. Log lengkap termasuk `EXPLAIN` ada di `benchmark-before.log` dan `benchmark-after.log`.

| Jalur dan volume | SELECT awal → final | Service awal → final | HTTP awal → final | Peak Δ KiB awal → final |
|---|---:|---:|---:|---:|
| Transaksi Proses ringan | 24 → 7 | 7,093 / 8,269 → 2,425 / 3,244 | 68,213 / 84,853 → 63,941 / 72,656 | 64 → 80 |
| Transaksi Proses lebih besar | 54 → 7 | 27,110 / 33,553 → 4,291 / 5,766 | 98,761 / 106,826 → 67,930 / 87,426 | 72 → 116 |
| Pengingat ringan, 15 eligible | 2 → 3 | 1,384 / 2,335 → 1,595 / 2,135 | 49,067 / 52,208 → 29,309 / 39,923 | 81 → 70 |
| Pengingat lebih besar, 403 eligible | 2 → 3 | 15,605 / 24,423 → 7,308 / 9,672 | 57,476 / 69,659 → 56,845 / 70,778 | 1.285 → 104 |

Baseline historis Phase 13.2 mencatat p95 service Transaksi Proses 42,110 / 93,865 ms dan Pengingat 7,837 / 46,192 ms pada volume ringan / besar. p95 HTTP historis masing-masing 205,770 / 352,072 ms dan 93,371 / 224,815 ms. Karena putaran ulang checkpoint awal menghasilkan latensi yang berbeda, penilaian perubahan memakai pasangan pengukuran Phase 13.3. Pada Transaksi Proses, SELECT tetap tujuh pada kedua volume dengan kenaikan memori batch. Pada Pengingat, SELECT tambahan mengambil data maksimal sepuluh jadwal yang sudah lolos eligibility, sementara p95 HTTP fixture besar sedikit naik. Bukti menunjukkan penurunan p95 service dan memori pada Pengingat volume besar. Klaim kapasitas target menunggu uji dengan volume produksi. [Baseline Phase 13.2](#benchmark-performa)

Perbandingan ketat dengan implementasi `b22002e` pada fixture yang sama mencocokkan **36 hasil daftar Transaksi, 42 hasil daftar Pengingat, 278 detail Transaksi beserta versi, dan ringkasan Pengingat Dashboard pada dua volume**. Perbandingan mencakup halaman pertama, kedua dan di luar batas, pencarian, filter status/jenis/klasifikasi, KPI global, urutan dan hasil kosong. Tanggal ledger di masa depan dan HPP yang tidak konsisten sama-sama menutup aksi batal pada kedua implementasi. Checksum seluruh fixture pulih setelah pembersihan. Lihat `parity.log`.

### Regresi aplikasi

**31/31 suite lulus pada 15 Desember 2026 WIB.** Cakupan terdiri dari 30 mode `tests/authentication.mjs` dan satu runner fokus mandiri. Mode integrasi finansial mencakup Phase 11 dan 12 dalam satu suite. Phase 09 dan 10 memakai runner dengan skenario berbeda. Pengulangan Edge, fixture verifikasi database, varian baseline benchmark dan pemeriksaan Showcase tambahan berada di luar hitungan.

| # | Suite atau argumen runner | Cakupan utama | Hasil |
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
| 31 | `node tests/field-focus-browser.mjs --standalone` | Fokus showcase dan login di desktop/mobile | Lulus |

Integrasi A–E mencakup alur pekerjaan bengkel melalui master, POS, DP dan pelunasan, FIFO, pembatalan, refund, jadwal, pengingat, pengeluaran, Dashboard dan Laporan. Uji negatif mencakup validasi kepemilikan dan status, saldo, periode, state, konflik versi, penolakan metode/CSRF serta rollback dan replay. Kedua perbaikan Low Phase 13.1 kembali lulus. Kode keluar runner utama ada di `suites.csv`, hasil benchmark ada di log pengukuran, dan detail setiap suite ada di direktori bukti lokal. [Matriks black-box dan cakupan bukti](TESTING-PHASE-13-1.md)

### Regresi UI dan alat pengembangan

- Dashboard D3 Enhanced memuat enam KPI, segmented control periode, enam Akses Cepat, maksimal lima Transaksi Terbaru, tiga Servis Proses, lima SKU restok dan tiga pengingat. Matriks Chrome meliputi 1920×1080, 1440×1024, 1366×768, 1280×800, 1242×800, 768×1024 dan 390×844, tema Light/Dark serta sidebar desktop terbuka/ringkas. Selisih tepi bawah maksimum pada 100 pengukuran adalah **0 CSS px** dengan batas 2 CSS px. Cincin nol dan tampilan desktop juga diperiksa dari tangkapan layar fixture. Keenam CTA lulus navigasi klik.
- KPI global lulus pemeriksaan rata bawah, indentasi 13 px, tinggi minimum desktop 89 px, skala font moneter Dashboard yang konsisten dan nominal utuh, termasuk nominal ekstrem yang membungkus pada layar sempit.
- Regresi lintas modul memeriksa filter desktop satu baris dengan tinggi 40 CSS px dan font 12 px, ikon ellipsis horizontal 19 px, layout responsif, overflow lokal, tooltip, pagination, fokus keyboard, modal, navigasi sidebar, loading, kosong, error dan retry. Paket tambahan Showcase, kontras, spinner dan shell lulus. Pemeriksaan shell mencocokkan delapan kombinasi desktop dan empat kombinasi tablet/ponsel dengan checkpoint `b22002e`. Log dasar POS Retail mencakup barcode simulasi, dan nota 58 mm mencakup preview, dialog browser serta PDF.
- Lint **223 PHP** dan **78 JavaScript** aplikasi/runner lulus, begitu pula `npm.cmd run check:js`, environment 9/9 dan build Tailwind 4.3.2. Aset hasil build cocok dengan baseline Git.

| Browser | Hasil kompatibilitas |
|---|---|
| Google Chrome 158.0.8127.108 | Matriks browser utama lulus pada viewport dan tema yang dipakai masing-masing suite. |
| Microsoft Edge 159.0.4402.55 | Lulus empat pengulangan menggunakan executable Edge melalui Playwright Chromium. Cakupan login/logout, navigasi 12 menu, alur A–E, POS Servis, pengingat, filter, pagination dan popup WhatsApp terintersep. |
| Firefox 152.0.5 dan WebKit | Firefox terpasang. Eksekusi kompatibilitas tambahan memakai Edge sesuai runner yang tersedia. Firefox dan WebKit belum dijalankan. |

Chrome dan Edge berjalan headless pada Windows dengan Playwright Core 1.65.2. Bukti mobile adalah emulasi viewport dan sentuh. Persetujuan UAT, pengujian perangkat fisik, pembaca layar dan Click to Chat nyata mengikuti checklist pengguna. [Checklist perangkat](UAT-PHASE-13-3.md#checklist-perangkat-fisik)

### Verifikasi keamanan lokal

| Aspek | Hasil final |
|---|---|
| Autentikasi, otorisasi dan sesi | Hash diverifikasi pada akun dummy. Login gagal, akun nonaktif, rate limit, rotasi sesi, logout, idle dan absolute expiry serta pencabutan sesi lulus. Inventaris runner menguji **81 rute internal, 137 pasangan rute/metode autentikasi dan 61 metode CSRF**. Respons `405` dan `Allow` cocok. Uji modul memeriksa kepemilikan dan status master. |
| Prepared statements, escaping dan penolakan | PDO memakai prepared statement native. Placeholder query baru mengikuti jumlah ID dari halaman yang dibaca. Regresi fixture memeriksa input di luar domain, wildcard literal, JSON rusak, kolom terlarang serta teks yang dirender sebagai literal pada Dashboard, persediaan, pengeluaran dan pengingat. |
| Error dan header | Error koneksi DB mengembalikan `500` generik. Respons aplikasi mempertahankan `DENY`, `frame-ancestors 'none'`, `no-referrer`, `nosniff`, `no-store` dan penghapusan `X-Powered-By`. Uji autentikasi mendemonstrasikan Secure Cookie saat server test memberi sinyal HTTPS. TLS, cookie dan perlindungan transport target masih perlu diuji dengan HTTPS nyata. |
| DocumentRoot dan file privat | Vhost Laragon menunjuk ke `public/`. Smoke lulus **33/33** kode respons dan enam assertion header pada login. Pemeriksaan tambahan mengulang **27** permintaan HEAD dari Phase 13.2 termasuk dotfile, backup, manifest dan file privat melalui vhost dan `localhost` HTTP port 80/443. Seluruh respons penolakan cocok. |
| Dependensi dan runtime | `npm.cmd audit --include=dev --json --cache storage/npm-cache` melaporkan **0 advisori** dari 70 entri dependensi yang dihitung. Apache 2.4.54, OpenSSL 1.1.1q dan MySQL 8.0.30 merupakan bukti runtime Laragon setempat. Pemilihan runtime target yang masih didukung adalah gerbang deployment. [Apache Security](https://httpd.apache.org/security/vulnerabilities_24.html) · [OpenSSL EOL](https://openssl-library.org/post/2023-09-11-eol-111/) · [MySQL 8.0 Release Notes](https://docs.oracle.com/cd/E17952_01/mysql-8.0-relnotes-en/) |

Uji lokal menggunakan akun dan data dummy. Audit perlindungan kredensial memeriksa penyimpanan hash, konfigurasi privat, respons error dan berkas yang masuk Git. Kebijakan hak minimum DB, penyimpanan kredensial produksi dan kontrol access log menunggu verifikasi di target.

### Audit database, backup dan pemulihan

- `database/migrate.php --verify` mengonfirmasi migration 001–004 pada skema pengembangan dan uji. Kueri `information_schema` mengonfirmasi 16 tabel InnoDB dengan `utf8mb4`, 130 atribut, 24 FK dan 24 CHECK aktif di kedua skema. `tests/database.php` lulus pada skema uji, termasuk constraint, rollback, tunggu kunci, snapshot, FIFO, pembayaran, refund dan relasi jadwal/pengingat.
- Audit pengembangan menemukan 13 nota, terdiri dari 9 Servis dan 4 Retail, 13 detail, 12 baris ledger, satu jadwal, satu histori pengingat dan nol pengeluaran. Dua belas nota tambahan cocok dengan manifest simulasi dan snapshot nota awal cocok dengan baseline. Audit transaksi menghasilkan nol selisih pada 43 pemeriksaan. Audit persediaan menghasilkan nol selisih, dengan 8 unit dari 4 SKU bernilai Rp780.000.
- Rekonsiliasi independen 16 September–15 Desember 2026 WIB mencocokkan 22 metrik dan 44 pemeriksaan sumber, termasuk omzet Rp5.800.000, HPP Rp390.000, laba bersih sederhana Rp5.410.000, kas masuk Rp5.750.000, kas keluar Rp1.170.000, piutang Rp200.000 dan kewajiban refund Rp0. Dashboard cocok dengan Laporan pada tiga periode, termasuk komposisi, seri grafik dan eligibility satu pengingat.
- Restore fixture lokal berhasil pada Phase 13.2. Pembacaan ulang Phase 13.3 mencocokkan SHA-256 dan ukuran dump, migration 001–004, jumlah baris 16 tabel dan hash output Dashboard, Laporan serta Pengingat pada skema hasil restore. Rekonsiliasi lulus dan checksum target baca-saja stabil. SHA-256 backup simulasi cocok dengan manifest, dan hash manifest cocok dengan bukti Phase 13.2. Jadwal backup, restore dan rollback produksi menunggu target. [Bukti restore awal](#backup-dan-restore-terisolasi)
- Seluruh **16/16 checksum pengembangan** identik sebelum dan sesudah regresi final, serta cocok dengan hasil akhir Phase 13.2. Manifest dan hasil audit simulasi identik sebelum dan sesudah. Checksum 16 tabel skema test kembali ke kondisi kosong setelah pembersihan. Lihat `development-comparison.log`, `simulation-before.json` dan `simulation-after.json`.

### Definition of Done dan bukti KP

| Keputusan | Status aktual |
|---|---|
| Teknis Phase 13.3 | **Selesai secara teknis.** Regresi fungsional dan negatif, integrasi A–E, UI, keamanan lokal, benchmark, rekonsiliasi, preservasi data dan pemeriksaan restore lulus dalam cakupan di atas. Register final tidak memuat Critical/High aplikasi yang terbuka pada cakupan verifikasi lokal. Checkpoint Phase 13.3 menjadi kandidat rilis lokal untuk review. |
| UAT | **Menunggu pengguna.** Formulir 17 skenario dan tujuh pemeriksaan perangkat tersedia. Hasil aktual, keputusan dan persetujuan diisi penguji setelah pelaksanaan. [Panduan UAT](UAT-PHASE-13-3.md) |
| Produksi | **Belum siap.** Dua temuan High terkait lingkungan target, persetujuan identitas dan data awal, akses log, backup/restore/rollback, smoke dan UAT target tetap terbuka. Phase 14 menunggu review dan persetujuan. [Checklist target](RELEASE-READINESS-PHASE-14.md) |

Matriks black-box awal, tabel regresi, log benchmark/keamanan, bukti browser dan rekonsiliasi, catatan restore fixture, serta register temuan menjadi sumber bukti untuk Phase 15. [Matriks Phase 13.1](TESTING-PHASE-13-1.md)

### Reproduksi

Jalankan dari root repositori. Mulai dan akhiri audit dengan checksum pengembangan. Gunakan PHP 8.3 melalui path eksplisit dan jalankan runner fixture secara serial.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
$env:APP_ENV = 'local'
$tmsBefore = & $tmsPhp tests/financial-reconciliation.php --checksum
& $tmsPhp tests/development-simulation-audit.php
& $tmsPhp tests/environment.php
& $tmsPhp database/migrate.php --verify
& $tmsPhp database/audit-transactions.php
& $tmsPhp database/audit-inventory.php
& $tmsPhp tests/dashboard-audit.php
& $tmsPhp tests/financial-reconciliation.php 2026-09-16 2026-12-15

$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
& $tmsPhp tests/database.php
node tests/authentication.mjs --phase13-2-benchmark
node tests/authentication.mjs --browser
foreach ($tmsSuite in @(
    'customers', 'vehicles', 'spareparts', 'service-items', 'inventory', 'inventory-integration', 'prices',
    'transactions', 'service-pos', 'retail-pos', 'payments', 'payment-ui', 'cancellations', 'cancellation-ui',
    'receipts', 'service-history', 'service-scheduling', 'phase09', 'phase10', 'reminders', 'expenses',
    'financial-reports', 'dashboard', 'dashboard-actions', 'financial-integration', 'kpi', 'phase13-1', 'phase13-2-security'
)) {
    node tests/authentication.mjs "--$tmsSuite" --browser
    if ($LASTEXITCODE -ne 0) { throw "Runner $tmsSuite gagal." }
}
node tests/field-focus-browser.mjs --standalone

$env:TMS_CHROME_PATH = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'
node tests/authentication.mjs --browser
node tests/authentication.mjs --phase13-1
node tests/authentication.mjs --service-pos
node tests/authentication.mjs --reminders --browser
$env:TMS_CHROME_PATH = $null

npm.cmd run build
npm.cmd run check:js
rg --files -g '*.php' app config database public routes tests | ForEach-Object { & $tmsPhp -l $_ }
rg --files -g '*.js' -g '*.mjs' frontend public/assets/js tests | ForEach-Object { node --check $_ }
npm.cmd audit --include=dev
git diff --check

$env:APP_ENV = 'local'
$tmsAfter = & $tmsPhp tests/financial-reconciliation.php --checksum
if (Compare-Object $tmsBefore $tmsAfter) { throw 'Checksum pengembangan berbeda.' }
& $tmsPhp tests/development-simulation-audit.php
```

Smoke mengulang `curl.exe --noproxy '*' -I` pada vhost dan prefiks proyek di port 80 dan 443 HTTP localhost. Untuk API tamu, tambahkan `-H 'Accept: application/json'`. Uji metode memakai `-X POST` pada Dashboard API. Pengecekan header menyimpan status dan nama header yang relevan dalam log privat. [Daftar alamat smoke](../README.md#documentroot-dan-perlindungan-localhost)

Perintah pembandingan checkpoint, audit metadata, restore baca-saja dan log agregat tersedia pada workspace lokal melalui `storage/ui-testing/phase13-3/`. Pembandingan memakai salinan source `app/` dari `git archive b22002e app` dan dua implementasi pada fixture yang sama. Audit restore membaca kembali target terisolasi Phase 13.2 dan memeriksa SHA-256 dump, 16 jumlah baris, migrasi, rekonsiliasi dan hash output layanan. Uji DDL dari skema kosong dan import dump baru merujuk pada bukti Phase 13.2. Phase 13.3 mengulang verifikasi metadata dan hasil restore yang sudah ada agar semua fixture tulis aplikasi tetap di skema uji.

## Phase 14.1 — Database Cleanup & Local URL Configuration

Eksekusi 24 Desember 2026 WIB memulai dari `main` dengan checkpoint `f411b59` dan working tree bersih. Checksum MySQL 16 tabel operasional persis sama dengan bukti Phase 13.3. Manifest D3 dan checksum baseline simulasi cocok. Inventaris awal mengonfirmasi simulasi raisayang, Porsche 911 GT3 RS, BM 0 NS, serta 12 nota tambahan D3. PK berikut ditampilkan sebelum penghapusan.

| Tabel | Jumlah sebelum | PK simulasi | Jumlah sesudah |
|---|---:|---|---:|
| `alokasi_stok` | 4 | 1–4 | 0 |
| `batch_stok` | 4 | 1–4 | 0 |
| `idempotency_keys` | 39 | 1–39 | 0 |
| `jadwal_servis` | 1 | 1 | 0 |
| `jasa` | 9 | 1–9 | 0 |
| `kendaraan` | 12 | 1–12 | 0 |
| `pelanggan` | 12 | 1–12 | 0 |
| `pembayaran` | 12 | 1–12 | 0 |
| `pengeluaran` | 0 | — | 0 |
| `persediaan` | 8 | 1–8 | 0 |
| `riwayat_harga` | 4 | 1–4 | 0 |
| `riwayat_pengingat` | 1 | 1 | 0 |
| `sparepart` | 4 | 1–4 | 0 |
| `transaksi` | 13 | 1–13 | 0 |
| `transaksi_detail` | 13 | 1–13 | 0 |
| `users` | 1 | — | 1 |
| **Total** | **137** | **136 baris dihapus** | **1** |

### Backup, pemulihan dan skema

Folder arsip `%LOCALAPPDATA%\TMS2-Archive\phase14-1-20261224-001952-ea61ac84` memuat ketiga dump, `verification.json` dan backup vhost. Izin NTFS terbatas pada pemilik profil, SYSTEM dan Administrators. `mysqldump` memakai `--single-transaction --quick --hex-blob --triggers --routines --events` serta menyimpan definisi dan isi. Inventaris tidak menemukan view, trigger, routine atau event pada ketiga sumber.

| Berkas | Waktu WIB | Byte | Baris | SHA-256 |
|---|---|---:|---:|---|
| `total_motor_service_2.sql` | 00.19.53 | 45.079 | 137 | `130b2794429f0ecd40d121d8aa1c953beb593bf5327683881576f39b78b8e9be` |
| `total_motor_service_2_test.sql` | 00.19.55 | 25.025 | 0 | `cf2a9bceebc5ffdf897a721d454841421983dc45607e49ac008da8fa5712b9b3` |
| `total_motor_service_2_restore_test_ecdb0f429b7e.sql` | 00.19.58 | 171.639 | 1.287 | `7c51a41169e9833fcc848f0f87dbb211ff2473fdaf92399af804be43681baab8` |

Ketiga impor melalui `mysql --binary-mode --batch --database=<skema-sementara>` lulus. Masing-masing skema baru cocok dengan sumber untuk migration 001–004, 16 definisi tabel, nilai `AUTO_INCREMENT`, jumlah baris dan hash isi per tabel. Ketiga skema verifikasi dihapus; sebelum cleanup, bukti historis restore Phase 13.2 juga diverifikasi ulang. Cleanup menghapus baris terinventaris dalam satu transaksi InnoDB dengan FK tetap aktif dan pemeriksaan akun ID 1 beserta hash sebelum commit. Nilai `AUTO_INCREMENT` dipertahankan.

Database terlihat sebelum cleanup adalah `absensikkn_db`, `bengkel_db`, `information_schema`, `mysql`, `performance_schema`, `sys`, `tanjakabsensi_db`, `total_motor_service_2`, `total_motor_service_2_test`, dan `total_motor_service_2_restore_test_ecdb0f429b7e`. Dua nama terakhir dihapus setelah backup dan verifikasi. Delapan nama pertama tetap tersedia.

### Verifikasi aplikasi dan lingkungan lokal

Perintah PHP memakai `C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe`. Hasil pemeliharaan lokal, skrip audit dan bukti browser tersimpan di `storage/phase14-1/`.

| Pemeriksaan | Perintah atau kontrol | Hasil |
|---|---|---|
| Lingkungan dan migrasi | `tests/environment.php`, `database/migrate.php --verify` | Lulus. PHP 8.3.37, MySQL 8.0.30, PDO dan mbstring. 16 tabel InnoDB, 15 bisnis dan 1 teknis, 130 atribut, 24 FK, 24 CHECK aktif. Migration 001–004 tanpa drift. |
| Integritas operasional baca-saja | `database/audit-transactions.php`, `database/audit-inventory.php`, `tests/financial-reconciliation.php 1000-01-01 2026-12-24 --checksum`, `tests/dashboard-audit.php`, `storage/phase14-1/final-audit.php` dengan manifest arsip | Lulus. Nol orphan pada 24 FK dan nol selisih transaksi, persediaan FIFO, pembayaran dan keuangan. 22 metrik finansial bernilai nol, 44 pemeriksaan independen tanpa selisih, dan checksum baca-saja identik. Tiga SHA-256, 16 definisi tabel, nilai `AUTO_INCREMENT` dan data administrator diverifikasi ulang terhadap arsip. |
| Konfigurasi Apache | `httpd.exe -t -D DUMP_VHOSTS`, reload Apache WinNT, `curl.exe --noproxy '*'` | Lulus. Nama `total-motor-service-2.localhost` aktif. Nama lama mengembalikan 404 pada login, Dashboard dan CSS. Loopback IPv4/IPv6 200 pada login, alamat LAN 403. |
| HTTP dan isolasi file | 65 permintaan `curl.exe` memakai vhost baru, `localhost` dan `127.0.0.1`, termasuk listener HTTP 443 | Lulus. Pengalihan HTML, 401 API tamu, aset CSS/JS/Chart.js/Lucide/Poppins/gambar, dan blokir akses langsung ke direktori serta file privat. |
| Login dan smoke browser | `node storage/phase14-1/browser-smoke.mjs`, login langsung oleh pengguna | Lulus. Akun aktif dapat masuk, ID sesi berotasi, cookie host-only HttpOnly dan SameSite=Lax, logout tanpa CSRF ditolak dan sesi logout tidak dapat mengakses API. Dashboard menampilkan empat `Rp0` dan dua `0`. Search/filter, paginasi kosong, dialog dan dropdown lulus. Dashboard serta 15 halaman modul termasuk dua POS, riwayat harga, dan laporan dapat dibuka. |
| Responsif dan tema | Chrome desktop 1440×1000, viewport mobile 390×844, `node tests/field-focus-browser.mjs --standalone` | Lulus. Navigasi drawer dan tema gelap persisten. Suite fokus juga lulus di desktop/mobile pada dua tema. Bukti `storage/phase14-1/dashboard-kosong.png` dan `dashboard-kosong-mobile.png`. |
| Uji yang menulis data | `php tests/database.php`, `php tests/phase13-2-restore.php`, `node tests/authentication.mjs` di skema sementara | Lulus. Drill melaporkan `source_cleanup_verified: true` dan `restore_target_removed: true`. Skema uji sumber dihapus dalam blok pembersihan, daftar skema kembali ke baseline, dan 16 checksum operasional identik. |
| Lint | `php -l tests/phase13-2-restore.php`, `node --check tests/field-focus-browser.mjs`, `git diff --check` | Lulus. |

File vhost manual memakai pola Laragon tanpa prefiks `auto.` dan sudah dibaca ulang setelah reload Apache. Restart penuh Laragon atau Windows belum dijalankan. UAT bengkel, printer/scanner/perangkat fisik, pembaca layar, D10, dan regresi rilis v1.0.0 tetap terbuka. [Checklist lokal](RELEASE-READINESS-PHASE-14.md) · [Dokumentasi vhost Laragon](https://laragon.org/docs/pretty-urls)
