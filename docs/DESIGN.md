# Design Specification — Total Motor Service 2

**Versi:** 1.1 | **Tanggal:** 9 Desember 2026 | **Status:** acuan implementasi; mockup telah dibuat, prototype akhir dilewati; pengujian UI dilakukan saat coding.

## 1. Tujuan dan ruang lingkup

High-fidelity mockup seluruh sistem informasi manajemen bengkel mobil, sebagai acuan implementasi dan sumber gambar terpilih untuk BAB IV laporan KP. Pengguna tunggal: administrator/pemilik bengkel. Bahasa Indonesia. Desktop, laptop, tablet dan mobile. Seluruh contoh data dalam desain bersifat dummy. PRD.md merupakan acuan aturan bisnis; dokumen ini mengatur pengalaman dan tampilan pengguna.

## 2. Identitas visual

- Automotive Industrial: tegas, profesional, minimalis; hindari dekorasi, gradien dan bayangan berlebihan.
- Wordmark **TOTAL MOTOR SERVICE 2** dengan ikon otomotif/kunci pas; bukan klaim logo resmi bengkel. Buat versi horizontal, compact dan monokrom.
- Poppins; Lucide Icons; angka rupiah rata kanan dan tabular jika font mendukung.
- Light dan dark mode; sidebar charcoal pada kedua tema. Orange untuk aksi utama dan navigasi aktif. Status dibedakan dengan teks/ikon, bukan warna saja.
- Login full background: foto otomotif, dark overlay dan form terbaca. Gunakan foto asli jika tersedia dan diizinkan; jika tidak gunakan placeholder berlisensi. Tidak ada registrasi, Google login atau reset email.

### 2.1 Warna dasar

| Token | Light | Dark |
|---|---|---|
| Brand/primary | #EA580C | #EA580C |
| Action | #C2410C | #C2410C |
| Charcoal/sidebar | #18181B | #18181B |
| Accent | #FFEDD5 | #FFEDD5 (adaptasi untuk dark) |
| Background | #FAFAFA | #09090B |
| Surface | #FFFFFF | #18181B |
| Border | #E4E4E7 | #3F3F46 |
| Text | #18181B | #FAFAFA |
| Success | #16A34A | #16A34A |
| Warning | #EAB308 | #EAB308 |
| Danger | #DC2626 | #DC2626 |
| Info | #2563EB | #2563EB |

Gunakan semantic tokens untuk muted text, hover, focus, disabled, status foreground/background. Palet dasar bukan jaminan kontras; uji kontras teks normal minimal 4,5:1 sebagai target desain, sesuaikan kombinasi warna tanpa mengubah identitas utama. Tombol utama dapat memakai Action dengan teks putih.

### 2.2 Typography

| Role | Size | Weight |
|---|---:|---|
| Display | 32 px | Bold |
| Page heading | 24 px | Semibold |
| Section heading | 20 px | Semibold |
| Card heading | 16 px | Semibold |
| Body | 14 px | Regular |
| Table | 13 px | Regular |
| Button | 14 px | Medium |
| Caption | 12 px | Regular |

### 2.3 Layout

| Token | Nilai |
|---|---|
| Desktop frame | 1440 × 1024 px |
| Laptop frame | 1366 × 768 px |
| Tablet frame | 768 × 1024 px |
| Mobile frame | 390 × 844 px |
| Sidebar expanded/collapsed | 256 / 72 px |
| Topbar | 64 px |
| Bottom navigation | 64 px + safe area |
| Content padding desktop/mobile | 24 / 16 px |
| Card radius | 12 px |
| Input/button radius | 8 px |
| Button height | 40 px |
| Input height | 40–44 px |
| Compact table row | 44 px |
| Spacing | 4, 8, 12, 16, 24, 32, 48 px |
| Motion | Subtle, 150–250 ms; hormati reduced motion |

Ukuran adalah referensi, bukan viewport tetap. Konten harus mengalir responsif; tabel lebar dapat menjadi card di mobile. Target sentuh mobile nyaman, tidak bergantung pada hover.

## 3. Application shell dan navigasi

