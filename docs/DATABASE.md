# Baseline database

Dokumentasi Phase 01 untuk [PRD v1.1 §5–6](PRD.md). Sumber yang tersedia memuat **15 tabel, 122 atribut, dan 22 relasi FK** berdasarkan hitung ulang daftar PRD. Ini merupakan rancangan untuk MySQL 8, InnoDB dan `utf8mb4`. Validasi DBML, skema MySQL, dan migrasi termasuk D09 di Phase 02.

## Kamus tabel

Setiap tabel memakai PK integer auto-increment. Nama kolom mengikuti PRD.

| Tabel | PK | Atribut lainnya |
|---|---|---|
| `users` | `id_user` | `nama`, `username`, `password`, `is_active` |
| `pelanggan` | `id_pelanggan` | `nama_pelanggan`, `no_whatsapp`, `alamat`, `is_active` |
| `kendaraan` | `id_kendaraan` | `id_pelanggan`, `no_polisi`, `merek`, `model`, `tahun`, `is_active` |
| `sparepart` | `id_sparepart` | `kode_sparepart`, `nama_sparepart`, `kategori`, `harga_beli`, `harga_jual`, `stok`, `satuan`, `is_active` |
| `jasa` | `id_jasa` | `nama_jasa`, `harga`, `is_active` |
| `persediaan` | `id_persediaan` | `id_sparepart`, `id_user`, `id_detail`, `jenis`, `jumlah`, `harga_beli`, `tanggal`, `keterangan`, `sumber_mutasi`, `metode_pembayaran` |
| `transaksi` | `id_transaksi` | `id_user`, `id_pelanggan`, `id_kendaraan`, `no_nota`, `jenis`, `tanggal`, `tanggal_selesai`, `nama_pelanggan`, `no_polisi`, `subtotal`, `tipe_diskon`, `nilai_diskon`, `diskon`, `total`, `status_transaksi`, `status_pembayaran`, `alasan_batal`, `tanggal_batal`, `refund_disepakati` |
| `transaksi_detail` | `id_detail` | `id_transaksi`, `id_sparepart`, `id_jasa`, `tipe`, `nama_item`, `qty`, `harga`, `subtotal`, `total_hpp` |
| `jadwal_servis` | `id_jadwal` | `id_transaksi`, `interval_bulan`, `tanggal_servis_berikutnya`, `status` |
| `pembayaran` | `id_pembayaran` | `id_transaksi`, `id_user`, `jenis`, `tanggal`, `metode`, `jumlah`, `uang_diterima`, `kembalian`, `keterangan` |
| `pengeluaran` | `id_pengeluaran` | `id_user`, `tanggal`, `kategori`, `nama_pengeluaran`, `jumlah`, `metode`, `keterangan` |
| `riwayat_pengingat` | `id_pengingat` | `id_jadwal`, `id_user`, `no_whatsapp`, `pesan`, `tanggal_kirim`, `keterangan` |
| `riwayat_harga` | `id_riwayat` | `id_sparepart`, `id_user`, `jenis`, `harga_lama`, `harga_baru`, `tanggal`, `keterangan` |
| `batch_stok` | `id_batch` | `id_persediaan`, `tanggal_masuk`, `jumlah_awal`, `jumlah_sisa`, `harga_modal` |
| `alokasi_stok` | `id_alokasi` | `id_batch`, `id_persediaan`, `id_alokasi_asal`, `jumlah`, `harga_modal`, `subtotal_hpp` |

## Relasi

Relasi N:1 wajib kecuali ditandai opsional. `0..1` menunjukkan maksimum satu baris anak per baris induk.

| FK anak | PK induk | Ketentuan |
|---|---|---|
| `kendaraan.id_pelanggan` | `pelanggan.id_pelanggan` | Pemilik saat ini |
| `transaksi.id_user` | `users.id_user` | N:1 |
| `transaksi.id_pelanggan` | `pelanggan.id_pelanggan` | Opsional secara skema, wajib untuk servis dan retail belum lunas |
| `transaksi.id_kendaraan` | `kendaraan.id_kendaraan` | Opsional secara skema, wajib untuk servis dan kosong untuk retail |
| `transaksi_detail.id_transaksi` | `transaksi.id_transaksi` | N:1 |
| `transaksi_detail.id_sparepart` | `sparepart.id_sparepart` | Opsional, sesuai tipe item |
| `transaksi_detail.id_jasa` | `jasa.id_jasa` | Opsional, sesuai tipe item |
| `persediaan.id_sparepart` | `sparepart.id_sparepart` | N:1 |
| `persediaan.id_user` | `users.id_user` | N:1 |
| `persediaan.id_detail` | `transaksi_detail.id_detail` | Opsional |
| `jadwal_servis.id_transaksi` | `transaksi.id_transaksi` | `0..1`, servis selesai |
| `pembayaran.id_transaksi` | `transaksi.id_transaksi` | N:1 |
| `pembayaran.id_user` | `users.id_user` | N:1 |
| `pengeluaran.id_user` | `users.id_user` | N:1 |
| `riwayat_pengingat.id_jadwal` | `jadwal_servis.id_jadwal` | N:1 |
| `riwayat_pengingat.id_user` | `users.id_user` | N:1 |
| `riwayat_harga.id_sparepart` | `sparepart.id_sparepart` | N:1 |
| `riwayat_harga.id_user` | `users.id_user` | N:1 |
| `batch_stok.id_persediaan` | `persediaan.id_persediaan` | `0..1`, mutasi masuk |
| `alokasi_stok.id_batch` | `batch_stok.id_batch` | N:1 |
| `alokasi_stok.id_persediaan` | `persediaan.id_persediaan` | N:1 |
| `alokasi_stok.id_alokasi_asal` | `alokasi_stok.id_alokasi` | Opsional, wajib untuk pengembalian |

