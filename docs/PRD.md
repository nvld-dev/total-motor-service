# Product Requirements Document (PRD)

# Sistem Informasi Manajemen Bengkel Mobil Berbasis Web dengan Fitur Pengingat Servis Berkala melalui WhatsApp

**Proyek:** Total Motor Service 2  
**Versi:** 1.3 — keputusan Payment Engine

**Tanggal:** 11 Desember 2026

**Penyusun:** Vijjay Novaldi (230401116), Teknik Informatika, Universitas Muhammadiyah Riau  
**Status:** D01–D08, dua atribut persediaan, dan D11–D19 telah disetujui. D09 validasi database dan D10 identitas lengkap mengikuti phase terkait. Bukti uji tersedia di [TESTING](TESTING.md).

| Versi | Tanggal | Perubahan |
|---|---|---|
| 1.1 | 9 Desember 2026 | Baseline bisnis dan atribut persediaan yang disetujui. |
| 1.2 | 11 Desember 2026 | Idempotensi persisten, koreksi pemakaian, waktu penguncian snapshot, dan klarifikasi retail anonim untuk Phase 07.1. |
| 1.3 | 12 Desember 2026 | Enam keputusan pembayaran, penyerahan, koreksi dan refund. CHECK identitas retail mengizinkan DP saat Proses. |

## 1. Ringkasan produk

Aplikasi web internal untuk membantu administrator/pemilik Bengkel Mobil Total Motor Service 2 mengelola pelanggan, kendaraan, jasa, suku cadang, persediaan, transaksi servis dan retail, pembayaran, pengingat servis berkala melalui WhatsApp, pengeluaran dan laporan keuangan sederhana.

Dokumen ini menjadi sumber acuan kebutuhan produk dan aturan bisnis sebelum coding. `design.md` adalah spesifikasi UI/UX pendamping. Jika keduanya berbeda, aturan bisnis yang disetujui dalam PRD menjadi acuan; keputusan yang belum disepakati wajib dikonfirmasi sebelum modul terkait dibuat.

## 2. Latar belakang dan tujuan

Berdasarkan hasil pembahasan observasi/wawancara dalam penyusunan laporan KP, pencatatan pelanggan, kendaraan, persediaan, transaksi dan riwayat servis masih dilakukan secara manual di buku. Nota dibuat secara manual; penggunaan suku cadang tidak langsung memperbarui stok secara otomatis. Belum tersedia pencatatan jadwal servis berikutnya maupun pengingat berkala. Proses laporan keuangan aktual belum dikonfirmasi secara rinci. Fitur baru di bawah adalah rancangan solusi, bukan klaim bahwa bengkel sudah menjalankannya.

Tujuan:
- Memusatkan data operasional dan mempermudah penelusuran riwayat.
- Menyediakan transaksi dan pencatatan pembayaran yang konsisten, termasuk DP dan refund.
- Mengelola persediaan dan HPP dengan FIFO, serta menjaga harga historis transaksi.
- Mendukung pengingat servis berbasis waktu melalui WhatsApp secara manual.
- Menyajikan informasi operasional dan keuangan sederhana yang dapat ditelusuri ke transaksi sumber.

Indikator keberhasilan: seluruh kebutuhan fungsional yang disepakati lulus uji penerimaan; stok dan sisa batch konsisten; perhitungan HPP dan pembayaran benar pada skenario uji; riwayat tidak hilang setelah harga/pemilik berubah; pengingat dapat dipersiapkan dan dikonfirmasi manual. Tidak ada target angka efisiensi yang diklaim tanpa pengukuran lapangan.

## 3. Pengguna dan ruang lingkup

Satu role: **Administrator**, yaitu pemilik/pengelola bengkel. Tidak ada akun karyawan terpisah, akun pelanggan, role tambahan atau portal pelanggan. Tidak ada aplikasi Android native; web responsif untuk desktop dan HP.

Dalam cakupan: autentikasi, dashboard, master data, stok dan harga, FIFO, servis dan retail, nota 58 mm, pembayaran bertahap, pembatalan proses/refund, riwayat servis, jadwal dan pengingat, pengeluaran, laporan.

Di luar cakupan: reservasi online, payment gateway, WhatsApp Business API/Cloud API, pengiriman otomatis atau deteksi delivered/read, push notification eksternal, pengingat berdasarkan kilometer, multi-cabang, pembukuan akuntansi lengkap (jurnal, buku besar, neraca), utang pemasok, retur/koreksi transaksi selesai, halaman pengaturan khusus, ekspor PDF/Excel laporan (belum disepakati), fitur registrasi/reset email. Tidak ada penambahan fitur atau tabel tanpa persetujuan.

## 4. Kebutuhan fungsional

KF-01 sampai KF-31 mempertahankan penomoran rancangan laporan sebelumnya. KF-32 adalah usulan penambahan dokumentasi atas keputusan FIFO yang sudah dipilih, bukan nomor yang diklaim telah ada dalam laporan.