Desktop: collapsible sidebar dengan tooltip saat collapsed, topbar berisi toggle sidebar, breadcrumb/judul, toggle tema, lonceng perhatian internal, dropdown akun dan keluar. Tidak ada halaman Settings. Informasi akun read-only; jangan mengasumsikan fitur edit akun. Tema dan kondisi sidebar dapat disimpan di localStorage (bukan data sensitif).

| Kelompok | Menu |
|---|---|
| Utama | Dashboard |
| Data Master | Pelanggan, Kendaraan, Suku Cadang, Jasa Servis |
| Operasional | Persediaan, Pengelolaan Harga, Transaksi, Riwayat Servis, Pengingat Servis |
| Keuangan | Pengeluaran, Laporan |

Mobile: bottom navigation Beranda, Transaksi, tombol + Transaksi Baru, Pengingat, Menu. Menu membuka sidebar drawer lengkap. Topbar ringkas; hindari duplikasi aksi yang tidak diperlukan. Semua fungsi tetap dapat diakses. Panel lonceng hanya menampilkan perhatian internal (stok/pengingat), bukan push notification.

## 4. Component library

- Logo, icons, buttons (primary/secondary/destructive/ghost/icon, disabled/loading), input, textarea, select, searchable combobox, date picker, checkbox, radio, segmented control, quantity control, currency input.
- Sidebar expanded/collapsed, topbar, account dropdown, drawer, bottom navigation, breadcrumb, tabs, filter bar, pagination, tooltip.
- Cards/KPI, compact table header/row/actions, mobile list cards, chart, status labels, receipt preview.
- Modal (add/edit/detail/confirmation), overlay, toast, inline validation, alert, skeleton, empty state, error/retry state.
- Figma Auto Layout, reusable components/instances, variants dan semantic variables untuk theme sejauh akses mendukung. Jangan menduplikasi semua halaman hanya untuk mengganti warna bila dapat memakai modes.

<a id="kpi-card--modern-industrial-pro-compact"></a>

### KPI Card — Modern Industrial Pro — Clean Compact

Gunakan `app/Views/components/kpi.php` untuk seluruh metrik. Judul dan ikon berada di bagian atas. Komponen memakai Flexbox kolom dan `margin-top: auto` pada kelompok nilai agar tepi bawah nilai sejajar dalam satu baris kartu, termasuk saat panjang judul berbeda.

| Elemen | Spesifikasi |
|---|---|
| Kartu | Tinggi minimum desktop 89 px, padding bawah 12 px, radius 12 px dan border netral. Kartu dalam kelompok mengikuti tinggi konten terpanjang. |
| Judul | Poppins 11 px, bobot 500, uppercase, dengan token `--muted`. Judul panjang dapat membungkus sebelum ikon. |
| Indikator | Titik 6 px sejajar dengan baris pertama judul, berjarak 7 px. Gunakan warna semantik `brand`, `success`, `warning`, `danger`, atau netral. |
| Nilai | Poppins 28 px, bobot 500, angka tabular, dengan token `--text`. Gunakan `margin-left: 13px` pada `.kpi-value` agar tepi kiri angka sejajar dengan teks judul. Jarak ini mencakup titik 6 px dan celah 7 px. Nilai panjang dapat mengecil hingga 16 px dan membungkus agar tetap terbaca. Sertakan Rp atau simbol persen pada nilai yang relevan. |
| Ikon dan tooltip | Lucide 16 px, kotak 30 × 30 px transparan dengan border netral dan radius 8 px. Kotak ikon menampilkan tooltip saat diarahkan, difokuskan lewat keyboard, atau diketuk. Escape menutup tooltip. |
| Tema dan grid | Gunakan token `--surface`, `--border`, dan `--text` serta gap 16 px. Pertahankan satu baris pada desktop 1440 dan 1366 px saat sidebar terbuka atau ringkas. Ikuti jumlah kolom modul pada tablet dan ponsel. |

Kirim `label`, `value` yang sudah diformat, `icon`, `tone`, dan `caption` jika definisi, periode, rumus, ambang stok, cakupan status, atau ketentuan harga perlu dijelaskan. `caption` ditampilkan dalam tooltip. Gunakan `unit` hanya jika judul dan format nilai belum menjelaskan satuannya.

### Status

