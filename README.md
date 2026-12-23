# Total Motor Service 2

Sistem informasi manajemen internal untuk Kerja Praktik di Bengkel Mobil Total Motor Service 2. PRD v1.3 dan spesifikasi desain menjadi acuan pengembangan. Administrator dapat mengelola data master, persediaan, harga, transaksi servis, penjualan retail, dan pembayaran bertahap.

Target operasionalnya adalah Laragon pada komputer bengkel dengan URL `http://total-motor-service-2.localhost` dan database `total_motor_service_2`. Phase 14 menyiapkan rilis lokal. Hosting, VPS, cloud dan domain publik berada di luar cakupan.

## Menjalankan di Laragon

1. Gunakan workspace `C:\laragon\www\total-motor-service-2`. Jalankan Apache dan MySQL 8.0.30 dari Laragon. Gunakan PHP 8.3.37 NTS dengan ekstensi PDO MySQL dan `mbstring`.
2. Jalankan pemeriksaan dengan executable PHP yang ditetapkan. PATH terminal pada saat audit masih mengarah ke PHP 8.1.

   ```powershell
   Set-Location 'C:\laragon\www\total-motor-service-2'
   $tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
   & $tmsPhp -v
   & $tmsPhp tests/environment.php
   ```

3. Atur `APP_ENV=local` dan koneksi database di `.env`. Gunakan prosedur di bawah untuk instalasi baru. Pada instalasi Phase 14.1, database dan akun administrator yang dipertahankan sudah tersedia. Buka `http://total-motor-service-2.localhost/`. Vhost Laragon memakai `public/` dan halaman root mengarahkan pengunjung ke `/login` atau administrator aktif ke `/dashboard`.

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