| ID | Kebutuhan | Kriteria penerimaan ringkas |
|---|---|---|
| KF-01 | Login dan logout | Kredensial benar membuka sistem; salah ditolak; logout mengakhiri sesi. |
| KF-02 | Dashboard | Ringkasan dan perhatian operasional berasal dari data valid dengan periode jelas. |
| KF-03 | Kelola pelanggan | Tambah/edit/lihat; hapus aman atau nonaktifkan jika bersejarah. |
| KF-04 | Kelola kendaraan | Hubungkan pemilik; transfer pemilik tanpa mengubah identitas transaksi historis. |
| KF-05 | Kelola sparepart | Kode unik, informasi harga/satuan/status; stok melalui mutasi. |
| KF-06 | Kelola jasa | Tarif dan nama jasa dapat dikelola; histori transaksi tetap. |
| KF-07 | Mutasi persediaan | Stok masuk/keluar tercatat; qty positif dan stok tidak negatif. |
| KF-08 | Pengelolaan harga | Harga jual baru berlaku untuk penjualan berikutnya seluruh batch SKU, atas keputusan admin. |
| KF-09 | Riwayat harga | Catat harga lama/baru, jenis, waktu dan admin. |
| KF-10 | Transaksi servis | Pelanggan/kendaraan wajib, minimal satu item jasa dan/atau sparepart. |
| KF-11 | Transaksi retail | Sparepart saja; kendaraan tidak dibutuhkan. |
| KF-12 | Diskon | Nominal/persen valid; total setelah diskon tidak negatif. |
| KF-13 | Pembayaran | Tunai/transfer, DP dan pelunasan dalam beberapa catatan. |
| KF-14 | Status transaksi | Proses, selesai, batal dengan transisi yang diperbolehkan. |
| KF-15 | Status pembayaran | Belum bayar, sebagian, lunas berdasarkan jumlah neto dan tagihan. |
| KF-16 | Pengurangan stok | Alokasi sesuai penggunaan/penyerahan dan tidak terpotong dua kali. |
| KF-17 | Pembatalan | Hanya transaksi proses; alasan wajib; histori dipertahankan. |
| KF-18 | Pengembalian stok | Hanya qty yang sebelumnya keluar dan layak kembali, ke batch asal. |
| KF-19 | Refund | Catat pengembalian dana tanpa melebihi dana neto dan kesepakatan. |
| KF-20 | Nota | Preview thermal 58 mm sebelum cetak; status dan sisa tagihan terlihat. |
| KF-21 | Riwayat servis | Cari kendaraan; tampilkan transaksi servis selesai dan detail. |
| KF-22 | Jadwal servis | Jadwal opsional dari servis selesai, interval bulan. |
| KF-23 | Jadwal aktif | Maksimum satu jadwal aktif per kendaraan; jadwal lama ditangani sesuai aturan supersesi. |
| KF-24 | Pengingat | Tampilkan jadwal aktif H-7 sampai lewat jatuh tempo. |
| KF-25 | WhatsApp | Buat tautan wa.me dengan nomor valid dan pesan prefilled. |
| KF-26 | Riwayat pengingat | Simpan hanya setelah admin konfirmasi pengiriman manual. |
| KF-27 | Pengeluaran | Tambah/edit biaya operasional, nominal positif. |
| KF-28 | Laporan transaksi | Filter periode, jenis dan status sesuai kebutuhan; tampilkan rincian. |
| KF-29 | Laporan persediaan | Mutasi periode dan nilai/jumlah stok sesuai tanggal laporan. |
| KF-30 | Laporan keuangan | Pendapatan, pengeluaran, kas, piutang, laba sederhana terpisah. |
| KF-31 | Penonaktifan master | Data historis tidak dihapus; master nonaktif tidak dipakai untuk transaksi baru. |
| KF-32 | HPP FIFO | Alokasi batch tertua tersedia terlebih dahulu, HPP historis dapat ditelusuri. |

## 5. Aturan bisnis

### 5.1 Master data

- Satu pelanggan dapat memiliki banyak kendaraan; kendaraan mempunyai satu pemilik saat ini. Transaksi menyimpan FK pelanggan dan kendaraan serta snapshot nama/nopol agar transaksi lama tidak berubah ketika kepemilikan berpindah.
- Kode sparepart, username dan nomor polisi unik. Normalisasi input (trim, format nomor polisi, nomor WA) sebelum validasi. Password hanya hash.
- Nama item dan harga transaksi disimpan sebagai snapshot. Harga master yang berubah tidak mengubah nota atau tagihan historis.
- Master bersejarah dinonaktifkan; hard delete hanya jika tidak memiliki referensi dan aman. Akun admin aktif terakhir tidak boleh dinonaktifkan melalui aksi yang membuat sistem tidak dapat diakses (guard teknis usulan).
- Stok master merupakan saldo yang harus sama dengan penjumlahan sisa batch; tidak diedit langsung. Batas stok seragam: habis 0, menipis 1–5, tersedia >5.

### 5.2 Persediaan, harga dan FIFO

- Setiap stok masuk mencatat qty dan harga beli aktual, menghasilkan batch dengan jumlah awal/sisa serta modal per unit. Harga beli master menunjukkan harga beli terbaru, bukan HPP seluruh stok.
- Jika harga beli berubah, riwayat harga beli dicatat. Perubahan harga jual hanya berdasarkan keputusan administrator dan dicatat dalam riwayat harga jual.
- Harga jual terbaru berlaku untuk semua stok SKU pada transaksi baru, tanpa membedakan batch. Harga modal setiap batch tetap mengikuti harga pembeliannya.
- FIFO: alokasi batch tersedia dengan tanggal masuk paling awal; gunakan id_batch sebagai tie-breaker deterministik (usulan implementasi). Pengeluaran stok manual juga menggunakan alokasi batch; biaya keluar nonpenjualan diklasifikasikan terpisah dari HPP penjualan.
- Stok keluar dapat menggunakan beberapa batch. Simpan qty, harga modal snapshot dan subtotal HPP pada alokasi. Jumlah sisa batch dan stok master diperbarui atomik.
- Pengembalian stok hanya terhadap alokasi asli yang layak dikembalikan; jumlah kumulatif tidak melebihi qty asal, batch/SKU harus sama. Nilai yang dikembalikan menggunakan modal asal.
- Gunakan penguncian baris pada proses alokasi/pengembalian untuk menghindari overselling dan double allocation. Semua mutasi terkait di-commit atau rollback bersama.