| Domain | Label |
|---|---|
| Transaksi | Proses, Selesai, Batal |
| Pembayaran | Belum Bayar, Sebagian, Lunas (terpisah dari transaksi) |
| Jadwal | Terjadwal, Mendekati Jadwal (H-7 s.d. H-1), Jatuh Tempo (H), Lewat Jadwal |
| Pengiriman | Belum ada konfirmasi / Riwayat dikirim manual; bukan status delivery/read |
| Persediaan | Habis (0), Menipis (1–5), Tersedia (>5) |
| Master | Aktif, Nonaktif |

Proses/sebagian menggunakan warning; selesai/lunas success; batal/habis danger. Belum bayar harus terlihat jelas (netral atau danger dengan label eksplisit; finalisasi saat review komponen). Pada transaksi batal tampilkan refund disepakati, dibayar dan tersisa tanpa mengandalkan label lunas saja.

## 5. Master list mockup

Checklist target 72 tampilan/kondisi (termasuk modal, bukan semuanya halaman mandiri); ditambah design system, variasi responsive dan theme. Jumlah frame fisik dapat berubah karena reuse.

| Modul | Tampilan/kondisi |
|---|---|
| Authentication (3) | Login desktop, login mobile, login gagal |
| Dashboard (3) | Dashboard utama, filter periode, panel notifikasi |
| Pelanggan (5) | Daftar, tambah, edit, detail, hapus/nonaktifkan |
| Kendaraan (6) | Daftar, tambah, edit, detail, pindah pemilik, hapus/nonaktifkan |
| Suku Cadang (5) | Daftar, tambah, edit, detail, hapus/nonaktifkan |
| Jasa (4) | Daftar, tambah, edit, hapus/nonaktifkan |
| Persediaan (6) | Ringkasan, mutasi, stok masuk, stok keluar, daftar batch FIFO, detail batch |
| Harga (3) | Daftar, ubah harga jual, riwayat |
| Transaksi/POS (10) | Daftar, POS servis, POS retail, pencarian item, tambah pelanggan/kendaraan dari POS, detail proses, catat penggunaan sparepart, penyelesaian, detail selesai, detail batal |
| Pembayaran/pembatalan (6) | Tambah pembayaran, riwayat, pelunasan, konfirmasi batal, pengembalian stok, refund |
| Nota (3) | Preview lunas, belum lunas, batal |
| Riwayat servis (3) | Pencarian kendaraan, daftar, detail |
| Pengingat (4) | Daftar, preview WhatsApp, konfirmasi kirim, riwayat |
| Pengeluaran (3) | Daftar, tambah, edit |
| Laporan (8) | Ringkasan, transaksi, persediaan, pendapatan, pengeluaran, arus kas, piutang, keuntungan |

## 6. Spesifikasi halaman dan interaksi

### Dashboard

Filter hari ini/minggu/bulan/periode; KPI pendapatan (omzet selesai), laba bersih sederhana, kas masuk, piutang, servis proses, transaksi selesai. Grafik pendapatan/keuangan, komposisi servis-retail, transaksi terbaru, pengingat H-7/overdue, stok menipis. Definisi periode piutang dan laporan mengikuti PRD; tampilkan periode eksplisit. Aksi cepat transaksi baru dan tautan ke daftar terkait.

