# Skema database

MySQL 8.0.30 memakai InnoDB dan default `utf8mb4_0900_ai_ci` pada seluruh tabel. Migration 001 mendefinisikan baseline dengan 15 tabel bisnis. Migration 002 menambahkan tabel `idempotency_keys` dan memperbarui CHECK identitas retail. Migration 003 mengizinkan status Sebagian pada retail anonim Proses. Migration 004 memperluas CHECK yang sama agar retail anonim Batal dapat menyimpan status pembayaran Belum Bayar atau Sebagian. Retail anonim Selesai tetap memerlukan Lunas. [PRD §5–6](PRD.md) · [Migration 001](../database/migrations/001_baseline.sql) · [Migration 002](../database/migrations/002_idempotency_keys.sql) · [Migration 003](../database/migrations/003_anonymous_retail_payment.sql) · [Migration 004](../database/migrations/004_anonymous_retail_cancellation.sql) · [DBML](../database/schema.dbml) · [Bukti pengujian](TESTING.md)

| Kelompok | Tabel | Atribut | FK | PK | UNIQUE sekunder | CHECK aktif |
|---|---:|---:|---:|---:|---:|---:|
| Bisnis | 15 | 122 | 22 | 15 | 6 | 23 |
| Teknis | 1 | 8 | 2 | 1 | 1 | 1 |
| Total | 16 | 130 | 24 | 16 | 7 | 24 |

Urutan migration 001 adalah `users`, `pelanggan`, `kendaraan`, `sparepart`, `jasa`, `transaksi`, `transaksi_detail`, `persediaan`, `jadwal_servis`, `pembayaran`, `pengeluaran`, `riwayat_pengingat`, `riwayat_harga`, `batch_stok`, dan `alokasi_stok`. Relasi mandiri `alokasi_stok.id_alokasi_asal` dibuat bersama tabel. Migration 002 membuat tabel teknis setelah FK induknya tersedia, lalu mengganti `ck_transaksi_identitas` dalam satu `ALTER TABLE`. Runner mengenali definisi awal dan revisi yang disetujui sebelum menjalankan DDL tertunda. Mode `--verify` mensyaratkan definisi akhir seluruh tabel.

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

### Tabel teknis `idempotency_keys`

| Atribut | Tipe | Alasan |
|---|---|---|
| `id` | `BIGINT UNSIGNED` PK auto-increment | Identitas internal untuk mengikat hasil ke satu baris. |
| `key_hash` | `BINARY(32)` UNIQUE | SHA-256 dari kunci acak 256 bit yang diterima klien. Pencarian biner mencegah perbandingan berbasis kolasi dan database menyimpan hash. |
| `operation` | `VARCHAR(40)` ASCII `ascii_bin` | Nama operasi membatasi ruang lingkup kunci dan peka terhadap karakter persis. |
| `id_user` | `INT` FK ke `users`, indeks | Mengikat kunci ke administrator penerbit dan memudahkan penelusuran. |
| `fingerprint` | `BINARY(32)` nullable | SHA-256 dari masukan bisnis tervalidasi dan dinormalisasi, diisi saat perubahan berhasil. |
| `id_transaksi` | `INT` nullable FK ke `transaksi`, indeks | Referensi transaksi dan perlindungan retensi hasil selama induknya tersimpan. |
| `result` | `JSON` nullable | Tanda terima minimal yang berisi referensi seperti ID detail, ID mutasi, nomor nota atau waktu selesai. |
| `created_at` | `DATETIME` | Waktu penerbitan kunci berdasarkan sesi MySQL WIB. |

Kedua FK menggunakan `ON DELETE RESTRICT`. `ck_idempotency_result` mengharuskan sidik, referensi transaksi dan hasil terisi bersama, atau kosong bersama saat kunci baru diterbitkan. Seluruh penulisan hasil menggunakan transaksi bisnis yang sama. Payload mentah, rahasia sesi dan token CSRF berada di luar tabel ini. Phase 07.1 mempertahankan pasangan kunci dan transaksi tanpa penghapusan otomatis.

## Relasi

Relasi N:1 wajib kecuali ditandai opsional. `0..1` menunjukkan maksimum satu baris anak per baris induk.

| FK anak | PK induk | Ketentuan |
|---|---|---|
| `kendaraan.id_pelanggan` | `pelanggan.id_pelanggan` | Pemilik saat ini |
| `transaksi.id_user` | `users.id_user` | N:1 |
| `transaksi.id_pelanggan` | `pelanggan.id_pelanggan` | Wajib untuk servis. Retail anonim Proses dapat berstatus Belum Bayar, Sebagian atau Lunas. Retail anonim Selesai wajib Lunas dan aplikasi memeriksa pelunasan aktual, termasuk total Rp0 tanpa pembayaran. |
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
| D03 dan D14 — Servis/retail | Validasi pemilik, jenis dan subtotal item, dan status dari ledger. Retail anonim Proses dapat menerima DP. Penyelesaian retail anonim memerlukan pelunasan aktual atau total Rp0 tanpa pembayaran dan konfirmasi penyerahan. |
| D04–D05 — Jadwal dan pemilik | Jadwal berasal dari servis selesai. Kunci kendaraan untuk memastikan hanya satu jadwal aktif, pertahankan jadwal saat servis baru tanpa interval, dan nonaktifkan jadwal lama saat transfer pemilik. Pertahankan snapshot transaksi. |
| D06 — Waktu dan nominal | Simpan `DATETIME` dalam WIB, hitung akhir bulan jadwal dan cutoff historis, lalu bulatkan nominal ke rupiah utuh dengan aritmetika integer/decimal. |
| D07–D08 — Persediaan dan laporan | Rekonsiliasi saldo per batch dan HPP dengan mutasinya. Gunakan sumber pembelian untuk kas keluar stok dan pisahkan biaya operasional, persediaan nonpenjualan, pembatalan, serta posisi historis menurut waktu kejadian. |

## Dampak pada ERD dan laporan KP

Gunakan DBML untuk ERD fisik BAB IV dan migrasi untuk struktur tabel. Pertahankan 15 entitas dan 22 relasi bisnis pada uraian ERD konseptual. Tambahkan `idempotency_keys` serta dua FK pada diagram implementasi dan kamus tabel fisik. Cantumkan revisi CHECK pada uraian transaksi retail dan sertakan bukti upgrade serta rollback di bagian pengujian. Angka FIFO berasal dari fixture dummy. [PRD v1.3](PRD.md) · [DBML](../database/schema.dbml) · [Hasil pengujian](TESTING.md)
