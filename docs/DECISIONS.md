# Register keputusan

## Keputusan bisnis

Rujukan resmi adalah [PRD v1.1 §11](PRD.md). Phase 01 tidak menetapkan perubahan bisnis.

| ID | Keputusan | Status |
|---|---|---|
| D01 | Stok dialokasi saat penggunaan aktual atau penyelesaian sisa, tanpa reservasi. Perubahan item bebas hanya sebelum pembayaran/alokasi. | Disetujui |
| D02 | Refund berdasar kesepakatan dan dapat bertahap, dengan dana ditahan serta HPP barang tidak kembali terpisah. | Disetujui |
| D03 | Retail kredit wajib pelanggan. Retail selesai saat barang diserahkan. | Disetujui |
| D04 | Servis tanpa interval mempertahankan jadwal lama. | Disetujui |
| D05 | Transfer pemilik menonaktifkan jadwal lama dan mempertahankan snapshot transaksi. | Disetujui |
| D06 | Bulan kalender dengan batas akhir bulan, WIB, pembulatan half-up rupiah, dan cutoff historis. | Disetujui |
| D07 | Pembelian stok dibayar langsung, stok awal tanpa kas keluar. Dua atribut tambahan persediaan disetujui. | Disetujui sebagai baseline, praktik bengkel belum diverifikasi |
| D08 | Laba sederhana, biaya operasional/nonpenjualan/pembatalan terpisah, tanpa tutup buku. | Disetujui |
| D09 | Validasi migrasi, constraint, locking, dan histori pada database target. | Phase 02 terverifikasi dengan fixture MySQL. Uji alur dan konkurensi tingkat modul mengikuti Phase 06–09. |
| D10 | Identitas resmi bengkel, alamat, telepon, dan praktik aktual. | Terbuka, verifikasi sebelum finalisasi nota dan deployment |

## Temuan acuan

| Temuan | Tindak lanjut |
|---|---|
| U05 di PRD §10 masih menyebut keputusan terbuka untuk retail kredit anonim. | Gunakan PRD §5.3 dan D03 yang disetujui. Saat Phase 07 uji retail lunas tanpa pelanggan dan tolak retail belum lunas tanpa pelanggan. Catat perbedaan redaksi untuk revisi dokumen yang disetujui. |
| DBML/ERD Gambar 4.14 dan artefak mockup Figma/Stitch disebut dalam acuan, tetapi filenya tidak tersedia di workspace. | DBML Phase 02 dibangun dari baseline tekstual dan metadata MySQL. Tinjau mockup jika tersedia saat Phase 03. |
| DESIGN §6 belum menyebut sumber mutasi dan metode pembayaran pada form stok masuk. | Pada Phase 06, gunakan PRD §6.1 sebagai aturan wajib pembelian dan tinjau bagaimana form membedakan pembelian dari stok awal. |
| DESIGN §7 berisi urutan fase Figma, sedangkan PRD §9 merangkum urutan implementasi. | Gunakan [roadmap pengembangan](ROADMAP.md) Phase 00–15 dari instruksi pengguna. |

## Keputusan teknis Phase 01