- Enam KPI memakai satu baris mulai lebar viewport 1200 CSS px. Judul KPI Dashboard membungkus antar kata, dengan angka utama rata bawah dan indentasi 13 px. Lebar viewport lebih kecil memakai tiga kolom atau dua kolom pada ponsel.
- Pendapatan, Laba Bersih Sederhana, Kas Masuk, dan Piutang memakai ukuran font yang sama. Ukuran dimulai dari 28 px dan mengikuti lebar teks terpanjang serta ruang bersih kartu setelah indentasi, dengan minimum 16 px. Nominal ekstrem dapat pindah baris setelah pemisah ribuan. Tanda negatif, semua digit, dan pecahan tetap terbaca.
- Pemilih periode memakai empat segmen radio horizontal selebar kartu pada desktop, tablet, dan ponsel. Hari Ini, Minggu, Bulan, dan Periode mendapat lebar sama, tinggi 40 px, gap 5 px, radius 8 px, dan teks Poppins medium 12 px. Segmen aktif memakai Automotive Orange `#C2410C` dengan teks putih. Bulan dipilih saat membuka Dashboard. Tab memfokuskan grup dan tombol panah berpindah pilihan.
- Kartu filter memiliki radius 12 px dan padding 12–16 px. Pada pilihan Periode, dua input tanggal dengan lebar seimbang muncul di bawah segmen dan menerapkan rentang valid langsung. Cakupan tampil di tengah dengan ikon Lucide Calendar Days 16 px dan tanggal panjang berbahasa Indonesia. Tanggal tunggal ditulis sekali. Tombol ikon RefreshCw dengan tooltip dan label aksesibel **Muat Ulang** berada di sisi kanan header Dashboard.
- Layout D3 Enhanced memakai dua kolom mulai 1024 CSS px dengan jarak 16 px. Kolom kiri memuat Kinerja Keuangan dan Arus Kas berdampingan, Transaksi Terbaru selebar kolom, lalu Servis Proses dan Stok Perlu Restok berdampingan. Kolom kanan selebar 280–312 px memuat Akses Cepat, Komposisi Transaksi, dan Pengingat Servis. Tepi atas kedua grafik sejajar dengan Akses Cepat. Kedua grafik sama tinggi. Baris terakhir di setiap kolom mengisi ruang tersisa, sehingga Servis Proses, Stok Perlu Restok, dan Pengingat Servis memiliki tepi bawah sejajar dengan toleransi 2 CSS px, termasuk saat daftar kosong. Konten panjang dapat menambah tinggi kedua kolom.
- Transaksi Terbaru menampilkan maksimal lima nota. Tabel desktop mempertahankan tujuh kolom, lebar minimum 720 px, dan gulir horizontal lokal jika dibutuhkan di kedua posisi sidebar. Nomor nota, nominal, nomor polisi, dan label status tetap utuh. Di bawah 1024 CSS px, panel Akses Cepat tampil lebih dahulu, panel memakai tinggi natural, nota memakai kartu, dan navigasi bawah tetap tersedia.
- Akses Cepat berisi tepat enam tautan dalam urutan Servis Baru, Retail Baru, Stok Masuk, Stok Keluar, Pengeluaran, dan Pengingat Servis. Panel desktop memakai satu kolom CTA dan panel tablet/ponsel memakai dua kolom. CTA setinggi 40 px dengan jarak dan radius 8 px, ikon di kiri, dan Chevron Right di kanan. Servis Baru memakai isi Automotive Orange dan teks putih.
- Grafik batang berkelompok menampilkan Omzet, HPP, dan Laba Bersih Sederhana pada Kinerja Keuangan serta Kas Masuk, Biaya Operasional, dan Total Kas Keluar pada Arus Kas. Tooltip dan rincian bucket menampilkan nominal penuh. Doughnut rata tengah berukuran 160 × 160 px dengan total nota Selesai di pusat dan legenda jumlah aktual di bawahnya. Servis memakai oranye dan Retail memakai biru. Total nol tampil sebagai cincin abu-abu sesuai tema dengan angka 0 di pusat. Cincin nol memakai visual plugin Chart.js dengan dataset aktual dan tooltip dinonaktifkan.
- Tiga panel operasional memakai kondisi terkini. Header menampilkan jumlah keseluruhan dan daftar menampilkan keadaan kosong bila tidak ada hasil. Servis Proses memuat hingga tiga nota Servis tertua, nama dan nopol snapshot, total tagihan, badge Proses, dan tautan detail. Stok Perlu Restok memuat hingga lima SKU aktif dengan stok 0–5, diurutkan dari stok paling sedikit, dengan satuan dan badge Habis atau Menipis. Pengingat Servis memuat hingga tiga jadwal eligible dari tanggal target terawal, identitas pemilik dan kendaraan terkini, tanggal berikutnya, serta badge sesuai klasifikasi. Tautan Lihat Semua membuka daftar Servis Proses, Suku Cadang, atau Pengingat Servis. Pengiriman WhatsApp tetap melalui preview dan konfirmasi manual pada modul Pengingat Servis.

### Data master