Contoh disepakati:

| Batch | Qty | Modal/unit | Harga jual baru |
|---|---:|---:|---:|
| Lama | 2 | Rp50.000 | Rp80.000 |
| Baru | 5 | Rp60.000 | Rp80.000 |

Penjualan 3 unit menghasilkan omzet Rp240.000, HPP Rp160.000 (2×50.000 + 1×60.000), laba kotor Rp80.000, sisa stok 4 unit batch baru. Penjualan semua 7 unit menghasilkan omzet Rp560.000, HPP Rp400.000, laba kotor Rp160.000 sebelum diskon/biaya lain.

### 5.3 Transaksi servis dan retail

- Servis mewajibkan pelanggan, kendaraan, dan minimal satu jasa dan/atau sparepart. Retail hanya memuat sparepart dan tidak memakai kendaraan. Retail anonim dapat disimpan sebagai Proses dan menerima DP sebelum serah barang. Identitas pelanggan wajib pada penyerahan retail yang belum lunas. Retail anonim bernilai positif memerlukan bukti pelunasan aktual saat serah barang. Retail anonim Rp0 berstatus Lunas otomatis dan boleh diserahkan dengan konfirmasi eksplisit. Penyerahan mencatat FIFO dan HPP aktual tanpa baris pembayaran atau kas masuk.
- Subtotal = jumlah qty × harga snapshot; diskon nominal atau persen (0–100%); diskon aktual tidak melebihi subtotal. Total = subtotal − diskon. Gunakan DECIMAL, bukan float uang; Nominal harga, pembayaran dan diskon aktual dibulatkan half-up ke rupiah utuh; persen diskon maksimal dua desimal. Gunakan aritmetika integer/decimal, bukan float.
- Status transaksi berbeda dari status pembayaran. Servis dapat selesai meskipun belum lunas. Tidak boleh mengubah transaksi selesai menjadi proses atau batal dalam cakupan saat ini.
- Alur stok yang digunakan pada rancangan terbaru: transaksi proses belum menggunakan barang tidak mengurangi stok; admin mencatat penggunaan barang sebenarnya; saat selesai alokasikan hanya qty yang belum dicatat. Retail barang diserahkan memicu stok keluar. Tidak ada reservasi. Item proses hanya boleh diedit sebelum terdapat pembayaran atau alokasi stok; setelah itu perubahan bebas dikunci. Penyelesaian merupakan konfirmasi penggunaan/penyerahan seluruh item tersisa.
- Tidak ada pengurangan stok dua kali saat penyelesaian. Validasi stok kembali di server saat alokasi/selesai, bukan hanya saat form dibuka.
- Nama dan harga item diambil saat detail pertama kali berhasil disimpan. Perubahan kuantitas mempertahankan harga snapshot baris tersebut. Penambahan item baru memakai harga master yang dikonfirmasi pada saat penyimpanan.
- Koreksi setelah pemakaian memakai alokasi FIFO tambahan atau pengembalian barang yang layak ke alokasi dan batch asal. Administrator memilih alokasi asal pada pengembalian lintas batch sesuai barang aktual. Detail historis tetap disimpan saat semua barang dikembalikan. Catatan qty historis nol harus memakai mekanisme koreksi yang sah dan memenuhi CHECK qty positif. Koreksi tagihan setelah pembayaran hanya melalui operasi khusus saat Proses. Koreksi yang menyebabkan lebih bayar ditunda sampai penanganannya tersedia. Integrasi koreksi dan pengembalian Phase 08 mengikuti Phase 08.3.
- Selesaikan transaksi, stok/HPP dan jadwal terkait dalam transaksi database yang sesuai. Simpan tanggal selesai. Nota berdasarkan data tersimpan, bukan input klien yang belum disahkan.

### 5.4 Pembayaran

- Setiap pembayaran dan refund memiliki baris sendiri, waktu server WIB, metode tunai/transfer, nominal positif, administrator sesi dan keterangan opsional. Pembayaran reguler dapat dicatat saat Proses atau Selesai. Riwayat pembayaran tersedia untuk dibaca dan dipertahankan.
- Neto diterima = jumlah pembayaran − jumlah refund. Untuk transaksi tidak batal, sisa tagihan = total − neto diterima (tidak negatif). Status belum bayar jika neto 0 dan tagihan positif; sebagian jika 0 < neto < total; lunas jika neto = total (termasuk total 0). Pembayaran baru tidak melebihi sisa tagihan.
- Pada pembayaran tunai, kas masuk sebesar nominal yang dialokasikan ke tagihan. Uang diterima minimal sebesar nominal tersebut. Server mencatat kembalian sebagai selisih keduanya. Untuk transfer, administrator mengonfirmasi dana yang diterima. Uang diterima tunai kosong dan kembalian Rp0.
- DP transaksi proses merupakan kas masuk saat diterima, bukan omzet servis selesai.
- Pembayaran, pembatalan, dan refund memakai kunci idempotensi persisten yang terikat administrator dan operasi. Payment Engine Phase 08.1 menghitung status dari tagihan tersimpan dan pembayaran aktual. Riwayat refund lama tetap dapat dibaca. Pembayaran baru pada transaksi yang sudah memiliki refund menunggu integrasi Phase 08.3.

