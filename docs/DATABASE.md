# Skema database

Audit sebelum migrasi mencocokkan daftar tabel, kolom, enum, constraint, indeks, dependensi, dan keputusan D01–D08 dengan PRD v1.1. Baseline dan skema aktual sama-sama memuat **15 tabel bisnis, 122 atribut, dan 22 foreign key**. Server target MySQL 8.0.30 memakai InnoDB dan `utf8mb4_0900_ai_ci` pada seluruh tabel. DDL menambahkan 15 primary key, 6 unique key sesuai PRD, 23 CHECK aktif, dan 35 indeks sekunder termasuk unique key. [PRD v1.1 §5–6](PRD.md) · [SQL migrasi](../database/migrations/001_baseline.sql) · [DBML](../database/schema.dbml) · [Bukti pengujian](TESTING.md)

Urutan migrasi fisik adalah `users`, `pelanggan`, `kendaraan`, `sparepart`, `jasa`, `transaksi`, `transaksi_detail`, `persediaan`, `jadwal_servis`, `pembayaran`, `pengeluaran`, `riwayat_pengingat`, `riwayat_harga`, `batch_stok`, dan `alokasi_stok`. Relasi mandiri `alokasi_stok.id_alokasi_asal` dibuat bersama tabel.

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

- `UNIQUE` berlaku untuk `users.username`, `sparepart.kode_sparepart`, `kendaraan.no_polisi`, `transaksi.no_nota`, `jadwal_servis.id_transaksi`, dan `batch_stok.id_persediaan`. Kolasi `utf8mb4_0900_ai_ci` membuat perbandingan kode, nomor polisi, dan username tidak peka kapitalisasi.
- Semua relasi menghalangi penghapusan atau perubahan PK induk yang masih direferensikan. FK yang berbagi kolom dengan CHECK memakai aksi bawaan `NO ACTION`, yang untuk InnoDB setara dengan `RESTRICT`. FK lain memakai `ON DELETE RESTRICT`. [Rujukan MySQL tentang foreign key](https://dev.mysql.com/doc/refman/8.0/en/create-table-foreign-keys.html) · [Rujukan MySQL tentang CHECK](https://dev.mysql.com/doc/refman/8.0/en/create-table-check-constraints.html)
- Default `0` untuk `stok`, `nilai_diskon`, `diskon`, `refund_disepakati`, `kembalian`, dan `total_hpp`. Default status `proses`, `belum_bayar`, dan `aktif` sesuai domain.
- Kolom nullable adalah `pelanggan.alamat`, `kendaraan.tahun`, `sparepart.kategori`, FK opsional pada tabel relasi di atas, `persediaan.harga_beli`, `persediaan.metode_pembayaran`, `transaksi.tanggal_selesai`, `transaksi.nama_pelanggan`, `transaksi.no_polisi`, `transaksi.tipe_diskon`, `transaksi.alasan_batal`, `transaksi.tanggal_batal`, `pembayaran.uang_diterima`, dan semua kolom `keterangan`. Kolom lainnya `NOT NULL`. MySQL menyimpan `BOOLEAN` sebagai `tinyint(1)`.
- `sumber_mutasi` wajib. Metode pembayaran persediaan hanya diisi saat pembelian. Mutasi masuk mewajibkan harga beli aktual dan penggunaan transaksi mewajibkan referensi ke detail. Hanya pembelian stok memengaruhi kas keluar persediaan.
- Indeks mendukung penelusuran FK, riwayat kendaraan, status dan tanggal transaksi, mutasi per SKU dan tanggal, pembayaran, status dan jatuh tempo jadwal, serta urutan batch. Penilaian rencana query dengan volume produksi mengikuti modul pemakai.

| Sumber mutasi | Jenis | Metode pembayaran | Kas keluar stok |
|---|---|---|---|
| `stok_awal` | `masuk` | Kosong | Tidak |
| `pembelian` | `masuk` | Tunai atau transfer | Ya |
| `transaksi` | `keluar` | Kosong | Tidak |
| `pengeluaran_manual` | `keluar` | Kosong | Tidak |
| `pengembalian` | `pengembalian` | Kosong | Tidak |

## Integritas data

CHECK MySQL memvalidasi qty positif, harga dan stok nonnegatif, serta sisa batch pada rentang 0 sampai qty awal. CHECK juga mencocokkan tipe detail dengan tepat satu FK, mengharuskan HPP jasa nol, memvalidasi subtotal dan diskon baris, membatasi identitas servis/retail berdasarkan status yang tersimpan, serta memeriksa tanggal/status transaksi, kondisi pembatalan, sumber mutasi, interval jadwal, dan kembalian tunai.

Invariant lintas tabel memerlukan transaksi database dan validasi service layer sesuai modul.

| Keputusan | Tanggung jawab service layer |
|---|---|
| D01 — Pemakaian stok | Kunci transaksi dan SKU, periksa qty neto yang sudah dialokasikan, lalu kunci dan ambil batch tersedia tertua menurut `tanggal_masuk, id_batch`. Simpan mutasi, alokasi, perbarui sisa batch, saldo master, HPP detail dan status dalam satu transaksi. Stok masuk membuat batch dan qty neto alokasi harus cocok dengan mutasi, SKU dan detail. Pengulangan request wajib menghitung kembali sisa qty setelah lock diperoleh. |
| D02 — Pembatalan dan refund | Kunci transaksi dan alokasi asal. Validasi transisi, qty kumulatif yang dapat kembali, batch/SKU/modal asal, dan batas pembayaran/refund neto. Pisahkan dana ditahan, biaya pembatalan, dan arus kas refund. |
| D03 — Servis/retail | Validasi pemilik dan item sesuai jenis, minimal satu item, jumlah detail sesuai subtotal, dan status pembayaran sesuai pembayaran tercatat. Retail anonim lunas menyimpan header, item dan pelunasan secara atomik. |
| D04–D05 — Jadwal dan pemilik | Jadwal berasal dari servis selesai. Kunci kendaraan untuk memastikan hanya satu jadwal aktif, pertahankan jadwal saat servis baru tanpa interval, dan nonaktifkan jadwal lama saat transfer pemilik. Pertahankan snapshot transaksi. |
| D06 — Waktu dan nominal | Simpan `DATETIME` dalam WIB, hitung akhir bulan jadwal dan cutoff historis, lalu bulatkan nominal ke rupiah utuh dengan aritmetika integer/decimal. |
| D07–D08 — Persediaan dan laporan | Rekonsiliasi saldo per batch dan HPP dengan mutasinya. Gunakan sumber pembelian untuk kas keluar stok dan pisahkan biaya operasional, persediaan nonpenjualan, pembatalan, serta posisi historis menurut waktu kejadian. |

## Dampak pada ERD dan laporan KP

File DBML yang dirujuk sebagai Gambar 4.14 dalam PRD belum tersedia. Phase 02 memakai baseline tekstual untuk menetapkan tipe fisik dan nullability, lalu memvalidasi DBML terhadap metadata server. Gunakan DBML sebagai sumber gambar ERD BAB IV dan SQL migrasi sebagai acuan tabel fisik. Kemukakan `persediaan.sumber_mutasi` dan `persediaan.metode_pembayaran` sebagai dua atribut yang sudah disetujui pada PRD v1.1. Angka FIFO dan hasil uji berasal dari fixture, sehingga keterangannya dalam laporan KP mengikuti lingkup pengujian database. [PRD v1.1](PRD.md) · [DBML](../database/schema.dbml) · [Hasil pengujian](TESTING.md)