Header, deskripsi, tombol tambah, pencarian, filter aktif/nonaktif, compact table, menu aksi, pagination, empty/loading/error. Modal tambah/edit dengan validasi inline, label wajib, simpan/batal. Mobile modal hampir fullscreen. Pelanggan: nama, WA, alamat; detail kendaraan terkait. Kendaraan: pemilik, nopol, merek, model, tahun; aksi pindah pemilik dengan konfirmasi. Sparepart: kode, nama, kategori, satuan, harga beli terbaru dan jual, stok, status; stok berubah melalui persediaan, bukan edit master. Jasa: nama, tarif, status. Data bersejarah dinonaktifkan, bukan dihapus permanen.

### Persediaan dan harga

Tab Mutasi Stok (default) dan Batch Persediaan. Bagian Ringkasan Stok menampilkan empat KPI di atas daftar pada kedua tab. Stok masuk: item, qty, modal pembelian, tanggal, keterangan; tampilkan perubahan modal terbaru dan opsi menuju pengaturan harga jual tanpa otomatis mengubahnya. Stok keluar: item, qty, alasan. Detail batch: tanggal, jumlah awal/sisa, modal, urutan FIFO, nilai sisa stok. Harga: modal terbaru, jual berlaku, modal historis lewat batch, perubahan harga jual dan riwayat. Stok total satu SKU; FIFO internal otomatis.

### Transaksi POS

Desktop: pilihan Servis/Retail; area pelanggan/kendaraan dan pencarian item di kiri; keranjang, ringkasan/diskon/pembayaran/aksi yang mudah dijangkau. Mobile: susunan vertikal dan ringkasan/tombol aksi sticky tanpa menutup konten. Search-based, bukan product grid; cari nama/kode, input scanner barcode sebagai kode sparepart. Tidak memerlukan foto produk. Item: nama, harga snapshot, qty, subtotal, hapus sebelum penyimpanan. Servis dapat berisi jasa dan/atau sparepart; retail sparepart saja. Pelanggan dan kendaraan wajib pada servis. Retail anonim dapat disimpan sebagai Proses. Penyerahan memerlukan pelunasan aktual, atau konfirmasi tanpa pembayaran untuk total Rp0 sesuai PRD v1.3. Diskon nominal/persen, total, metode tunai/transfer, pembayaran opsional, uang diterima/kembalian tunai, sisa tagihan, status proses/selesai. Preview nota sebelum cetak. Untuk servis selesai, dialog penjadwalan opsional dengan interval bulan. Jangan tampilkan HPP pada nota atau input POS.

### Detail transaksi, pembayaran, pembatalan

Header nomor nota, pelanggan/nopol snapshot, tanggal, status transaksi dan status pembayaran. Rincian item, qty yang telah dialokasikan, total, diskon, riwayat pembayaran, sisa tagihan. Proses: aksi catat penggunaan sparepart, selesaikan, tambah pembayaran, batalkan. Selesai: detail, cetak, tambah pembayaran jika belum lunas. Batal: detail, cetak nota bertanda batal, refund tersisa jika disepakati. Pembatalan: alasan wajib, jumlah barang yang benar-benar dapat dikembalikan, ringkasan dana diterima/refund disepakati, konfirmasi. Aturan edit item proses dan pembatalan mengikuti PRD v1.1; edit bebas dikunci setelah alokasi atau pembayaran.

### Nota 58 mm

Preview putih dengan teks hitam pada kedua tema. Header identitas menampilkan Total Motor Service 2. Alamat dan WhatsApp resmi ditampilkan ketika konfigurasinya diisi. Nilainya dikosongkan pada Phase 14.3 sambil menunggu konfirmasi. Nota memuat nomor nota, tanggal, pelanggan/nopol bila ada, item/qty/harga/subtotal, diskon, total, dibayar, kembalian jika relevan, sisa tagihan, serta status transaksi dan pembayaran. Nota batal menampilkan status batal dan informasi refund yang relevan. HPP dan laba tersedia di laporan internal. Tombol cetak membuka dialog browser setelah preview. Ukuran aktual perlu diuji pada printer 58 mm.

### Riwayat servis dan pengingat

Cari kendaraan/nopol, daftar servis selesai, detail servis dan pembayaran. Pengingat: KPI H-7/jatuh tempo/overdue, filter, nama pelanggan, kendaraan, nopol, tanggal target, riwayat kirim. Preview pesan, buka WhatsApp melalui wa.me, kirim manual, kembali dan konfirmasi. Jangan tampilkan tanda pesan delivered/read otomatis. Pengiriman tidak menutup jadwal. Kepemilikan berubah: nonaktifkan jadwal lama sesuai PRD v1.1.

