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

## Rencana pengujian phase berikutnya

Gunakan data dummy, skema uji terisolasi dan fixture yang dapat diulang. Rekam perintah, versi lingkungan, output, status dan kendala untuk setiap skenario.

| Phase | Fokus verifikasi |
|---|---|
| 02 | Sambungan PDO, eksekusi migrasi pada skema uji, 15 tabel/22 FK, nullability, unique dan CHECK, serta kasus negatif atas constraint. |
| 03–04 | Alur responsive/tema/fokus/aksesibilitas, login dan logout, timeout/akses sesi, CSRF, SQL injection dan output escaping. |
| 05–08 | Validasi master serta histori, stok dan FIFO, jalur servis/retail, konkurensi/rollback, DP dan refund, nota dan cetak 58 mm. |
| 09–12 | Clamp kalender, H-7 dan overdue, pindah pemilik, konfirmasi WhatsApp, laporan historis, rekonsiliasi kas/HPP/piutang, dan sumber angka dashboard. |
| 13–15 | Regresi dan penerimaan PRD U01–U30, restore backup dummy, smoke deployment, validasi identitas resmi, dan kecocokan evidensi laporan KP dengan hasil aktual. |