| ID | Keputusan dan alasan |
|---|---|
| T01 | Gunakan autoload `App\` ke `app/` dan kapitalisasi yang sama dengan folder/kelas untuk mendukung lingkungan case-sensitive. Struktur starter dipakai sebagai dasar. |
| T02 | Konfigurasi umum di `config/app.php`. `APP_ENV` dipilih dari environment proses, lalu `.env` berformat INI, lalu default `production`. Nilai yang diizinkan `local`, `test`, `production`. Error publik tetap generik di seluruh lingkungan. |
| T03 | Log internal berisi waktu WIB, tipe kesalahan, nama file, dan baris. Penulisan memakai lock file dan fallback logger PHP. Pesan mentah, trace, serta data input dikeluarkan dari log untuk menjaga privasi. |
| T04 | Vhost Laragon yang ada memakai `public/`. Aturan Apache di root menutup akses lewat default `localhost` port 80, dan aturan di `public/` mematikan directory listing, SSI dan CGI serta menolak file tersembunyi. Port 443 memakai konfigurasi server utama yang mengabaikan `.htaccess`. Setelah pengguna menyetujui, tambahkan include `total-motor-service-2-access.conf` dengan `Require all denied` khusus direktori proyek. Vhost HTTP yang sudah ada memberi izin eksplisit ke `public/`. Pengaturan TLS lokal tidak diubah. |
| T05 | Inisialisasi Git lokal pada `main`. Rahasia serta artefak runtime diabaikan, dengan contoh environment dan penanda direktori log disertakan. |
| T06 | Pertahankan halaman setup dan CSS diagnostik. Tailwind dan library UI mengikuti phase pemakaiannya. |

## Keputusan teknis Phase 02

| ID | Keputusan dan dampak |
|---|---|
| T07 | Gunakan InnoDB, `utf8mb4_0900_ai_ci`, PK INT auto-increment, uang DECIMAL(15,2), dan enum baseline. Nullability, default, indeks dan CHECK fisik berasal dari PRD dan dicatat di DATABASE.md serta DBML. ERD/laporan KP memakai 15 tabel, 122 atribut, dan 22 FK yang sama. |
| T08 | Pada FK historis, gunakan `ON DELETE RESTRICT` atau `NO ACTION` bawaan InnoDB untuk kolom yang dipakai CHECK. Keduanya menolak penghapusan induk bersejarah. CHECK memvalidasi kondisi satu baris. Rekonsiliasi, transisi dan locking lintas tabel menjadi tanggung jawab modul pada fase pemakai. |
| T09 | Cocokkan SQL kanonik dengan `SHOW CREATE TABLE` sebelum menambah tabel yang belum ada. Posisi auto-increment dikecualikan dari perbandingan. Advisory lock menserialkan runner dan keberadaan tabel yang cocok menjadi penanda kemajuan DDL. Skema cukup memakai 15 tabel bisnis. |
| T10 | Koneksi PDO memakai konfigurasi sesuai environment, native prepared statements, exception mode, FK aktif, mode SQL ketat, charset utf8mb4, dan sesi WIB. Seeder hanya tersedia di local/test, mempertahankan username yang sudah ada, dan menerima rahasia admin dari proses. |
| T11 | ERD pengganti untuk BAB IV bersumber dari DBML yang diselaraskan terhadap SQL aktual. Dokumentasi KP membedakan skema fisik, hasil fixture MySQL dan pengujian fitur aplikasi. Ketentuan D01–D08 dan spesifikasi desain tetap menjadi acuan fitur. |

## Keputusan teknis Phase 03

| ID | Keputusan dan dampak |
|---|---|
| T12 | Gunakan Tailwind CSS dan CLI 4.3.2, Poppins 5.3.1 melalui Fontsource, serta Lucide Static 1.89.0. Pin versi melalui lockfile dan simpan aset publik hasil build agar PHP dapat berjalan langsung dengan aset lokal. |
| T13 | Layout PHP berbagi konfigurasi navigasi dan komponen. Sidebar desktop digunakan mulai 1024 px, tablet/mobile memakai drawer dan navigasi bawah, serta tabel beralih ke kartu pada 600 px ke bawah. Data dummy showcase dapat dipakai sebagai ilustrasi implementasi UI dalam laporan KP. |
| T14 | Daftarkan `/dev/ui` melalui front controller dengan allowlist `APP_ENV=local`. Route hanya menerima GET dan HEAD. Notifikasi, akun, konfirmasi, dan menu bisnis adalah demonstrasi UI. |
| T15 | Terapkan preferensi tema sebelum pemuatan CSS dan gunakan preferensi sistem sampai pengguna memilih tema. Simpan hanya nilai tema dan kondisi sidebar di localStorage. Gunakan dialog native untuk fokus, Escape, dan pemblokiran interaksi di latar. |
| T16 | Badge Belum Bayar memakai varian danger dan label eksplisit. Label Dikonfirmasi Manual berfungsi sebagai contoh representasi konfirmasi pengiriman berdasarkan PRD. Komponen khusus modul pada DESIGN seperti combobox item, grafik, dan preview nota mengikuti phase pemakainya. |

## Keputusan teknis Phase 04

| ID | Keputusan dan dampak |
|---|---|
| T17 | Gunakan tabel `users` dan seeder Phase 02. Login menggunakan username yang di-trim dan password utuh. Prepared statements dan pesan generik menjaga alur tetap sama untuk akun tidak dikenal, nonaktif, dan password salah. Rute internal memeriksa status akun setiap permintaan. |
| T18 | Sesi file PHP terisolasi per environment, timeout idle 30 menit, dan masa absolut 12 jam. Keduanya dapat dikonfigurasi. ID diregenerasi pada login dan ketika kredensial sesi harus diperbarui. Cookie cookie-only, HttpOnly, SameSite=Lax dan Secure saat server mengonfirmasi HTTPS. Rute aplikasi produksi membutuhkan HTTPS. |
| T19 | CSRF 32 byte acak disimpan dalam sesi dan diperiksa dengan `hash_equals()` pada metode mutasi. Form mengirim `_csrf` dan Fetch mengirim `X-CSRF-Token`. Kegagalan mengembalikan 403 dalam HTML atau JSON. Logout hanya menerima POST. |
| T20 | Mulai jendela 15 menit pada kegagalan pertama. Batas bawaan 5 untuk pasangan username dan sumber, dengan batas tambahan 30 lintas username dari sumber yang sama. Identitas diturunkan sebagai hash dan sumber memakai `REMOTE_ADDR`. File state dibagi ke 16 kelompok dengan lock eksklusif dan penggantian atomik. Entri kedaluwarsa dibersihkan ketika kelompok diakses. Rancangan berlaku pada satu host dengan filesystem lokal. |
| T21 | Root mengarahkan ke login atau dashboard sesuai sesi. Dashboard sementara memakai shell Phase 03 dengan nama administrator dan pemberitahuan status pengembangan. Showcase `/dev/ui` tetap khusus lokal dan bersumber dari fixture statis. Login memakai ilustrasi otomotif lokal dari aset Lucide dan token warna Phase 03 sambil menunggu foto yang memiliki izin penggunaan. |
| T22 | Bukti Phase 04 untuk laporan KP memakai akun dummy yang dibuat di skema test, proses PHP loopback, dan tangkapan layar login. PRD, DESIGN, ERD dan DDL 15 tabel tetap menjadi baseline yang disetujui. |
| T23 | Seeder administrator menerima `ADMIN_NAME` opsional melalui environment proses untuk menyimpan nama tampilan saat INSERT. Akun baru aktif dan akun dengan username yang sudah ada dipertahankan. Verifikasi akun operator cukup membaca nama, username, dan status. |

## Keputusan teknis Phase 05.1

| ID | Keputusan dan dampak |
|---|---|
| T24 | KF-03 dan KF-31 memakai tabel `pelanggan` yang tersedia. Nama dipangkas dan spasi antarkata diringkas dengan batas 100 karakter. Terima nomor seluler Indonesia berawalan 08, 62, atau +62, dengan spasi, titik, tanda kurung, atau tanda hubung sebagai pemisah. Simpan `628` diikuti digit 1–9 dan 7–10 digit berikutnya, siap dipakai sebagai bagian nomor pada URL `wa.me`. Validasi memeriksa format. Nomor boleh dipakai oleh lebih dari satu pelanggan. Simpan alamat kosong sebagai `NULL`. |
| T25 | Daftar mengurutkan nama lalu ID, dengan 10 pelanggan per halaman. Ringkasan global, hitungan hasil filter dan baris halaman memakai satu snapshot baca MySQL. Pencarian dan paginasi mengirim parameter lewat badan POST agar kata kunci WhatsApp tidak ikut dalam URL. |
| T26 | Edit, status, dan hapus memeriksa data aktual di bawah kunci baris InnoDB. Versi yang diterima modal mendeteksi edit yang sudah kedaluwarsa. Hapus memerlukan konfirmasi dan hanya tersedia tanpa kendaraan dan referensi transaksi. Pemeriksaan server dan FK RESTRICT/NO ACTION menjaga referensi yang masuk bersamaan. Penonaktifan hanya memperbarui `is_active` pelanggan. Riwayat transaksi dan pengingat mengikuti transaksi asal sehingga pergantian pemilik kendaraan tidak memindahkan atribusi riwayat. |
| T27 | Selama penyimpanan modal menahan submit ganda. Server mengingat 64 kunci tambah terakhir per sesi PHP dan mengembalikan ID semula untuk permintaan ulang dengan kunci yang sama. Pencegahan pengulangan ini bergantung pada sesi dan hasil penyimpanan sesi pada host yang sama. |
| T28 | Penerapan KF-31 pada modul kendaraan dan transaksi berikutnya perlu membatasi pemilihan transaksi baru ke pelanggan aktif serta kendaraan aktif milik pelanggan aktif yang dipilih. Kendaraan milik pelanggan nonaktif tetap dapat dibaca dari master dan riwayat. Status kendaraan tetap dikelola tersendiri. Guard harus berlaku juga saat validasi server menyimpan transaksi. |

Catat setiap perubahan berikutnya beserta alasan, status persetujuan, dan dampaknya pada skema, UI, pengujian serta dokumen KP. Amandemen acuan yang disetujui memerlukan persetujuan pengguna.
