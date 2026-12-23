# Total Motor Service 2

Sistem informasi manajemen internal Bengkel Mobil Total Motor Service 2. Administrator memakai aplikasi ini untuk mengelola kegiatan bengkel dan memantau hasilnya. Antarmuka menggunakan bahasa Indonesia, waktu WIB dan rupiah.

- Data pelanggan, kendaraan, jasa servis dan suku cadang.
- Persediaan, FIFO, penyesuaian harga dan riwayatnya.
- POS servis dan retail, pembayaran bertahap, pembatalan, retur, refund dan nota 58 mm.
- Riwayat dan jadwal servis, serta pengingat WhatsApp melalui Click to Chat dan konfirmasi manual.
- Pengeluaran, laporan keuangan dan ringkasan operasional di Dashboard.

## Persyaratan

- Windows dan Laragon dengan Apache, PHP **8.3** (PDO MySQL dan `mbstring`), serta MySQL **8** dengan InnoDB dan `utf8mb4`.
- Chrome untuk penggunaan dan cetak nota. VS Code dan Git untuk pemeliharaan sumber.
- Node.js 24 dan npm untuk membangun aset. Aplikasi memakai PHP Native, HTML, Tailwind CSS, JavaScript dengan Fetch API, Chart.js, Lucide dan Poppins.

## Instalasi dan menjalankan di Laragon

1. Tempatkan proyek di `C:\laragon\www\total-motor-service-2`. Jalankan Apache dan MySQL dari Laragon.
2. Untuk instalasi baru, salin `.env.example` ke `.env`. Isi `DB_USER`, `DB_PASSWORD` dan parameter koneksi MySQL dengan nilai lokal. Gunakan `APP_ENV=local` serta `DB_NAME=total_motor_service_2`. Simpan `.env` di root privat proyek.
3. Untuk instalasi baru, jalankan migrasi dari root proyek. Untuk memeriksa instalasi yang sudah ada, jalankan `--verify`. Gunakan PHP 8.3 secara eksplisit bila PATH Laragon menunjuk versi lain.

   ```powershell
   $tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
   & $tmsPhp -v
   & $tmsPhp database/migrate.php
   & $tmsPhp database/migrate.php --verify
   ```

4. Pada instalasi baru, buat administrator awal. Pada instalasi bengkel yang sudah aktif, gunakan akun yang tersedia. [Prosedur seeder](#membuat-administrator-awal)
5. Buka [aplikasi lokal](http://total-motor-service-2.localhost/) dan masuk. Apache menyajikan aset langsung dari `public/assets/`.

### DocumentRoot dan perlindungan localhost

Pada komputer yang telah disiapkan, gunakan vhost yang ada. Untuk pemasangan baru, simpan definisi khusus proyek di `C:\laragon\etc\apache2\sites-enabled\total-motor-service-2.test.conf` dengan satu `ServerName` aktif. Persetujuan diperlukan untuk perubahan konfigurasi Apache.

```apache
<VirtualHost *:80>
    ServerName total-motor-service-2.localhost
    DocumentRoot "C:/laragon/www/total-motor-service-2/public"

    <Directory "C:/laragon/www/total-motor-service-2/public">
        AllowOverride All
        Require ip 127.0.0.0/8 ::1
    </Directory>
</VirtualHost>
```

Host default Laragon memakai DocumentRoot bersama. Pada instalasi yang sudah diverifikasi, `total-motor-service-2-access.conf` menolak akses ke direktori proyek di konteks server utama, dan blok vhost khusus memberi izin hanya pada `public/`. Pertahankan pengaturan ini, termasuk pada listener HTTP 443 jika tersedia. Jalankan `httpd.exe -t` sebelum memuat ulang Apache. Pastikan `/login` pada vhost aplikasi merespons 200, sedangkan `http://localhost/total-motor-service-2/public/` dan akses langsung ke `.env`, `app/`, `storage/`, atau `tests/` ditolak.

### Membuat administrator awal

Seeder menambahkan akun aktif melalui hash password dan mempertahankan akun dengan username yang sudah ada. Gunakan username 1–50 karakter Latin, angka, titik, garis bawah atau tanda hubung, dan password 12–72 byte.

```powershell
$env:ADMIN_NAME = Read-Host 'Nama administrator'
$env:ADMIN_USERNAME = Read-Host 'Username administrator'
$tmsPassword = Read-Host 'Password administrator' -AsSecureString
$tmsPasswordBuffer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($tmsPassword)
try {
    $env:ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($tmsPasswordBuffer)
    & $tmsPhp database/seed-admin.php
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($tmsPasswordBuffer)
    $tmsPassword.Dispose()
    Remove-Item Env:ADMIN_NAME, Env:ADMIN_USERNAME, Env:ADMIN_PASSWORD
}
```

## Struktur proyek

| Folder | Isi |
|---|---|
| `public/` | DocumentRoot, front controller, aset browser dan hasil build |
| `routes/` | Definisi rute dan metode HTTP |
| `app/` | Controller, middleware, service, repository PDO, model, helper dan template PHP |
| `config/` | Pengaturan aplikasi, database, sesi dan navigasi |
| `database/` | Migration 001–004, DBML, seeder dan audit CLI |
| `frontend/` | Sumber Tailwind dan skrip build aset |
| `storage/` | Sesi privat, log dan keluaran tes lokal |
| `tests/` dan `docs/` | Runner, fixture dummy, spesifikasi dan panduan pengujian |

## Build frontend

Jalankan setelah mengubah sumber frontend. Aktifkan `npm.cmd run dev` bila perlu membangun ulang CSS saat mengedit. Simpan hasil build yang berubah bersama sumber. Aset operasional disajikan Apache saat watcher berhenti.

```powershell
npm.cmd ci
npm.cmd run build
npm.cmd run check:js
```

## Backup dan pemeliharaan

- Simpan dump MySQL di luar proyek dan DocumentRoot, misalnya di direktori privat `%LOCALAPPDATA%\TMS2-Archive` dengan izin NTFS terbatas. Gunakan `mysqldump --single-transaction --quick --hex-blob` untuk skema InnoDB. Masukkan password melalui prompt klien dan gunakan `--result-file` agar dump tersimpan langsung dari klien. Catat waktu WIB, ukuran dan SHA-256.
- Verifikasi backup melalui impor ke skema baru yang terisolasi dan bandingkan definisi serta jumlah baris sebelum menghapus skema verifikasi. Gunakan koordinasi dengan administrator sebelum mengembalikan backup ke database bengkel.
- Gunakan `database/migrate.php --verify` untuk memeriksa skema. Gunakan `database/audit-inventory.php` dan `database/audit-transactions.php` untuk audit baca-saja. Periksa `storage/logs/app.log` untuk metadata kesalahan. Simpan kredensial, dump, log dan data pelanggan di luar Git.
- Jalankan fixture dengan `APP_ENV=test` dan skema sementara `total_motor_service_2_test`. [Prosedur pengujian terisolasi](docs/TESTING.md#menjalankan-uji-dengan-skema-sementara)

## Dokumentasi

[Aturan bisnis](docs/PRD.md) · [Desain](docs/DESIGN.md) · [Skema dan ERD](docs/DATABASE.md) · [Keputusan](docs/DECISIONS.md) · [Progres](docs/PROGRESS.md) · [Pengujian](docs/TESTING.md) · [Checklist kesiapan](docs/RELEASE-READINESS-PHASE-14.md)
