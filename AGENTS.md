# Instruksi pengembangan Total Motor Service 2

Proyek Kerja Praktik untuk sistem informasi manajemen internal Bengkel Mobil Total Motor Service 2. Pengguna sistem adalah administrator bengkel. Antarmuka berbahasa Indonesia, memakai zona waktu `Asia/Jakarta` dan mata uang `IDR`. Pengingat servis WhatsApp mengikuti alur manual di PRD.

## Acuan dan stack

- Baca `docs/PRD.md` untuk kebutuhan dan aturan bisnis, `docs/DESIGN.md` untuk UI/UX, serta `docs/ROADMAP.md`, `docs/PROGRESS.md`, dan `docs/DECISIONS.md` untuk scope, status, serta keputusan. Gunakan `docs/DATABASE.md` sebagai dokumentasi turunan baseline data dan `docs/TESTING.md` untuk rencana serta bukti uji.
- Pertahankan aturan bisnis yang disetujui. Catat konflik atau detail yang belum diputuskan dan selesaikan dengan persetujuan pengguna sebelum mengimplementasikan bagian yang terdampak.
- Gunakan PHP Native 8.3, MySQL 8 (InnoDB, `utf8mb4`), PDO prepared statements, HTML5, Tailwind CSS, Vanilla JavaScript dengan Fetch API, Chart.js, Poppins, Lucide Icons, dan Git. Ikuti desain desktop/mobile serta light/dark. Laravel, React, dan Vue berada di luar stack.
- Lingkungan pengembangan adalah Windows dan Laragon. Gunakan `C:\laragon\bin\php\php-8.3.37-nts-Win32-vs16-x64\php.exe` saat PATH menunjuk PHP versi lain. Prosedur lokal tersedia di `README.md`.

## Arsitektur dan standar kode

| Lokasi | Tanggung jawab |
|---|---|
| `public/` | DocumentRoot tunggal, front controller dan aset yang boleh diakses browser. |
| `app/Controllers/` | Menerima request, memanggil service, dan membentuk response. |
| `app/Services/` | Aturan bisnis, koordinasi operasi, batas transaksi, dan konsistensi data. |
| `app/Repositories/` | Query dan pemetaan data melalui PDO. |
| `app/Models/` | Representasi data domain dan nilai yang diperlukan modul. |
| `app/Middleware/` | Pemeriksaan lintas route, termasuk sesi, autentikasi, dan CSRF. |
| `app/Helpers/`, `app/Views/` | Helper lintas modul dan template/komponen presentasi yang dapat digunakan kembali. |
| `config/`, `routes/` | Konfigurasi internal dan definisi rute. |
| `database/`, `storage/`, `tests/`, `docs/` | Migrasi/seeder dummy, artefak runtime privat, pengujian, dan dokumentasi. |

- Mulai file PHP dengan `declare(strict_types=1);`. Gunakan namespace `App\` dan samakan kapitalisasi folder, nama kelas, serta nama file. Manfaatkan bootstrap bersama.
- Gunakan penamaan jelas, fungsi terfokus, dan komponen reusable. Pertahankan perilaku pemanggil yang sudah bekerja. Validasi dan normalisasi input di server. Untuk uang, gunakan integer/decimal dan pembulatan yang ditetapkan PRD.
- Terapkan transaksi, rollback, locking, dan pencegahan request ganda saat integritas operasi memerlukannya. Jaga snapshot historis dan uji perubahan terhadap data yang dibuat sebelumnya.

## Keamanan

- Arahkan DocumentRoot ke `public/`. Periksa juga akses melalui default `localhost` setiap kali konfigurasi web server berubah. Simpan konfigurasi, log, tes, dan data di luar DocumentRoot.
- Gunakan PDO prepared statements, escaping sesuai konteks output, dan CSRF token yang diverifikasi di server untuk mutasi. Periksa autentikasi pada rute internal, regenerasi ID sesi saat login, dan gunakan pengaturan cookie serta HTTPS sesuai deployment.
- Simpan hash dengan `password_hash()` dan periksa dengan `password_verify()`. Rahasia, kredensial, token sesi, nomor WA dan data pribadi tidak boleh masuk Git atau log. Gunakan data dummy untuk pengembangan, demo, dan pengujian.
- Minta persetujuan sebelum menghapus database/data pengguna, mengubah konfigurasi global Windows/Laragon, atau mengubah baseline dan scope. Commit dilakukan setelah pemeriksaan hasil. Remote dan push memerlukan instruksi pengguna.

## Alur kerja dan Definition of Done

1. Kerjakan satu phase sesuai roadmap dan satu modul sampai selesai. Tetapkan scope dan kriteria penerimaan dari PRD sebelum implementasi.
2. Uji jalur normal, input invalid, kondisi negatif, dan regresi yang relevan. Untuk modul data, gunakan fixture dummy yang terisolasi dan uji constraint, transaksi, konkurensi, serta rekonsiliasi jika berlaku. Untuk UI, uji viewport, tema, dan status interaksi sesuai DESIGN.
3. Jalankan lint PHP untuk perubahan PHP, environment test bila fondasi berubah, dan smoke HTTP bila entry point atau proteksi akses berubah. Catat command, output ringkas, status aktual, dan kendala di `docs/TESTING.md`. Tandai pengujian yang belum berjalan secara eksplisit.
4. Sebuah phase selesai ketika deliverable sesuai scope tersedia, kriteria penerimaan relevan telah diuji dan lulus, serta kendala yang memengaruhi phase sudah ditangani. Catat cakupan, perubahan, hasil, dan pekerjaan tertunda pada `docs/PROGRESS.md` dan `docs/DECISIONS.md`, lalu ajukan hasil untuk review pengguna.
5. Jangan mulai phase berikutnya sebelum phase sebelumnya selesai, diuji, dan ditinjau sesuai arahan pengguna. Jika perlu mengubah keputusan, dokumentasikan alasan dan dampaknya pada PRD, ERD/database, UI, pengujian, dan laporan KP sebelum memperbarui acuan yang disetujui.