### 5.5 Pembatalan dan refund

- Hanya transaksi proses yang dapat dibatalkan; alasan dan waktu wajib. Jangan hapus transaksi, item atau pembayaran.
- Kembalikan hanya sparepart yang telah dialokasikan dan dapat dikembalikan secara fisik. Item belum keluar tidak menghasilkan mutasi pengembalian. Item terpakai/tidak layak tetap menjadi biaya/kerugian pembatalan sesuai kebijakan.
- Simpan refund_disepakati dan pembayaran refund aktual. Refund kumulatif tidak melebihi nilai kesepakatan atau dana bersih yang tersedia. Sisa kewajiban refund = refund_disepakati − refund yang sudah dibayar; tidak diperlakukan sebagai piutang pelanggan.
- Transaksi batal tidak menerima pembayaran reguler baru. Refund tersisa dapat diproses setelah batal berdasarkan kesepakatan. Status pembayaran transaksi batal harus ditafsirkan bersama status batal dan ringkasan refund, bukan sisa tagihan biasa.
- Dana ditahan hanya sesuai kesepakatan pelanggan: total pembayaran sebelum pembatalan dikurangi refund_disepakati. Diakui terpisah sebagai pendapatan pembatalan pada tanggal batal. HPP barang tidak kembali diakui sebagai biaya pembatalan pada tanggal batal; refund aktual hanya memengaruhi kas.

### 5.6 Jadwal servis dan WhatsApp

- Hanya servis selesai yang dapat menghasilkan jadwal servis berikutnya, berdasarkan interval bulan yang dipilih; tidak wajib untuk semua servis. Retail tidak membuat jadwal.
- Maksimal satu jadwal aktif per kendaraan. Jadwal baru menggantikan jadwal lama. Servis baru tanpa interval mempertahankan jadwal lama. Transfer pemilik menonaktifkan jadwal lama; jadwal baru hanya dibuat dari servis selesai berikutnya.
- Target tanggal berbasis tanggal selesai + interval bulan; jika hari tidak tersedia pada bulan tujuan, gunakan hari terakhir bulan tersebut. Gunakan waktu Asia/Jakarta (WIB) secara konsisten.
- Daftar pengingat: jadwal aktif H-7 sampai overdue, termasuk hari H. Pesan dikirim tidak otomatis menutup jadwal.
- Nomor WA dinormalisasi ke format internasional yang diterima wa.me; pesan di-URL-encode. Contoh pesan: Halo [nama], kami dari Total Motor Service 2 mengingatkan jadwal servis kendaraan [merek] [model] dengan nomor polisi [nopol] pada [tanggal]. Terima kasih.
- Admin preview pesan → buka wa.me → kirim manual di WhatsApp → kembali → konfirmasi. Simpan nomor tujuan, pesan, tanggal konfirmasi dan admin. Membuka tautan saja tidak mencatat pesan terkirim. Tidak ada status terkirim/dibaca otomatis dari WhatsApp.
- Jangan mengirim pengingat kepada pemilik lama secara otomatis setelah perubahan kepemilikan. Jadwal lama dinonaktifkan saat transfer pemilik dalam transaksi database yang sama.

### 5.7 Pengeluaran dan laporan

Pengeluaran operasional dicatat terpisah; tidak memasukkan pembelian stok dan refund lagi agar tidak double count. Pembelian stok diasumsikan dibayar langsung (baseline disetujui pengguna, belum diverifikasi sebagai praktik aktual bengkel); stok awal bukan kas keluar. tidak ada utang pemasok. Pengeluaran dapat ditambah/edit, tanpa fitur hapus dalam cakupan sekarang.

| Laporan | Basis perhitungan |
|---|---|
| Transaksi | Nomor nota, tanggal, jenis, status, total, pembayaran; filter periode/status. |
| Persediaan | Mutasi masuk/keluar/pengembalian dalam periode; saldo/nilai stok pada akhir periode berdasarkan histori batch, bukan saldo terkini semata. |
| Pendapatan/omzet | Total setelah diskon transaksi selesai menurut tanggal selesai. |
| HPP | Biaya FIFO item sparepart pada transaksi selesai, neto pengembalian yang sah. |
| Laba kotor sederhana | Omzet − HPP FIFO. Tidak ada HPP jasa terpisah. |
| Laba bersih sederhana | Laba kotor − biaya operasional − HPP mutasi keluar manual nonpenjualan − HPP barang pembatalan yang tidak kembali + dana pembatalan ditahan sesuai kesepakatan. Jangan hitung biaya dua kali. Bukan laporan akuntansi formal. |
| Kas masuk | Penerimaan pembayaran aktual menurut tanggal pembayaran. |
| Kas keluar | Pembelian stok dibayar, pengeluaran operasional dan refund aktual menurut tanggal masing-masing. |
| Arus kas bersih | Kas masuk − kas keluar; bukan laba dan bukan saldo rekening tanpa saldo awal. |
| Piutang | Sisa tagihan transaksi selesai belum lunas pada tanggal cutoff; transaksi proses dapat ditampilkan terpisah sebagai sisa tagihan pekerjaan. |

Untuk laporan historis, jangan gunakan status/saldo terkini saja jika menghitung posisi pada tanggal lampau. Bedakan tanggal transaksi, tanggal selesai, tanggal mutasi, tanggal bayar, tanggal refund, tanggal pengeluaran. Tidak ada tutup buku; edit pengeluaran memperbarui laporan periode terkait. Laporan historis memakai kejadian hingga cutoff berdasarkan WIB.

