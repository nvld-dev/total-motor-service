# Panduan UAT Total Motor Service 2

Administrator menjalankan skenario pada lingkungan uji penerimaan dengan akun dan data dummy. Pemilik bengkel memeriksa hasil terhadap pekerjaan harian dan mencatat keputusan setelah pengujian. Gunakan waktu WIB dan samarkan data pelanggan pada bukti yang dibagikan. Lingkungan sementara dapat dijalankan dengan `start-uat.ps1` dari toolkit. [Cara pemulihan toolkit](TESTING.md#menjalankan-uji-dengan-skema-sementara)

| Isian pelaksanaan | Diisi penguji |
|---|---|
| Nama dan peran penguji | |
| Tanggal dan jam WIB | |
| Lingkungan dan checkpoint | |
| Perangkat, sistem operasi, browser dan versi | |

Siapkan dua pelanggan dummy, satu kendaraan, satu jasa, satu SKU aktif dan nota terpisah untuk servis, retail dan pembatalan. Contoh angka untuk pencocokan adalah tarif jasa Rp100.000, harga jual SKU Rp50.000, modal Rp30.000 dan penerimaan lima unit. Untuk pengingat, siapkan jadwal dummy dari servis selesai yang jatuh tempo dalam tujuh hari ke depan atau sudah lewat.

## Skenario operasional

| ID | Modul | Prasyarat | Langkah pengujian | Hasil yang diharapkan | Hasil aktual | Lulus/Gagal | Catatan pengguna | Persetujuan bila diperlukan |
|---|---|---|---|---|---|---|---|---|
| UAT-01 | Login dan logout | Akun administrator uji aktif | Buka Dashboard tanpa sesi. Coba login dengan kata sandi keliru, lalu dengan kata sandi benar. Keluar dan buka kembali Dashboard. | Tamu diarahkan ke login. Kredensial keliru ditolak. Login benar membuka Dashboard. Setelah logout rute internal kembali meminta login. | | | | |
| UAT-02 | Dashboard | Login aktif dan ada data pada periode yang diketahui | Pilih Hari Ini, Minggu Ini, Bulan Ini dan rentang kustom yang mencakup nota uji. Buka tautan Akses Cepat dan kembali ke Dashboard. | Keenam KPI, grafik dan aktivitas sesuai periode atau cakupan terkini seperti labelnya. Maksimal lima nota terbaru dan daftar ringkas muncul sesuai sumber. Periode tanpa transaksi selesai tetap menampilkan cincin dan angka 0. | | | | |
| UAT-03 | Pelanggan dan kendaraan | Dua identitas dummy tersedia | Tambah dan cari pelanggan. Tambah kendaraan di bawah pelanggan pertama, coba nomor polisi duplikat, lalu ubah satu data kendaraan. | Pelanggan dan kendaraan ditemukan, pemilik tampil sesuai, nomor polisi tampil terformat, dan duplikat ditolak. | | | | |
| UAT-04 | Stok masuk | SKU aktif, stok dan harga jual awal dicatat | Catat penerimaan lima unit dengan modal Rp30.000. Buka Ringkasan Stok, Mutasi dan Batch FIFO. | Saldo naik lima unit, mutasi masuk dan batch terbentuk. Modal terbaru tercatat dan harga jual tetap sama. | | | | |
| UAT-05 | POS Servis | Pelanggan, kendaraan, jasa dan SKU aktif | Buka Servis Baru, pilih pelanggan dan kendaraan, tambahkan satu jasa dan satu unit SKU, lalu simpan Proses tanpa diskon. | Nota Proses bernilai Rp150.000 dengan item dan identitas snapshot. Stok berkurang ketika alokasi dicatat. | | | | |
| UAT-06 | Uang muka | Nota Proses UAT-05 tersimpan | Catat DP tunai Rp50.000 dengan uang diterima Rp60.000. Periksa detail dan kas masuk hari itu. | Kembalian Rp10.000, status Sebagian dan saldo Rp100.000. Ledger dan kas masuk bertambah Rp50.000. Omzet servis diakui pada tanggal selesai. | | | | |
| UAT-07 | Penyelesaian servis | Nota UAT-05 Proses dengan DP dan stok cukup | Catat pemakaian SKU, lalu pilih Selesaikan dan konfirmasi. Buka detail dan Riwayat Servis. | Nota Selesai dengan sisa tagihan Rp100.000. SKU berkurang satu unit dari batch FIFO, HPP tercatat dan penyelesaian mempertahankan alokasi tadi. Nota muncul di Riwayat Servis. | | | | |
| UAT-08 | Pelunasan | Nota UAT-07 dengan saldo Rp100.000 | Catat pelunasan Rp100.000 dengan metode sesuai simulasi. Muat ulang detail. | Dua entri pembayaran tersedia, total diterima Rp150.000, sisa Rp0 dan status Lunas. Aksi pembayaran tambahan tidak tersedia. | | | | |
| UAT-09 | Nota 58 mm | Nota UAT-08 dan dialog cetak tersedia | Buka preview, cocokkan nomor nota, item, nominal dan status. Buka dialog cetak. Gunakan checklist printer untuk cetakan fisik. | Preview terbaca dan sesuai detail. HPP dan laba tetap internal. | | | | |
| UAT-10 | POS Retail | SKU aktif dan stok cukup | Buat nota anonim satu unit, simpan Proses, bayar lunas Rp50.000, lalu konfirmasi penyerahan. | Nota Retail berstatus Selesai dan Lunas, tanpa kendaraan. Satu unit teralokasi dari batch FIFO saat penyerahan. | | | | |
| UAT-11 | Pembatalan dan refund | Nota Proses terpisah dengan DP Rp50.000 | Batalkan dengan alasan uji dan refund disepakati Rp30.000. Pilih retur sesuai jumlah teralokasi yang benar-benar dapat dikembalikan. Catat refund Rp30.000. | Nota Batal dan histori DP tetap terbaca. Refund aktual menutup kewajiban Rp30.000, kas keluar bertambah Rp30.000 dan dana ditahan Rp20.000 terlihat pada laporan pembatalan. | | | | |
| UAT-12 | Jadwal servis | Nota servis Proses terpisah dengan kendaraan dan pemilik aktif | Saat menyelesaikan servis, isi interval satu bulan. Buka Riwayat Servis dan periksa target. | Target dihitung dari tanggal selesai WIB dan mengikuti hari terakhir bulan tujuan bila perlu. Jadwal aktif lama kendaraan digantikan jika ada. | | | | |
| UAT-13 | Preview WhatsApp | Jadwal dummy eligible dan tujuan uji disetujui | Filter daftar Pengingat, buka preview, periksa nama, kendaraan, nomor dan tanggal. Tutup preview dan periksa riwayat. | Ringkasan global tetap berlaku saat filter aktif. Preview menampilkan penerima dan pesan yang tepat. Membuka atau menutup preview saja tidak mencatat kiriman. | | | | |
| UAT-14 | Konfirmasi pengingat | UAT-13 selesai, nomor milik penguji atau berizin eksplisit | Buka Click to Chat dan periksa tujuan serta isi di WhatsApp. Jika pesan uji benar-benar dikirim, kembali dan konfirmasi. Jika batal, tutup tanpa konfirmasi. | Konfirmasi setelah tindakan nyata menghasilkan histori berisi waktu, administrator, tujuan dan snapshot pesan. Jadwal tetap aktif. | | | | |
| UAT-15 | Pengeluaran | Akun aktif dan kategori uji tersedia | Catat biaya listrik Rp25.000, cari, edit keterangan, lalu buka detail dan laporan periode yang sama. | Satu catatan Rp25.000 muncul pada kategori yang benar serta ikut menghitung pengeluaran operasional dan kas keluar. | | | | |
| UAT-16 | Laporan keuangan | Periode mencakup nota, pembayaran, refund, pembelian dan pengeluaran uji | Buka ringkasan, transaksi, persediaan, pendapatan, pengeluaran, arus kas, piutang dan keuntungan. Cocokkan dengan nota dan ledger. Coba rentang terbalik. | Omzet mengikuti transaksi Selesai, kas mengikuti penerimaan/pengeluaran aktual, dan HPP mengikuti FIFO. Refund, biaya, piutang dan posisi stok cocok dengan sumber. Rentang terbalik mendapat validasi. | | | | |
| UAT-17 | Mobile | Ponsel Android, akun dan data dummy | Masuk, buka tutup Menu, ubah tema, filter daftar, buka modal, coba satu alur POS dan periksa tombol simpan saat keyboard muncul. Ulangi dengan orientasi lain. | Navigasi, input, modal dan aksi sentuh dapat dipakai. Nominal terbaca utuh. Konten bisa digulir dan tombol penting tetap dapat dijangkau. | | | | |
| UAT-18 | Master jasa dan suku cadang | Lingkungan UAT kosong | Sebelum UAT-04, tambahkan jasa bertarif Rp100.000 dan SKU dengan harga jual Rp50.000. Cari lagi keduanya dan periksa kolom tarif, harga dan status. | Jasa dan SKU aktif dapat dipilih pada POS. Kuantitas stok SKU mengikuti mutasi melalui Persediaan. | | | | |

## Checklist perangkat fisik

Isi model, OS, versi browser atau driver, hasil aktual dan status. Jalankan dengan data dummy pada lingkungan yang disetujui.

| ID | Perangkat atau akses | Langkah dan kriteria lulus | Perangkat/versi | Hasil aktual | Lulus/Gagal | Catatan |
|---|---|---|---|---|---|---|
| FIS-01 | Printer thermal 58 mm | Pilih kertas 58 mm, skala 100% atau setelan yang disetujui, dan matikan header/footer browser. Cetak nota normal dan nota batal dengan item panjang. Cek tepi, potongan, kontras, nomor nota dan nominal total, saldo serta refund. | | | | |
| FIS-02 | Scanner USB HID | Fokuskan kolom kode POS. Pindai kode SKU aktif dan kode yang tidak dikenal. Cek hasil, fokus dan bahwa satu pemindaian tidak membuat penambahan ganda. Ulangi pada POS Servis dan Retail. | | | | |
| FIS-03 | Android | Uji login, Dashboard, transaksi dan pengingat pada Chrome Android. Putar ponsel, ubah tema, buka keyboard lalu periksa tombol aksi, modal dan gulir. | | | | |
| FIS-04 | Sentuh | Gunakan jari untuk membuka drawer, dropdown, pagination dan modal. Cek tap di luar, tombol kembali, pemulihan fokus serta pencegahan klik ganda saat respons diproses. | | | | |
| FIS-05 | WhatsApp Click to Chat | Jalankan UAT-13 dan UAT-14. Periksa perpindahan ke WhatsApp, penerima dan pesan. Pengiriman nyata dilakukan dengan sadar oleh penguji memakai nomor yang diizinkan. Konfirmasi setelah pesan benar-benar dikirim. | | | | |
| FIS-06 | Browser tambahan | Pilih Edge, Firefox atau Safari yang tersedia. Ulangi login/logout, Dashboard, POS, filter Pengingat dan preview nota. Catat versi dan selisih. | | | | |
| FIS-07 | Pembaca layar | Jika NVDA, Narrator atau TalkBack tersedia, uji label formulir, pesan salah, nama tombol, urutan Tab, dialog dan fokus setelah dialog ditutup. | | | | |

## Temuan dan keputusan

| ID skenario | Ringkasan temuan | Dampak | Langkah ulang dan bukti yang sudah disamarkan | Tindak lanjut | Hasil uji ulang |
|---|---|---|---|---|---|
| | | | | | |

| Keputusan UAT | Diisi setelah pengujian |
|---|---|
| Kesimpulan administrator | |
| Persetujuan pemilik bengkel | |
| Tanggal dan persetujuan penguji | |
| Skenario yang wajib diulang di lingkungan target | |