## Tipe, enum, dan batasan

| Tipe | Atribut baseline |
|---|---|
| `INT` | PK, FK, qty/jumlah stok, interval, dan saldo stok |
| `DECIMAL(15,2)` | Nilai uang, dengan pembulatan half-up ke rupiah utuh sesuai PRD. Nilai persen diskon maksimal dua desimal. |
| `BOOLEAN` | `is_active`, default `true` |
| `DATETIME`, `DATE`, `YEAR` | Waktu kejadian, tanggal jadwal, dan tahun kendaraan |
| `TEXT` | `alamat`, `pesan`, `keterangan`, `alasan_batal` |
| `VARCHAR(100)` | `nama`, `nama_pelanggan`, `nama_sparepart`, `nama_jasa`, `nama_item`, `nama_pengeluaran` |
| `VARCHAR(50)` | `username`, `merek`, `model`, `kode_sparepart`, `kategori` |
| `VARCHAR(20)` | `no_whatsapp`, `satuan` |
| `VARCHAR(15)`, `VARCHAR(30)`, `VARCHAR(255)` | `no_polisi`, `no_nota`, `password` (hash) secara berurutan |

| Kolom | Nilai enum baseline |
|---|---|
| `persediaan.jenis` | `masuk`, `keluar`, `pengembalian` |
| `persediaan.sumber_mutasi` | `stok_awal`, `pembelian`, `transaksi`, `pengeluaran_manual`, `pengembalian` |
| `persediaan.metode_pembayaran`, `pembayaran.metode`, `pengeluaran.metode` | `tunai`, `transfer` |
| `transaksi.jenis` | `servis`, `retail` |
| `transaksi.status_transaksi` | `proses`, `selesai`, `batal` |
| `transaksi.status_pembayaran` | `belum_bayar`, `sebagian`, `lunas` |
| `transaksi.tipe_diskon` | `nominal`, `persen` |
| `transaksi_detail.tipe` | `sparepart`, `jasa` |
| `jadwal_servis.status` | `aktif`, `selesai`, `digantikan`, `nonaktif` |
| `pembayaran.jenis` | `pembayaran`, `refund` |
| `riwayat_harga.jenis` | `beli`, `jual` |

- `UNIQUE` untuk `users.username`, `sparepart.kode_sparepart`, `kendaraan.no_polisi`, `transaksi.no_nota`, `jadwal_servis.id_transaksi`, dan `batch_stok.id_persediaan`. Gunakan `RESTRICT` pada FK historis dan verifikasi indeks FK serta filter tanggal/status untuk query aktual.
- Default `0` untuk `stok`, `nilai_diskon`, `diskon`, `refund_disepakati`, `kembalian`, dan `total_hpp`. Default status `proses`, `belum_bayar`, dan `aktif` sesuai domain.
- Kolom opsional yang disebutkan PRD mencakup alamat, tahun kendaraan, kategori sparepart, harga beli mutasi, tanggal selesai/batal, snapshot pelanggan/nopol bila tidak ada, tipe diskon, alasan/keterangan, dan uang diterima. Daftar lengkap `NULL`/`NOT NULL` perlu dicocokkan dengan DBML yang dirujuk PRD.
- `sumber_mutasi` wajib. `metode_pembayaran` nullable dan wajib saat pembelian. `stok_awal`/`pembelian` dipetakan ke `masuk`, `transaksi`/`pengeluaran_manual` ke `keluar`, dan `pengembalian` ke jenis yang sama. Hanya pembelian stok memengaruhi kas keluar persediaan.

## Integritas yang harus diuji

- Stok master sama dengan jumlah sisa batch. Qty positif, harga dan stok tidak negatif, sisa batch berada dalam rentang awal. Mutasi masuk menghasilkan batch; alokasi FIFO keluar/pengembalian merekonsiliasi qty mutasi, SKU, dan HPP. Pengembalian menunjuk alokasi keluar asal, pada batch asal, tanpa melebihi qty yang pernah keluar.
- Detail item memiliki tepat satu FK sesuai tipe; HPP jasa nol. Simpan snapshot nama, nopol, harga dan HPP historis. Perubahan harga atau pemilik mengikuti batasan PRD.
- Kunci baris terkait untuk alokasi, pengembalian, pembayaran, refund, penyelesaian transaksi, dan pembentukan jadwal aktif. Uji rollback, konkurensi, nomor nota unik, pencegahan pemrosesan ganda, dan maksimum satu jadwal aktif per kendaraan. Pemindahan pemilik dan penonaktifan jadwal lama bersifat atomik.
- Bedakan waktu transaksi, penyelesaian, pembatalan, mutasi, pembayaran/refund dan pengeluaran. Rekonstruksi posisi historis sampai cutoff WIB dari kejadian yang relevan.

DBML/ERD Gambar 4.14 yang dirujuk PRD belum tersedia di workspace. Cocokkan artefak sumber bila tersedia dan selesaikan detail fisik seperti nullability lengkap, collation, indeks, dan pembagian constraint MySQL/validasi aplikasi di Phase 02. Catat dan ajukan setiap kebutuhan perubahan terhadap daftar kolom, relasi, atau aturan bisnis sebelum mengunci skema.