## 6. Rancangan data — 15 tabel

Baseline mengikuti DBML ERD Gambar 4.14 yang disusun dalam diskusi. 15 tabel, 122 atribut (baseline 120 + 2), 22 relasi FK; jumlah masih harus diverifikasi melalui migrasi. Nama kolom dan relasi dipertahankan; belum divalidasi melalui parser DBML/MySQL. PK integer auto-increment pada seluruh tabel; FK nullable sesuai kondisi bisnis. Tidak ada tabel khusus laporan, pengaturan, pemasok atau akun pelanggan.

| Tabel | Kolom (sesuai baseline) |
|---|---|
| users | id_user, nama, username, password, is_active |
| pelanggan | id_pelanggan, nama_pelanggan, no_whatsapp, alamat, is_active |
| kendaraan | id_kendaraan, id_pelanggan, no_polisi, merek, model, tahun, is_active |
| sparepart | id_sparepart, kode_sparepart, nama_sparepart, kategori, harga_beli, harga_jual, stok, satuan, is_active |
| jasa | id_jasa, nama_jasa, harga, is_active |
| persediaan | id_persediaan, id_sparepart, id_user, id_detail, jenis, jumlah, harga_beli, tanggal, keterangan, sumber_mutasi, metode_pembayaran |
| transaksi | id_transaksi, id_user, id_pelanggan, id_kendaraan, no_nota, jenis, tanggal, tanggal_selesai, nama_pelanggan, no_polisi, subtotal, tipe_diskon, nilai_diskon, diskon, total, status_transaksi, status_pembayaran, alasan_batal, tanggal_batal, refund_disepakati |
| transaksi_detail | id_detail, id_transaksi, id_sparepart, id_jasa, tipe, nama_item, qty, harga, subtotal, total_hpp |
| jadwal_servis | id_jadwal, id_transaksi, interval_bulan, tanggal_servis_berikutnya, status |
| pembayaran | id_pembayaran, id_transaksi, id_user, jenis, tanggal, metode, jumlah, uang_diterima, kembalian, keterangan |
| pengeluaran | id_pengeluaran, id_user, tanggal, kategori, nama_pengeluaran, jumlah, metode, keterangan |
| riwayat_pengingat | id_pengingat, id_jadwal, id_user, no_whatsapp, pesan, tanggal_kirim, keterangan |
| riwayat_harga | id_riwayat, id_sparepart, id_user, jenis, harga_lama, harga_baru, tanggal, keterangan |
| batch_stok | id_batch, id_persediaan, tanggal_masuk, jumlah_awal, jumlah_sisa, harga_modal |
| alokasi_stok | id_alokasi, id_batch, id_persediaan, id_alokasi_asal, jumlah, harga_modal, subtotal_hpp |

### 6.1 Tipe dan constraints baseline

- Tambahan disetujui: persediaan.sumber_mutasi ENUM(stok_awal,pembelian,transaksi,pengeluaran_manual,pengembalian) NOT NULL; persediaan.metode_pembayaran ENUM(tunai,transfer) nullable. Metode wajib hanya untuk pembelian. Pemetaan jenis: masuk untuk stok_awal/pembelian, keluar untuk transaksi/pengeluaran_manual, pengembalian untuk pengembalian. Stok awal tidak dihitung sebagai kas keluar. Penamaan nilai enum adalah keputusan teknis implementasi.

- INT untuk PK/FK/qty/interval/stok; DECIMAL(15,2) untuk uang; BOOLEAN is_active default true; DATETIME untuk waktu; DATE tanggal jadwal; YEAR tahun kendaraan; TEXT alamat/pesan/keterangan/alasan.
- VARCHAR(100): nama, nama_pelanggan, nama_sparepart, nama_jasa, nama_item, nama_pengeluaran. VARCHAR(50): username, merek, model, kode_sparepart, kategori. VARCHAR(20): no_whatsapp, satuan. VARCHAR(15): no_polisi. VARCHAR(30): no_nota. VARCHAR(255): password.
- ENUM mutasi: masuk, keluar, pengembalian; transaksi: servis, retail; status transaksi: proses, selesai, batal; pembayaran: belum_bayar, sebagian, lunas; diskon: nominal, persen; item: sparepart, jasa; jadwal: aktif, selesai, digantikan, nonaktif; jenis pembayaran: pembayaran, refund; metode: tunai, transfer; harga: beli, jual.
- UNIQUE username, kode_sparepart, no_polisi, no_nota, jadwal_servis.id_transaksi, batch_stok.id_persediaan.
- Nullable FK: transaksi.id_pelanggan/id_kendaraan, transaksi_detail.id_sparepart/id_jasa, persediaan.id_detail, alokasi_stok.id_alokasi_asal. Nullable data lain sesuai DBML (alamat, tahun, kategori sparepart, harga_beli mutasi, tanggal_selesai/batal, snapshot pelanggan/nopol bila tidak ada, tipe_diskon, alasan/keterangan, uang_diterima dan nilai opsional). Default stok 0, nilai_diskon/diskon/refund_disepakati/kembalian/total_hpp 0; status transaksi proses, pembayaran belum_bayar, jadwal aktif. NOT NULL mengikuti baseline DBML dan validasi bisnis.

### 6.2 Relasi FK (22)