Atur `APP_ENV=local` di `.env` untuk membuka [UI Component Showcase](http://total-motor-service-2.localhost/dev/ui). Rute ini hanya tersedia pada mode `local` dan memakai data dummy. Jika memakai server PHP bawaan dari instruksi di atas, buka `http://127.0.0.1:8000/dev/ui`.

| Bagian | Penggunaan |
|---|---|
| `app/Views/layouts/` | Controller merender `layouts/base` melalui `App\Helpers\View::render()`. Berikan judul, judul ringkas opsional, aplikasi, konfigurasi navigasi, menu aktif, URL modul yang tersedia, template halaman, dan data halaman. |
| `app/Views/partials/` | Shell memuat wordmark, sidebar, topbar, navigasi bawah, drawer, placeholder modul, dan flash. Susunan menu bersumber dari `config/navigation.php`. |
| `app/Views/components/` | Gunakan `button`, `field`, dan `choice` untuk input dan aksi. Gunakan `kpi`, `table`, `record-card`, `badge`, `filter-bar`, dan `pagination` untuk data. |
| `app/Views/components/` | Gunakan `data-state`, `alert`, `dialog`, `confirmation`, `dropdown`, `tooltip`, dan `toast-region` untuk kondisi dan umpan balik. |
| `public/assets/js/` | `preferences.js` menetapkan tema sebelum CSS dimuat. `app.js` menyambungkan toast dan tooltip, `overlays.js` menangani dialog/drawer/dropdown, `login.js` menangani formulir login, dan `showcase.js` berisi perilaku demo. |

Ikuti contoh di `app/Views/pages/showcase.php` untuk bentuk data komponen. Escape nilai yang dirender dengan `View::e()`. Isi `body` dialog dengan markup yang dibentuk template PHP dan escape nilai dinamis sebelum memasukkannya. Hubungkan tombol ke dialog melalui `data-open-dialog` berisi ID dialog. Untuk toast, gunakan `data-toast` dengan nilai `success` atau `error` dan isi `data-message`. Komponen tabel, filter, dan paginasi menerima data dari modul pemanggil. Filter dan paginasi klien di showcase bekerja pada fixture.

## Database lokal dan pengujian

Salin `.env.example` ke `.env` bila konfigurasi lokal belum tersedia. Isi `DB_USER` dan `DB_PASSWORD` untuk skema `total_motor_service_2`. Profil `APP_ENV=test` memakai `DB_TEST_*` dan nama khusus `total_motor_service_2_test` untuk skema yang dibuat selama satu rangkaian uji. Masing-masing profil memiliki `HOST`, `PORT`, dan `NAME`. Variabel proses mengungguli `.env`. Gunakan variabel proses bila kredensial memerlukan karakter yang sulit direpresentasikan dengan format INI. Simpan `.env` di root privat proyek.

Jalankan dari root proyek menggunakan akun MySQL yang memiliki visibilitas metadata dan izin membuat skema serta tabel target.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
$env:APP_ENV = 'local'
& $tmsPhp database/migrate.php
& $tmsPhp database/migrate.php --verify
Remove-Item Env:APP_ENV
```

`database/migrate.php` memeriksa semua tabel yang sudah ada, lalu menjalankan DDL tertunda sesuai urutan berkas migrasi. Migration 001 membuat 15 tabel bisnis. Migration 002 menambah `idempotency_keys` dan menyesuaikan CHECK untuk retail anonim Proses. Migration 003 mengizinkan status Sebagian pada retail anonim Proses. Migration 004 mengizinkan retail anonim dibatalkan saat Belum Bayar atau Sebagian. Runner menerima `CREATE TABLE` dalam urutan dependensi dan penggantian CHECK yang hasilnya dapat dicocokkan lewat `SHOW CREATE TABLE`. Mode `--verify` mensyaratkan skema akhir dan hanya membaca metadata. Jalankan ulang jika DDL berhenti sebagian setelah penyebabnya ditangani. Schema drift menghentikan migrasi sebelum DDL lanjutan. Advisory lock MySQL mengoordinasikan eksekusi bersamaan. [Kamus skema dan jumlah aktual](docs/DATABASE.md)

### Menjalankan uji dengan skema sementara

Contoh berikut memakai MySQL Laragon di `127.0.0.1:3306`. Cocokkan `DB_TEST_HOST` dan `DB_TEST_PORT` dengan klien MySQL. Isi `DB_TEST_USER` dan `DB_TEST_PASSWORD` untuk akun uji yang berwenang membuat dan menghapus skema sementara. Jalankan runner penulisan secara serial di dalam blok `try`. Jika `CREATE DATABASE` gagal, perintah berhenti sebelum memasuki blok yang menghapus skema.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
$tmsMysql = 'C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe'
$tmsDbUser = Read-Host 'Akun MySQL untuk skema uji'
$tmsClient = @('--protocol=TCP', '--host=127.0.0.1', '--port=3306', "--user=$tmsDbUser", '--password')
& $tmsMysql @tmsClient --execute='CREATE DATABASE total_motor_service_2_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci'
if ($LASTEXITCODE -ne 0) { throw 'Skema uji baru gagal dibuat.' }

try {
    $env:APP_ENV = 'test'
    & $tmsPhp database/migrate.php
    if ($LASTEXITCODE -ne 0) { throw 'Migrasi skema uji gagal.' }
    & $tmsPhp tests/database.php
    if ($LASTEXITCODE -ne 0) { throw 'Pengujian database gagal.' }
    # Jalankan runner uji lain yang diperlukan di sini.
} finally {
    Remove-Item Env:APP_ENV -ErrorAction SilentlyContinue
    & $tmsMysql @tmsClient --execute='DROP DATABASE total_motor_service_2_test'
    if ($LASTEXITCODE -ne 0) { throw 'Pembersihan skema uji gagal.' }
}
```

Simpan dump dan manifest pemulihan di arsip privat di luar workspace dan DocumentRoot. Catat SHA-256, ukuran, timestamp WIB dan jumlah baris. Verifikasi impor ke skema baru yang terisolasi dan hapus skema hasil verifikasi setelah pemeriksaan. Bukti Phase 14.1 menggunakan arsip profil Windows yang dibatasi izin NTFS. [Bukti backup dan restore](docs/TESTING.md#phase-141--database-cleanup--local-url-configuration)

### Membuat administrator awal

Dari root workspace, tentukan nama, username, dan password melalui prompt lokal. Username menerima 1–50 huruf Latin, angka, titik, garis bawah, atau tanda hubung. Nama memakai 1–100 karakter dan password baru memakai 12–72 byte. Seeder tersedia untuk `local` dan `test`. Seeder membuat akun aktif dengan hash password dan mempertahankan akun yang username-nya sudah ada. Pemanggil yang tidak memberikan `ADMIN_NAME` tetap memakai nama `Administrator`. PowerShell menghapus variabel proses setelah seeder selesai.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
$tmsName = Read-Host 'Nama administrator'
$tmsUsername = Read-Host 'Username administrator'
$tmsSecurePassword = Read-Host 'Password administrator (12–72 byte)' -AsSecureString
$tmsPasswordBuffer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($tmsSecurePassword)
try {
    $env:APP_ENV = 'local'
    $env:ADMIN_NAME = $tmsName
    $env:ADMIN_USERNAME = $tmsUsername
    $env:ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($tmsPasswordBuffer)
    & $tmsPhp database/seed-admin.php
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($tmsPasswordBuffer)
    $tmsSecurePassword.Dispose()
    Remove-Item Env:ADMIN_PASSWORD, Env:ADMIN_USERNAME, Env:ADMIN_NAME, Env:APP_ENV -ErrorAction SilentlyContinue
}
```

Fixture regresi database di-rollback. Pengujian HTTP autentikasi membuat akun dummy unik yang dibersihkan setelah pengujian. DDL dan ERD tersedia dalam [SQL migrasi](database/migrations/001_baseline.sql) dan [DBML](database/schema.dbml).

## Autentikasi administrator

- `GET /login` menampilkan formulir untuk pengunjung. `POST /login` memeriksa CSRF, validasi input, batas percobaan, status akun dan hash password. Jika lolos, ID sesi dan token CSRF diperbarui lalu browser diarahkan ke `/dashboard`. Kesalahan kredensial memakai pesan yang sama untuk username yang tidak dikenal, password salah, dan akun nonaktif.
- `GET /dashboard` memeriksa sesi dan status akun melalui tabel `users`. Shell menggunakan nama administrator dari database dan memuat ringkasan Dashboard melalui `GET /api/dashboard`.
- Tombol **Keluar** pada sidebar, drawer dan dropdown akun meminta konfirmasi lalu mengirim `POST /logout`. Server memeriksa token CSRF, menghapus sesi dan cookie, lalu mengarahkan browser ke `/login`.
- `routes/web.php` mendefinisikan metode HTTP dan akses. Akses bawaan rute baru adalah sesi aktif. Tentukan `access => 'guest'` untuk rute tamu. Router memeriksa CSRF pada metode mutasi. `/dev/ui` adalah rute publik khusus `APP_ENV=local` yang merender fixture demo tanpa mengakses database pengguna.

`AuthController` menangani formulir dan redirect, `AuthService` memverifikasi kredensial melalui prepared statement `UserRepository`, dan middleware memeriksa sesi serta CSRF. Halaman sensitif memakai `Cache-Control: no-store`. Hanya tema dan kondisi sidebar disimpan sebagai preferensi di browser.

### Konfigurasi sesi dan percobaan login

Nilai awal dari `config/auth.php` dapat dioverride melalui environment proses atau `.env`. Durasi memakai detik.

| Variabel | Default | Perilaku |
|---|---:|---|
| `AUTH_IDLE_TIMEOUT` | 1800 | Sesi habis setelah 30 menit tanpa aktivitas pada rute yang memeriksa sesi. |
| `AUTH_ABSOLUTE_LIFETIME` | 43200 | Sesi habis setelah 12 jam sejak login, termasuk saat terus aktif. |
| `AUTH_RATE_LIMIT` | 5 | Batas kegagalan untuk pasangan username dan alamat sumber dalam satu jendela. |
| `AUTH_RATE_SOURCE_LIMIT` | 30 | Batas kegagalan dari alamat yang sama di seluruh username dalam satu jendela. |
| `AUTH_RATE_WINDOW` | 900 | Jendela 15 menit dimulai pada kegagalan pertama. Saat batas tercapai, server membalas 429 dengan `Retry-After`. |

Sesi file PHP memakai strict mode, cookie-only, HttpOnly dan SameSite=Lax. Cookie menggunakan Secure ketika web server melaporkan HTTPS. Mode `production` menolak akses aplikasi lewat HTTP. Jika produksi memakai reverse proxy, web server harus meneruskan status TLS yang telah diverifikasi melalui parameter server `HTTPS`. Pembatas hanya membaca `REMOTE_ADDR`. Pada proxy bersama, batas per alamat dapat berlaku untuk beberapa pengguna sampai trusted proxy dikonfigurasi.

Sesi dan pembatas ditulis di `storage/auth/<environment>/`. Beri izin baca dan tulis kepada akun layanan PHP dan batasi akses akun lain melalui izin filesystem. Pembatas memakai penguncian file dan penggantian atomik pada satu host. Entri yang kedaluwarsa dipangkas saat kelompok penyimpanannya dipakai kembali. Deployment multi-server memerlukan penyimpanan sesi dan pembatas terkoordinasi yang harus divalidasi sebelum digunakan.

### CSRF untuk form dan Fetch

Gunakan token dari `Csrf::token()` sebagai field tersembunyi `_csrf`. Shell internal juga menyediakan token melalui `meta[name="csrf-token"]`. Kirim token di header `X-CSRF-Token` untuk Fetch pada origin yang sama dan minta respons JSON melalui header `Accept`. Ganti URL contoh dengan rute mutasi modul saat tersedia.

```js
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const response = await fetch('/rute-mutasi', {
    method: 'POST',
    headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrf,
    },
    body: JSON.stringify(data),
});
```

Jika sesi berakhir, rute internal mengarahkan permintaan HTML ke login dan memberi 401 pada permintaan JSON. CSRF yang gagal menghasilkan 403. Muat ulang form untuk mendapatkan token sesi yang berlaku.

### Pengujian autentikasi

Jalankan `node tests/authentication.mjs` dari root setelah skema test termigrasi. Runner membuka server PHP loopback terisolasi dan menggunakan `DB_TEST_*`. Tambahkan `--browser` untuk menjalankan Chrome dengan Playwright Core. Runner memakai instalasi dari `storage/ui-testing/node_modules` atau path `TMS_PLAYWRIGHT_PATH` ke `playwright-core/index.mjs`. Atur `TMS_CHROME_PATH` atau `TMS_PHP` jika lokasi executable berbeda. Bukti hasil serta langkah review manual ada di [TESTING](docs/TESTING.md#phase-04--authentication--security).

## Data Pelanggan

Buka [Data Pelanggan](http://total-motor-service-2.localhost/pelanggan) setelah login. Di desktop pilih **Pelanggan** pada sidebar. Di tablet dan ponsel pilih **Menu**, lalu **Pelanggan**. Ringkasan mencakup semua pelanggan. Daftar menampilkan 10 hasil per halaman dan mendukung pencarian nama atau WhatsApp, filter status, serta Reset Filter.

| Metode dan rute | Kegunaan |
|---|---|
| `GET /pelanggan` | Membuka daftar dan ringkasan. |
| `POST /pelanggan/cari` | Menjalankan pencarian, filter dan paginasi di server. Kata kunci dikirim dalam badan permintaan. |
| `POST /pelanggan` | Menambah pelanggan aktif. |
| `GET /pelanggan/rekaman?id=…` | Membaca data pelanggan, kendaraan terkait dan ringkasan riwayat. |
| `PATCH /pelanggan/rekaman?id=…` | Mengedit nama, WhatsApp, dan alamat. |
| `PATCH /pelanggan/status?id=…` | Menetapkan status Aktif atau Nonaktif. |
| `DELETE /pelanggan/rekaman?id=…` | Menghapus pelanggan secara permanen dengan konfirmasi dan pemeriksaan referensi. |

Nama dan nomor WhatsApp wajib. Nomor seluler Indonesia dengan awalan 08, 62 atau +62 disimpan sebagai digit berawalan 62. Alamat boleh kosong dan dua pelanggan boleh memakai nomor yang sama. Pelanggan dengan kendaraan atau referensi transaksi dapat dinonaktifkan untuk mempertahankan riwayat.

Jalankan `node tests/authentication.mjs --customers --browser` untuk pengujian HTTP dan Chrome dengan skema `total_motor_service_2_test` yang sudah dimigrasi dan tabel pelanggan uji kosong. Gunakan konfigurasi browser yang sama dengan pengujian autentikasi. [Hasil uji dan langkah review](docs/TESTING.md#phase-051--data-pelanggan)

## Data Kendaraan

Masuk sebagai administrator lalu buka [Data Kendaraan](http://total-motor-service-2.localhost/kendaraan). Pilih **Kendaraan** dari sidebar desktop atau dari **Menu** pada tablet dan ponsel. Daftar menampilkan 10 kendaraan per halaman dan dapat dicari berdasarkan nomor polisi, merek, model, atau pemilik. Ringkasan menghitung status kendaraan sendiri. Kelayakan transaksi baru kelak juga mensyaratkan status pemilik aktif.

| Rute | Fungsi |
|---|---|
| `GET /kendaraan` | Membuka daftar dan ringkasan global. |
| `POST /kendaraan/cari` | Mencari, memfilter, dan mengambil halaman hasil dari server. |
| `POST /kendaraan/pemilik` | Mencari pelanggan aktif berdasarkan nama atau WhatsApp. |
| `POST /kendaraan` | Menambah kendaraan aktif untuk pelanggan aktif. |
| `GET /kendaraan/rekaman?id=…` | Membaca kendaraan, pemilik saat ini, ringkasan transaksi, dan jadwal servis aktif. |
| `PATCH /kendaraan/rekaman?id=…` | Mengedit nomor polisi, merek, model, dan tahun. |
| `PATCH /kendaraan/pindah-pemilik?id=…` | Memindahkan kendaraan ke pelanggan aktif lain dan menonaktifkan jadwal aktif lama secara atomik. |
| `PATCH /kendaraan/status?id=…` | Menetapkan status Aktif atau Nonaktif. |
| `DELETE /kendaraan/rekaman?id=…` | Menghapus kendaraan tanpa referensi transaksi setelah konfirmasi. |

Nomor polisi disimpan dalam huruf kapital dengan spasi yang rapi. Pola umum seperti BM1234XX ditampilkan sebagai BM 1234 XX. Format khusus mempertahankan pemisahnya. Pencarian dan validasi duplikat memakai bentuk pembanding tanpa spasi. Merek dan model wajib. Tahun opsional dan menerima empat digit mulai 1901 sampai satu tahun setelah tahun berjalan di WIB, dengan batas MySQL 2155. Data transaksi dan pengingat historis mengikuti transaksi asal setelah perpindahan pemilik.

Jalankan `& $tmsPhp database/audit-license-plates.php --dry-run` untuk memeriksa format kendaraan lama. Audit membaca satu snapshot database dan melaporkan jumlah serta ID kendaraan yang perlu ditinjau, termasuk konflik duplikat. Perintah ini hanya membaca data. Penyimpanan melalui formulir edit menerapkan format pada kendaraan yang dipilih.

Gunakan `node tests/authentication.mjs --vehicles --browser` untuk verifikasi dengan Chrome dan skema `total_motor_service_2_test` yang telah dimigrasi. Runner memerlukan tabel pelanggan dan kendaraan uji kosong. Pengaturan browser sama dengan runner autentikasi. [Hasil uji dan langkah review](docs/TESTING.md#phase-052--data-kendaraan)

## Data Suku Cadang

Masuk sebagai administrator lalu buka [Data Suku Cadang](http://total-motor-service-2.localhost/suku-cadang). Pilih **Suku Cadang** dari sidebar desktop atau dari **Menu** pada tablet dan ponsel. Daftar menampilkan 10 hasil per halaman dengan pencarian kode atau nama, filter kategori, kondisi stok dan status, serta Reset Filter. Total menghitung semua SKU. Ketiga kartu kondisi stok hanya menghitung SKU aktif.

| Rute | Fungsi |
|---|---|
| `GET /suku-cadang` | Membuka daftar dan ringkasan global. |
| `POST /suku-cadang/cari` | Mencari, memfilter dan mengambil halaman hasil dari server. |
| `POST /suku-cadang` | Membuat master aktif dengan harga jual awal dan stok nol. |
| `GET /suku-cadang/rekaman?id=…` | Membaca detail dan ringkasan riwayat yang tersedia. |
| `PATCH /suku-cadang/rekaman?id=…` | Mengedit kode, nama, kategori dan satuan yang masih dapat diubah. |
| `PATCH /suku-cadang/status?id=…` | Menetapkan status Aktif atau Nonaktif. |
| `DELETE /suku-cadang/rekaman?id=…` | Menghapus master bersaldo nol tanpa riwayat setelah konfirmasi. |

Kode dipangkas di kedua ujung dan disimpan dalam huruf kapital. Kode, nama, satuan, dan harga jual awal wajib. Kategori boleh kosong. Harga jual awal diisi dalam rupiah utuh. Detail menampilkan harga beli aktual setelah ada penerimaan stok tercatat. Penonaktifan mempertahankan saldo dan riwayat. Gunakan Persediaan untuk mencatat mutasi stok dan Pengelolaan Harga untuk memperbarui harga jual.

Jalankan `node tests/authentication.mjs --spareparts --browser` dengan konfigurasi Chrome yang sama seperti runner autentikasi. Runner membutuhkan `total_motor_service_2_test` yang telah dimigrasi dan tabel suku cadang serta riwayat terkait yang kosong. [Hasil uji dan langkah review](docs/TESTING.md#phase-053--data-suku-cadang)

### Data Jasa Servis

Buka **Data Master → Jasa Servis** setelah masuk sebagai administrator. Daftar, ringkasan, pencarian nama, filter status, dan paginasi memakai data MySQL. Desktop dan tablet memakai tabel ringkas. Ponsel memakai kartu. Detail menampilkan tarif, status, dan jumlah transaksi yang merujuk ke jasa.

| Metode | Rute | Aksi |
|---|---|---|
| GET, HEAD | `/jasa-servis` | Daftar dan ringkasan |
| POST | `/jasa-servis/cari` | Cari nama, filter status, dan paginasi 10 hasil |
| POST | `/jasa-servis` | Tambah jasa aktif |
| GET, HEAD, PATCH, DELETE | `/jasa-servis/rekaman?id=…` | Detail, edit, atau hapus permanen dengan konfirmasi |
| PATCH | `/jasa-servis/status?id=…` | Ubah status |

Semua rute memerlukan sesi administrator. Pencarian POST dan perubahan data memerlukan CSRF. Kelola nama dan harga berlaku melalui dialog Edit. Tarif baru dibulatkan half-up ke rupiah utuh dan berlaku untuk transaksi baru. Transaksi lama mempertahankan snapshot nama dan tarif. Jasa yang sudah dirujuk transaksi dapat dinonaktifkan.

Jalankan `node tests/authentication.mjs --service-items --browser` dengan skema `total_motor_service_2_test` yang telah dimigrasi dan tabel `jasa` kosong. Gunakan konfigurasi browser yang sama dengan pengujian autentikasi. [Hasil uji dan langkah review](docs/TESTING.md#phase-054--data-jasa-servis)

### Persediaan

Buka **Operasional → Persediaan** setelah masuk sebagai administrator. Ringkasan global menghitung seluruh SKU, unit tersisa, nilai sisa batch dan jumlah SKU aktif bersaldo 0–5. Nilai persediaan menjumlahkan sisa unit × modal per batch, termasuk SKU nonaktif. Daftar mutasi dan batch memakai pencarian kode/nama, filter sumber dan tanggal, reset, serta paginasi 10 hasil. Daftar mutasi juga menyediakan filter jenis. Detail mutasi dan batch dapat dibuka dari menu Aksi.

| Metode | Rute | Aksi |
|---|---|---|
| GET, HEAD | `/persediaan` | Ringkasan dan daftar mutasi. Gunakan `?tab=batch` untuk daftar batch. |
| POST | `/persediaan/cari`, `/persediaan/batch/cari` | Cari, filter dan ambil halaman hasil. |
| GET, HEAD | `/persediaan/mutasi?id=…`, `/persediaan/batch?id=…` | Baca detail dan buka catatan terkait. |
| POST | `/persediaan/suku-cadang`, `/persediaan/formulir` | Cari SKU aktif dan minta kunci penerimaan untuk sesi saat ini. |
| POST | `/persediaan` | Simpan stok masuk. Semua POST memakai CSRF. |
| POST | `/persediaan/keluar/suku-cadang`, `/persediaan/keluar/formulir` | Cari SKU untuk pengeluaran dan minta kunci pengeluaran. |
| POST | `/persediaan/keluar/estimasi`, `/persediaan/keluar` | Hitung estimasi baca-saja dan simpan pengeluaran manual. |

**Stok Awal** dapat dicatat sekali per SKU sebelum mutasi pertama, modal wajib dan tanpa metode pembayaran atau kas keluar. **Pembelian** wajib memilih Tunai atau Transfer dan akan menjadi sumber kas keluar persediaan pada Phase 11. Harga beli terbaru mengikuti tanggal pembelian, dengan ID mutasi sebagai pembeda jika waktu sama. Jika belum ada pembelian, harga master mengikuti modal stok awal. Tanggal penerimaan boleh mundur selama batch baru tidak akan mendahului batch yang sudah digunakan oleh pengeluaran historis saat batch baru seharusnya tersedia. Penerimaan dengan tanggal kosong memakai waktu pencatatan dalam WIB.

Gunakan **Stok Keluar** untuk barang rusak, hilang, atau pemakaian bengkel. Pilih SKU, isi jumlah dan keterangan, lalu periksa estimasi FIFO. SKU nonaktif dengan saldo dapat dipilih. Tanggal dan waktu berasal dari server dalam WIB. Estimasi tidak mencadangkan stok. Jika komposisi FIFO berubah, periksa hasil terbaru dan pilih **Konfirmasi Stok Keluar**. Detail mutasi menunjukkan biaya dan batch yang digunakan. Detail batch menunjukkan saldo, modal, nilai sisa, alokasi keluar dan pengembalian yang tercatat. Pengeluaran manual tidak membuat penjualan, pembayaran, atau kas keluar baru.

Jika koneksi terputus saat menyimpan, pilih **Coba Simpan Lagi** untuk mengulang permintaan dengan kunci yang sama. Sesi menyimpan 64 kunci terakhir per jenis formulir. Jika kunci tidak tersedia atau sesi berakhir, periksa riwayat sebelum membuka formulir baru. Mutasi ditolak saat saldo master berbeda dari jumlah sisa batch.

Jalankan `php database/audit-inventory.php` dengan PHP 8.3. Audit melaporkan saldo dan nilai persediaan, rekonsiliasi batch dan mutasi, integritas alokasi/pengembalian, HPP detail, relasi, harga beli terbaru, dan riwayat harga dalam satu snapshot baca-saja. Kode keluar 1 menandakan selisih. `APP_ENV=local` mengaudit database pengembangan. Jalankan `node tests/authentication.mjs --inventory-integration --browser` untuk alur lintas modul dengan Chrome dan fixture pada `total_motor_service_2_test`. Jalankan `node tests/authentication.mjs --inventory --browser` untuk regresi penerimaan dan FIFO. [Hasil uji dan cara menjalankan ulang](docs/TESTING.md#phase-064--integrasi-dan-audit-persediaan) · [Kontrak FIFO dan keputusan untuk Phase 07/08](docs/DECISIONS.md#phase-064--integrasi-dan-audit-persediaan)

### Phase 06.3 — Pengelolaan Harga

Masuk sebagai administrator dan buka [Pengelolaan Harga](http://total-motor-service-2.localhost/pengelolaan-harga) atau [Riwayat Harga](http://total-motor-service-2.localhost/pengelolaan-harga/riwayat). Detail Data Suku Cadang dan Persediaan menyediakan tautan menuju daftar harga SKU terkait. Aksi **Riwayat Harga** pada setiap SKU membuka riwayat khusus SKU tersebut. **Reset Filter** kembali ke semua SKU.

Gunakan **Ubah Harga Jual** pada SKU aktif. Form menerima, misalnya, `125.000,50` dan membulatkannya menjadi Rp125.001. Harga di bawah harga beli terbaru memerlukan persetujuan eksplisit. Harga beli mengikuti mutasi pembelian terbaru di Persediaan, atau modal stok awal sebelum pembelian pertama. SKU tanpa penerimaan menampilkan **Belum tersedia**. Selisih harga dan estimasi margin memakai harga beli tersebut, sedangkan HPP FIFO mengikuti modal batch yang dipakai.

Perubahan menulis harga jual master dan satu riwayat dalam transaksi yang mengunci baris SKU. Jika administrator lain telah mengubah harga jual, buka kembali formulir untuk memuat nilai terbaru. Jika respons terputus, kirim ulang isian yang sama selama formulir dan sesi masih aktif. Jika kunci formulir sudah kedaluwarsa, periksa riwayat sebelum membuka formulir baru.

Jalankan `node tests/authentication.mjs --prices --browser` untuk review dengan fixture dummy pada `total_motor_service_2_test`. [Langkah review dan hasil pengujian](docs/TESTING.md#phase-063--pengelolaan-harga) · [Aturan KPI, transaksi dan retry](docs/DECISIONS.md#phase-063--pengelolaan-harga)

### Filter langsung master data

Pelanggan, Kendaraan, Suku Cadang, dan Jasa Servis memakai pencarian otomatis setelah jeda 350 ms. Perubahan pilihan dan **Reset Filter** langsung mengambil halaman pertama. Navigasi halaman mempertahankan filter yang sedang tampil. Parameter dikirim lewat badan POST ke rute `/cari`, sehingga kata kunci seperti nomor WhatsApp tetap di luar URL.

Untuk daftar master berikutnya, render `components/live-filter` dengan input pencarian, opsi kosong pada setiap filter, dan token CSRF. Tandai ringkasan dengan `data-list-summary` dan bungkus daftar serta paginasi server dengan `data-list-content`. Kembalikan markup yang sama melalui respons JSON `html` dan inisialisasi `setupListing(id)` dari `public/assets/js/master-data.js`. Fungsi yang dikembalikan memuat ulang hasil setelah CRUD dengan filter yang sedang dipakai.

## Transaction Engine Phase 07.1

API internal memakai sesi administrator aktif, `Accept: application/json` dan, untuk badan POST atau PATCH, `Content-Type: application/json` serta `X-CSRF-Token`. Angka uang masukan memakai string desimal bertitik tanpa pemisah ribuan. Harga, subtotal, diskon dan total yang dibaca dari transaksi dikembalikan sebagai string desimal.

| Metode dan rute | Masukan dan hasil |
|---|---|
| `POST /api/transaksi/kunci` | `operasi` berisi `transaksi.buat`, `transaksi.ubah`, `transaksi.pemakaian` atau `transaksi.selesai`. Respons `201` mengembalikan `kunci` untuk header `Idempotency-Key`. |
| `POST /api/transaksi/kunci/status` | `operasi` dan header `Idempotency-Key`. Mengembalikan `belum_tercatat`, `tersimpan` beserta tanda terima, atau `ditutup` untuk kunci nonaktif milik administrator yang sama. |
| `POST /api/transaksi/kunci/tutup` | `operasi` dan header `Idempotency-Key`. Menonaktifkan kunci yang belum memiliki hasil atau mengembalikan tanda terima jika operasi sudah commit. POS memakainya setelah penolakan definitif. |
| `GET /api/transaksi/harga` | Query `tipe` dan `id_sparepart` atau `id_jasa`. Mengembalikan `nama_item` dan `harga` master aktif. |
| `POST /api/transaksi` | `jenis`, `id_pelanggan` dan `id_kendaraan` sesuai jenis, serta `items`. Setiap item baru berisi `tipe`, `id_sparepart` atau `id_jasa`, `qty` dan `harga_dilihat`. Diskon opsional memakai `tipe_diskon` (`nominal`/`persen` atau `null`) dan `nilai_diskon`. |
| `PATCH /api/transaksi/rekaman` | `id_transaksi`, `versi`, daftar akhir `items`, dan diskon akhir. Gunakan `{ "id_detail": 123, "qty": 2 }` untuk mempertahankan snapshot baris lama. Baris lama yang tidak ada di daftar dihapus sebelum penguncian. Format item baru mengikuti pembuatan. |
| `POST /api/transaksi/pemakaian` | `id_transaksi`, `versi`, `konfirmasi: true`, serta `pemakaian` berisi `id_detail`, `jumlah` dan opsional `estimasi` FIFO. Estimasi untuk SKU dan jumlah yang sama tersedia melalui `POST /persediaan/keluar/estimasi`. |
| `POST /api/transaksi/selesai` | `id_transaksi`, `versi`, dan `konfirmasi: true` untuk konfirmasi pekerjaan atau penyerahan aktual seluruh jumlah yang belum tercatat. POS Servis mengirim `pemakaian_akhir` berisi `id_detail` dan `jumlah` per baris tersisa, atau `[]` jika seluruh pemakaian sudah tercatat. |
| `GET /api/transaksi` | Filter query `jenis`, `status_transaksi`, `status_pembayaran`, `dari`, `sampai` (`YYYY-MM-DD`) dan `halaman`. Daftar terurut tanggal dan ID menurun, maksimum 20 baris per halaman. |
| `POST /api/transaksi/cari` | Filter daftar di badan JSON dan `q` untuk mencari nomor nota, nama pelanggan snapshot atau nomor polisi snapshot. |
| `GET /api/transaksi/rekaman?id_transaksi=…` | Header, item, jejak alokasi, pembayaran aktual, `versi`, dan `edit_terkunci`. |

Mutasi mengembalikan `id_transaksi`, `hasil`, dan `diulang`. Pembuatan pertama memberi `201`. Replay dengan kunci dan isi yang sama memberi `200` serta tanda terima lama. Untuk respons yang hilang, kirim ulang kunci, isi, dan versi permintaan awal setelah autentikasi serta CSRF sesi berlaku. Setelah `409` versi atau harga berubah, muat ulang detail atau harga. Konflik harga mengembalikan `errors.item_berubah`. `422` menandai validasi masukan atau kuantitas dan stok yang tidak mencukupi. Alur pembuatan Proses menerima jumlah di atas stok saat ini karena persediaan baru diperiksa ketika penggunaan dikonfirmasi.

Nomor nota `TMS-YYYYMMDD-ID` memakai tanggal WIB dan ID transaksi. Snapshot tiap item disimpan sebagai baris terpisah. Nama/harga master berubah hanya memengaruhi penambahan item baru. Histori transaksi dan HPP tetap terhubung ke detail serta batch FIFO. Setelah pembayaran atau alokasi pertama, detail terkunci dari edit bebas. Koreksi internal mempertahankan histori batch. Sejak Phase 08.1, retail anonim bernilai positif memerlukan pelunasan aktual sebelum serah barang. Retail anonim Rp0 berstatus Lunas dan dapat diserahkan dengan konfirmasi eksplisit tanpa catatan pembayaran. [Keputusan, penguncian dan kontrak koreksi](docs/DECISIONS.md#phase-071--transaction-engine)

Gunakan `node tests/authentication.mjs --transactions` untuk pengujian service, HTTP dan konkurensi di database uji. `APP_ENV=test` dan `php tests/migrations.php` menjalankan pengujian DDL dengan dua skema scratch bernama acak pada server test. Akun database test memerlukan izin membuat dan menghapus skema scratch tersebut. [Bukti pengujian](docs/TESTING.md#phase-071--transaction-engine)

## POS Servis Phase 07.2

Buka **Transaksi** dari sidebar atau navigasi seluler. Daftar memakai data MySQL, 10 baris per halaman, dan pencarian nomor nota, nama pelanggan, atau nomor polisi. Filter jenis, status transaksi, status pembayaran, dan tanggal berlaku saat diubah. KPI **Total Hari Ini** memakai tanggal transaksi WIB. Tiga KPI status menghitung semua tanggal dan tetap terlihat saat daftar difilter.

| Halaman | URL lokal |
|---|---|
| Daftar transaksi | [/transaksi](http://total-motor-service-2.localhost/transaksi) |
| POS Servis baru | [/transaksi/servis/baru](http://total-motor-service-2.localhost/transaksi/servis/baru) |
| Detail | `/transaksi/detail?id_transaksi=<id>` dari menu Aksi |
| Edit servis | `/transaksi/servis/edit?id_transaksi=<id>` saat transaksi masih dapat diedit |

Pilih pelanggan aktif memakai nama atau WhatsApp, lalu pilih kendaraan aktif miliknya. Tambahkan jasa, suku cadang, atau keduanya dan periksa nominal atau persentase diskon. **Simpan Transaksi** mencatat status Proses tanpa mengurangi stok. Baris yang sudah tersimpan mempertahankan ID, nama, dan harga snapshot saat diedit. Konflik harga master menampilkan harga yang dilihat dan harga terbaru. Setelah menyetujui harga, tinjau ringkasan dan tekan **Simpan Transaksi** kembali. Konflik versi menyediakan detail terbaru di tab baru agar isian edit tetap dapat dibaca.

Pada detail, **Catat Pemakaian** menerima tambahan yang benar-benar digunakan dan mengalokasikan FIFO. **Selesaikan Transaksi** meminta jumlah aktual terakhir di setiap baris yang masih punya sisa rencana. Jumlah aktual yang berbeda dari rencana memerlukan penyesuaian lewat edit selama detail masih dapat diedit. Pembayaran aktual atau pemakaian pertama mengunci edit bebas. Servis dapat selesai dengan status Belum Bayar. Total Rp0 mendapat status Lunas otomatis tanpa catatan pembayaran.

Jika respons hilang, buka kembali halaman Transaksi pada tab yang sama setelah masuk dengan administrator awal. Pilih **Periksa Hasil** untuk membaca tanda terima server. Jika hasil belum tercatat, buka kembali formulir asal dan pilih **Coba Lagi dengan Kunci Sama**. Tab mempertahankan kunci dan payload teknis selama pemulihan. [Alur retry dan batas browser](docs/DECISIONS.md#phase-072--pos-servis)

`TransactionPageController` merender daftar, detail dan form kedua jenis transaksi. `transactions.js` mengikat daftar melalui `setupListing`, `transaction-pos.js` mengelola selector serta keranjang, dan `transaction-operation.js` mengikat aksi ke API dan kunci. Form pelanggan memakai selector bersama Data Kendaraan. Endpoint `POST /api/transaksi/pilihan` menerima `tipe`, `q`, dan `id_pelanggan` untuk kendaraan.

Jalankan `node tests/authentication.mjs --service-pos --browser` untuk review dengan Chrome dan `total_motor_service_2_test`. [Hasil uji dan instruksi review manual](docs/TESTING.md#phase-072--pos-servis)

## POS Retail Phase 07.3

Buka **Transaksi Baru** dari daftar atau tombol **Baru** di navigasi bawah. Pilih **Transaksi Retail** untuk menjual suku cadang. Pilih pelanggan aktif, atau biarkan kosong untuk penjualan anonim. Sebelum penyimpanan pertama, **Tanpa Pelanggan** mengosongkan pilihan. Saat edit, nama pelanggan mengikuti snapshot pada nota.

| Halaman | Alamat |
|---|---|
| Pilih jenis transaksi | [/transaksi/baru](http://total-motor-service-2.localhost/transaksi/baru) |
| POS retail | [/transaksi/retail/baru](http://total-motor-service-2.localhost/transaksi/retail/baru) |
| Edit retail | `/transaksi/retail/edit?id_transaksi=<id>` |
| Detail dan penyerahan | `/transaksi/detail?id_transaksi=<id>` |

1. Fokuskan **Barcode atau kode SKU** untuk scanner USB HID Keyboard. Nilai barcode fisik harus cocok dengan `kode_sparepart`, termasuk angka nol di awal. Tekan Enter atau **Tambahkan** bila scanner hanya mengirim teks. Untuk pencarian menurut nama, gunakan selector di bawahnya.
2. Setiap Enter dengan kode terisi memasukkan satu scan ke antrean. Scan berikutnya dapat langsung diketik. Pencarian exact menolak kode ambigu atau nonaktif. Scan berulang menambah kuantitas pada baris baru dengan SKU dan harga sama. Detail yang sudah tersimpan mempertahankan ID dan snapshot tersendiri.
3. Periksa jumlah dan diskon nominal/persen, lalu **Simpan Transaksi**. Server menghitung tagihan dan membuat nota berstatus Proses. Harga baru yang berbeda memerlukan persetujuan setelah operator melihat perubahan subtotal serta total. Stok tersedia untuk transaksi lain sampai penyerahan.
4. Di detail, **Serahkan Barang** menampilkan jumlah tersisa per item, nilai transaksi, dan status pembayaran. Centang konfirmasi saat barang diserahkan. Server memeriksa ulang versi dan stok, mengalokasikan FIFO, mencatat HPP dan waktu selesai WIB dalam satu commit. Penjualan kepada pelanggan terdaftar dapat selesai dengan piutang. Penjualan anonim bernilai positif memerlukan pelunasan aktual. Penjualan anonim Rp0 otomatis Lunas dan diserahkan dengan konfirmasi tanpa pembayaran.
5. Bila koneksi terputus saat menyimpan, mengedit, atau menyerahkan, gunakan **Periksa Hasil** di tab dan akun asal. **Coba Lagi dengan Kunci Sama** mengirim payload semula. Jika tab atau penyimpanannya hilang, periksa daftar dan detail berdasarkan waktu, nota, pelanggan, item dan jumlah. Pastikan hasil operasi sebelum membuat transaksi pengganti.

Jalankan `node tests/authentication.mjs --retail-pos --browser` pada skema uji termigrasi. [Pengujian dan review manual](docs/TESTING.md#phase-073--pos-retail)

## Phase 07.4 — Integrasi dan audit transaksi

Setelah skema uji termigrasi, jalankan `node tests/authentication.mjs --transactions` untuk menguji servis dan retail pada batch yang sama, rekonsiliasi FIFO, pembatasan retail anonim, replay lintas sesi, dan konkurensi. Jalankan `node tests/authentication.mjs --service-pos --browser` dan `node tests/authentication.mjs --retail-pos --browser` secara bergantian untuk matriks Chrome. Runner penulisan memakai fixture di `total_motor_service_2_test`. [Hasil dan perintah regresi](docs/TESTING.md#phase-074--integrasi-dan-audit-transaksi)

Untuk audit pengembangan, jalankan `database/audit-transactions.php` dengan PHP 8.3 dan `APP_ENV=local`. Audit mengambil satu snapshot baca-saja untuk mencocokkan nota, tagihan, status pembayaran, penyelesaian, hubungan transaksi dan persediaan, HPP, serta saldo batch. Keluaran hanya berisi agregat. Kode keluar 1 menandakan selisih. Jalankan `database/migrate.php --verify` untuk memeriksa struktur skema. [Cakupan audit dan kesiapan Phase 08](docs/DECISIONS.md#phase-074--audit-dan-kesiapan-phase-08)

Saat respons operasi terputus, gunakan **Periksa Hasil** atau **Coba Lagi dengan Kunci Sama** di tab asal. Login ulang di tab tersebut memungkinkan pemeriksaan dengan token sesi baru. Jika penyimpanan tab hilang, gunakan **Daftar Transaksi** untuk memeriksa catatan yang sudah tersimpan sebelum membuat transaksi baru. Kunci yang baru diterbitkan mewakili permintaan baru.

## Payment Engine Phase 08.1

`PaymentService` memeriksa tagihan dari detail snapshot dan pembayaran dari ledger. Pembayaran baru memakai rupiah utuh dengan pembulatan half-up. Tunai menyimpan nominal yang dialokasikan, uang diterima, dan kembalian hasil hitung server. Transfer menyimpan nominal yang dikonfirmasi administrator sebagai sudah diterima, `uang_diterima: null` dan `kembalian: "0.00"`. DP dan pelunasan memakai operasi yang sama. Pembayaran pertama mengunci edit bebas dan status transaksi tetap mengikuti aksi kerja atau serah barang.

Untuk menggunakan DP retail anonim, terapkan migration 003 pada skema target dengan `database/migrate.php`, lalu periksa dengan `database/migrate.php --verify`. Jalankan `node tests/authentication.mjs --payments` untuk pengujian otomatis pada `total_motor_service_2_test`. [Keputusan dan urutan locking](docs/DECISIONS.md#phase-081--payment-engine) · [Hasil uji](docs/TESTING.md#phase-081--payment-engine)

### Kontrak API Payment UI

Gunakan sesi administrator aktif, `Accept: application/json`, dan `X-CSRF-Token` pada POST JSON. Klien Phase 08.2 dapat mengikuti pola pemulihan di `transaction-operation.js`.

| Metode dan rute | Permintaan dan respons |
|---|---|
| `GET /api/transaksi/pembayaran?id_transaksi=…` | `200` dengan objek `ringkasan` dan larik `riwayat` yang terurut tanggal, kemudian ID pembayaran menaik. GET juga menerima transaksi yang sudah Selesai atau Batal. |
| `POST /api/transaksi/kunci` | Kirim `{"operasi":"transaksi.pembayaran"}`. Respons `201` memuat `kunci` heksadesimal 64 karakter. |
| `POST /api/transaksi/pembayaran` | Gunakan header `Idempotency-Key`. Kirim `id_transaksi`, `metode` (`tunai` atau `transfer`), `jumlah`, `uang_diterima` khusus tunai, dan `keterangan` opsional hingga 500 karakter. Respons awal `201`, replay `200`. |
| `POST /api/transaksi/kunci/status` | Kirim `{"operasi":"transaksi.pembayaran"}` dan kunci asal di header. Respons `200` dengan `status` bernilai `belum_tercatat`, `tersimpan`, atau `ditutup`. Jika tersimpan, respons memuat `id_transaksi` dan `hasil`. |
| `POST /api/transaksi/kunci/tutup` | Body dan header sama seperti status. Kunci kosong ditutup. Jika operasi telanjur commit, server tetap mengembalikan tanda terima tersimpan. |

Kirim nominal sebagai string desimal memakai titik, misalnya `"300000.00"`, atau sebagai integer JSON. Langkah pencatatan transfer berarti administrator telah mengonfirmasi penerimaan dana. Administrator, waktu, jenis ledger, status pembayaran dan total berasal dari data server. Kembalian tunai dihitung dari input bisnis pada server. Transfer menolak kembalian selain nol serta nilai uang diterima tunai.

```json
{
  "id_transaksi": 123,
  "metode": "tunai",
  "jumlah": "300000",
  "uang_diterima": "350000",
  "keterangan": "Pelunasan"
}
```

```json
{
  "id_transaksi": 123,
  "hasil": {
    "id_pembayaran": 456,
    "tanggal": "2026-12-12 14:32:10",
    "id_user": 7,
    "metode": "tunai",
    "jumlah": "300000.00",
    "uang_diterima": "350000.00",
    "kembalian": "50000.00"
  },
  "diulang": false
}
```

Tanda terima replay memuat `hasil` yang sama dengan `diulang: true`. Saat respons terputus, pakai kunci dan payload bisnis asal, atau cek kunci dengan sesi administrator yang sama. Kunci terbitan tetap tersedia lintas sesi. Setelah menerima tanda terima awal atau replay, panggil GET untuk mengambil saldo terkini.

- `ringkasan` memuat `id_transaksi`, `no_nota`, `total`, `status_transaksi`, `total_pembayaran` (jumlah baris pembayaran reguler), `sisa_tagihan`, `status_pembayaran`, `boleh_bayar`, dan `alasan`. Status transaksi Batal memakai badge tersimpan dan sisa tagihan `null`. Riwayat refund pada transaksi nonbatal atau ledger yang melebihi tagihan memberi saldo serta status pembayaran `null` dan alasan blokir.
- `riwayat` memuat `id_pembayaran`, `id_user`, `administrator`, `jenis`, `tanggal` (WIB), `metode`, `jumlah`, `uang_diterima`, `kembalian`, dan `keterangan`. Tampilkan keterangan sebagai teks. Nominal respons berupa string desimal dua angka atau `null` jika tidak berlaku.

### Payment UI Phase 08.2

1. Buka **Transaksi**, lalu pilih **Catat Pembayaran** dari menu aksi baris atau dari **Ringkasan Pembayaran** pada detail nota. Aksi tersedia pada transaksi Proses dan Selesai selama saldo masih memenuhi syarat server.
2. Pilih **Tunai** atau **Transfer**. Masukkan nominal DP atau gunakan **Bayar Lunas** untuk mengisi saldo rupiah utuh. Untuk tunai, isi uang diterima dan tinjau perkiraan kembalian. Untuk transfer, pastikan dana sudah diterima. Isi keterangan bila diperlukan. Periksa perkiraan sisa tagihan dan status sebelum menyimpan.
3. Setelah tersimpan, detail memuat saldo terkini dan riwayat baca-saja dengan waktu WIB, administrator, metode, jumlah, uang diterima, kembalian, serta keterangan. Pembayaran pertama mengunci edit bebas. Untuk retail anonim yang lunas, pilih **Serahkan Barang** dan konfirmasikan penyerahan secara terpisah. Retail anonim Rp0 dapat langsung masuk ke langkah konfirmasi.
4. Jika saldo berubah, tinjau angka terbaru di modal. Isian tetap tersedia untuk disesuaikan sebelum pengiriman berikutnya. Saldo historis kurang dari Rp1 tetap terlihat dengan presisi aslinya dan pembayaran baru diblokir oleh Payment Engine. Untuk saldo historis yang lebih besar dan masih mengandung pecahan, masukkan nominal rupiah utuh secara manual.
5. Jika koneksi putus atau sesi berakhir, tetap gunakan tab asal dan, bila perlu, masuk ulang sebagai administrator yang sama. Kembali ke **Transaksi** dan pilih **Periksa Hasil**. Jika server belum mencatat hasil, gunakan **Coba Lagi dengan Kunci Sama** dari formulir asal. Ketik ulang keterangan yang sama jika halaman sudah dimuat ulang. Jika tab asal atau penyimpanan browser hilang, periksa riwayat pembayaran sebelum mencoba operasi baru.

Payment UI menambahkan field opsional pada kontrak yang sudah ada. POST pembayaran menyertakan `sisa_tagihan_dilihat` untuk membandingkan saldo saat header terkunci. Saldo berubah menghasilkan HTTP 409. Penerbitan kunci pembayaran menerima `keterangan` opsional. Bila diisi, respons menyertakan `sidik_keterangan` yang dikirim kembali pada POST untuk memeriksa masukan ulang setelah reload. Browser menyimpan kunci operasi, referensi, nominal dan sidik, sementara teks keterangan berada di form dan request. Setelah HTTP 201, replay HTTP 200, atau status `tersimpan`, UI memanggil GET pembayaran dan memuat ulang detail.

Jalankan `node tests/authentication.mjs --payment-ui --browser` untuk review ulang berbasis fixture pada `total_motor_service_2_test`. [Bukti uji Phase 08.2](docs/TESTING.md#phase-082--payment-ui)
- `400` badan JSON tidak valid, `401` sesi tidak aktif, `403` CSRF atau HTTPS, `404` transaksi atau status kunci tidak ditemukan, `405` metode tidak didukung, dan `415` tipe media salah. `422` memuat kesalahan masukan seperti nominal di atas sisa, format uang, atau kunci invalid. `409` mencakup tagihan lunas, transaksi Batal, saldo yang belum dapat diproses, atau masalah kunci.
- Gunakan `errors` pada respons transaksi untuk kesalahan per field. Pada `409`, `errors.kunci` bernilai `isi_berbeda` jika payload berbeda, `tidak_berlaku` jika pemilik/operasi berbeda atau kunci ditutup, atau `ulang` saat server meminta retry dengan kunci sama. Pemulihan status juga dapat digunakan setelah respons `5xx` atau koneksi terputus.

### Pembatalan, refund, dan koreksi Phase 08.3

Untuk menyiapkan skema yang akan dipakai saat review, jalankan `database/migrate.php` dan `database/migrate.php --verify` dengan PHP 8.3 pada profil yang sesuai. Migration 004 diperlukan untuk membatalkan retail anonim berstatus Belum Bayar atau Sebagian. Gunakan data dummy untuk review.

1. Buka daftar **Transaksi**, pilih **Batalkan Transaksi** melalui menu aksi transaksi Proses, atau gunakan tombol pada detail. Isi alasan, pilih jumlah yang benar-benar kembali per alokasi asal, lalu periksa perkiraan HPP neto dan kewajiban refund. Jumlah retur berawal kosong. Isi **Refund disepakati**, centang konfirmasi, dan simpan.
2. Buka **Ringkasan Refund**. Bandingkan pembayaran sebelumnya, kesepakatan, realisasi, kewajiban tersisa, dana yang dipertahankan, dan kas bersih. Catatan Batal mempertahankan status pembayaran pada saat pembatalan dan menutup edit, pemakaian, pembayaran reguler, serta penyelesaian.
3. Setelah uang benar-benar dikembalikan, pilih **Catat Refund**. Pilih **Tunai** atau **Transfer**, masukkan nominal atau gunakan **Isi Seluruh Sisa**, centang konfirmasi, dan simpan. Detail memuat ulang ringkasan serta riwayat. Saldo historis pecahan tetap terlihat. Tombol isi seluruh sisa tersedia untuk saldo rupiah utuh, dan realisasi ditahan bila sisa kurang dari Rp1.
4. Pada transaksi Proses yang sudah memiliki pemakaian, buka **Koreksi Tambah Pemakaian** atau **Koreksi Retur Pemakaian**. Isi alasan dan konfirmasi fisik. Centang **Sesuaikan qty tagihan dengan harga snapshot** bila kuantitas yang ditagihkan ikut berubah. Retur fisik sampai neto nol dapat disimpan dengan opsi tersebut kosong. Rincian tagihan tetap tampil. Koreksi dengan total di bawah pembayaran aktual, qty tagihan nol, atau retail anonim yang kehilangan status pelunasan setelah pemakaian ditolak.
5. Saat respons terputus, gunakan **Periksa Hasil** pada tab asal atau coba ulang dengan kunci yang sama. Ketik ulang alasan atau keterangan semula jika tab dimuat ulang. Sebelum mengulang dengan tab baru, periksa ringkasan dan riwayat pada nota yang sama.

| Rute `POST` | Operasi persisten | Data khusus |
|---|---|---|
| `/api/transaksi/batal` | `transaksi.batal` | `versi`, `alasan`, `refund_disepakati`, `alokasi_asal` opsional berisi `id_alokasi_asal` dan `jumlah` |
| `/api/transaksi/refund` | `transaksi.refund` | `metode`, `jumlah`, `keterangan` opsional, `sisa_refund_dilihat` opsional |
| `/api/transaksi/koreksi/tambah` | `transaksi.koreksi_tambah` | `versi`, `id_detail`, `alasan`, `jumlah`, `sesuaikan_tagihan` opsional |
| `/api/transaksi/koreksi/kembali` | `transaksi.koreksi_kembali` | `versi`, `id_detail`, `alasan`, `alokasi_asal`, `sesuaikan_tagihan` opsional |

Keempat rute memerlukan sesi aktif, CSRF, `Idempotency-Key`, `id_transaksi`, dan `konfirmasi: true`. Gunakan `GET /api/transaksi/rekaman?id_transaksi=ID&tampilan=1` untuk data terkini. Respons operasi berisi tanda terima tersimpan. Jalankan `node tests/authentication.mjs --cancellations` dan `node tests/authentication.mjs --cancellation-ui` untuk mengulang pengujian di skema test. [Kontrak dan keputusan](docs/DECISIONS.md#phase-083--pembatalan-refund-dan-koreksi) · [Hasil pengujian](docs/TESTING.md#phase-083--pembatalan-refund-dan-koreksi)

### Preview dan cetak nota Phase 08.4

Preview tersedia untuk administrator di `/transaksi/nota?id_transaksi=ID`. Buka **Cetak Nota** dari menu aksi daftar atau dari detail transaksi Selesai dan Batal. Transaksi Selesai yang belum lunas tetap dapat dicetak sebagai nota tagihan. Untuk mencetak ulang, buka preview transaksi yang sama. Nomor nota dan snapshot menggunakan catatan tersimpan, sedangkan total pembayaran dan refund mengikuti ledger saat preview dimuat.

1. Buka transaksi servis dan retail dummy. Periksa nama, nomor polisi khusus servis, harga snapshot, qty tagihan, diskon, serta status. Tambahkan pembayaran pada transaksi Selesai yang masih memiliki saldo. Buka ulang preview dan cocokkan saldo terbaru dengan nomor nota semula.
2. Buka transaksi Batal dan periksa penanda **BATAL**. Bandingkan dana yang dibayar sebelum batal, kesepakatan refund, pengembalian yang sudah direalisasikan, dan kewajiban refund tersisa.
3. Klik **Cetak Nota** di preview. Di Chrome pilih printer thermal, profil kertas gulung **58 mm**, orientasi potret, dan skala **100%**. Nonaktifkan header/footer browser. Layout memakai area teks 48 mm dan meminta margin halaman 2 mm. Periksa posisi teks dan panjang potong pada preview driver. Pilih margin yang sesuai dengan area cetak perangkat bila driver menimpa margin CSS. Panjang kertas dan pemotongan gulungan mengikuti driver.
4. Batalkan dialog cetak, lalu buka kembali nota yang sama dan ulangi pencetakan. Bandingkan nomor nota, pembayaran, refund, dan stok tanpa melakukan operasi bisnis tambahan.

`ReceiptController` memvalidasi ID melalui konvensi transaksi. `ReceiptService` membaca header, detail, administrator dan ringkasan ledger pada satu snapshot baca-saja. `public/assets/css/receipt.css` memakai media print untuk menampilkan lembar nota saja. Klik tombol memanggil dialog browser, sedangkan hasil cetak fisik dikonfirmasi oleh operator. Identitas yang tampil adalah Total Motor Service 2 dan Pekanbaru. Validasi alamat resmi, WhatsApp, hasil fisik printer 58 mm dan pemulihan backup database dijadwalkan sebelum deployment.

Ulangi pengujian otomatis dengan `node tests/authentication.mjs --receipts` pada `total_motor_service_2_test`. Bukti dummy terbaru tersimpan di `storage/ui-testing/phase08-5/`. [Hasil pengujian Phase 08.4](docs/TESTING.md#phase-084--receipt-dan-thermal-printing)

### Integrasi pembayaran dan audit Phase 08.5

Runner `--receipts` mencakup servis dengan DP, penyelesaian FIFO, pelunasan dan kembalian, serta pembatalan dengan retur ke batch asal dan dua realisasi refund. Runner `--payments` mencakup retail anonim Rp240.000 hingga penyerahan dan preview nota. Jalankan runner secara bergantian karena masing-masing memeriksa pembersihan fixture di skema uji.

Untuk memeriksa data pengembangan, gunakan `database/audit-transactions.php` dengan `APP_ENV=local`. Perintah membuka snapshot MySQL baca-saja dan mengembalikan kode 1 bila ada selisih. Tinjau hasil secara manual. [Regresi dan verifikasi database](docs/TESTING.md#phase-085--integrasi-pembayaran-dan-pengujian-akhir) · [Kontrak Phase 09 dan Phase 11 serta keterbatasan](docs/DECISIONS.md#phase-085--integrasi-pembayaran-dan-pengujian-akhir)

## Riwayat Servis Phase 09.1

Masuk sebagai administrator dan buka [Riwayat Servis](http://total-motor-service-2.localhost/riwayat-servis) dari sidebar atau menu mobile. Halaman membaca transaksi Servis Selesai, termasuk Belum Bayar, Sebagian, Lunas, dan total Rp0. Daftar menampilkan 10 hasil per halaman, dari `tanggal_selesai` WIB dan ID terbaru. KPI global menghitung semua servis selesai, servis selesai pada bulan berjalan WIB, dan kendaraan unik yang pernah diservis.

| Metode dan rute | Kegunaan |
|---|---|
| `GET /riwayat-servis` | Daftar dan ringkasan. Gunakan `?id_kendaraan=…` untuk seluruh histori satu kendaraan. |
| `POST /riwayat-servis/cari` | Baca daftar lewat live search, filter tanggal selesai, filter ID kendaraan, dan paginasi. Memerlukan token CSRF. |
| `GET /riwayat-servis/detail?id_transaksi=…` | Rincian baca-saja dengan tautan **Detail Transaksi**, **Lihat Riwayat Kendaraan**, dan **Cetak Nota**. |

Untuk review, cari nomor nota, nama pelanggan saat transaksi dibuat, atau nomor polisi historis. Gunakan tanggal mulai dan akhir, lalu pilih **Reset Filter**. Buka **Riwayat Kendaraan Ini** dari menu aksi, atau buka detail di **Data Kendaraan** dan pilih **Lihat Riwayat Servis**. Bandingkan hasil setelah perpindahan pemilik dengan transaksi yang menggunakan identitas lama. Nama pelanggan, nomor polisi, rincian, dan total berasal dari snapshot transaksi. Merek, model, dan tahun menggunakan data kendaraan saat ini. Saldo dan status pembayaran mengikuti ledger aktual.

Pilih **Detail Riwayat Servis** untuk memeriksa jasa, suku cadang, qty tagihan, diskon, total, dan ringkasan pembayaran. **Cetak Nota** membuka preview yang sudah tersedia pada modul Transaksi. Lingkungan pengembangan yang kosong menampilkan empty state. Untuk mengulang skenario dengan data dummy dan memeriksa bukti visual, jalankan `node tests/authentication.mjs --service-history --browser` setelah skema test terverifikasi. [Hasil pengujian](docs/TESTING.md#phase-091--riwayat-servis)

## Penjadwalan Servis Phase 09.2

1. Pada lingkungan review dengan data dummy, buka **Detail Transaksi** untuk servis berstatus Proses. Pilih **Selesaikan Transaksi**, isi sisa pemakaian aktual sesuai rencana, lalu isi **Interval servis berikutnya (bulan)** dengan bilangan bulat positif atau biarkan kosong. Periksa preview WIB, centang konfirmasi, dan pilih **Konfirmasi Selesai**.
2. Cocokkan tanggal selesai dan kartu **Jadwal Servis Berikutnya** pada Detail Transaksi dan Detail Riwayat Servis. Tanggal target dihitung server dari tanggal selesai WIB. Contohnya, 31 Januari ditambah satu bulan jatuh pada hari terakhir Februari. Servis belum lunas dan servis Rp0 dapat memiliki jadwal.
3. Selesaikan servis lain untuk kendaraan yang sama tanpa interval. Detail transaksi baru menampilkan bahwa transaksi itu tidak memiliki jadwal, sementara jadwal asal tetap Aktif. Ulangi dengan interval untuk melihat jadwal lama berstatus Digantikan dan jadwal baru berstatus Aktif.
4. Pindahkan pemilik kendaraan. Detail riwayat menunjukkan jadwal sebelumnya Nonaktif dan tetap menampilkan identitas transaksi asal. Jika sebuah servis masih Proses saat pemilik berubah, coba selesaikan dengan interval, lalu kosongkan interval sesuai pesan validasi dan kirim ulang.

Jalankan `node tests/authentication.mjs --service-scheduling --browser` untuk mengulang uji HTTP, kalender, konkurensi, rollback, dan Chrome dengan profil `total_motor_service_2_test`. Bukti visual dummy tersedia di `storage/ui-testing/phase09-2/`. Audit pengembangan memakai `APP_ENV=local` dan `database/audit-transactions.php` dalam transaksi baca-saja. [Kontrak penjadwalan](docs/DECISIONS.md#phase-092--penjadwalan-servis) · [Bukti pengujian](docs/TESTING.md#phase-092--penjadwalan-servis)

### Review integrasi Phase 09.3

Gunakan `APP_ENV=test` pada seeder administrator dummy dan saat menjalankan server bawaan PHP dari root proyek dengan `-S 127.0.0.1:8000 -t public`. Jalankan `node tests/authentication.mjs --phase09` untuk membuat, menguji, dan membersihkan fixture pada `total_motor_service_2_test`. Jalankan runner yang memakai skema uji secara bergantian agar pemeriksaan jumlah baris dan checksum dapat dibandingkan. [Penyiapan skema uji](#database-lokal-dan-pengujian) · [Seeder administrator](#membuat-administrator-awal)

1. Pada POS Servis, pilih pelanggan dan kendaraan dummy, lalu tambahkan satu jasa dan tiga unit suku cadang dari dua batch. Catat DP dan satu unit pemakaian aktual. Buka **Selesaikan Transaksi**, periksa preview interval satu bulan, lalu konfirmasi dua unit tersisa. Cocokkan FIFO, HPP, saldo dan jadwal Aktif dengan Detail Transaksi dan Riwayat Servis.
2. Lunasi transaksi dari detail. Muat ulang daftar dan Detail Riwayat Servis. Periksa bahwa status menjadi **Lunas**, nilai sisa tagihan Rp0, dan kedua pembayaran tercatat. Cocokkan tanggal, barang, harga, pelanggan, pelat historis dan jadwal dengan nilai sebelumnya.
3. Selesaikan servis berikutnya tanpa interval, lalu selesaikan servis lain dengan interval berbeda. Bandingkan bagian **Jadwal Servis Berikutnya** di setiap detail. Transfer kendaraan dan periksa bahwa jadwal terbaru menjadi **Nonaktif**. Pada transaksi Proses dari pemilik sebelumnya, coba isi interval, periksa pesan validasi, lalu kosongkan interval dan kirim ulang.
4. Ulangi pembacaan daftar, detail dan modal dalam mode terang dan gelap. Di desktop, periksa filter 40 px dalam satu baris, KPI, tooltip, dan posisi tombol di header kartu. Di tablet dan ponsel, periksa navigasi, pelat yang terformat, dan formulir tanpa luapan horizontal.

Untuk audit, jalankan `database/migrate.php --verify` dan `database/audit-transactions.php` menggunakan PHP 8.3 dengan `APP_ENV=local`. Audit mencetak penghitung agregat jadwal, snapshot, stok, HPP, pembayaran, refund dan idempotensi. Kode keluar `0` menandakan seluruh pemeriksaan konsisten. Gunakan `APP_ENV=test` untuk memeriksa skema uji. [Perintah dan bukti Phase 09.3](docs/TESTING.md#phase-093--integrasi-dan-pengujian)

## Reminder Engine Phase 10.1

Gunakan API JSON di bawah dengan sesi administrator dan header `Accept: application/json`. Pencarian Fetch mengirim `Content-Type: application/json` dan `X-CSRF-Token` dari shell. Kirim kata pencarian di badan JSON. URL daftar memuat filter dan halaman, sedangkan URL detail dan riwayat memakai ID jadwal.

| Metode dan rute | Parameter | Hasil |
|---|---|---|
| `GET /api/pengingat-servis` | `page`, `klasifikasi` | Daftar kandidat dan KPI global. |
| `POST /api/pengingat-servis/cari` | Objek JSON dengan `q`, `klasifikasi`, `page` | Kontrak daftar yang sama dengan pencarian nama pemilik terkini, nopol dengan atau tanpa spasi, serta merek dan model. |
| `GET /api/pengingat-servis/rekaman?id_jadwal=<id>` | ID jadwal | `tanggal_acuan`, `jadwal`, `pengingat` dan `riwayat`. `pengingat` bernilai `null` saat jadwal tidak memenuhi syarat. |
| `GET /api/pengingat-servis/riwayat?id_jadwal=<id>` | ID jadwal | `id_jadwal` dan `rows` berisi snapshot catatan konfirmasi manual. Jadwal dikenal tanpa catatan mengembalikan array kosong. |

Daftar mengembalikan `rows`, `summary`, `tanggal_acuan` WIB, `count` setelah pencarian dan filter, `page`, `lastPage`, `pageSize` dan `offset`. Halaman berisi hingga 10 baris dalam urutan tanggal target lalu ID jadwal dari terkecil. Nilai `klasifikasi` kosong menampilkan semua kategori. `akan_jatuh_tempo` mencakup H-7 sampai H-1, `jatuh_tempo_hari_ini` mencakup hari H, dan `lewat_jatuh_tempo` mencakup semua tanggal sebelumnya. `summary` memuat hitungan global untuk ketiga nilai tersebut. `selisih_hari` positif untuk tanggal mendatang, nol untuk hari H, dan negatif setelah lewat.

Kandidat dan konteks preview membawa ID jadwal/transaksi/kendaraan, `id_pelanggan` dari transaksi asal, `nama_pelanggan_historis` dan `no_polisi_historis` dari snapshot transaksi, serta `id_pemilik_sekarang`, `nama_pemilik_sekarang` dan `no_whatsapp` aktif yang telah dinormalisasi. Keduanya juga memuat nopol terkini terformat, merek, model, `tanggal_selesai` servis asal, `tanggal_servis_terakhir`, `interval_bulan`, `tanggal_servis_berikutnya`, `selisih_hari`, `klasifikasi` dan `status` jadwal. Ringkasan `riwayat` berisi `jumlah` dan `terakhir` berupa ID pengingat serta `tanggal_kirim`, atau `null` bila kosong. Riwayat lengkap juga memuat ID admin, nomor tujuan, pesan dan keterangan tersimpan. `tanggal_kirim` merekam konfirmasi manual administrator.

`ReminderService::eligibleReminder($id)` membaca ulang keadaan terkini dan mengembalikan konteks yang sama dengan `pengingat` untuk dipakai sebelum tindakan pada phase berikutnya. Jalankan `node tests/authentication.mjs --reminders` pada profil database uji. [Aturan dan arsitektur](docs/DECISIONS.md#phase-101--reminder-engine-dan-query-data) · [Bukti pengujian](docs/TESTING.md#phase-101--reminder-engine-dan-query-data)

## Pengingat Servis Phase 10.2

Masuk sebagai administrator dan pilih **Pengingat Servis** di sidebar atau **Pengingat** di navigasi bawah. Tiga KPI menampilkan seluruh jadwal yang memenuhi syarat. Daftar mengikuti urutan tanggal target lalu ID jadwal, dengan maksimal 10 jadwal per halaman. Ketik nama pemilik, kendaraan, atau nopol dengan atau tanpa spasi. Pilih klasifikasi atau gunakan **Reset Filter** untuk kembali ke daftar awal.

Buka **Detail Pengingat** untuk melihat pemilik dan WhatsApp terkini, jadwal, serta tanggal servis asal dan terakhir. Buka **Riwayat Pengingat** untuk melihat waktu konfirmasi, administrator, nomor tujuan historis, pesan, dan keterangan. Untuk jadwal yang sudah Digantikan atau Nonaktif, buka detail transaksi asal di **Riwayat Servis**, lalu pilih **Riwayat Pengingat** pada bagian Jadwal Servis Berikutnya.

API detail menambahkan konteks pemilik dan kendaraan terkini ke objek `jadwal`. WhatsApp terkini memakai normalisasi bersama dan bernilai `null` bila nomor tidak valid atau pemilik tidak tersedia. Nilai `pengingat` tetap menjadi penanda kelayakan. Respons riwayat menambahkan `nama_admin` dari akun yang dirujuk oleh `id_user`. Nama mengikuti data akun terkini. Nomor tujuan, pesan, waktu konfirmasi, dan keterangan berasal dari catatan tersimpan.

Uji dengan `node tests/authentication.mjs --reminders --browser` menggunakan `total_motor_service_2_test`. Bukti tangkapan layar tersedia secara lokal di `storage/ui-testing/reminders/`. Bila pengembangan belum memiliki jadwal yang memenuhi syarat, halaman menampilkan KPI nol dan empty state. [Bukti pengujian](docs/TESTING.md#phase-102--reminder-management-ui)

## WhatsApp dan konfirmasi manual Phase 10.3

Gunakan jadwal uji dengan pelanggan dan kendaraan aktif, pemilik yang sama dengan transaksi asal, serta tanggal target dari H-7 sampai terlambat. Untuk review perangkat fisik, gunakan nomor uji yang sudah diizinkan pada lingkungan terisolasi.

1. Buka **Pengingat Servis** dan pilih **WhatsApp** pada baris kandidat atau **Preview WhatsApp** dari detail. Periksa nama, nomor tujuan, kendaraan, nomor polisi, tanggal dan klasifikasi. Tekan **Batal** untuk keluar dari preview.
2. Tekan **Buka WhatsApp**. Pengingat memeriksa data terkini sebelum tab diarahkan ke Click to Chat. Periksa penerima dan isi pesan sekali lagi di WhatsApp. Jika Anda memutuskan untuk melewati pengiriman, kembali dan tekan **Batal**.
3. Kirim pesan secara manual di WhatsApp, kembali ke halaman pengingat, centang pernyataan pengiriman, isi keterangan jika diperlukan, lalu tekan **Konfirmasi Pengiriman**. Gunakan isi yang sama dengan preview supaya snapshot riwayat mencerminkan pesan yang disiapkan aplikasi.
4. Periksa notifikasi, nomor tujuan, isi pesan, waktu konfirmasi WIB, administrator, dan keterangan di **Riwayat Pengingat**. Setelah dialog ditutup, periksa nilai **Konfirmasi Terakhir** pada daftar. Pencarian, filter dan halaman tetap dipakai selama masih valid.
5. Jika respons konfirmasi terputus, ulangi dengan keterangan yang sama atau gunakan **Periksa Konfirmasi**. Pilih **Akhiri Percobaan** untuk menutup operasi yang belum tersimpan. Untuk pengiriman ulang yang disengaja, mulai dari preview baru.

Template hanya-baca untuk ketiga klasifikasi berbunyi “Halo [nama], kami dari Total Motor Service 2 mengingatkan jadwal servis kendaraan [merek] [model] dengan nomor polisi [nopol] pada [tanggal]. Terima kasih.” Keterangan opsional dengan batas 500 karakter. Preview berlaku 30 menit dalam sesi administrator. Setelah perubahan penerima, kendaraan, atau jadwal yang membatalkan konteks, muat preview baru untuk memeriksa data terbaru. Konfirmasi dengan konteks usang ditolak. Pesan yang sudah dikirim tetap ada di WhatsApp.

Click to Chat membuka aplikasi atau layanan WhatsApp dengan nomor dan pesan yang disiapkan. Administrator bertanggung jawab mengirim pesan dan menyatakan pengiriman. Riwayat memakai waktu konfirmasi server. Informasi pengiriman aktual, penyampaian ke perangkat, dan tanda baca pesan berada di luar jangkauan aplikasi. Uji otomatis mencegat URL eksternal. Pengujian perangkat fisik belum dilakukan. [Keputusan teknis](docs/DECISIONS.md#phase-103--whatsapp-dan-riwayat-konfirmasi) · [Hasil uji](docs/TESTING.md#phase-103--whatsapp-dan-riwayat-konfirmasi)

## Review integrasi Phase 10.4

Jalankan `node tests/authentication.mjs --phase10` dari root setelah memverifikasi skema uji. Runner membuat pelanggan, kendaraan, jasa, suku cadang, stok, transaksi, pembayaran dan jadwal dari alur aplikasi. Runner menggeser tanggal fixture agar jadwal memenuhi syarat, lalu mencegat navigasi `wa.me` di Chrome, mencatat konfirmasi serta memeriksa integritas histori dan pembersihan fixture. Jalankan `node tests/authentication.mjs --reminders --browser` secara bergantian untuk matriks tema dan viewport, kondisi konflik dan pemulihan. Keduanya memakai `total_motor_service_2_test`. [Perintah dan hasil regresi](docs/TESTING.md#phase-104--integrasi-audit-dan-pengujian)

Untuk review manual, ikuti alur Phase 10.3 dengan jadwal dummy yang memenuhi syarat. Periksa tiga KPI, cari kendaraan dan pilih klasifikasi, buka preview, lalu uji **Batal** dan pastikan riwayat tetap sama. Gunakan runner dengan intersep untuk melihat hasil simulasi konfirmasi pada **Konfirmasi Terakhir** dan **Riwayat Pengingat**. Review pengiriman nyata memerlukan nomor uji yang diizinkan. Pengiriman ulang yang disengaja dimulai dari preview baru. Setelah jadwal diganti atau kendaraan ditransfer, buka **Riwayat Pengingat** dari detail transaksi asal di **Riwayat Servis** dan cocokkan snapshot.

Saat administrator memilih **Buka WhatsApp**, nomor tujuan dan pesan preview diteruskan ke WhatsApp melalui URL eksternal `wa.me`. Aplikasi mencatat pernyataan pengiriman manual pada waktu server dan menyimpan isi preview. Perubahan teks di WhatsApp, pengiriman aktual, penyampaian, dan status baca berada di luar jangkauan aplikasi. Jika konteks berubah atau preview kedaluwarsa setelah pesan dikirim, konfirmasi dapat ditolak dan pengiriman tersebut dapat tidak tercatat.

Jalankan `database/audit-transactions.php` dengan PHP 8.3 dan `APP_ENV=local` atau `APP_ENV=test`. Audit agregat baca-saja mencakup histori pengingat serta relasi hasil idempotensi, di samping jadwal, FIFO, HPP, pembayaran dan refund. Kode keluar 1 menandakan selisih yang perlu ditelusuri. [Keputusan audit dan register teknis](docs/DECISIONS.md#phase-104--integrasi-audit-dan-pengujian)

## Pengeluaran Operasional Phase 11.1

Masuk sebagai administrator aktif dan pilih **Keuangan → Pengeluaran** dari sidebar atau menu mobile. Halaman membaca biaya dari tabel `pengeluaran`, dengan tiga KPI global dan daftar 10 hasil per halaman.

1. Untuk review tulis, gunakan server pengujian dengan `APP_ENV=test` dan administrator dummy. Pilih **Tambah Pengeluaran**, lalu isi nama, kategori bebas, tanggal kejadian WIB, nominal dan metode Tunai atau Transfer. Keterangan boleh dikosongkan. Contoh `12.500,50` disimpan sebagai Rp12.501.
2. Temukan catatan dengan pencarian nama atau kategori dan filter tanggal, kategori atau metode. Pastikan hasil daftar berubah saat filter dipakai dan **Reset Filter** mengembalikan hasil awal. KPI tetap menghitung keseluruhan data.
3. Pilih **Aksi → Edit** untuk mengubah catatan atau membaca kembali keterangannya. Periksa tanggal dan nominal di daftar, serta administrator pencatat awal. Perubahan dari formulir lain yang sudah lebih dahulu disimpan memerlukan pembukaan ulang dialog.
4. Periksa tata letak di 1440 px dan 1366 px dengan sidebar terbuka dan ringkas, lalu ulangi pada tablet atau ponsel dan gunakan kedua tema.

Jalankan `node tests/authentication.mjs --expenses --browser` untuk pengujian dengan `total_motor_service_2_test`. Biaya operasional seperti listrik dan air dicatat di sini. Pembelian stok, refund, dan mutasi persediaan mengikuti modul sumbernya. Kontrak internal membaca total periode WIB dan subtotal kategori/metode untuk Phase 11.2. [Arsitektur, aturan dan batas idempotensi](docs/DECISIONS.md#phase-111--expense-management) · [Pengujian](docs/TESTING.md#phase-111--expense-management)

## Financial Reporting Engine Phase 11.2

Administrator aktif dapat membaca `GET /api/laporan?awal=2026-09-01&akhir=2026-09-30` dengan header `Accept: application/json` dan cookie sesi. Backend PHP dapat memakai `(new FinancialReportService($pdo))->read($parameter)` dengan koneksi PDO yang belum membuka transaksi. Seluruh query dalam satu hasil memakai snapshot MySQL baca-saja. Tanggal awal dan akhir wajib diisi dalam format `YYYY-MM-DD` dan inklusif dalam WIB. Laporan aktivitas memakai batas awal hingga sebelum tengah malam setelah tanggal akhir. Laporan posisi mengakumulasi histori sampai cutoff tanggal akhir.

| Parameter `jenis` | Ringkasan | Pilihan parameter `detail` |
|---|---|---|
| `ringkasan` atau tidak diisi | Keenam laporan sekaligus untuk Reports UI dan Dashboard | Semua pilihan di bawah |
| `pendapatan` | Omzet selesai, rincian servis dan retail, subtotal jasa dan suku cadang sebelum diskon, serta diskon | `pendapatan` |
| `laba_rugi` | Omzet, HPP selesai, laba kotor, pengeluaran, kerugian stok, pembatalan dan laba bersih | `pendapatan`, `pembatalan` |
| `arus_kas` | Pembayaran, pembelian, pengeluaran, refund, arus kas bersih, dan rincian Tunai/Transfer | `arus_kas` |
| `piutang` | Piutang selesai, transaksi Proses, dan kewajiban refund pada cutoff | `piutang`, `proses`, `refund` |
| `pengeluaran` | Total, jumlah catatan, kategori dan metode | `pengeluaran` |
| `persediaan` | Unit dan nilai pada cutoff, mutasi menurut jenis/sumber, dan kerugian stok manual | `mutasi`, `stok`, `batch` |
| `transaksi` | Daftar nota pendukung berdasarkan tanggal transaksi, dengan status dan pembayaran pada cutoff | `transaksi` otomatis |

Respons memuat `periode`, `mata_uang`, `ringkasan` dan `definisi`. Gunakan `detail` untuk meminta satu tabel dengan `rekaman`, `jumlah_rekaman`, `page`, `last_page` dan `per_page`. Ukuran halaman 20. Halaman yang melebihi jumlah hasil dikembalikan ke halaman terakhir. Detail `transaksi` juga menerima `jenis_transaksi=servis|retail` dan `status_transaksi=proses|selesai|batal`. Filter berlaku pada tabel detail.

Nominal IDR dikirim sebagai string desimal bertitik dengan dua angka pecahan, misalnya `"120.30"`. Pertahankan sebagai teks untuk pemformatan atau ubah ke `BigInt` satuan sen untuk aritmetika di JavaScript. Di PHP gunakan `Rupiah::formatDecimal()` pada lapisan presentasi. Pada posisi Proses historis, `tagihan` dan `sisa_tagihan` bernilai `null` bila ada transaksi Proses pada cutoff. Jumlah transaksi dan pembayaran hingga cutoff tersedia. Posisi hari berjalan memakai snapshot saat permintaan dibuat.

Jalankan `node tests/authentication.mjs --financial-reports` untuk pengujian MySQL dan HTTP pada `total_motor_service_2_test`. Jalankan runner yang menggunakan skema uji secara bergantian. [Formula dan sumber data](docs/DECISIONS.md#phase-112--financial-reporting-engine) · [Bukti pengujian](docs/TESTING.md#phase-112--financial-reporting-engine)

## Laporan Phase 11.3

Masuk sebagai administrator aktif. Buka **Keuangan → Laporan** di sidebar desktop atau melalui **Menu** di tablet dan ponsel. Satu halaman memuat Ringkasan, Transaksi, Persediaan, Pendapatan, Pengeluaran, Arus Kas, Piutang, dan Laba Rugi. Gunakan panah kiri/kanan atau Home/End untuk memindahkan fokus tab, lalu Enter atau Spasi untuk membuka tab.

Tanggal awal dan akhir wajib diisi dan inklusif dalam WIB. Periode bawaan adalah tanggal 1 bulan berjalan sampai hari ini. Data diperbarui langsung ketika kedua tanggal valid. Periode tetap sama saat berpindah tab. **Reset** mengembalikan periode bawaan. UI menerima rentang lintas bulan/tahun dengan tanggal akhir hingga hari ini, tanpa batas durasi bisnis tambahan.

1. Buka **Transaksi** untuk meninjau daftar nota berdasarkan tanggal pembuatan. Coba filter jenis dan status pada tanggal akhir. Geser halaman rincian dengan tombol sebelumnya/berikutnya jika ada lebih dari 20 hasil.
2. Bandingkan **Pendapatan** berdasarkan tanggal selesai dengan **Arus Kas** berdasarkan tanggal penerimaan dan pengeluaran. Rincian **Laba Rugi** menyediakan transaksi selesai dan pembatalan.
3. Buka **Piutang** untuk membandingkan piutang selesai, transaksi Proses dan kewajiban refund sebagai posisi terpisah. Pada tanggal akhir historis, fokuskan atau ketuk tanda `—` di tagihan Proses untuk melihat penjelasan. Nilai nol yang tersedia tampil sebagai `Rp0`.
4. Buka **Persediaan** untuk melihat posisi stok dan nilai FIFO pada tanggal akhir, lalu pilih rincian mutasi untuk meninjau aktivitas dalam periode. Pada **Pengeluaran**, periksa subtotal kategori dan metode pembayaran.
5. Ulangi dengan tema gelap dan sidebar ringkas atau menu mobile. Bila permintaan gagal, gunakan **Coba Lagi**.

Halaman `/laporan` membaca `GET /api/laporan` menurut tab, rincian dan filter aktif. Nilai Rupiah mempertahankan string desimal dari API dan menggunakan pemformat berbasis `BigInt`, termasuk pecahan dan tanda negatif. Rincian mengikuti paginasi server. Jalankan `node tests/authentication.mjs --financial-reports --browser` untuk uji Chrome dengan skema uji dan fixture mesin laporan. [Bukti pengujian](docs/TESTING.md#phase-113--financial-reports-ui)

## Review integrasi Phase 11.4

Jalankan `node tests/authentication.mjs --financial-integration --browser` pada `total_motor_service_2_test`. Runner mencatat pembelian, servis, retail, pembayaran, retur, refund dan pengeluaran melalui endpoint aplikasi. Fixture mengatur timestamp kejadian untuk menguji cutoff historis lalu membersihkan data dummy. Jalankan runner penulisan pada skema uji secara bergantian.

Untuk audit lokal, jalankan `database/audit-transactions.php` dan `database/audit-inventory.php` dengan `APP_ENV=local` serta PHP 8.3. Audit menampilkan jumlah selisih pada sumber, termasuk mutasi stok di luar siklus transaksi serta catatan pengeluaran tanpa kategori, nama, atau referensi administrator. `tests/financial-reconciliation.php AWAL AKHIR` membandingkan ringkasan dengan sumber yang dihitung terpisah dan memeriksa checksum. Pilih tanggal akhir yang mencakup seluruh pembayaran dan mutasi hingga keadaan batch terkini. Jalankan dengan `--checksum` untuk mengambil checksum 16 tabel sebelum dan sesudah audit. Kode keluar 1 menandakan selisih.

Dashboard dapat memakai `FinancialReportService::read()` dengan periode eksplisit untuk KPI finansial. Hasil audit, perintah regresi lengkap, dan kebutuhan kontrak operasional Dashboard tercatat untuk review. [Bukti pengujian](docs/TESTING.md#phase-114--integrasi-audit-finansial-dan-pengujian) · [Keputusan](docs/DECISIONS.md#phase-114--integrasi-audit-finansial-dan-pengujian)

## DocumentRoot dan perlindungan localhost

`localhost` Laragon menggunakan `C:/laragon/www` sebagai DocumentRoot. Tanpa proteksi root proyek, browser dapat meminta folder internal lewat prefiks `/total-motor-service-2/` meskipun vhost khusus sudah benar. Pada port 80, `.htaccess` di root menolak prefiks itu, termasuk `/total-motor-service-2/public/`. Vhost khusus memberi izin hanya untuk `public/`. `.htaccess` di `public/` mematikan listing direktori, SSI dan CGI, serta menolak file berawalan titik.

Simpan vhost khusus di `C:\laragon\etc\apache2\sites-enabled\total-motor-service-2.test.conf`. Nama file mengikuti nama vhost otomatis Laragon dengan prefiks `auto.` dilepas agar Laragon mempertahankan isinya, sementara `ServerName` menetapkan URL yang disajikan. Cadangkan definisi lama sebelum diganti. Pada komputer Phase 14.1, resolusi `.localhost` berfungsi tanpa perubahan Windows hosts. Periksa bahwa Apache hanya memuat satu definisi proyek dan alamat lama berhenti menyajikan aplikasi. [Dokumentasi Laragon](https://laragon.org/docs/pretty-urls)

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

Pada default vhost port 80, `AllowOverride All` untuk `C:/laragon/www` membuat aturan penolakan root berlaku. Apache target juga mendengarkan HTTP biasa pada port 443 dengan `AllowOverride None`. Untuk menutup jalur tersebut, aturan berikut telah dipasang di konteks server utama, di luar blok `<VirtualHost>`, dalam `C:\laragon\etc\apache2\sites-enabled\total-motor-service-2-access.conf`. Aturan berlaku pada direktori proyek, sedangkan vhost khusus di atas memiliki grant eksplisit untuk `public/`.

```apache
<Directory "C:/laragon/www/total-motor-service-2">
    Require all denied
</Directory>
```

Jika aturan dipasang ulang dengan persetujuan pengguna, cadangkan konfigurasi Apache terkait, periksa sintaks dengan `httpd.exe -t`, lalu muat ulang Apache. Untuk Apache yang dijalankan sebagai proses Laragon, gunakan kontrol Apache di Laragon bila perintah restart service Windows tidak tersedia. Ulangi uji vhost serta jalur `localhost` pada kedua port.

```powershell
curl.exe --noproxy '*' -I http://total-motor-service-2.localhost/
curl.exe --noproxy '*' -I http://total-motor-service-2.localhost/login
curl.exe --noproxy '*' -I http://total-motor-service-2.localhost/assets/css/app.css
curl.exe --noproxy '*' -I http://localhost/total-motor-service-2/public/
curl.exe --noproxy '*' -I http://localhost/total-motor-service-2/docs/PRD.md
curl.exe --noproxy '*' -I http://localhost:443/total-motor-service-2/docs/PRD.md
```

Hasil yang diharapkan adalah `302` pada root, `200` pada login dan CSS dari loopback, serta `403` pada URL dengan prefiks proyek di `localhost`. Koneksi dari alamat non-loopback ditolak oleh vhost. Gunakan HTTP dengan `APP_ENV=local`. Redirect, aset dan Fetch memakai path relatif origin. Cookie sesi bersifat host-only, HttpOnly dan SameSite=Lax. Masuk kembali di hostname baru agar browser membuat sesi di origin tersebut.

## Dashboard Engine Phase 12.1

`GET /api/dashboard` dan `HEAD /api/dashboard` memerlukan sesi administrator aktif. Kirim `Accept: application/json` untuk menerima status 401 saat sesi tidak berlaku. Respons memakai `Cache-Control: no-store`. Parameter tidak valid mengembalikan 422 dengan `message` dan `errors` per kolom.

| Permintaan GET | Cakupan aktivitas (WIB, inklusif) |
|---|---|
| `/api/dashboard` atau `?periode=bulan` | Awal bulan berjalan sampai hari ini. |
| `?periode=hari_ini` | Hari ini. |
| `?periode=minggu` | Senin minggu berjalan sampai hari ini. |
| `?periode=kustom&awal=2024-02-01&akhir=2024-02-29` | Kedua tanggal wajib. Maksimum 366 hari inklusif dengan akhir paling lambat hari ini. |

`zona_waktu` adalah `Asia/Jakarta`, `mata_uang` adalah `IDR`, dan `tanggal_acuan` adalah hari pembacaan operasional terkini. `periode` memuat `jenis`, tanggal `awal`, `akhir`, `cutoff` dan `batas_akhir_eksklusif` pada pukul 00.00 WIB hari berikutnya. `definisi` mengaitkan setiap KPI dan data operasional dengan cakupan `periode`, `cutoff`, atau `terkini`. `definisi_keuangan` merujuk pada rumus Laporan Keuangan.

| KPI | Cakupan | Sumber |
|---|---|---|
| `pendapatan` | Periode | Total setelah diskon dari nota Selesai berdasarkan tanggal selesai. |
| `laba_bersih` | Periode | Laba bersih sederhana Phase 11 dengan HPP FIFO, biaya operasional, kerugian stok manual, dana pembatalan ditahan dan HPP pembatalan. |
| `kas_masuk` | Periode | Ledger pembayaran reguler aktual termasuk DP dan pelunasan berdasarkan tanggal pembayaran. |
| `piutang` | Cutoff | Saldo positif tagihan transaksi Selesai setelah pembayaran sampai batas akhir. |
| `servis_proses` | Terkini | Hitungan transaksi Servis berstatus Proses. |
| `transaksi_selesai` | Periode | Hitungan Servis dan Retail berdasarkan tanggal selesai. |

- `ringkasan_keuangan` memuat nilai kedelapan seri grafik, `piutang` dan `kewajiban_refund` masing-masing dengan `jumlah_transaksi` dan `saldo`, serta posisi `persediaan` dengan `jumlah_sku`, `jumlah_unit`, dan `nilai`. Jumlah refund menghitung nota dengan kewajiban positif. Nilai saldo refund mengikuti Laporan Keuangan.
- `ringkasan_operasional` memuat `servis_proses` dan `transaksi_selesai`. `perhatian` menautkan stok habis dan menipis (SKU aktif, stok 0 atau 1–5), Servis Proses, pengingat eligible (H-7, hari H, lewat jatuh tempo), piutang, dan refund ke modul terkait.
- `grafik.keuangan` memuat `granularitas`, daftar ID `seri`, dan array `bucket` kronologis. Setiap bucket mempunyai `bucket` sebagai tanggal kunci, `awal`, `akhir`, dan objek `nilai`. Seri mencakup `pendapatan`, `hpp_selesai`, `laba_kotor`, `laba_bersih`, `kas_masuk`, `pengeluaran_operasional`, `kas_keluar`, serta `arus_kas_bersih`. Sampai 31 hari memakai bucket harian. Mulai 32 hari memakai bucket bulanan dengan tanggal kunci hari pertama bulan, sedangkan `awal` dan `akhir` menunjukkan bagian bulan yang tercakup. Nilai bucket tanpa kejadian `"0.00"`. `grafik.komposisi_selesai` memuat jumlah nota menurut `servis` dan `retail`.
- `transaksi_terbaru` memuat maksimal lima nota terkini dari seluruh jenis dan status dengan urutan `tanggal DESC, id_transaksi DESC`. Setiap entri berisi `id_transaksi`, `no_nota`, `tanggal`, `jenis`, snapshot `nama_pelanggan` dan `no_polisi`, `total` setelah diskon, `status_transaksi`, `status_pembayaran`, serta `url` menuju detail. Nilai snapshot yang memang kosong berbentuk `null`. `tautan` menyediakan akses ke transaksi baru, daftar transaksi, dan laporan.
- `rincian_operasional` menyediakan tiga daftar kondisi terkini. Setiap daftar memuat `jumlah` seluruh hasil, `baris` yang dibatasi, dan `url` daftar terkait.

| Daftar | Batas dan urutan | Isi baris |
|---|---|---|
| `servis_proses` | 3 Servis berstatus Proses, tanggal pembuatan lalu ID menaik | `id_transaksi`, snapshot `nama_pelanggan` dan `no_polisi`, `total` aktual, `status_transaksi`, dan `url` detail. |
| `stok_perlu_restok` | 5 SKU aktif dengan stok 0–5, stok lalu ID menaik | `id_sparepart`, `nama_sparepart`, `stok`, `satuan`, dan `kondisi_stok` (`habis` atau `menipis`). |
| `pengingat_servis` | 3 jadwal eligible, tanggal servis berikutnya lalu ID menaik | `id_jadwal`, `nama_pemilik_sekarang`, `merek`, `model`, `no_polisi`, `tanggal_servis_berikutnya`, `selisih_hari`, dan `klasifikasi` sesuai modul Pengingat Servis. |

Nominal pada KPI, ringkasan, perhatian, grafik dan nota adalah string desimal dua digit. Komponen yang merender grafik dapat memakai representasi numerik khusus plotting dan mempertahankan string sumber untuk label nominal serta tooltip. `DashboardService` membungkus satu snapshot baca-saja bersama engine finansial, modul transaksi, suku cadang dan pengingat. [Keputusan Phase 12.1](docs/DECISIONS.md#phase-121--dashboard-engine--data-integration) · [Bukti pengujian](docs/TESTING.md#phase-121--dashboard-engine--data-integration)

## Dashboard UI Phase 12.2

Buka `/dashboard` setelah masuk. Enam kartu KPI mengikuti definisi Dashboard Engine. Pendapatan, laba bersih sederhana, kas masuk, dan transaksi selesai mengikuti periode aktif. Piutang menunjukkan nominal pada tanggal akhir. Servis Proses mengikuti kondisi terkini. Ikon pada kartu membuka definisi dan cakupan tanggal.

- Pilih **Hari Ini**, **Minggu**, **Bulan**, atau **Periode**. Bulan berjalan adalah default. Minggu berjalan dimulai Senin. Periode kustom langsung diterapkan saat kedua tanggal valid, maksimum 366 hari inklusif sampai hari ini WIB menurut server. **Muat Ulang** dan **Coba Lagi** memakai periode yang dipilih.
- **Kinerja Keuangan** menyajikan Omzet, HPP, dan Laba Bersih Sederhana. **Arus Kas** menyajikan Kas Masuk, Biaya Operasional, dan Total Kas Keluar. Backend menentukan apakah bucket harian (1–31 hari) atau bulanan (32–366 hari). Arahkan pointer atau ketuk kolom grafik untuk melihat nominal, atau buka **Rincian** dan pilih bucket melalui keyboard.
- **Komposisi Transaksi** menghitung nota Servis dan Retail Selesai. Grafik menampilkan cincin abu-abu dengan angka 0 pada periode kosong. Piutang memakai cutoff periode. Nilai persediaan, piutang, dan kewajiban refund tersedia di Laporan.
- **Transaksi Terbaru** menampilkan sampai lima nota termasuk Batal, dengan snapshot pelanggan dan nomor polisi, total setelah diskon, serta dua status terpisah. Klik nomor nota untuk detail atau **Lihat Semua** untuk daftar. Desktop mempertahankan tabel tujuh kolom di kedua posisi sidebar, dengan gulir lokal saat sempit.
- **Servis Proses**, **Stok Perlu Restok**, dan **Pengingat Servis** memperlihatkan jumlah keseluruhan dan rincian 3/5/3 dari kondisi terkini. **Lihat Semua** membuka masing-masing halaman Transaksi terfilter Servis dan Proses, Suku Cadang, serta Pengingat Servis. Dashboard desktop menyelaraskan tepi bawah ketiga panel. Pada tablet dan ponsel, panel mengikuti tinggi konten dan Akses Cepat tampil pertama di bawah KPI. Pengiriman WhatsApp memakai preview dan konfirmasi manual di halaman Pengingat Servis. [Desain](docs/DESIGN.md#dashboard) · [Bukti pengujian D3 Enhanced](docs/TESTING.md#dashboard-d3-enhanced)

`npm run build` menyiapkan Chart.js 4.5.1 dari npm beserta lisensi lokal. Nominal KPI, tabel, rincian, dan tooltip diformat dari string desimal melalui formatter Rupiah berbasis BigInt. Grafik memakai `Number` untuk koordinat dan label sumbu ringkas, sehingga selisih kecil pada nominal yang sangat besar dapat jatuh pada koordinat yang sama. [Implementasi dan batas presisi](docs/DECISIONS.md#phase-122--dashboard-ui--data-visualization) · [Reproduksi uji dan panduan review](docs/TESTING.md#phase-122--dashboard-ui--data-visualization)

## Verifikasi integrasi Dashboard Phase 12.3

Jalankan `node tests/authentication.mjs --dashboard --browser` untuk Engine dan matriks Chrome, `node tests/authentication.mjs --dashboard-actions` untuk navigasi klik keenam Akses Cepat, `node tests/authentication.mjs --kpi` untuk komponen KPI bersama, serta `node tests/authentication.mjs --financial-integration --browser` untuk pembandingan Dashboard dan Laporan pada fixture Phase 11. Jalankan runner secara bergantian pada `total_motor_service_2_test` agar baseline checksum setiap fixture dapat diperiksa. [Regresi dan bukti Phase 12.3](docs/TESTING.md#phase-123--integrasi-audit-dan-pengujian-dashboard)

Pada profil `APP_ENV=local`, jalankan `php tests/dashboard-audit.php` dengan PHP 8.3 untuk audit baca-saja `total_motor_service_2`. Runner melaporkan agregat rekonsiliasi, kesetaraan Dashboard dan Laporan, eligibility pengingat, serta status checksum 16 tabel. Data simulasi Phase 12.3 tersedia dalam backup privat Phase 14.1. [Keputusan Phase 12.3](docs/DECISIONS.md#phase-123--integrasi-audit-dan-pengujian-dashboard)

## Verifikasi sistem Phase 13.1

Jalankan `node tests/authentication.mjs --phase13-1` secara bergantian dengan runner lain setelah `total_motor_service_2_test` terverifikasi. Runner memakai Chrome headless, fixture dummy yang dibersihkan setelah pengujian, dan intersep `wa.me`. Screenshot dan log lokal berada di `storage/ui-testing/phase13-1/`.

Audit historis `tests/development-simulation-audit.php` memerlukan dataset simulasi yang tercatat di manifest. Gunakan bukti Phase 13.1 untuk data tersebut dan `tests/dashboard-audit.php` untuk database operasional Phase 14.1. [Perintah lengkap dan hasil](docs/TESTING.md#phase-131--system-wide-testing--business-workflow-validation) · [Matriks black-box](docs/TESTING-PHASE-13-1.md)

## Audit dan latihan pemulihan Phase 13.2

Jalankan dari root proyek di Laragon dengan MySQL lokal. Pakai PHP 8.3 dan pastikan `mysql.exe` serta `mysqldump.exe` tersedia di PATH. Atur kredensial setempat melalui `.env` sesuai konfigurasi skema uji. Selesaikan runner lain sebelum drill agar `total_motor_service_2_test` kosong.

```powershell
$tmsPhp = 'C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe'
$env:APP_ENV = 'test'
& $tmsPhp database/migrate.php --verify
node tests/authentication.mjs --phase13-2-security
node tests/authentication.mjs --phase13-2-benchmark
& $tmsPhp tests/phase13-2-restore.php
```

Runner restore mengisi skema uji sementara dengan fixture dummy. Runner membuat dump snapshot privat dengan `mysqldump --single-transaction`, memeriksa akhir dump serta arahan yang dapat mengganti database, lalu menghitung SHA-256. Runner berhenti jika nama target acak `total_motor_service_2_restore_test_<suffix>` sudah ada. PDO dan klien `mysql` memverifikasi nama target sebelum import. Runner mencocokkan migrasi, constraint, jumlah baris, checksum, ledger, FIFO, jadwal, histori pengingat, Dashboard dan Laporan. Runner menghapus skema restore yang dibuatnya, membersihkan fixture sumber, dan memeriksa checksum awal. Dump dummy di `storage/phase13-2-restore-*/` tersedia untuk review.

Backup simulasi lama diverifikasi melalui audit baca-saja manifest dan SHA-256 pada Phase 13.2. Phase 14.1 membuat dan menguji impor tiga backup baru. Checklist penggunaan lokal mencakup runtime, pembatasan akses, akun database, retensi backup dan prosedur pemulihan. [Hasil dan register temuan](docs/TESTING.md#phase-132--security-reliability--performance-audit) · [Checklist kesiapan lokal](docs/RELEASE-READINESS-PHASE-14.md)

## Review kandidat rilis Phase 13.3

Gunakan daftar perintah di TESTING untuk mengulang regresi, benchmark dan audit. Jalankan runner fixture secara serial pada `total_motor_service_2_test` dan gunakan profil `local` hanya untuk audit baca-saja database pengembangan. Bukti otomatis lokal, hasil UAT yang diisi pengguna, serta gerbang target masing-masing tersedia dalam dokumen berikut. [Regresi dan bukti KP](docs/TESTING.md#phase-133--bug-fixing-final-regression--uat) · [Panduan UAT dan perangkat](docs/UAT-PHASE-13-3.md) · [Checklist kesiapan rilis](docs/RELEASE-READINESS-PHASE-14.md)

## Dokumen proyek

- [PRD](docs/PRD.md) dan [DESIGN](docs/DESIGN.md) memuat kebutuhan, aturan bisnis, serta spesifikasi UI/UX.
- [DATABASE](docs/DATABASE.md) mendokumentasikan skema MySQL aktual, batas constraint, dan desain transaksi lintas tabel.
- [ROADMAP](docs/ROADMAP.md) dan [PROGRESS](docs/PROGRESS.md) memuat urutan phase dan progres aktual.
- [TESTING](docs/TESTING.md) dan [DECISIONS](docs/DECISIONS.md) menyimpan bukti pengujian, kendala, serta keputusan.
- [AGENTS](AGENTS.md) memuat instruksi kerja pengembangan modular.
