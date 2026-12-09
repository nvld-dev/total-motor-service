# Total Motor Service 2

Sistem informasi manajemen internal untuk Kerja Praktik di Bengkel Mobil Total Motor Service 2. PRD v1.1 dan spesifikasi desain menjadi acuan pengembangan. Phase 01 menyediakan fondasi aplikasi dan halaman penyiapan untuk memeriksa runtime.

## Menjalankan di Laragon

1. Gunakan workspace `C:\laragon\www\total-motor-service-2`. Jalankan Apache dan MySQL 8.0.30 dari Laragon. Gunakan PHP 8.3.37 NTS.
2. Jalankan pemeriksaan dengan executable PHP yang ditetapkan. PATH terminal pada saat audit masih mengarah ke PHP 8.1.

   ```powershell
   Set-Location 'C:\laragon\www\total-motor-service-2'
   $tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
   & $tmsPhp -v
   & $tmsPhp tests/environment.php
   ```

3. Buka `http://total-motor-service-2.test/`. Vhost Laragon yang terpasang saat Phase 01 sudah memakai `public/`. Halaman penyiapan seharusnya tampil dengan stylesheet diagnostik.

`APP_ENV` bersifat opsional. Jika dibutuhkan, salin `.env.example` ke `.env` dari root dan pilih `local`, `test`, atau `production`. Gunakan sintaks INI `KEY=value`. Variabel proses `APP_ENV` mengungguli file `.env`, dan nilai default adalah `production`. Zona waktu WIB, bahasa Indonesia, dan mata uang IDR ditetapkan di `config/app.php`. Error ditampilkan secara generik dan metadata error PHP dicatat ke `storage/logs/app.log` setelah bootstrap. Pastikan akun yang menjalankan PHP dapat menulis ke `storage/logs/`.

Untuk pengembangan lokal saat Apache berhenti, jalankan server bawaan PHP dari root proyek, lalu buka `http://127.0.0.1:8000/`.

```powershell
& $tmsPhp -S 127.0.0.1:8000 -t public
```

## Aset frontend dan UI Component Showcase

Jalankan dari root proyek. Versi yang diuji adalah Node.js 24.18.0 dan npm 12.0.2.

```powershell
node --version
npm.cmd --version
npm.cmd ci
npm.cmd run dev
# Hentikan watcher dengan Ctrl+C, lalu jalankan build yang akan disimpan.
npm.cmd run build
npm.cmd run check:js
```

Build memakai Tailwind CSS dan CLI 4.3.2, Fontsource Poppins 5.3.1, serta Lucide Static 1.89.0. Versi dipatok di `package.json` dan `package-lock.json`. Sumber token dan style berada di `frontend/app.css`. `frontend/build-assets.mjs` menyalin empat bobot Poppins Latin, merakit sprite ikon dan favicon dari Lucide, serta menyalin lisensi dari paket sumber. Untuk menambah ikon, masukkan nama filenya ke daftar ikon build, lalu render dengan `View::icon()`.

