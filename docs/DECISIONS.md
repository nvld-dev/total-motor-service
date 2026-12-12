# Register keputusan

## Keputusan bisnis

Rujukan resmi adalah [PRD v1.3 §11](PRD.md#11-register-keputusan-v13).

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
| T21 | Root mengarahkan ke login atau dashboard sesuai sesi. Dashboard sementara memakai shell Phase 03 dengan nama administrator dan pemberitahuan status pengembangan. Showcase `/dev/ui` tetap khusus lokal dan bersumber dari fixture statis. Login memakai gambar WebP lokal sebagai latar layar penuh dengan overlay gelap dan form Phase 03. |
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

## Keputusan teknis Phase 05.2

| ID | Keputusan dan dampak |
|---|---|
| T29 | KF-04 dan KF-31 memakai tabel kendaraan yang tersedia. Nomor polisi dikapitalisasi dan semua spasi dihapus agar variasi seperti B 1234 XYZ dan b1234xyz memakai satu nilai. Cek berbasis normalisasi juga mencakup nomor lama yang masih berspasi. UNIQUE bawaan menjaga dua request penulisan bersamaan. Batas nomor polisi 15 karakter setelah normalisasi. Merek dan model dirapikan dan dibatasi masing-masing 50 karakter. Tahun kosong menjadi NULL. Tahun empat digit menerima 1901 sampai tahun berjalan WIB ditambah satu untuk tahun model, maksimal 2155. |
| T30 | Controller, service, repository dan view kendaraan dipisah. Ringkasan global, hitungan filter, dan 10 baris per halaman konsisten dalam satu snapshot baca. Ringkasan aktif hanya menghitung status kendaraan. Pemilih mengambil hingga 20 pelanggan aktif per pencarian nama/WhatsApp dengan badan POST dan mengecualikan pemilik awal ketika transfer. Server memeriksa ulang ID, status, dan perbedaan pemilik saat menyimpan. |
| T31 | Transfer mengunci pelanggan tujuan lalu kendaraan. Perubahan status pelanggan bersaing pada kunci pelanggan yang sama. Kunci kendaraan dan versi modal menertibkan transfer bersamaan. Dalam transaksi yang sama, UPDATE kedua menonaktifkan semua jadwal aktif lewat FK transaksi kendaraan. Rollback juga membatalkan perubahan pemilik. FK pelanggan transaksi, snapshot transaksi, log pengingat, serta jadwal berstatus selain aktif dipertahankan. Phase jadwal perlu memakai kunci kendaraan yang sama saat membuat atau mengganti jadwal. |
| T32 | Kebijakan pengingat untuk review. Menonaktifkan kendaraan hanya mengubah status kendaraan dan mempertahankan status jadwal. Pengaktifan kendaraan dapat dilakukan dengan pemilik nonaktif karena status dikelola terpisah. Phase transaksi dan pengingat harus memeriksa kendaraan serta pemilik aktif saat seleksi dan pada server saat menyimpan atau mengonfirmasi tindakan. Jadwal yang sebelumnya dinonaktifkan tetap nonaktif ketika kendaraan diaktifkan atau pemilik lama kembali. Jadwal yang masih berstatus aktif baru layak dipertimbangkan untuk pengingat ketika kendaraan dan pemiliknya sama-sama aktif. |
| T33 | Hapus permanen memerlukan konfirmasi dan kunci baris kendaraan, pemeriksaan referensi transaksi, serta FK NO ACTION. Detail menjelaskan alasan jika penghapusan terhalang dan menunjukkan penonaktifan sebagai alternatif. Form menahan submit selama request aktif dan server menyimpan 64 kunci tambah terakhir per sesi. Seluruh pencarian dan mutasi POST memerlukan CSRF. |

## Keputusan teknis perbaikan shell dan dropdown

| ID | Keputusan dan dampak |
|---|---|
| T34 | Sidebar desktop memakai posisi tetap dan tinggi viewport dinamis. Grid shell menyisihkan kolom sesuai lebar sidebar. Hanya navigasi di bawah logo yang dapat digulir. Header logo dan topbar berbagi token tinggi 64 px. |
| T35 | Komponen dropdown mempertahankan semantik disclosure native dan menempatkan panel dengan Popover API. Penempatan memakai batas viewport, topbar dan navigasi bawah untuk menu dalam konten. Jika kedua sisi sempit, panel memakai sisi dengan ruang lebih besar dan bergulir secara internal. CSS menyediakan posisi tetap sebagai fallback. Pemulihan fokus menggunakan preventScroll. Komponen ini dipakai oleh menu aksi pelanggan, kendaraan, dropdown topbar dan showcase. |

## Finalisasi format dan fokus Phase 05.2

- Penyimpanan nomor polisi menggantikan format ringkas pada T29 dengan kapital dan satu spasi antarkelompok untuk pola umum. Pemisah pada format khusus dipertahankan. Normalisasi menahan inferensi kelompok untuk awalan diplomatik CD dan CC yang memakai kode negara. Model `LicensePlate` menjadi acuan tampilan master dan pembanding untuk pemilih kendaraan mendatang. Snapshot transaksi tetap memakai nilai historis. [Lampiran registrasi kendaraan](https://peraturan.bpk.go.id/Download/219644/Perpol%20No.%207%20th%202021%20ttg%20regident_lampiran.pdf#page=18)
- Tambah dan edit mengambil satu kunci eksklusif per skema sebelum transaksi dimulai. Pemeriksaan canonical memakai huruf kapital tanpa spasi dan kolasi MySQL yang sudah berlaku. Kunci dilepas setelah commit atau rollback. Row lock dan indeks UNIQUE bawaan tetap digunakan. Penulisan nomor polisi melalui aplikasi harus mengikuti mekanisme ini pada server MySQL yang sama. [MySQL locking functions](https://dev.mysql.com/doc/refman/8.0/en/locking-functions.html)
- Audit lokal tersedia dalam mode baca-saja untuk mendeteksi kendaraan lama, kandidat konflik, dan data yang gagal divalidasi. Perubahan massal menunggu persetujuan. Form edit menyimpan format baru per kendaraan.
- Field yang fokus memakai border Automotive Orange setebal 1 px dengan radius 8 px. Pesan dan atribut validasi tetap aktif. Saat fokus berpindah, field yang invalid kembali memakai border error. Mode forced colors menggunakan indikator sistem di sisi dalam.

## Keputusan teknis Phase 05.3

| ID | Keputusan dan dampak |
|---|---|
| T36 | `SparepartController`, `SparepartService`, `SparepartRepository`, model format tampilan dan template PHP memakai tabel `sparepart` baseline untuk KF-05 serta perubahan status dan hapus aman pada KF-31. Rute internal `/suku-cadang`, `/suku-cadang/cari`, `/suku-cadang/rekaman` dan `/suku-cadang/status` memakai autentikasi dan CSRF dari router. Rincian UI serta rute tercatat di README. |
| T37 | Kode wajib dan unik dalam kolasi MySQL baseline. Pangkas whitespace di ujung dan ubah ke huruf kapital, pertahankan spasi internal, tanda baca, dan nol di awal. Cek kode lama yang masih memiliki spasi tepi dan gunakan indeks UNIQUE untuk penulisan bersamaan. Batas karakter berturut-turut untuk kode, nama, kategori serta satuan adalah 50, 100, 50 dan 20. Kategori kosong menjadi `NULL`. Server menolak atribut di luar operasi yang diminta. |
| T38 | Master baru menyimpan `stok = 0`, `is_active = 1`, dan `harga_beli = 0.00` sebagai nilai awal yang memenuhi `NOT NULL` dan CHECK harga nonnegatif. Nilai 0 pada master tanpa penerimaan stok ditampilkan sebagai belum tersedia. Penerimaan aktual dengan harga 0 tetap dapat ditampilkan sebagai Rp0. Harga jual awal disimpan sebagai `DECIMAL(15,2)` dalam rupiah utuh. API menerima integer atau teks desimal hingga dua digit pecahan dan membulatkan half-up dengan integer. Nominal di atas Rp9.999.999.999.999 setelah pembulatan ditolak. Penyimpanan master awal hanya menulis baris `sparepart`. Keputusan ini sesuai KF-05, aturan persediaan PRD, D06 dan constraint aktual. |
| T39 | Ringkasan global, kategori, hitungan filter serta daftar 10 baris dibaca dalam satu snapshot. Total mencakup semua SKU dan kartu operasional menghitung SKU aktif. Kondisi habis (0), menipis (1–5) dan tersedia (>5) dapat difilter terpisah dari status. Harga dan jumlah tampil di tabel desktop atau kartu pada viewport di bawah 1.024 px. Detail menghitung mutasi, batch, riwayat harga dan item transaksi yang benar-benar ada. |
| T40 | Edit, status dan hapus memeriksa versi master dan mengunci baris induk. Satuan dipertahankan ketika SKU memiliki saldo, mutasi atau item transaksi. Batch serta alokasi mengacu melalui persediaan. Hapus memerlukan konfirmasi, saldo nol, dan tidak boleh memiliki referensi `persediaan`, `transaksi_detail` atau `riwayat_harga`. FK menertibkan insert referensi yang bersamaan. Penonaktifan hanya mengubah `is_active`. Modal mengunci tombol selama menyimpan dan 64 tanda terima tambah terakhir per sesi membantu menanggapi pengulangan payload dengan kunci yang sama. |
| T41 | Phase 06 mencatat penerimaan aktual, menyelaraskan saldo master dan batch, memperbarui modal terbaru, serta mencatat harga lama/baru, waktu dan admin saat harga berubah. Perubahan identitas master tidak menulis snapshot transaksi. Pada phase transaksi, pencarian kode dan penyimpanan penjualan baru harus memeriksa ulang `is_active` pada server. Alur pengembalian dan penyesuaian historis tetap perlu membaca SKU nonaktif. |

## Perbaikan UI Phase 05.3

| ID | Keputusan dan dampak |
|---|---|
| T42 | Daftar Pelanggan, Kendaraan dan Suku Cadang berbagi komponen `live-filter` dan `setupListing`. Pengetikan memakai debounce 350 ms. Pilihan, reset dan paginasi mengirim Fetch langsung. Form tetap terpasang untuk menjaga fokus dan kursor ketika ringkasan serta hasil berubah. Request sebelumnya dibatalkan dan hanya respons terbaru yang dipakai. Indikator pemuatan memakai ruang tetap. Aksi pada hasil lama dijeda saat daftar diperbarui, dan `Coba Lagi` mempertahankan filter jika permintaan gagal. Rute POST `/cari` tetap digunakan sesuai T25 agar kata kunci sensitif berada di badan permintaan. |
| T43 | Tabel suku cadang memakai lebar minimum 1.050 px dengan ruang sedikitnya 160 px untuk nama dan 110 px untuk kategori. Sel memakai padding horizontal 10 px dan font 13 px. Header bisa membungkus dan nilai panjang memakai elipsis serta judul lengkap. Jika ruang kurang, gulir terjadi di pembungkus tabel dan kolom Aksi tetap di tepi kanan. Tablet serta ponsel menampilkan kartu. |

## Keputusan teknis Phase 05.4

| ID | Keputusan dan dampak |
|---|---|
| T44 | KF-06 dan bagian jasa dari KF-31 memakai empat atribut baseline `jasa`. `ServiceItemController` membentuk respons, `ServiceItemService` memvalidasi perubahan dan mengatur transaksi, serta `ServiceItemRepository` menjalankan prepared statement. Ringkasan global, hitungan filter, dan 10 hasil per halaman dibaca dalam satu snapshot MySQL. Daftar terurut menurut nama lalu ID. Form POST, debounce 350 ms, pagination, dan dialog memakai alur bersama Master Data. |
| T45 | Nama wajib dengan maksimal 100 karakter setelah normalisasi spasi. Nama yang sama dapat disimpan dan record dibedakan oleh ID. Jasa baru berstatus Aktif. API menerima harga nonnegatif sebagai integer atau teks desimal hingga dua angka pecahan. Tarif baru dibulatkan half-up ke rupiah utuh dan disimpan sebagai DECIMAL(15,2) hingga Rp9.999.999.999.999 setelah pembulatan. Form menerima koma desimal. Harga lama dengan pecahan tetap tampil utuh dan dapat dipertahankan saat hanya nama diedit. |
| T46 | Update nama dan tarif menulis baris `jasa` saja. Snapshot `transaksi_detail` tetap memakai nilai historis. Riwayat harga dan HPP jasa mengikuti baseline yang mengaitkan riwayat harga dengan sparepart dan menetapkan HPP detail jasa nol. Detail menghitung transaksi berbeda yang merujuk ke jasa dan menu Hapus tersedia ketika jasa bebas referensi. |
| T47 | Edit, perubahan status, dan hapus memeriksa versi data di bawah kunci baris InnoDB. Hapus memerlukan konfirmasi, pemeriksaan referensi, dan FK `fk_detail_jasa` NO ACTION. Penolakan menunjukkan status Nonaktif sebagai alternatif. Tombol simpan dikunci ketika request berjalan. Server menggunakan hingga 64 tanda terima tambah per sesi untuk menanggapi replay dengan kunci dan payload yang sama. |
| T48 | Pada Phase 07, pilihan transaksi baru harus memuat jasa aktif dan server harus memeriksa ulang status serta mengambil nama dan tarif berlaku di bawah kunci baris jasa sebelum menyimpan snapshot, dalam transaksi penyimpanan yang sama. Detail historis tetap dapat dibuka saat jasa nonaktif. Penerapan guard pada jalur POS menunggu implementasi Phase 07. |

Catat setiap perubahan berikutnya beserta alasan, status persetujuan, dan dampaknya pada skema, UI, pengujian serta dokumen KP. Amandemen acuan yang disetujui memerlukan persetujuan pengguna.

## Keputusan Phase 06.1 — Persediaan dan stok masuk

| ID | Keputusan dan dampak |
|---|---|
| T49 | Pengguna menyetujui stok awal sekali per SKU sebelum mutasi pertama. Mutasi stok awal menyimpan modal dan membentuk batch tanpa metode pembayaran. Pembelian menyimpan harga aktual dan wajib Tunai atau Transfer. Phase 11 menggunakan `persediaan.sumber_mutasi = 'pembelian'` sebagai sumber kas keluar persediaan menurut tanggal mutasi. Nilai pembelian tidak dicatat ke `pengeluaran`. |
| T50 | Pengguna menyetujui tanggal penerimaan lampau hingga waktu sekarang dalam WIB. Kolom kosong memakai waktu pencatatan setelah kunci SKU diperoleh. Harga beli master mengikuti pembelian dengan `tanggal` terbaru, lalu `id_persediaan` terbesar ketika waktu sama. Harga stok awal mengisi harga master sebelum ada pembelian. Pembelian pertama mengambil alih meskipun tanggal efektifnya lebih lama dari stok awal. Pembelian historis yang lebih lama dari pembelian terbaru tetap membuat batch dengan modal aktual. |
| T51 | Harga unit baru memakai rupiah utuh dengan pembulatan half-up. Server memeriksa kapasitas `DECIMAL(15,2)` untuk harga unit dan hasil perkalian, serta kapasitas INT untuk jumlah dan saldo akhir. Perubahan harga beli master mencatat `beli`, harga lama/baru, admin, waktu pencatatan WIB, dan nomor mutasi. Harga jual, modal batch lama dan saldo historis dilindungi. |
| T52 | Operasi penerimaan memakai satu transaksi MySQL. Kunci pertama selalu baris `sparepart`, sama dengan penguncian perubahan master. Validasi ulang status aktif, saldo dan aturan stok awal setelah kunci didapat. Lanjutkan dengan insert `persediaan`, insert `batch_stok`, pembaruan master dan insert riwayat harga yang diperlukan. Rollback mencakup seluruh penulisan. Jika saldo master berbeda dari penjumlahan sisa batch, tampilkan peringatan dan tolak penerimaan untuk SKU itu. Koreksi memerlukan penelusuran mutasi dan batch serta mekanisme yang disetujui. Phase 06.2 perlu mempertahankan penguncian induk SKU sebelum mengunci batch. |
| T53 | Form menerima kunci acak yang diterbitkan server dalam sesi administrator. Pada penulisan, sesi privat menyimpan sidik isi dan ID mutasi sebelum commit. Pengulangan dengan kunci yang sama menunggu kunci SKU, lalu memeriksa keberadaan ID itu di MySQL. Mutasi yang sudah commit dikembalikan dengan ID yang sama. Setelah rollback, kunci dan isi yang sama dapat melanjutkan penerimaan. Kunci asing, kedaluwarsa, tergeser, atau dengan isi berbeda ditolak. Sesi menyimpan 64 kunci terakhir. Jaminan bergantung pada penyimpanan sesi bersama yang tersedia dan ID histori yang dipertahankan. Form baru menghasilkan kunci baru. Pesanan yang sama dengan kunci berbeda memerlukan pemeriksaan riwayat oleh administrator. |
| T54 | Ringkasan global, hitungan hasil dan paginasi dibaca dari satu snapshot. Total SKU mencakup seluruh master. Total unit dan nilai membaca `jumlah_sisa` dan `jumlah_sisa × harga_modal` setiap batch, termasuk SKU nonaktif. Hitungan stok menipis/habis mencakup SKU aktif bersaldo 0–5. Batch berurutan `tanggal_masuk, id_batch`. Mutasi dan batch historis dapat ditelusuri dalam dua arah. |

Definisi kas keluar pembelian dipakai pada Phase 11.

## Phase 06.2 — Stok keluar dan FIFO

| ID | Keputusan |
|---|---|
| T55 | Pengeluaran manual memakai `pengeluaran_manual`, jumlah bulat positif, alasan wajib, administrator sesi dan waktu server WIB. SKU nonaktif bersaldo tetap dapat dikeluarkan. Harga beli terbaru, harga jual dan modal batch dipertahankan. Phase 11 menelusuri biaya persediaan nonpenjualan dari alokasi. Manual tidak menulis `transaksi`, `pembayaran` atau `pengeluaran`. |
| T56 | FIFO mengambil batch bersisa positif menurut `tanggal_masuk`, lalu `id_batch`. Alokasi menyimpan kuantitas, snapshot modal aktual dan subtotal `DECIMAL(15,2)`. Perhitungan memakai integer satuan terkecil. Pecahan historis dipertahankan. Kapasitas diperiksa per subtotal dan HPP detail transaksi. Total tampilan mutasi dijumlahkan secara eksak dan dapat melebihi satu kolom `DECIMAL(15,2)`. |
| T57 | Estimasi membaca snapshot konsisten dalam transaksi baca-saja. Simpan menghitung kembali setelah memperoleh kunci. Sidik estimasi mengikat SKU, jumlah, ID batch, jumlah per batch dan modal aktual. Perubahan komposisi menghasilkan HTTP 409 dan konfirmasi ulang. Perubahan saldo yang tetap menghasilkan alokasi identik dapat disimpan. |
| T58 | Pengeluaran/pengembalian mencatat waktu setelah kunci SKU. Penerimaan lampau hingga sekarang ditolak jika tanggalnya berada pada atau sebelum waktu pengeluaran historis dan mendahului tanggal salah satu batch yang dipakai pengeluaran itu. Pada waktu masuk yang sama, ID batch baru lebih tinggi sehingga tidak mendahului batch yang sudah dipakai. Riwayat HPP dipertahankan, termasuk jika sebagian barang sudah kembali. |
| T59 | Kunci untuk pengeluaran memakai mekanisme sesi penerimaan dengan 64 kunci terakhir masing-masing. ID tentatif disimpan sebelum commit. Replay mengambil kunci SKU, memeriksa ID yang benar-benar tersimpan, lalu memberi 200 untuk hasil yang sama atau mencoba lagi jika penulisan sebelumnya di-rollback. Simpan pertama memberi 201. Payload yang berubah untuk kunci yang sudah terikat ditolak. Kunci yang tergeser, sesi baru dan hilangnya state sesi membatasi pemulihan replay lintas permintaan. |
| T60 | Baseline 15 tabel, 122 atribut dan 22 FK tetap dipakai. Prompt Phase 06.2 menetapkan engine pengembalian melalui fixture, integrasi pemakaian transaksi pada Phase 07, dan integrasi pengembalian pembatalan pada Phase 08. Pengelolaan harga jual mengikuti cakupan phase selanjutnya. |

### Kontrak service

- `FifoService::estimate($sku, $jumlah)` membuka transaksi baca-saja sendiri. Gunakan dari jalur pratinjau. `InventoryService::issue()` memiliki satu transaksi penulisan untuk pengeluaran manual dan callback penyimpanan kunci sesi.
- `FifoService::allocate()` dan `returnToOrigin()` menulis dalam transaksi `READ COMMITTED` milik pemanggil. Akhiri dengan satu commit untuk seluruh operasi bisnis dan rollback jika salah satu operasi gagal. Engine mengunci master SKU sebelum membaca saldo dan mengunci batch. Pengeluaran membaca batch dalam urutan FIFO. Pengembalian mengunci alokasi dan batch asal, serta menghitung pengembalian kumulatif di bawah kunci induk. Saldo master diverifikasi terhadap penjumlahan batch sebelum dan sesudah perubahan. Penerimaan Phase 06.1 memakai kunci SKU yang sama sebelum membaca atau menulis stok.
- Phase 07 perlu mengunci transaksi dan detail terkait dahulu. Untuk operasi beberapa SKU, panggil `lockStock()` untuk seluruh SKU dalam urutan ID naik sebelum mengalokasikan. Pemanggil memvalidasi status transaksi, status SKU sesuai operasi dan waktu penggunaan atau penyerahan. `detailUsage()` menyediakan jumlah yang pernah dikeluarkan, jumlah kembali, serta biaya neto. Saat menyelesaikan penyerahan yang masih sah, gunakan `qty - (allocated - returned)` untuk menghitung sisa. Engine membatasi alokasi neto terhadap qty detail dan menyimpan `total_hpp` neto dalam transaksi pemanggil. Pembuatan transaksi Proses tanpa pemakaian tidak memanggil alokasi.
- Phase 08 memeriksa status dan kelayakan fisik barang, lalu memanggil `returnToOrigin()` dengan SKU, ID alokasi keluar dan kuantitas layak kembali. Mutasi kembali mewarisi detail, batch dan harga modal alokasi asal. Baris asal tetap dipertahankan, dan pengembalian kumulatif dibatasi oleh kuantitas alokasi serta ruang saldo batch. Untuk retry yang sudah diketahui ID mutasi kembalinya, teruskan `savedId` agar engine memverifikasi alokasi asal, administrator, jumlah dan keterangan sebelum mengulang hasil. Pemanggil masih harus mengikat permintaan pada operasi bisnis yang persisten. Dua pengembalian parsial yang sah dapat memiliki kuantitas sama. Mekanisme idempotensi lintas sesi untuk transaksi mendatang perlu diputuskan sebelum integrasinya.

## Penyesuaian filter bar bersama

Khusus daftar Transaksi, gunakan breakpoint viewport sebelum checkpoint `6a47d25`. Di atas 1.100 px, enam kontrol dan Reset Filter menempati satu baris, dengan ruang tambahan untuk pencarian dan Status pembayaran. Tablet memakai tiga kolom. Pada mobile, pencarian dan status pembayaran memakai lebar penuh, sedangkan jenis, status transaksi, dan tanggal tetap berpasangan.

| ID | Keputusan dan dampak |
|---|---|
| T55 | Gunakan ukuran tipografi dan kontrol yang sama pada komponen filter. Lebar minimum fleksibel dan pembungkusan baris mengikuti ruang tiap kartu sehingga modul memakai aturan CSS bersama. Select menyisihkan ruang untuk indikator dropdown, dan date input mempertahankan tombol kalender bawaan browser. |
| T56 | Menggantikan T55 sesuai koreksi pengguna. Pulihkan grid desktop dan responsivitas dari `a4e025c`, termasuk ukuran dan posisi field, label, serta Reset Filter. Gunakan 13 px hanya untuk teks kontrol filter dan placeholder. |
| T57 | Khusus filter Persediaan, gunakan 12 px dan warna placeholder pencarian untuk teks input, placeholder, select, serta tanggal. Tata letak dan ukuran kontrol mengikuti T56. |

## Phase 06.3 — Pengelolaan Harga

| ID | Keputusan dan dampak |
|---|---|
| T58 | `PriceController` memakai middleware autentikasi dan CSRF yang sudah ada. `PriceService` memvalidasi input dan mengatur transaksi. `PriceRepository` membaca harga dan riwayat melalui prepared statement PDO. Daftar dan riwayat memakai live filter 350 ms dan 10 hasil per halaman. Riwayat terurut menurut `tanggal DESC, id_riwayat DESC`. Detail Persediaan menampilkan harga jual berlaku di samping modal historis, dan detail Persediaan serta Data Suku Cadang menautkan SKU ke Pengelolaan Harga. |
| T59 | Harga beli terbaru memakai mutasi pembelian dengan waktu efektif WIB terbesar, lalu ID mutasi terbesar. Jika belum ada pembelian, ambil modal batch penerimaan stok awal dengan nilai mutasi sebagai cadangan. Rp0 dari penerimaan aktual adalah harga yang tersedia. Mutasi dan batch hanya dibaca oleh modul harga. Harga jual baru memakai rupiah utuh, half-up dan batas DECIMAL(15,2), termasuk Rp0. SKU nonaktif tetap dapat dibaca dan ditelusuri, sedangkan penulisan harga jual dibatasi pada SKU aktif. |
| T60 | KPI **Total Suku Cadang Aktif** menghitung status aktif. **SKU dengan Harga Beli Tersedia** menghitung SKU aktif dan nonaktif dengan penerimaan stok. **SKU dengan Harga Jual di Bawah Harga Beli Terbaru** memakai populasi KPI kedua dan kondisi jual < beli. **Perubahan Harga Bulan Ini** menghitung baris beli dan jual dengan waktu pencatatan dari awal bulan WIB, inklusif, hingga awal bulan berikutnya, eksklusif. Semua KPI global dan dibaca satu snapshot dengan hitungan serta halaman hasil. |
| T61 | Selisih harga adalah jual dikurangi beli terbaru. Estimasi margin adalah selisih dibagi jual dikali 100, dua angka desimal. Estimasi kosong saat harga beli belum tersedia atau harga jual nol. HPP FIFO mengikuti batch yang dialokasikan. Harga di bawah biaya meminta persetujuan atas harga beli aktual yang tampil. Server mengulang pemeriksaan di bawah kunci dan meminta formulir baru jika persetujuan menggunakan biaya lama. |
| T62 | Setelah validasi, transaksi mengunci `sparepart` sebelum membaca ulang harga dan status, mengikuti urutan kunci Persediaan dan FIFO. Versi formulir memuat identitas SKU, harga jual aktual dan ID riwayat jual terakhir sehingga perubahan kembali ke nilai awal juga terdeteksi. Versi basi menghasilkan HTTP 409. UPDATE harga jual dan INSERT riwayat jual dengan admin sesi serta waktu WIB di-commit bersama. Harga sama menghasilkan respons tanpa riwayat baru. Harga beli, saldo, batch, alokasi dan snapshot transaksi di luar cakupan penulisan modul. |
| T63 | Kunci formulir acak terikat ke SKU, versi dan sesi. Sesi mengunci pengiriman ganda, menyimpan 64 kunci terakhir, dan menyimpan tanda terima beserta sidik input setelah commit. Pengulangan isi yang sama mengembalikan hasil yang sama selama tanda terima tersedia. Kunci dari sesi lain, kunci yang tergeser dan pemakaian ulang dengan isi berbeda ditolak. Jika proses berhenti di antara commit dan penyimpanan tanda terima, retry perubahan yang sudah commit dapat menerima konflik versi. Periksa riwayat pada kondisi tersebut. Saat basis data rollback, kunci yang sama dapat dicoba lagi. |
| T64 | Riwayat dapat dibuka untuk satu SKU melalui parameter `sku` dari daftar harga. Live filter dan paginasi mempertahankan SKU tersebut. Reset Filter mengosongkan cakupan SKU beserta filter lainnya. Periode riwayat menyertakan kedua tanggal batas dalam WIB. |

## Phase 06.4 — Integrasi dan audit persediaan

| ID | Keputusan teknis |
|---|---|
| T65 | Audit CLI membaca satu snapshot MySQL `REPEATABLE READ, READ ONLY`. Hasil memuat agregat sistem, rekonsiliasi kuantitas dan nilai, integritas penerimaan, alokasi, asal pengembalian, relasi inventori, HPP detail, dan rantai perubahan harga. Rekonstruksi harga beli memakai urutan pencatatan ID mutasi dan tanggal efektif pembelian, termasuk pembelian lampau dan waktu yang sama. Harga awal jual berasal dari master saat dibuat. Satu snapshot hanya dapat membuktikan konsistensi histori yang masih tersedia. Perlindungan terhadap perubahan modal dan snapshot diuji dengan membandingkan data sebelum dan sesudah operasi. Selisih audit dilaporkan untuk ditelusuri. |
| T66 | Penerimaan dan pengeluaran manual menyimpan ID tentatif serta sidik isi ke sesi sebelum commit MySQL. Pengulangan mengambil kunci SKU dan memeriksa mutasi tersebut. Jika commit sudah berhasil, ID yang sama dikembalikan, termasuk jika respons awal hilang. Jika transaksi rollback, simpan dapat dicoba ulang dengan kunci dan isi yang sama. Harga jual menyimpan tanda terima sesi setelah commit. Putus di antaranya dapat menghasilkan 409 akibat versi harga lama dengan satu perubahan yang sudah tersimpan. Pembuatan SKU juga menulis tanda terima setelah insert. Jika sesi kehilangan tanda terima, kode unik membatasi pembuatan ulang untuk SKU berkode sama. |
| T67 | Kunci sesi berlaku terbatas untuk sesi dan formulir yang masih menyimpan entri. Sesi baru, entri tergeser dari 64 kunci, hilangnya file sesi, dan pengulangan dengan kunci baru membatasi jaminan replay. `returnToOrigin()` memerlukan ID mutasi yang telah diketahui untuk replay. Buka histori SKU untuk memastikan hasil saat tanda terima hilang atau konflik versi muncul. |

### Kontrak `FifoService` yang diuji untuk integrasi berikutnya

| Metode | Pemanggil, masukan, dan hasil |
|---|---|
| `estimate(int $part, int $quantity): array` | Pratinjau dalam transaksi baca-saja milik service. Panggil di luar transaksi pemanggil. Hasil berisi daftar batch dan kuantitas, modal/subtotal, biaya total, stok sebelum/sesudah, satuan, serta sidik alokasi. Stok dapat berubah setelah hasil diterima. |
| `lockStock(int $part): int` | Dalam transaksi `READ COMMITTED` milik pemanggil, kunci master SKU dan cocokkan stok dengan total sisa batch. Mengembalikan saldo stok. Untuk beberapa SKU, kunci seluruh ID secara menaik sebelum mengalokasikan atau mengembalikan. |
| `allocate(int $part, int $quantity, int $user, ?string $note, ?int $detail = null, ?string $expected = null): array` | Alokasikan ulang setelah lock. Urutan batch `tanggal_masuk, id_batch`. Isi catatan untuk pengeluaran manual. Untuk transaksi, berikan ID detail milik SKU. Jika sidik estimasi diberikan dan alokasi berubah, respons domain 409 meminta konfirmasi baru. Hasil berisi ID mutasi serta rencana aktual. Detail membatasi alokasi hingga `qty - (allocated - returned)`. |
| `returnToOrigin(int $part, int $origin, int $quantity, int $user, ?string $note, ?int $savedId = null): array` | Kunci alokasi keluar dan batch asal setelah kunci SKU. Verifikasi SKU, asal, jumlah kumulatif dan kapasitas batch. Mutasi kembali mewarisi batch, modal dan detail asal. Hasil berisi ID mutasi, biaya kembali, dan `created`. ID tersimpan yang sesuai mengembalikan `created=false`. |
| `detailUsage(int $detail): array` | Baca detail sparepart dan hasil ledger `id_sparepart`, `qty`, `allocated`, `returned`, dan `net_cost`. Untuk keputusan penulisan, gunakan di bawah lock pemanggil. `total_hpp` diperbarui menjadi subtotal keluar dikurangi subtotal barang kembali. |
| `reconcile(int $part, int $stock): void` | Cocokkan stok master dengan jumlah sisa batch. Jalur penulisan memanggilnya di bawah lock SKU sebelum dan sesudah perubahan. Selisih menghasilkan konflik 409. |

Pemanggil Phase 07/08 memegang satu koneksi PDO dan memiliki transaksi penulisan. Kunci transaksi dan detail terkait dahulu, lalu SKU dalam urutan ID naik, kemudian batch FIFO atau alokasi dan batch asal. Pemanggil memvalidasi status transaksi, kelayakan SKU sesuai operasi, identitas dan kuantitas barang, serta tindakan yang diizinkan. `FifoService` melempar `LogicException` bila mutasi dipanggil tanpa transaksi. Kesalahan input, stok kurang, dan kapasitas subtotal memakai `InventoryProblem` 422. Saldo tidak cocok, sidik lama, kuantitas detail melampaui sisa, atau pengembalian berlebih dapat menghasilkan 409. Error PDO diteruskan. Pemanggil bertanggung jawab atas rollback seluruh operasi dan kebijakan retry deadlock/lock timeout. Simulasi menyisipkan transaksi serta detail, memakai FIFO dan mengembalikan sebagian, lalu rollback dari pemanggil. Semua baris serta saldo kembali ke kondisi sebelum transaksi.

### Persetujuan sebelum Phase 07 dan Phase 08

- Phase 07 menerapkan D01 dan D03. Pembuatan servis Proses tanpa pemakaian tidak mengubah stok. Catat pemakaian nyata, alokasikan sisa pada penyelesaian, dan keluarkan stok retail saat serah barang. Kunci edit bebas setelah pembayaran atau alokasi. Transaksi selesai tidak kembali ke Proses atau Batal. Konfirmasi cara operator mengoreksi pemakaian/detail sesudah dikunci dan kapan snapshot harga untuk item Proses dianggap final. Alur koreksi tersebut belum dirinci di PRD.
- Sebelum menghubungkan tindakan POS yang dapat diulang, putuskan cakupan kunci idempotensi lintas sesi, retensi, dan respons terhadap kunci yang sama dengan isi berbeda. Usulan bila diperlukan adalah menyimpan kunci unik per ruang lingkup operasi, sidik payload ternormalisasi, dan referensi hasil dalam transaksi MySQL yang sama dengan seluruh perubahan. Permintaan ulang membaca hasil yang sudah commit. Kunci yang sama dengan isi berbeda ditolak. Deadlock atau rollback dapat dicoba ulang dengan kunci yang sama. Perubahan skema memerlukan persetujuan terlebih dahulu.
- Phase 08 mengikuti D02. Hanya transaksi Proses dapat dibatalkan. Hanya barang yang sudah dialokasikan dan dapat dikembalikan secara fisik yang masuk kembali ke batch asal. Kuantitas yang belum keluar tidak menghasilkan mutasi. Konfirmasi pilihan alokasi asal ketika operator hanya menyebut jumlah layak kembali lintas batch, serta aksi koreksi/refund susulan yang perlu memakai kunci persisten. Status dan nilai refund mengikuti PRD §5.4–5.5. D10 tetap terbuka untuk identitas nota dan praktik bengkel.

## Phase 07.1 — Transaction Engine

| Keputusan | Implementasi dan dampak |
|---|---|
| D11 — Idempotensi persisten | Satu tabel teknis. Server menerbitkan kunci acak 256 bit dan menyimpan hash, administrator, operasi serta waktu WIB. Kunci diterbitkan sebelum penyimpanan bisnis. Kunci, fingerprint payload ternormalisasi dan hasil diselesaikan di dalam transaksi bisnis dengan kunci baris. Replay memeriksa administrator aktif, operasi dan isi asli. Pengulangan dengan kunci baru adalah operasi baru. Tanda terima dipertahankan selama transaksi tersimpan. |
| D12 — Koreksi pemakaian | `correctIncrease()` memakai alokasi FIFO tambahan, `correctReturn()` menerima jumlah per `id_alokasi_asal` eksplisit. Keduanya memerlukan transaksi Proses, histori detail, konfirmasi fisik dan alasan. Koreksi menolak transaksi dengan pembayaran aktual sampai aturan selisih/refund terintegrasi. |
| D13 — Snapshot item | Detail baru mensyaratkan `harga_dilihat` dari master. Service membaca ulang master aktif di bawah lock dan mengembalikan `409` beserta harga terbaru bila berubah. Baris lama memakai harga dan nama snapshot saat pertama disimpan. Item baru selalu membuat baris terpisah, termasuk SKU dengan harga sama. Nama pelanggan dan nomor polisi disalin saat pembuatan. |
| Klarifikasi retail anonim | Pengguna menyetujui revisi `ck_transaksi_identitas` melalui migration 002 pada 11 Desember 2026. Retail anonim `proses/belum_bayar` dapat disimpan, dengan barang tetap di persediaan sebelum serah. Untuk retail anonim bernilai positif, service mensyaratkan status `lunas` dan jumlah pembayaran neto tepat sebelum pemakaian atau completion. Pengguna mengonfirmasi status otomatis `lunas` untuk Rp0 tanpa baris pembayaran. Serah barang retail anonim Rp0 menunggu Phase 08. |
| Identitas dan nota | Header menyimpan admin sesi, pelanggan opsional sesuai jenis, kendaraan servis pemilik yang dipilih, dan snapshot nama/nopol. Nomor stabil `TMS-YYYYMMDD-ID` ditetapkan sebelum commit memakai ID auto-increment dan UNIQUE baseline. Jeda ID dapat terjadi akibat rollback. |
| Uang dan versi | Harga snapshot memakai presisi desimal tersimpan. Aritmetika integer satuan terkecil menguji batas `DECIMAL(15,2)`. Persentase dua desimal dibulatkan half-up ke rupiah utuh. Diskon nominal yang melebihi subtotal, termasuk akibat pembulatan pada saldo pecahan historis, ditolak. Versi berasal dari header, detail, ledger penggunaan dan pembayaran. Perubahan dengan versi lama gagal sebelum menulis. |

### Kepemilikan transaksi database dan urutan kunci

- `PersistentIdempotencyService::execute()` memiliki transaksi tulis `READ COMMITTED` dan menangani rollback, replay serta maksimal tiga upaya untuk deadlock atau lock timeout sebelum commit. Ia dapat dipakai Phase 08 dengan nama operasi tersendiri dan callback yang mengembalikan `id_transaksi` beserta `hasil` aman. Kegagalan sebelum commit menyisakan kunci terbit yang bisa dipakai lagi. Pada koneksi terputus saat hasil commit belum diketahui, klien mengulang permintaan dengan kunci awal.
- Penulisan mengambil kunci berbagi atas administrator aktif, lalu kunci eksklusif pada kunci idempotensi. Pembuatan mengunci pelanggan, kendaraan, SKU berurutan ID naik, lalu jasa berurutan ID naik. Edit dan operasi stok mengunci header transaksi dan detail berurutan ID. Pemakaian kemudian mengunci master SKU menaik, diikuti batch FIFO atau alokasi dan batch asal. Penulisan pembayaran Phase 08 wajib mengambil kunci header transaksi yang sama sebelum mengubah ledger pembayaran.
- `TransactionService` mengoordinasikan `TransactionRepository`, `TransactionDetailService`, `TransactionMoney`, dan `TransactionStockService`. `FifoService` menghitung ulang alokasi, memeriksa sisa kebutuhan dan memperbarui saldo serta HPP. Pembuatan dan edit Proses tanpa pemakaian mengizinkan jumlah di atas saldo saat ini. Penyelesaian memverifikasi versi dan ledger, lalu mengalokasikan `qty - (keluar - kembali)` setelah konfirmasi eksplisit. Tanggal selesai memakai WIB dan di-commit bersama stok dan tanda terima.
- Koreksi menerima `id_transaksi`, `versi`, `id_detail`, `konfirmasi`, `alasan`, dan opsional `sesuaikan_tagihan`. Jika tagihan dipertahankan, koreksi mengubah pemakaian neto dan HPP aktual saja. Jika tagihan disesuaikan, tambah atau kurangi kuantitas tagihan sebesar jumlah fisik yang dikoreksi dengan harga snapshot. Pengurangan hingga qty baris nol ditolak oleh kontrak qty positif dan histori tetap dapat dikembalikan melalui koreksi tanpa penyesuaian tagihan. Pemilihan alokasi di UI dan penyelesaian tagihan/retur penuh dengan histori mengikuti Phase 08.
- Detail baca dan paginasi memakai snapshot `REPEATABLE READ, READ ONLY`. Jejak HPP menunjukkan ID alokasi/batch dan alokasi asal. Pencarian yang memakai nama atau nopol snapshot memakai badan POST. [Kontrak API POS](../README.md#transaction-engine-phase-071)

## Phase 07.2 — POS Servis

- Daftar dan detail mencakup kedua jenis transaksi. Aksi mutasi melalui UI tersedia untuk servis. Penyerahan retail anonim Rp0 tetap mengikuti keputusan Phase 07.1. Pembayaran, koreksi yang membutuhkan pengembalian lintas batch atau penyesuaian tagihan terkunci, refund, pembatalan, dan pencetakan nota berada pada tahap yang telah ditetapkan.
- Daftar UI memakai 10 hasil per halaman. API Phase 07.1 tetap memakai 20. Total hari ini memakai tanggal transaksi WIB, sedangkan KPI per status menghitung status saat ini di seluruh tanggal.
- Selector pelanggan memakai endpoint pemilik aktif. Kendaraan memakai batas 10 hasil aktif milik pelanggan terpilih dan pencocokan nomor polisi kanonis. Selector item memuat 10 hasil aktif per pencarian. Tautan ke modul master terbuka di tab baru. Peringatan saat meninggalkan POS melindungi isian yang belum dikirim.
- Cart mempertahankan tiap baris beserta ID detail dan harga snapshot. Perhitungan browser memakai satuan perseratus rupiah sebagai `BigInt`. Harga terbaru memerlukan persetujuan operator sebelum tersalin ke cart. Tanda terima buat dan edit menyertakan angka yang dihitung server agar tampilan dapat meminta peninjauan jika hasil berbeda.
- Dialog pemakaian membaca saldo saat dibuka dan mengambil HPP dari alokasi FIFO aktual. Estimasi FIFO untuk pemakaian transaksi bersifat opsional sesuai kontrak Phase 07.1. Penyelesaian POS mengirim `pemakaian_akhir` berupa larik ID detail dan kuantitas aktual. Engine membandingkan jumlah terhadap sisa dari versi transaksi yang terkunci. Pemanggil Phase 07.1 dapat tetap memakai konfirmasi boolean yang mencakup semua sisa rencana.
- Browser memakai `sessionStorage` per tab dan per ID administrator. Isinya kunci mentah, jenis operasi, rute asal, ID referensi, versi, kuantitas, harga acuan, dan nilai diskon. Nama pelanggan, nomor polisi, nomor WhatsApp, password, cookie, dan token CSRF hanya mengikuti mekanisme sesi/form yang sudah berlaku. Kunci dikirim lewat header pada request terautentikasi dan CSRF diverifikasi. Risiko pembacaan dari skrip satu origin dibatasi dengan cakupan penyimpanan tab, escaping keluaran, dan kunci server terikat pemilik serta operasi. Login ulang di tab yang sama mengambil CSRF sesi baru. Menutup tab atau membersihkan penyimpanan tab mengakhiri pemulihan dari browser tersebut.
- `POST /api/transaksi/kunci/status` membaca tanda terima berdasarkan administrator, operasi, dan header `Idempotency-Key`. Status belum tercatat dapat mencakup operasi yang masih berjalan. Setelah penolakan definitif, `POST /api/transaksi/kunci/tutup` memeriksa baris di dalam transaksi dan menutup kunci kosong dengan menandai `operation` berawalan `ditutup.`. Jika operasi sudah commit, tanda terima lama dikembalikan. Perubahan payload baru diizinkan setelah server mengonfirmasi penutupan. Riwayat sukses dan pembatasan pemilik tetap berlaku. Skema 002 sudah mendukung penanda operasi ini.

## Phase 07.3 — POS Retail

- Daftar dan navigasi bawah menuju halaman pilihan jenis. Kedua URL POS dapat diakses langsung. Form membuat payload sesuai jenis. Edit menerima detail dan diskon sesuai kontrak Phase 07.1. Snapshot pelanggan, termasuk pilihan anonim, ditetapkan pada penyimpanan pertama.
- Pencarian barcode mengirim `kode_sparepart` sebagai string ke endpoint pilihan yang sudah terautentikasi. Pencocokan memakai normalisasi master dan memeriksa kemungkinan kode lama ambigu sebelum mengembalikan satu SKU aktif. Antrean per form memproses satu kejadian scan sekali sesuai urutan Enter atau klik. Tombol simpan menunggu seluruh scan selesai. Penggabungan hanya berlaku pada baris keranjang sementara dengan SKU dan harga sama.
- POS standar retail hanya menawarkan penyerahan seluruh sisa sekaligus. Pemeriksaan kelayakan pada detail dan pemeriksaan di dalam transaksi penulisan memakai aturan yang sama. Jalur engine pemakaian bertahap serta koreksi yang telah tersedia tetap memeriksa kelayakan penyerahan. Stok, HPP, status Selesai dan tanda terima dipublikasikan melalui commit engine.
- CHECK migration 002 membatasi status pembayaran retail anonim Proses ke Belum Bayar atau Lunas. Pemeriksaan pelunasan juga menghitung pembayaran dikurangi refund. Fixture menguji pembayaran neto sebagian di balik badge Lunas. Untuk Phase 08, penyerahan anonim Rp0 memerlukan keputusan pengguna dan integrasi pembayaran harus menghormati CHECK tersebut.

## Phase 07.4 — Audit dan kesiapan Phase 08

- Baseline mengikuti migration 001–002 dan DBML yang disetujui, dengan 15 tabel bisnis, satu tabel teknis, 130 atribut, dan 24 foreign key. Audit transaksi menggunakan snapshot MySQL `REPEATABLE READ, READ ONLY` dan memakai kembali rekonsiliasi inventori. Audit mengeluarkan penghitung agregat tanpa identitas pelanggan dan tanpa koreksi data.
- Audit memeriksa kelengkapan snapshot dan konsistensi aritmetika tersimpan. Uji perubahan master membuktikan snapshot tetap saat nama, kendaraan, atau harga master berubah. Audit satu snapshot tidak dapat membuktikan riwayat perubahan beberapa nilai yang sudah diganti bersamaan. Penguncian detail dibuktikan melalui uji operasi. Status pembayaran transaksi Batal ditafsirkan bersama ledger dan kesepakatan refund pada Phase 08.
- Pemulihan browser memakai kunci dan payload dari penyimpanan tab asal. Saat retry mendapat penolakan definitif atas pemakaian atau penyelesaian, dialog kembali terbuka dengan kuantitas awal dan pesan server. Konfirmasi perlu dicentang lagi sebelum pengajuan baru. Jika penyimpanan tab hilang, Daftar Transaksi dapat dipakai untuk meninjau catatan tersimpan. Setiap kunci yang baru diterbitkan dapat membuat transaksi baru.

| Integrasi Phase 08 | Kontrak yang tersedia |
|---|---|
| Tunai, transfer, DP dan pelunasan | Tabel `pembayaran` menyimpan entri positif dengan metode, tanggal WIB dan admin. Untuk tunai, kolom `uang_diterima` dan `kembalian` tersedia. Penulis ledger perlu memakai kunci eksklusif header transaksi sebelum menghitung saldo atau mengubah status agar edit, pemakaian dan completion membaca versi ledger yang konsisten. CHECK retail anonim Proses membatasi badge ke Belum Bayar atau Lunas. |
| Pembatalan Proses dan retur | Header memiliki status, tanggal, alasan batal, dan nilai refund yang disepakati. `FifoService::returnToOrigin()` mengembalikan qty pada batch dan modal asal serta memperbarui saldo dan HPP dalam transaksi pemanggil. Operasi pembatalan perlu mengoordinasikan keputusan fisik retur dan perubahan header dalam satu commit. |
| Refund sebagian dan penuh | Ledger menerima jenis `refund` sebagai baris terpisah. Kontrak saldo pembayaran memakai pembayaran dikurangi refund. Phase 08 perlu menguji batas refund terhadap kesepakatan dan dana aktual serta transisi status yang diizinkan. |
| Idempotensi pembayaran dan refund | `PersistentIdempotencyService::execute()` menyediakan kunci terikat administrator dan operasi, fingerprint payload, replay lintas sesi dan tanda terima atomik. Callback pembayaran atau refund perlu mengambil kunci header dan mengembalikan ID transaksi beserta hasil aman. Nama operasi yang mendukung penutupan harus muat bersama awalan `ditutup.` di kolom 40 karakter. |
| Nota thermal 58 mm | Detail baca-saja menyediakan nomor nota stabil, snapshot pelanggan, kendaraan, nama dan harga item, diskon, total, status, serta ledger. Phase 08 dapat membentuk nota dari data tersimpan dan memvalidasi lebar, pemenggalan teks, serta hasil cetak. |

Pertanyaan dari Phase 07.4 terjawab dalam [keputusan Phase 08.1](#phase-081--payment-engine).

1. Kapan retail anonim Rp0 boleh diserahkan. Phase 07.4 mempertahankan Lunas otomatis dengan penyerahan tertunda.
2. Siapa yang memilih alokasi asal saat pengembalian lintas batch dan bagaimana memilihnya di antarmuka. Kontrak FIFO saat ini menerima ID alokasi asal secara eksplisit.
3. Bagaimana menangani koreksi tagihan setelah pembayaran, termasuk dampaknya pada DP, saldo, dan refund. Edit bebas saat ini terkunci setelah ada pembayaran atau alokasi.
4. Bagaimana menampilkan pengurangan qty historis hingga nol sambil mempertahankan jejak alokasi. Detail yang menyimpan tagihan tetap mengikuti CHECK qty positif.
5. Kapan refund sebagian atau penuh diizinkan dan penguncian serta status apa yang berlaku sebelum dan sesudah refund, termasuk saat pembatalan.
6. Operasi pembayaran dan refund mana yang dapat diulang, cakupan tanda terima, dan bagaimana operator memulihkan hasil ketika kunci asal hilang.

## Phase 08.1 — Payment Engine

Pengguna menyetujui D14–D19 yang dicatat dalam PRD v1.3 pada 12 Desember 2026 (WIB).

| ID | Keputusan | Implementasi |
|---|---|---|
| D14 | Retail anonim Rp0 dapat diserahkan setelah konfirmasi eksplisit tanpa pembayaran atau kas masuk. | Phase 08.1. Serah barang membukukan FIFO dan HPP. |
| D15 | Administrator memilih alokasi asal untuk pengembalian lintas batch berdasarkan barang aktual. | Integrasi Phase 08.3. |
| D16 | Koreksi tagihan setelah pembayaran hanya dengan operasi khusus saat Proses. Koreksi yang menyebabkan lebih bayar menunggu mekanisme pendukung. | Integrasi Phase 08.3. |
| D17 | Detail historis dipertahankan saat seluruh barang dikembalikan. Qty historis nol mengikuti CHECK dan mekanisme koreksi yang sah. | Integrasi Phase 08.3. |
| D18 | Pembatalan dan refund mengikuti PRD §5.5, termasuk refund bertahap. | Integrasi Phase 08.3. |
| D19 | Pembayaran, pembatalan dan refund memakai idempotensi persisten. | Pembayaran Phase 08.1. Pembatalan dan refund Phase 08.3. |

- Migration 002 menolak status Sebagian pada retail anonim, sehingga pencatatan DP akan rollback saat memperbarui badge. Pada 12 Desember 2026 pengguna menyetujui migration 003 untuk mengizinkan Sebagian khusus retail anonim Proses. Aplikasi memeriksa pembayaran aktual untuk pemakaian, penyelesaian dan jalur koreksi yang telah ada. DBML dan kamus data memuat CHECK yang sama. Total tetap 15 tabel bisnis, 1 tabel teknis, 130 atribut, 24 FK dan 24 CHECK. [Skema dan dampak ERD](DATABASE.md)
- `TransactionController` memakai autentikasi dan CSRF router yang sama dengan POS. `PaymentService` memakai `PaymentRepository` untuk ledger, riwayat dan status, serta `TransactionRepository` untuk header dan rincian tagihan. Stok dan HPP tetap dikelola Transaction Engine dan FIFO. Pembayaran pertama masuk versi transaksi dan mengunci edit bebas. Servis serta retail berpelanggan boleh selesai dengan piutang.
- Urutan kunci penulisan adalah administrator aktif `FOR SHARE`, kunci idempotensi `FOR UPDATE`, lalu header transaksi `FOR UPDATE` pada READ COMMITTED. Semua penulis transaksi mengunci header sebelum membaca atau mengubah rincian dan ledger. Setelah validasi tagihan, insert pembayaran, hitung ulang status dan simpan tanda terima dalam satu commit. `recalculateStatus()` dapat dipanggil oleh pemilik transaksi tulis dengan header terkunci. Aturan refund Phase 08.3 akan memperluas perhitungan tersebut.
- Kunci operasi `transaksi.pembayaran` terikat administrator dan berlaku lintas sesi. Retensi Phase 07.1 dipertahankan tanpa penghapusan otomatis. Tanda terima menyimpan referensi dan nominal pembayaran yang sudah commit. Ringkasan tagihan diambil ulang melalui GET. Keterangan hanya disimpan di ledger. [Kontrak API](../README.md#payment-engine-phase-081)
- Nominal baru dan uang tunai diterima dibulatkan half-up menggunakan `Rupiah`. Tagihan dan pembayaran historis dibaca pada presisi desimal yang tersimpan. Sisa positif kurang dari Rp1 disajikan apa adanya dan pembayaran baru dihentikan sampai ada keputusan penanganan pecahan yang dapat melunasi saldo tanpa kelebihan bayar. Histori refund dapat dibaca. Untuk transaksi yang sudah memiliki refund, pembayaran baru dan penyerahan retail anonim ditahan sampai integrasi Phase 08.3.

## Phase 08.2 — Payment UI

- Menu aksi daftar membuka modal melalui detail nota. Daftar dan detail membaca kelayakan dari perhitungan Payment Engine pada snapshot server. Ringkasan membedakan status transaksi dari status pembayaran. Riwayat adalah catatan baca-saja. Refund lama tampil sebagai pengembalian dengan nominal bertanda minus.
- Modal memakai perhitungan integer untuk perkiraan. Nominal akhir dan kembalian berasal dari server. Field opsional `sisa_tagihan_dilihat` ikut dibandingkan setelah kunci header diperoleh. Jika saldo berubah, operasi ditutup sesuai lifecycle idempotensi, saldo dimuat ulang, dan administrator meninjau isian yang masih tersedia.
- `transaction-operation.js` mengelola kunci, status, penutupan, dan retry. Penyimpanan tab memuat nominal, referensi, dan sidik keterangan untuk memastikan retry memakai masukan semula. Keterangan diisi ulang setelah reload bila retry diperlukan. Sesudah hasil commit terkonfirmasi, GET mengambil saldo sekarang dan detail dimuat ulang. Jika tab atau penyimpanannya hilang, administrator mencocokkan riwayat sebelum mencoba pembayaran lagi.
- Pembayaran pertama mengunci edit. Retail anonim yang lunas masih memerlukan konfirmasi **Serahkan Barang** sebelum FIFO dicatat. Retail anonim Rp0 mendapat Lunas otomatis dengan riwayat kosong. Pembayaran historis yang menyisakan pecahan tetap ditampilkan presisi. Kebijakan penanganan saldo historis di bawah Rp1 tetap terbuka. [Alur dan kontrak](../README.md#payment-ui-phase-082)

## Phase 08.3 — Pembatalan, refund, dan koreksi

- Pengguna menyetujui migration 004 pada 12 Desember 2026 WIB. CHECK `ck_transaksi_identitas` mengizinkan status pembayaran Belum Bayar atau Sebagian pada retail anonim Batal. Proses tetap menerima DP, dan retail anonim Selesai tetap memerlukan pelunasan aktual. Migration 004 mengganti CHECK dengan satu `ALTER TABLE`. Struktur tetap 16 tabel, 130 atribut, 24 FK dan 24 CHECK. Migration 001–003 serta PRD v1.3 tetap menjadi acuan. [DBML dan kamus skema](DATABASE.md)
- `TransactionService` menjalankan pembatalan berversi melalui `CancellationService`. Server membandingkan status, pembayaran aktual, tagihan, histori alokasi, retur kumulatif, dan HPP. Status pembayaran saat batal disimpan berdasarkan pembayaran reguler dan tagihan tepat sebelum pembatalan. Ringkasan refund menafsirkan status tersebut bersama kewajiban dan realisasi. Transaksi Proses dengan refund historis tetap memerlukan peninjauan ledger sebelum dapat diubah melalui pembatalan atau koreksi.
- Administrator menunjuk alokasi asal per jumlah barang yang benar-benar kembali. `TransactionStockService` memakai `FifoService::returnToOrigin()`. Alokasi lama dan harga modal asal dipertahankan. Suku cadang yang tidak dikembalikan tetap menyumbang HPP aktual. Pembatalan mempertahankan qty tagihan, snapshot identitas, harga, dan riwayat pembayaran. Qty yang belum pernah dialokasikan menghasilkan nol retur.
- `RefundService` memakai `PaymentRepository` untuk ringkasan dan menulis satu baris `refund` per realisasi yang dikonfirmasi. Kolom uang diterima bernilai `NULL` dan kembalian Rp0. Status Batal, status pembayaran saat batal, tagihan, dan stok tetap mengikuti catatan pembatalan. Kesepakatan dapat Rp0 sampai pembayaran aktual pada presisi tersimpan. Realisasi baru memakai pembulatan half-up ke rupiah utuh. Pengguna memilih mempertahankan kewajiban historis di bawah Rp1 sampai kebijakan penyelesaiannya tersedia.
- Dana ditahan adalah pembayaran aktual dikurangi kesepakatan. Kewajiban tersisa adalah kesepakatan dikurangi realisasi. Kas bersih adalah pembayaran aktual dikurangi realisasi. Phase 11 memakai tanggal batal untuk pendapatan pembatalan dan biaya HPP neto barang yang tidak kembali. Kas keluar refund memakai tanggal tiap realisasi, termasuk refund lintas periode.
- Pembatalan, refund, dan kedua koreksi memiliki identitas operasi persisten terpisah. Urutan tulis pada READ COMMITTED adalah administrator aktif `FOR SHARE`, kunci idempotensi `FOR UPDATE`, header transaksi `FOR UPDATE`, detail saat diperlukan, SKU dalam urutan ID, lalu batch dan alokasi asal menurut FIFO. Tanda terima berhasil ditulis dalam transaksi yang sama dengan perubahannya. Replay membaca tanda terima. UI mengambil detail terkini sebelum menunjukkan saldo baru dan menyimpan sidik alasan/keterangan pada tab untuk pemulihan.
- Koreksi pemakaian setelah terkunci mengikuti operasi D12 dan D16. Koreksi tambah memakai alokasi FIFO, retur memakai alokasi asal, dan keduanya menyimpan alasan pada mutasi. Opsi penyesuaian tagihan mengikuti perubahan qty fisik dengan harga snapshot dan boleh dipakai setelah DP selama total baru minimal sebesar pembayaran aktual. Retail anonim dengan pemakaian harus tetap terlunasi. Koreksi menyimpan qty, subtotal item, subtotal transaksi, diskon dan total sebelum/sesudah di tanda terima permanen `idempotency_keys.result`. Detail membaca angka tersebut bersama alasan dan waktu mutasi. Tanda terima lama yang hanya merekam referensi mutasi tetap dapat direplay. Nilai tagihan lama yang belum dicatat tidak direkonstruksi.
- Pengguna memilih mempertahankan tagihan historis ketika retur fisik mencapai neto nol. CHECK qty positif tetap berlaku. Koreksi untuk meniadakan satu baris tagihan, perubahan tagihan yang menyebabkan lebih bayar, dan kebijakan realisasi pecahan memerlukan keputusan baru sebelum dipertimbangkan. [Panduan review dan kontrak API](../README.md#pembatalan-refund-dan-koreksi-phase-083)

## Phase 08.4 — Receipt dan thermal printing

- KF-20 dan DESIGN bagian Daftar dan Detail Transaksi menjadi acuan. `ReceiptService::canPrint()` berlaku pada menu aksi daftar, detail, dan preview. Status Selesai dapat dicetak pada semua status pembayaran, termasuk Rp0. Status Batal memakai penanda BATAL dan status pembayaran saat batal. URL langsung untuk Proses menghasilkan HTTP 409. Pencetakan dipicu oleh tombol di preview.
- Preview membaca satu snapshot MySQL dengan `REPEATABLE READ, READ ONLY`. `TransactionRepository` menyediakan header, item dan administrator transaksi. `PaymentService` dan `RefundService` menyediakan saldo dari ledger, termasuk nominal historis pecahan. Pada Batal, nota mencantumkan pembayaran sebelum batal, kesepakatan, realisasi, dan sisa kewajiban refund. Jika saldo historis perlu diperiksa, nota menampilkan status pemeriksaan dan saldo yang diketahui tanpa menebak nilai.
- Nota menggunakan qty yang ditagihkan, harga dan identitas snapshot, serta subtotal, diskon dan total tersimpan. Riwayat pembayaran menampilkan setiap metode dan nominal bersih. Uang diterima dan kembalian terikat pada baris tunai yang memilikinya. HPP, alokasi, laba, alasan internal pembatalan dan keterangan pembayaran berada di luar lembar pelanggan.
- Identitas pada tahap ini memakai nama di `config/app.php` dan kota Pekanbaru. Verifikasi D10 untuk alamat lengkap, WhatsApp, dan identitas resmi nota masih terbuka. Print stylesheet memakai lebar isi 48 mm pada target gulungan 58 mm. Pemilihan profil kertas, skala, dan panjang potong mengikuti Chrome dan driver. Uji printer thermal fisik dan pemulihan backup diperlukan sebelum deployment. [Panduan review manual](../README.md#preview-dan-cetak-nota-phase-084)

## Phase 08.5 — Integrasi pembayaran dan pengujian akhir

- Audit baca-saja memeriksa jumlah pembayaran reguler terhadap total dan mendeteksi refund tanpa pembatalan untuk peninjauan ledger historis. Audit juga memeriksa uang diterima dan kembalian, urutan tanggal ledger, batas kesepakatan dan realisasi refund, serta status pembayaran yang dibekukan saat batal. Kolom waktu ledger menyimpan presisi detik. Uji operasi paralel memeriksa bahwa penguncian transaksi mencegah pembayaran setelah pembatalan. Audit memakai snapshot konsisten dan mengeluarkan jumlah temuan agregat.
- PRD v1.3, baseline migration 001–004 dan hasil perhitungan Phase 08.1–08.4 menjadi acuan integrasi. Angka rekonsiliasi di runner berasal dari fixture uji.

### Kontrak untuk Phase 09

Riwayat servis mengambil transaksi berjenis `servis` berstatus `selesai`. Retail berada di luar riwayat kendaraan dan transaksi Batal tidak membuat jadwal. Identitas pelanggan dan kendaraan pada riwayat memakai snapshot transaksi. Penyelesaian servis dan status pembayaran tetap independen, sehingga servis selesai dengan tagihan tersisa tetap masuk riwayat.

Pembuatan jadwal mengikuti PRD §5.6 pada Phase 09. Jadwal bersifat opsional dan berawal dari tanggal selesai ditambah interval bulan dalam WIB. Gunakan hari terakhir bulan tujuan bila tanggal asal tidak tersedia. Maksimal satu jadwal aktif per kendaraan. Jadwal baru menggantikan jadwal aktif sebelumnya, servis tanpa interval mempertahankannya, dan transfer pemilik menonaktifkan jadwal lama.

### Kontrak untuk Phase 11

| Peristiwa | Dasar rekonsiliasi |
|---|---|
| Penjualan normal dan HPP | Total setelah diskon dan HPP FIFO neto transaksi Selesai memakai tanggal selesai. Transaksi Batal berada di luar penjualan normal. |
| Pembayaran aktual | Jumlah ledger reguler memakai tanggal pembayaran, termasuk DP selama Proses. DP menjadi kas masuk saat diterima. Pengakuan penjualan mengikuti tanggal selesai. |
| Tunai | Kas masuk sebesar bagian yang dialokasikan ke tagihan. Kembalian mengurangi uang yang diterima di loket dan tidak dicatat sebagai pendapatan atau refund. |
| Refund dan kewajiban | Kas keluar memakai tanggal realisasi tiap refund. Kewajiban berlaku sejak tanggal batal dan dihitung dari kesepakatan dikurangi realisasi hingga cutoff. Sajikan kewajiban terpisah dari piutang pelanggan. |
| Pembatalan | Dana ditahan, yaitu pembayaran sebelum batal dikurangi kesepakatan, dan HPP neto barang yang tidak kembali memakai tanggal batal. |
| Persediaan | Pembelian stok mengikuti tanggal pembelian sebagai kas keluar sesuai baseline. Stok awal menambah nilai persediaan dengan kas keluar Rp0. Saldo historis direkonstruksi dari mutasi hingga cutoff WIB. |

### Keterbatasan dan verifikasi perangkat

| Jenis | Item yang tetap terbuka |
|---|---|
| Batas yang disetujui | Koreksi qty tagihan historis hingga nol, koreksi yang menyebabkan kelebihan pembayaran, serta penyelesaian saldo tagihan atau refund historis di bawah Rp1. Nilai pecahan tetap tersimpan dan ditampilkan pada presisi aktual. |
| Verifikasi fisik dan aksesibilitas | Barcode scanner fisik, printer thermal fisik, perangkat fisik, dan pembaca layar. Chrome headless mencakup simulasi HID, viewport/tema emulasi, keyboard dan PDF. |
| Pemeriksaan sebelum deployment | Verifikasi alamat dan WhatsApp resmi bengkel (D10) serta pemulihan backup database pada lingkungan terisolasi. |

## Phase 09.1 — Riwayat Servis

- `ServiceHistoryController` memakai autentikasi router dan CSRF untuk `POST /riwayat-servis/cari`. `ServiceHistoryService` membaca daftar, detail, dan kontrak penjadwalan dalam transaksi MySQL `REPEATABLE READ, READ ONLY`. `ServiceHistoryRepository` memakai prepared statements dan indeks baseline. Setelah paginasi, satu kueri mengambil dua nama item snapshot pertama menurut ID detail beserta jumlah baris, dan `PaymentService::forListing()` mengambil total ledger seluruh transaksi halaman dalam satu kueri. Daftar memakai maksimal enam SELECT per permintaan termasuk kueri konteks kendaraan.
- Riwayat hanya mencakup `jenis = 'servis'` dan `status_transaksi = 'selesai'` dengan seluruh status pembayaran. Rentang hari inklusif memakai `tanggal_selesai` WIB dari 00:00:00 hingga 23:59:59. Urutan `tanggal_selesai DESC, id_transaksi DESC`. Pencarian maksimal 100 karakter mencocokkan nota, nama pelanggan snapshot atau nomor polisi snapshot, dengan spasi dikesampingkan pada pencarian nomor polisi. Filter dan tanggal dapat digabungkan dengan ID kendaraan. Reset mengosongkan seluruh filter dan kembali ke halaman pertama.
- **Total Servis Selesai** menghitung seluruh baris yang memenuhi syarat. **Servis Bulan Ini** menghitung baris yang tanggal selesainya mulai pukul 00:00:00 hari pertama bulan WIB hingga sebelum hari pertama bulan berikutnya. **Jumlah Kendaraan Pernah Diservis** menghitung `DISTINCT id_kendaraan` atas seluruh baris yang memenuhi syarat. Ketiganya memakai cakupan global dan mengikuti snapshot baca yang sama dengan hasil daftar.
- Identitas pelanggan dan nomor polisi, item, harga, qty tagihan, subtotal, diskon, serta total berasal dari transaksi. Atribut kendaraan terkini dilabeli terpisah. Histori terhubung ke kendaraan yang sama melalui ID, termasuk setelah kendaraan atau pelanggan dinonaktifkan dan setelah transfer. Saldo dan status dibentuk dari ledger melalui `PaymentService`. Nota memakai rute dan `ReceiptService` yang sudah tersedia.
- `ServiceHistoryService::schedulingContext(int $id)` menyediakan `id_transaksi`, `id_kendaraan`, `tanggal_selesai` WIB, `id_pelanggan`, `nama_pelanggan` dan `no_polisi` snapshot, `pelanggan_historis_aktif`, `kendaraan_aktif`, `id_pemilik_sekarang`, `nama_pemilik_sekarang`, `pemilik_sekarang_aktif`, serta `jadwal`. `jadwal` berisi jadwal aktif kendaraan dan jadwal yang terkait langsung dengan transaksi sumber dalam semua status, dengan ID jadwal, ID transaksi sumber, interval tersimpan, tanggal target, dan status. Transaksi di luar cakupan menghasilkan 404. Kontrak baca ini menyediakan konteks untuk Phase 09.2. Operasi tulis berikutnya perlu memvalidasi ulang keadaan di dalam transaksi miliknya.

## Standar KPI Card Modern Industrial Pro Compact

- Pilihan pengguna pada checkpoint `6b2ac9e` berlaku untuk ringkasan metrik pada phase saat ini dan berikutnya. Komponen PHP mempertahankan `label`, `value`, `icon`, `caption` dan `tone`, dengan `unit` opsional. Definisi metrik dan satuan ditentukan oleh view pemanggil berdasarkan data modul. [Spesifikasi komponen](DESIGN.md#kpi-card--modern-industrial-pro-compact)