| Child FK | Parent PK | Kardinalitas |
|---|---|---|
| kendaraan.id_pelanggan | pelanggan.id_pelanggan | N:1 |
| transaksi.id_user | users.id_user | N:1 |
| transaksi.id_pelanggan | pelanggan.id_pelanggan | N:1 opsional |
| transaksi.id_kendaraan | kendaraan.id_kendaraan | N:1 opsional |
| transaksi_detail.id_transaksi | transaksi.id_transaksi | N:1 |
| transaksi_detail.id_sparepart | sparepart.id_sparepart | N:1 opsional |
| transaksi_detail.id_jasa | jasa.id_jasa | N:1 opsional |
| persediaan.id_sparepart | sparepart.id_sparepart | N:1 |
| persediaan.id_user | users.id_user | N:1 |
| persediaan.id_detail | transaksi_detail.id_detail | N:1 opsional |
| jadwal_servis.id_transaksi | transaksi.id_transaksi | 0..1:1 |
| pembayaran.id_transaksi | transaksi.id_transaksi | N:1 |
| pembayaran.id_user | users.id_user | N:1 |
| pengeluaran.id_user | users.id_user | N:1 |
| riwayat_pengingat.id_jadwal | jadwal_servis.id_jadwal | N:1 |
| riwayat_pengingat.id_user | users.id_user | N:1 |
| riwayat_harga.id_sparepart | sparepart.id_sparepart | N:1 |
| riwayat_harga.id_user | users.id_user | N:1 |
| batch_stok.id_persediaan | persediaan.id_persediaan | 0..1:1 (stok masuk) |
| alokasi_stok.id_batch | batch_stok.id_batch | N:1 |
| alokasi_stok.id_persediaan | persediaan.id_persediaan | N:1 |
| alokasi_stok.id_alokasi_asal | alokasi_stok.id_alokasi | N:1 opsional (pengembalian) |

### 6.3 Invariant dan rencana database

- MySQL InnoDB; FK RESTRICT untuk data historis; indeks FK dan filter tanggal/status sesuai query yang diuji. Jangan cascade delete riwayat transaksi.
- Detail item tepat satu FK sesuai tipe. Qty positif, harga >= 0, jumlah_sisa antara 0 dan jumlah_awal, stok >= 0; validasi aplikasi dan CHECK jika versi MySQL mendukung.
- Batch hanya untuk mutasi masuk. Alokasi untuk mutasi keluar/pengembalian; jumlah alokasi cocok dengan qty mutasi dan SKU yang sama; alokasi asal wajib pada pengembalian, tidak boleh menunjuk pengembalian lain. Alokasi neto item tidak melebihi qty transaksi.
- total_hpp detail = jumlah HPP alokasi keluar dikurangi HPP pengembalian; satu item dapat memakai beberapa batch. Untuk jasa, total_hpp 0 pada skema saat ini.
- Satu jadwal aktif per kendaraan dijamin dengan transaksi/penguncian kendaraan; UNIQUE transaksi saja tidak cukup. Nomor nota unik dan aman terhadap request bersamaan.
- Kunci baris transaksi saat pembayaran/refund/penyelesaian; cegah request ganda dengan strategi idempotensi yang diuji. Perubahan status, pembayaran, stok dan jadwal terkait tidak boleh meninggalkan data parsial.
- Untuk operasi Transaction Engine, simpan sidik permintaan dan referensi hasil pada satu tabel teknis `idempotency_keys` dalam transaksi database yang sama dengan perubahan bisnis. Kunci terikat operasi dan administrator, berlaku lintas sesi, dan dipertahankan selama transaksi terkait disimpan. Permintaan dengan kunci yang sama dan isi berbeda ditolak. Baseline tetap memuat 15 tabel bisnis.
- Validasi skema dan simulasi sebelum mengunci migrasi SQL. Jika invariant tidak dapat dijamin dengan baseline, ajukan perubahan secara eksplisit sebelum coding modul terkait.

## 7. Kebutuhan nonfungsional

| ID | Kategori | Kriteria |
|---|---|---|
| KNF-01 | Usability | Bahasa Indonesia, pola UI konsisten, form jelas, pesan kesalahan berguna, desktop/mobile. |
| KNF-02 | Security | password_hash/password_verify, sesi server-side, regenerasi session ID, pemeriksaan auth tiap route, CSRF pada mutasi, prepared statements, output escaping, HTTPS produksi, cookie Secure/HttpOnly/SameSite sesuai deployment. |
| KNF-03 | Performance | Pencarian/pagination, query terindeks, loading state; ukur respons pada lingkungan target sebelum menetapkan SLA angka. |
| KNF-04 | Compatibility | Browser modern dan ukuran referensi design.md; uji dialog cetak dan printer 58 mm aktual. |
| KNF-05 | Reliability | Transaksi database, rollback, penanganan error, backup/restore yang diuji. |
| KNF-06 | Maintainability | PHP modular, pemisahan logika bisnis, akses data dan UI, dokumentasi modul, konfigurasi lingkungan terpisah. |
| KNF-07 | Integrity | Constraint, validasi server, locking, rekonsiliasi stok/batch/HPP/pembayaran, tidak menghapus histori. |

Privasi: minimalkan akses nomor WA/data pelanggan, jangan menampilkan rahasia pada log, jangan menyimpan password/session token di localStorage, gunakan data dummy di Figma dan pengujian. Retensi backup dan kebijakan akses data produksi ditentukan sebelum deployment.

## 8. Arsitektur teknis usulan