Simpan hasil `npm.cmd run build` di Git bersama perubahan sumber. PHP dapat menyajikan CSS, font, ikon, dan ES modules langsung dari `public/assets/`. `node_modules`, sumber build, dan konfigurasi npm berada di luar DocumentRoot. [Tailwind CLI](https://tailwindcss.com/docs/installation/tailwind-cli) · [Fontsource Poppins](https://fontsource.org/fonts/poppins/use)

Atur `APP_ENV=local` di `.env` untuk membuka [UI Component Showcase](http://total-motor-service-2.test/dev/ui). Rute ini hanya tersedia pada mode `local` dan memakai data dummy. Jika memakai server PHP bawaan dari instruksi di atas, buka `http://127.0.0.1:8000/dev/ui`.

| Bagian | Penggunaan |
|---|---|
| `app/Views/layouts/` | Controller merender `layouts/base` melalui `App\Helpers\View::render()`. Berikan judul, judul ringkas opsional, aplikasi, konfigurasi navigasi, menu aktif, URL modul yang tersedia, template halaman, dan data halaman. |
| `app/Views/partials/` | Shell memuat wordmark, sidebar, topbar, navigasi bawah, drawer, placeholder modul, dan flash. Susunan menu bersumber dari `config/navigation.php`. |
| `app/Views/components/` | Gunakan `button`, `field`, dan `choice` untuk input dan aksi. Gunakan `kpi`, `table`, `record-card`, `badge`, `filter-bar`, dan `pagination` untuk data. |
| `app/Views/components/` | Gunakan `data-state`, `alert`, `dialog`, `confirmation`, `dropdown`, `tooltip`, dan `toast-region` untuk kondisi dan umpan balik. |
| `public/assets/js/` | `preferences.js` menetapkan tema sebelum CSS dimuat. `app.js` menyambungkan toast dan tooltip, `overlays.js` menangani dialog/drawer/dropdown, dan `showcase.js` berisi perilaku demo. |

Ikuti contoh di `app/Views/pages/showcase.php` untuk bentuk data komponen. Escape nilai yang dirender dengan `View::e()`. Isi `body` dialog dengan markup yang dibentuk template PHP dan escape nilai dinamis sebelum memasukkannya. Hubungkan tombol ke dialog melalui `data-open-dialog` berisi ID dialog. Untuk toast, gunakan `data-toast` dengan nilai `success` atau `error` dan isi `data-message`. Komponen tabel, filter, dan paginasi menerima data dari modul pemanggil. Filter dan paginasi klien di showcase bekerja pada fixture.

## Database lokal dan pengujian

Salin `.env.example` ke `.env` bila konfigurasi lokal belum tersedia. Isi `DB_USER` dan `DB_PASSWORD` untuk skema `total_motor_service_2`. Untuk `APP_ENV=test`, isi `DB_TEST_USER` dan `DB_TEST_PASSWORD` secara terpisah untuk `total_motor_service_2_test`. Masing-masing profil memiliki `HOST`, `PORT`, dan `NAME`. Variabel proses mengungguli `.env`. Gunakan variabel proses bila kredensial memerlukan karakter yang sulit direpresentasikan dengan format INI. Simpan `.env` di root privat proyek.

Jalankan dari root proyek menggunakan akun MySQL yang memiliki visibilitas metadata dan izin membuat skema serta tabel target.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php
& $tmsPhp database/migrate.php --verify

$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php
& $tmsPhp tests/database.php
& $tmsPhp database/migrate.php --verify
Remove-Item Env:APP_ENV
```

`database/migrate.php` membuat skema jika diperlukan, memeriksa semua tabel yang sudah ada, lalu menjalankan DDL untuk tabel yang belum ada. Berkas bernomor di `database/migrations/` berisi `CREATE TABLE` dalam urutan dependensi. Gunakan bentuk kanonik MySQL dari `SHOW CREATE TABLE` dan pisahkan setiap definisi dengan titik koma. Mode `--verify` memeriksa skema tanpa DDL. Jika DDL gagal sebagian, periksa kode MySQL dan tabel yang gagal, selesaikan penyebabnya, lalu jalankan ulang. Jika ada schema drift, bandingkan `SHOW CREATE TABLE` dengan SQL migrasi dan tinjau perbedaannya sebelum mengubah skema yang sudah ada. Eksekusi bersamaan dikoordinasikan lewat advisory lock MySQL.

Untuk membuat administrator awal, tentukan username dan password sendiri di environment proses. Contoh ini menggunakan prompt password tersembunyi pada PowerShell. Seeder tersedia untuk `local` dan `test`, menyimpan hash, dan mempertahankan akun yang username-nya sudah ada.

```powershell
$env:APP_ENV = 'local'
$env:ADMIN_USERNAME = Read-Host 'Username administrator'
$tmsSecurePassword = Read-Host 'Password administrator (12–72 byte)' -AsSecureString
$tmsPasswordBuffer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($tmsSecurePassword)
try {
    $env:ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($tmsPasswordBuffer)
    & $tmsPhp database/seed-admin.php
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($tmsPasswordBuffer)
    $tmsSecurePassword.Dispose()
    Remove-Item Env:ADMIN_PASSWORD, Env:ADMIN_USERNAME, Env:APP_ENV
}
```

Fixture pengujian memakai data dummy yang di-rollback. Gunakan [SQL migrasi](database/migrations/001_baseline.sql) untuk DDL fisik dan [DBML](database/schema.dbml) untuk ERD.

## DocumentRoot dan perlindungan localhost

`localhost` Laragon menggunakan `C:/laragon/www` sebagai DocumentRoot. Tanpa proteksi root proyek, browser dapat meminta folder internal lewat prefiks `/total-motor-service-2/` meskipun vhost khusus sudah benar. Pada port 80, `.htaccess` di root menolak prefiks itu, termasuk `/total-motor-service-2/public/`. Vhost khusus memberi izin hanya untuk `public/`. `.htaccess` di `public/` mematikan listing direktori, SSI dan CGI, serta menolak file berawalan titik.

Contoh vhost untuk instalasi Laragon lain, bila perlu disiapkan dengan persetujuan pengguna. Gunakan satu definisi aktif untuk nama host ini dan verifikasi resolusi lokalnya ke loopback.

```apache
<VirtualHost *:80>
    ServerName total-motor-service-2.test
    DocumentRoot "C:/laragon/www/total-motor-service-2/public"

    <Directory "C:/laragon/www/total-motor-service-2/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Pada default vhost port 80, `AllowOverride All` untuk `C:/laragon/www` membuat aturan penolakan root berlaku. Apache target juga mendengarkan HTTP biasa pada port 443 dengan `AllowOverride None`. Untuk menutup jalur tersebut, aturan berikut telah dipasang di konteks server utama, di luar blok `<VirtualHost>`, dalam `C:\laragon\etc\apache2\sites-enabled\total-motor-service-2-access.conf`. Aturan berlaku pada direktori proyek, sedangkan vhost khusus di atas memiliki grant eksplisit untuk `public/`.

```apache
<Directory "C:/laragon/www/total-motor-service-2">
    Require all denied
</Directory>
```

Jika aturan dipasang ulang dengan persetujuan pengguna, cadangkan konfigurasi Apache terkait, periksa sintaks dengan `httpd.exe -t`, lalu muat ulang Apache. Untuk Apache yang dijalankan sebagai proses Laragon, gunakan kontrol Apache di Laragon bila perintah restart service Windows tidak tersedia. Ulangi uji vhost serta jalur `localhost` pada kedua port.

```powershell
curl.exe --noproxy '*' -I http://total-motor-service-2.test/
curl.exe --noproxy '*' -I http://total-motor-service-2.test/assets/css/setup.css
curl.exe --noproxy '*' -I http://localhost/total-motor-service-2/public/
curl.exe --noproxy '*' -I http://localhost/total-motor-service-2/docs/PRD.md
curl.exe --noproxy '*' -I http://localhost:443/total-motor-service-2/docs/PRD.md
```

Hasil yang diharapkan adalah `200` pada halaman dan CSS vhost khusus serta `403` pada URL dengan prefiks proyek di `localhost`. Gunakan HTTP untuk lingkungan ini. Pemeriksaan HTTPS pada Phase 01 menghasilkan kegagalan handshake karena listener 443 tidak memakai TLS.

## Dokumen proyek

- [PRD](docs/PRD.md) dan [DESIGN](docs/DESIGN.md) memuat kebutuhan, aturan bisnis, serta spesifikasi UI/UX.
- [DATABASE](docs/DATABASE.md) mendokumentasikan skema MySQL aktual, batas constraint, dan desain transaksi lintas tabel.
- [ROADMAP](docs/ROADMAP.md) dan [PROGRESS](docs/PROGRESS.md) memuat urutan phase dan progres aktual.
- [TESTING](docs/TESTING.md) dan [DECISIONS](docs/DECISIONS.md) menyimpan bukti pengujian, kendala, serta keputusan.
- [AGENTS](AGENTS.md) memuat instruksi kerja pengembangan modular.
