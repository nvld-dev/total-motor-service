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

## Rencana pengujian phase berikutnya

Gunakan data dummy, skema uji terisolasi dan fixture yang dapat diulang. Rekam perintah, versi lingkungan, output, status dan kendala untuk setiap skenario.

| Phase | Fokus verifikasi |
|---|---|
| 04 | Login dan logout, timeout dan akses sesi, CSRF, SQL injection, dan output escaping pada alur autentikasi. |
| 05–08 | Validasi master serta histori, stok dan FIFO, jalur servis/retail, konkurensi/rollback, DP dan refund, nota dan cetak 58 mm. |
| 09–12 | Clamp kalender, H-7 dan overdue, pindah pemilik, konfirmasi WhatsApp, laporan historis, rekonsiliasi kas/HPP/piutang, dan sumber angka dashboard. |
| 13–15 | Regresi dan penerimaan PRD U01–U30, restore backup dummy, smoke deployment, validasi identitas resmi, dan kecocokan evidensi laporan KP dengan hasil aktual. |