- Frontend: HTML, Tailwind CSS, JavaScript; responsive; tema dan sidebar preference di browser.
- Backend: PHP Native; PDO prepared statements; MySQL. Tidak ada kebutuhan aplikasi mobile native.
- Struktur modular yang diusulkan (nama folder dapat disesuaikan setelah setup):

```text
project/
  docs/              # PRD.md, DESIGN.md
  public/             # entry point, assets publik
  app/
    Controllers/
    Services/         # aturan bisnis, FIFO, transaksi, pembayaran
    Repositories/     # query PDO
    Views/
    Middleware/       # auth dan CSRF
  config/             # konfigurasi nonpublik
  database/           # schema, migrations, seed dummy
  tests/              # unit/integration/black-box
  storage/            # log/backup nonpublik
```

Konfigurasi database dan rahasia di luar document root; jangan commit kredensial. Versi PHP/MySQL/Tailwind dan deployment belum ditetapkan; verifikasi lingkungan saat setup. Tidak perlu menentukan API framework atau menambah layanan eksternal sebelum dibutuhkan.

## 9. Urutan implementasi (satu modul sampai lulus)

1. Pra-coding: review PRD/ERD, selesaikan keputusan terbuka prioritas, uji skema MySQL dan skenario data; gunakan mockup yang tersedia; tahap prototype dan final review desain dilewati sesuai keputusan pengguna.
2. Fondasi proyek: environment, migrasi, koneksi PDO, layout reusable, autentikasi/sesi.
3. Master data: pelanggan, kendaraan, sparepart, jasa; uji CRUD/disable/histori.
4. Persediaan dan harga: batch, FIFO, mutasi manual, pengembalian dasar, riwayat harga; uji saldo dan concurrency.
5. Transaksi POS: servis/retail, diskon, snapshot, proses/selesai, alokasi penggunaan, nota dasar.
6. Pembayaran dan pembatalan: DP, pelunasan, refund, pengembalian batch, preview nota lengkap.
7. Riwayat dan jadwal servis, lalu pengingat WhatsApp manual.
8. Pengeluaran dan laporan keuangan/persediaan/transaksi.
9. Dashboard final dengan agregasi modul yang telah diuji; shell dashboard dapat dibuat lebih awal tanpa angka fiktif produksi.
10. Uji end-to-end, keamanan, responsive, cetak, backup/restore, deployment dan dokumentasi KP.

Untuk setiap modul: definisikan scope dan acceptance → implementasi → uji positif/negatif dan regresi → perbaiki → review pengguna → kunci sebelum modul berikutnya. Jangan lompat fitur atau merombak modul stabil tanpa change request. Starter Phase 01 tidak berarti modul bisnis sudah selesai.

## 10. Skenario uji penerimaan sebelum release

Semua berikut adalah rencana uji, belum hasil pengujian. Gunakan data dummy, jalankan skenario dengan data awal bersih atau fixture terisolasi.

| ID | Skenario | Hasil yang diharapkan |
|---|---|---|
| U01 | Login valid/invalid dan akses setelah logout | Akses hanya untuk sesi valid. |
| U02 | Pelanggan dua kendaraan, pindah kepemilikan | Pemilik kini berubah, snapshot transaksi lama tetap. |
| U03 | Master yang memiliki histori dihapus | Ditolak hard delete; nonaktifkan jika sesuai. |
| U04 | Servis jasa saja | Tidak ada mutasi sparepart, HPP sparepart 0. |
| U05 | Retail tanpa kendaraan | Valid untuk suku cadang. Retail anonim dapat menerima DP saat Proses dan mensyaratkan pelunasan aktual atau total Rp0 dengan konfirmasi saat barang diserahkan. |
| U06 | Banyak item, diskon nominal/persen | Subtotal, diskon, total konsisten; diskon berlebih ditolak. |
| U07 | FIFO 2 unit @50k + 5 @60k, jual 3 @80k | HPP 160k, laba kotor 80k, sisa 4 unit. |
| U08 | Harga baru setelah transaksi lama | Nota lama dan HPP historis tidak berubah. |
| U09 | Stok keluar manual dan stok kurang | FIFO tercatat; jumlah melebihi stok ditolak. |
| U10 | Proses belum menggunakan barang, catat sebagian, selesai | Hanya qty aktual/tersisa teralokasi, tidak double deduction. |
| U11 | Dua request mengalokasikan stok terakhir | Tidak oversell; satu request ditolak/diulang aman. |
| U12 | DP 500k + 300k + 700k dari tagihan 1,5 juta | Sisa 1 juta → 700k → 0; status sebagian → lunas. |
| U13 | Servis selesai tetapi belum lunas | Status selesai dan sebagian/belum bayar; masuk piutang. |
| U14 | Tunai 200k untuk tagihan 150k | Pembayaran 150k, kembalian 50k, bukan omzet/kas neto 200k. |
| U15 | Batal sebelum barang keluar | Tidak menambah stok yang tidak pernah keluar. |
| U16 | Batal setelah barang keluar, kembali sebagian | Qty layak kembali ke batch asal; sisanya tidak ditambah. |
| U17 | Refund parsial dan percobaan refund berlebih | Riwayat tersimpan, kewajiban tersisa benar, nilai berlebih ditolak. |
| U18 | Batalkan transaksi selesai | Ditolak tanpa perubahan data. |
| U19 | Servis selesai dengan jadwal baru | Satu jadwal aktif, jadwal lama ditangani sesuai aturan. |
| U20 | H-8, H-7, H, H+2 | H-8 tidak masuk; tiga kondisi lainnya masuk jika aktif. |
| U21 | Buka wa.me tanpa konfirmasi | Tidak tercatat sebagai terkirim. |
| U22 | Konfirmasi pengiriman manual | Log tersimpan; jadwal tetap aktif. |
| U23 | Pembelian stok, pengeluaran, pembayaran, refund | Kas keluar tidak double count; omzet berbeda dari kas. |
| U24 | Laporan tanggal historis | Saldo/HPP/piutang sesuai transaksi dan mutasi sampai cutoff. |
| U25 | Stok 0, 1, 5, 6 | Habis, menipis, menipis, tersedia. |
| U26 | Kegagalan DB saat simpan transaksi | Rollback seluruh perubahan terkait. |
| U27 | Form CSRF, SQL injection, XSS, akses langsung tanpa login | Ditolak/ditangani aman; data tidak berubah tak sah. |
| U28 | Desktop/mobile light/dark dan compact tables | Navigasi/form/status terbaca dan dapat digunakan. |
| U29 | Preview dan cetak 58 mm | Item, status, total dan sisa tagihan terbaca, tanpa HPP. |
| U30 | Backup dan restore data uji | Data dan relasi pulih konsisten. |