### Format tampilan nomor polisi

Gunakan `LicensePlate::format()` sebagai sumber format bersama. Untuk template PHP, `View::plate()` menerapkan formatter tersebut dan memakai tanda `—` untuk nilai kosong. Escape hasilnya dengan `View::e()` saat merender HTML. Untuk selector atau komponen JavaScript, format label di server dan gunakan teks hasilnya. Standar ini berlaku juga untuk Dashboard dan Pengingat Servis.

Format umum memakai huruf kapital dan satu spasi di antara kode wilayah, satu hingga empat digit, dan akhiran bila tersedia. Contohnya `BM0NS` tampil sebagai `BM 0 NS` dan `BM5678` sebagai `BM 5678`. Format khusus mempertahankan susunan karakter dan tanda baca dengan perapian kapitalisasi serta spasi yang sama dengan Data Kendaraan. Pada transaksi, riwayat, dan nota, format tampilan diterapkan pada snapshot tersimpan. Pencarian tetap menerima nomor dengan atau tanpa spasi.

### Pengeluaran dan laporan

Pengeluaran: tanggal, kategori, nama, nominal, metode, keterangan; tambah/edit, tidak ada hapus dalam cakupan saat ini. Laporan: tab/menu ringkasan, transaksi, persediaan, pendapatan, pengeluaran, arus kas, piutang, keuntungan. Filter periode, KPI/tabel/grafik sesuai jenis, validasi rentang dan kondisi tanpa data. Bedakan omzet, kas masuk, HPP, pembelian stok, biaya operasional, refund. Tidak menjanjikan export PDF/Excel tanpa persetujuan.

## 7. Struktur Figma dan tahapan kerja

Target pages (jika Starter membatasi, pakai sections pada lebih sedikit pages):

1. 00 Cover & Project Overview
2. 01 Foundations & Design Tokens
3. 02 UI Components
4. 03 Authentication
5. 04 Dashboard
6. 05 Master Data
7. 06 Inventory & Pricing
8. 07 Transaction & POS
9. 08 Payment & Cancellation
10. 09 Service History & Reminder
11. 10 Expenses & Reports
12. 11 Mobile Responsive
13. 12 Prototype Flow
14. 13 Dokumentasi Laporan KP

Phase 0: uji akses tulis MCP (autentikasi baca berhasil; View Seat/Starter, tulis belum diuji). Phase 1 foundations; 2 components; 3 shell; 4 login/dashboard; 5 master; 6 inventory/pricing; 7 transaksi/pembayaran/nota; 8 servis/pengingat; 9 keuangan/laporan; 10 responsive/prototype; 11 review; 12 pilih mockup KP. Selesaikan dan review satu phase sebelum berikutnya. Tidak membuat file Figma sampai pengguna memberi instruksi mulai.

## 8. Acceptance checklist desain

- [ ] Semua modul dan kondisi dalam master list terwakili; tidak ada fitur di luar PRD tanpa persetujuan.
- [ ] Light/dark dapat diperiksa; contrast, focus, label, status, keyboard dan target sentuh jelas.
- [ ] Desktop expanded/collapsed dan mobile drawer/bottom nav berfungsi pada prototype yang ditentukan.
- [ ] Tabel compact terbaca, tidak overflow; form/modal dan POS nyaman pada ukuran referensi.
- [ ] Alur utama login, CRUD master, stok masuk/keluar, harga, POS, pembayaran, batal/refund, pengingat dan laporan dapat ditinjau.
- [ ] Data dummy konsisten dengan FIFO dan status pembayaran; tidak mengklaim data dummy sebagai hasil operasional.
- [ ] Komponen, variables, spacing, typography dan ikon konsisten; batas fitur Figma dicatat.
- [ ] Mockup laporan dipilih setelah review; bedakan gambar rancangan dengan screenshot implementasi.

## 9. Keputusan implementasi terbaru

Mockup tersedia sebagai referensi (172 Figma dan 76 Stitch menurut rekap). Prototype interaktif akhir dan penggabungan desain tidak diwajibkan. Penyempurnaan UI, responsive, kontras dan interaksi dilakukan saat coding dan pengujian.