## 11. Register keputusan v1.3

Persetujuan pengguna: 9 Desember 2026, setelah usulan finalisasi D01–D08 dan tambahan atribut persediaan.

| ID | Ketetapan | Status |
|---|---|---|
| D01 | Alokasi aktual, tanpa reservasi; edit item sebelum pembayaran/alokasi; alokasi sisa saat selesai. | Disetujui |
| D02 | Refund sesuai kesepakatan, dapat bertahap; dana ditahan dan HPP tidak kembali terpisah. | Disetujui |
| D03 | Retail kredit wajib pelanggan; selesai saat serah barang. | Disetujui |
| D04 | Servis tanpa interval mempertahankan jadwal lama. | Disetujui |
| D05 | Transfer pemilik menonaktifkan jadwal lama; snapshot transaksi tetap. | Disetujui |
| D06 | Bulan kalender clamp, WIB, half-up rupiah, cutoff historis. | Disetujui |
| D07 | Pembelian langsung dibayar; stok awal bukan kas keluar; dua atribut persediaan tambahan. | Disetujui |
| D08 | Laba sederhana, biaya operasional/nonpenjualan/pembatalan terpisah, tanpa tutup buku. | Disetujui |
| D09 | Validasi migrasi, constraints, locking, histori pada database target. | Belum diuji — Phase 02 dan modul terkait |
| D10 | Alamat lengkap, WhatsApp resmi, identitas nota dan praktik aktual bengkel. | Phase 14.3 menyetujui nama Total Motor Service 2 pada nota. Alamat dan WhatsApp resmi menunggu konfirmasi. Praktik aktual diperiksa melalui UAT. |
| D11 | Satu tabel teknis untuk idempotensi persisten. | Disetujui — Phase 07.1 |
| D12 | Koreksi dengan alokasi tambahan atau pengembalian ke batch asal dan histori utuh. | Disetujui — Phase 07.1 |
| D13 | Snapshot harga dikunci saat detail item pertama kali berhasil disimpan. | Disetujui — Phase 07.1 |
| D14 | Retail anonim Rp0 boleh diserahkan setelah konfirmasi eksplisit tanpa pembayaran dan kas masuk. | Disetujui — Phase 08.1 |
| D15 | Administrator memilih alokasi asal pengembalian lintas batch sesuai barang aktual. | Disetujui — integrasi Phase 08.3 |
| D16 | Koreksi tagihan setelah pembayaran hanya lewat operasi khusus saat Proses. Koreksi yang menyebabkan lebih bayar menunggu mekanisme pendukung. | Disetujui — integrasi Phase 08.3 |
| D17 | Retur seluruh barang mempertahankan detail historis. Representasi qty historis nol harus memenuhi CHECK dan mekanisme koreksi yang sah. | Disetujui — integrasi Phase 08.3 |
| D18 | Pembatalan dan refund, termasuk refund bertahap, mengikuti §5.5. | Disetujui — integrasi Phase 08.3 |
| D19 | Pembayaran, pembatalan dan refund memakai idempotensi persisten. | Disetujui — pembayaran Phase 08.1, pembatalan dan refund Phase 08.3 |

## 12. Definition of Done dan pengendalian perubahan

- [ ] Keputusan terbuka yang memengaruhi modul disetujui; PRD, ERD dan design.md sinkron.
- [ ] Schema dan migration berhasil pada MySQL target; constraints dan transaksi diuji.
- [ ] Kebutuhan fungsional modul lulus uji positif/negatif dan regresi; hasil dicatat, bukan diasumsikan.
- [ ] Tidak ada stok negatif, pengurangan ganda, refund berlebih atau perubahan histori tak sah.
- [ ] UI sesuai desain yang disetujui, responsive, light/dark dan kondisi error/empty/loading.
- [ ] Keamanan, backup/restore dan cetak 58 mm diuji pada lingkungan yang relevan.
- [ ] Dokumentasi KP membedakan rancangan, implementasi dan hasil pengujian aktual.

Setiap perubahan aturan bisnis atau scope: catat alasan, dampak ERD/DBML, UI, pengujian dan bagian laporan KP; minta persetujuan sebelum memperbarui baseline. Setelah baseline data dikunci, lakukan revisi laporan terdampak sekaligus (termasuk teori FIFO dan kebutuhan fungsional), bukan berulang per ide baru.
