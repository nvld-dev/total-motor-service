CREATE TABLE `users` (
  `id_user` int NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `uq_users_username` (`username`),
  CONSTRAINT `ck_users_is_active` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `pelanggan` (
  `id_pelanggan` int NOT NULL AUTO_INCREMENT,
  `nama_pelanggan` varchar(100) NOT NULL,
  `no_whatsapp` varchar(20) NOT NULL,
  `alamat` text,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id_pelanggan`),
  CONSTRAINT `ck_pelanggan_is_active` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `kendaraan` (
  `id_kendaraan` int NOT NULL AUTO_INCREMENT,
  `id_pelanggan` int NOT NULL,
  `no_polisi` varchar(15) NOT NULL,
  `merek` varchar(50) NOT NULL,
  `model` varchar(50) NOT NULL,
  `tahun` year DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id_kendaraan`),
  UNIQUE KEY `uq_kendaraan_no_polisi` (`no_polisi`),
  KEY `ix_kendaraan_pelanggan` (`id_pelanggan`),
  CONSTRAINT `fk_kendaraan_pelanggan` FOREIGN KEY (`id_pelanggan`) REFERENCES `pelanggan` (`id_pelanggan`) ON DELETE RESTRICT,
  CONSTRAINT `ck_kendaraan_is_active` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `sparepart` (
  `id_sparepart` int NOT NULL AUTO_INCREMENT,
  `kode_sparepart` varchar(50) NOT NULL,
  `nama_sparepart` varchar(100) NOT NULL,
  `kategori` varchar(50) DEFAULT NULL,
  `harga_beli` decimal(15,2) NOT NULL,
  `harga_jual` decimal(15,2) NOT NULL,
  `stok` int NOT NULL DEFAULT '0',
  `satuan` varchar(20) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id_sparepart`),
  UNIQUE KEY `uq_sparepart_kode` (`kode_sparepart`),
  CONSTRAINT `ck_sparepart_harga` CHECK (((`harga_beli` >= 0) and (`harga_jual` >= 0))),
  CONSTRAINT `ck_sparepart_is_active` CHECK ((`is_active` in (0,1))),
  CONSTRAINT `ck_sparepart_stok` CHECK ((`stok` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `jasa` (
  `id_jasa` int NOT NULL AUTO_INCREMENT,
  `nama_jasa` varchar(100) NOT NULL,
  `harga` decimal(15,2) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id_jasa`),
  CONSTRAINT `ck_jasa_harga` CHECK ((`harga` >= 0)),
  CONSTRAINT `ck_jasa_is_active` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `transaksi` (
  `id_transaksi` int NOT NULL AUTO_INCREMENT,
  `id_user` int NOT NULL,
  `id_pelanggan` int DEFAULT NULL,
  `id_kendaraan` int DEFAULT NULL,
  `no_nota` varchar(30) NOT NULL,
  `jenis` enum('servis','retail') NOT NULL,
  `tanggal` datetime NOT NULL,
  `tanggal_selesai` datetime DEFAULT NULL,
  `nama_pelanggan` varchar(100) DEFAULT NULL,
  `no_polisi` varchar(15) DEFAULT NULL,
  `subtotal` decimal(15,2) NOT NULL,
  `tipe_diskon` enum('nominal','persen') DEFAULT NULL,
  `nilai_diskon` decimal(15,2) NOT NULL DEFAULT '0.00',
  `diskon` decimal(15,2) NOT NULL DEFAULT '0.00',
  `total` decimal(15,2) NOT NULL,
  `status_transaksi` enum('proses','selesai','batal') NOT NULL DEFAULT 'proses',
  `status_pembayaran` enum('belum_bayar','sebagian','lunas') NOT NULL DEFAULT 'belum_bayar',
  `alasan_batal` text,
  `tanggal_batal` datetime DEFAULT NULL,
  `refund_disepakati` decimal(15,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`id_transaksi`),
  UNIQUE KEY `uq_transaksi_no_nota` (`no_nota`),
  KEY `ix_transaksi_user` (`id_user`),
  KEY `ix_transaksi_pelanggan` (`id_pelanggan`),
  KEY `ix_transaksi_riwayat_kendaraan` (`id_kendaraan`,`jenis`,`status_transaksi`,`tanggal_selesai`),
  KEY `ix_transaksi_tanggal` (`tanggal`),
  KEY `ix_transaksi_status_selesai` (`status_transaksi`,`tanggal_selesai`),
  KEY `ix_transaksi_status_batal` (`status_transaksi`,`tanggal_batal`),
  CONSTRAINT `fk_transaksi_kendaraan` FOREIGN KEY (`id_kendaraan`) REFERENCES `kendaraan` (`id_kendaraan`),
  CONSTRAINT `fk_transaksi_pelanggan` FOREIGN KEY (`id_pelanggan`) REFERENCES `pelanggan` (`id_pelanggan`),
  CONSTRAINT `fk_transaksi_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT,
  CONSTRAINT `ck_transaksi_identitas` CHECK ((((`jenis` = _utf8mb4'servis')
      and (`id_pelanggan` is not null)
      and (`id_kendaraan` is not null)
      and (`no_polisi` is not null))
      or ((`jenis` = _utf8mb4'retail')
      and (`id_kendaraan` is null)
      and (`no_polisi` is null)
      and ((`status_pembayaran` = _utf8mb4'lunas')
      or (`id_pelanggan` is not null))))),
  CONSTRAINT `ck_transaksi_snapshot` CHECK ((((`id_pelanggan` is null)
      and (`nama_pelanggan` is null))
      or ((`id_pelanggan` is not null)
      and (`nama_pelanggan` is not null)))),
  CONSTRAINT `ck_transaksi_status` CHECK (((`refund_disepakati` between 0 and `total`)
      and (((`status_transaksi` = _utf8mb4'proses')
      and (`tanggal_selesai` is null)
      and (`tanggal_batal` is null)
      and (`alasan_batal` is null)
      and (`refund_disepakati` = 0))
      or ((`status_transaksi` = _utf8mb4'selesai')
      and (`tanggal_selesai` is not null)
      and (`tanggal_selesai` >= `tanggal`)
      and (`tanggal_batal` is null)
      and (`alasan_batal` is null)
      and (`refund_disepakati` = 0))
      or ((`status_transaksi` = _utf8mb4'batal')
      and (`tanggal_selesai` is null)
      and (`tanggal_batal` is not null)
      and (`tanggal_batal` >= `tanggal`)
      and (`alasan_batal` is not null)
      and (char_length(trim(`alasan_batal`)) > 0))))),
  CONSTRAINT `ck_transaksi_total` CHECK (((`subtotal` >= 0)
      and (`diskon` between 0 and `subtotal`)
      and (`total` = (`subtotal` - `diskon`))
      and (`nilai_diskon` >= 0)
      and (((`tipe_diskon` is null)
      and (`nilai_diskon` = 0)
      and (`diskon` = 0))
      or ((`tipe_diskon` is not null)
      and (((`tipe_diskon` = _utf8mb4'nominal')
      and (`diskon` = round(`nilai_diskon`,0)))
      or ((`tipe_diskon` = _utf8mb4'persen')
      and (`nilai_diskon` <= 100)
      and (`diskon` = round(((`subtotal` * `nilai_diskon`) / 100),0))))))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `transaksi_detail` (
  `id_detail` int NOT NULL AUTO_INCREMENT,
  `id_transaksi` int NOT NULL,
  `id_sparepart` int DEFAULT NULL,
  `id_jasa` int DEFAULT NULL,
  `tipe` enum('sparepart','jasa') NOT NULL,
  `nama_item` varchar(100) NOT NULL,
  `qty` int NOT NULL,
  `harga` decimal(15,2) NOT NULL,
  `subtotal` decimal(15,2) NOT NULL,
  `total_hpp` decimal(15,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`id_detail`),
  KEY `ix_detail_transaksi` (`id_transaksi`),
  KEY `ix_detail_sparepart` (`id_sparepart`),
  KEY `ix_detail_jasa` (`id_jasa`),
  CONSTRAINT `fk_detail_jasa` FOREIGN KEY (`id_jasa`) REFERENCES `jasa` (`id_jasa`),
  CONSTRAINT `fk_detail_sparepart` FOREIGN KEY (`id_sparepart`) REFERENCES `sparepart` (`id_sparepart`),
  CONSTRAINT `fk_detail_transaksi` FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi` (`id_transaksi`) ON DELETE RESTRICT,
  CONSTRAINT `ck_detail_nilai` CHECK (((`qty` > 0)
      and (`harga` >= 0)
      and (`subtotal` = (`qty` * `harga`))
      and (`total_hpp` >= 0))),
  CONSTRAINT `ck_detail_tipe` CHECK ((((`tipe` = _utf8mb4'sparepart')
      and (`id_sparepart` is not null)
      and (`id_jasa` is null))
      or ((`tipe` = _utf8mb4'jasa')
      and (`id_jasa` is not null)
      and (`id_sparepart` is null)
      and (`total_hpp` = 0))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `persediaan` (
  `id_persediaan` int NOT NULL AUTO_INCREMENT,
  `id_sparepart` int NOT NULL,
  `id_user` int NOT NULL,
  `id_detail` int DEFAULT NULL,
  `jenis` enum('masuk','keluar','pengembalian') NOT NULL,
  `jumlah` int NOT NULL,
  `harga_beli` decimal(15,2) DEFAULT NULL,
  `tanggal` datetime NOT NULL,
  `keterangan` text,
  `sumber_mutasi` enum('stok_awal','pembelian','transaksi','pengeluaran_manual','pengembalian') NOT NULL,
  `metode_pembayaran` enum('tunai','transfer') DEFAULT NULL,
  PRIMARY KEY (`id_persediaan`),
  KEY `ix_persediaan_sparepart_jenis_tanggal` (`id_sparepart`,`jenis`,`tanggal`),
  KEY `ix_persediaan_user` (`id_user`),
  KEY `ix_persediaan_detail` (`id_detail`),
  KEY `ix_persediaan_sumber_tanggal` (`sumber_mutasi`,`tanggal`),
  KEY `ix_persediaan_tanggal` (`tanggal`),
  CONSTRAINT `fk_persediaan_detail` FOREIGN KEY (`id_detail`) REFERENCES `transaksi_detail` (`id_detail`),
  CONSTRAINT `fk_persediaan_sparepart` FOREIGN KEY (`id_sparepart`) REFERENCES `sparepart` (`id_sparepart`) ON DELETE RESTRICT,
  CONSTRAINT `fk_persediaan_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT,
  CONSTRAINT `ck_persediaan_nilai` CHECK (((`jumlah` > 0)
      and ((`harga_beli` is null)
      or (`harga_beli` >= 0))
      and ((`jenis` <> _utf8mb4'masuk')
      or (`harga_beli` is not null)))),
  CONSTRAINT `ck_persediaan_sumber` CHECK ((((`jenis` = _utf8mb4'masuk')
      and (`sumber_mutasi` = _utf8mb4'stok_awal')
      and (`metode_pembayaran` is null)
      and (`id_detail` is null))
      or ((`jenis` = _utf8mb4'masuk')
      and (`sumber_mutasi` = _utf8mb4'pembelian')
      and (`metode_pembayaran` is not null)
      and (`id_detail` is null))
      or ((`jenis` = _utf8mb4'keluar')
      and (`sumber_mutasi` = _utf8mb4'transaksi')
      and (`metode_pembayaran` is null)
      and (`id_detail` is not null))
      or ((`jenis` = _utf8mb4'keluar')
      and (`sumber_mutasi` = _utf8mb4'pengeluaran_manual')
      and (`metode_pembayaran` is null)
      and (`id_detail` is null))
      or ((`jenis` = _utf8mb4'pengembalian')
      and (`sumber_mutasi` = _utf8mb4'pengembalian')
      and (`metode_pembayaran` is null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `jadwal_servis` (
  `id_jadwal` int NOT NULL AUTO_INCREMENT,
  `id_transaksi` int NOT NULL,
  `interval_bulan` int NOT NULL,
  `tanggal_servis_berikutnya` date NOT NULL,
  `status` enum('aktif','selesai','digantikan','nonaktif') NOT NULL DEFAULT 'aktif',
  PRIMARY KEY (`id_jadwal`),
  UNIQUE KEY `uq_jadwal_transaksi` (`id_transaksi`),
  KEY `ix_jadwal_status_tanggal` (`status`,`tanggal_servis_berikutnya`),
  CONSTRAINT `fk_jadwal_transaksi` FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi` (`id_transaksi`) ON DELETE RESTRICT,
  CONSTRAINT `ck_jadwal_interval` CHECK ((`interval_bulan` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `pembayaran` (
  `id_pembayaran` int NOT NULL AUTO_INCREMENT,
  `id_transaksi` int NOT NULL,
  `id_user` int NOT NULL,
  `jenis` enum('pembayaran','refund') NOT NULL,
  `tanggal` datetime NOT NULL,
  `metode` enum('tunai','transfer') NOT NULL,
  `jumlah` decimal(15,2) NOT NULL,
  `uang_diterima` decimal(15,2) DEFAULT NULL,
  `kembalian` decimal(15,2) NOT NULL DEFAULT '0.00',
  `keterangan` text,
  PRIMARY KEY (`id_pembayaran`),
  KEY `ix_pembayaran_transaksi_tanggal` (`id_transaksi`,`tanggal`),
  KEY `ix_pembayaran_user` (`id_user`),
  KEY `ix_pembayaran_tanggal` (`tanggal`),
  CONSTRAINT `fk_pembayaran_transaksi` FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi` (`id_transaksi`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pembayaran_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT,
  CONSTRAINT `ck_pembayaran_nilai` CHECK (((`jumlah` > 0) and (`kembalian` >= 0))),
  CONSTRAINT `ck_pembayaran_tunai` CHECK ((((`uang_diterima` is null)
      and (`kembalian` = 0))
      or ((`jenis` = _utf8mb4'pembayaran')
      and (`metode` = _utf8mb4'tunai')
      and (`uang_diterima` is not null)
      and (`uang_diterima` = (`jumlah` + `kembalian`)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `pengeluaran` (
  `id_pengeluaran` int NOT NULL AUTO_INCREMENT,
  `id_user` int NOT NULL,
  `tanggal` datetime NOT NULL,
  `kategori` varchar(50) NOT NULL,
  `nama_pengeluaran` varchar(100) NOT NULL,
  `jumlah` decimal(15,2) NOT NULL,
  `metode` enum('tunai','transfer') NOT NULL,
  `keterangan` text,
  PRIMARY KEY (`id_pengeluaran`),
  KEY `ix_pengeluaran_user` (`id_user`),
  KEY `ix_pengeluaran_tanggal` (`tanggal`),
  CONSTRAINT `fk_pengeluaran_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT,
  CONSTRAINT `ck_pengeluaran_jumlah` CHECK ((`jumlah` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `riwayat_pengingat` (
  `id_pengingat` int NOT NULL AUTO_INCREMENT,
  `id_jadwal` int NOT NULL,
  `id_user` int NOT NULL,
  `no_whatsapp` varchar(20) NOT NULL,
  `pesan` text NOT NULL,
  `tanggal_kirim` datetime NOT NULL,
  `keterangan` text,
  PRIMARY KEY (`id_pengingat`),
  KEY `ix_pengingat_jadwal_tanggal` (`id_jadwal`,`tanggal_kirim`),
  KEY `ix_pengingat_user` (`id_user`),
  CONSTRAINT `fk_pengingat_jadwal` FOREIGN KEY (`id_jadwal`) REFERENCES `jadwal_servis` (`id_jadwal`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pengingat_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `riwayat_harga` (
  `id_riwayat` int NOT NULL AUTO_INCREMENT,
  `id_sparepart` int NOT NULL,
  `id_user` int NOT NULL,
  `jenis` enum('beli','jual') NOT NULL,
  `harga_lama` decimal(15,2) NOT NULL,
  `harga_baru` decimal(15,2) NOT NULL,
  `tanggal` datetime NOT NULL,
  `keterangan` text,
  PRIMARY KEY (`id_riwayat`),
  KEY `ix_riwayat_harga_sparepart_jenis_tanggal` (`id_sparepart`,`jenis`,`tanggal`),
  KEY `ix_riwayat_harga_user` (`id_user`),
  CONSTRAINT `fk_riwayat_harga_sparepart` FOREIGN KEY (`id_sparepart`) REFERENCES `sparepart` (`id_sparepart`) ON DELETE RESTRICT,
  CONSTRAINT `fk_riwayat_harga_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT,
  CONSTRAINT `ck_riwayat_harga_nilai` CHECK (((`harga_lama` >= 0) and (`harga_baru` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `batch_stok` (
  `id_batch` int NOT NULL AUTO_INCREMENT,
  `id_persediaan` int NOT NULL,
  `tanggal_masuk` datetime NOT NULL,
  `jumlah_awal` int NOT NULL,
  `jumlah_sisa` int NOT NULL,
  `harga_modal` decimal(15,2) NOT NULL,
  PRIMARY KEY (`id_batch`),
  UNIQUE KEY `uq_batch_persediaan` (`id_persediaan`),
  KEY `ix_batch_urutan_fifo` (`tanggal_masuk`,`id_batch`),
  CONSTRAINT `fk_batch_persediaan` FOREIGN KEY (`id_persediaan`) REFERENCES `persediaan` (`id_persediaan`) ON DELETE RESTRICT,
  CONSTRAINT `ck_batch_nilai` CHECK (((`jumlah_awal` > 0)
      and (`jumlah_sisa` between 0 and `jumlah_awal`)
      and (`harga_modal` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `alokasi_stok` (
  `id_alokasi` int NOT NULL AUTO_INCREMENT,
  `id_batch` int NOT NULL,
  `id_persediaan` int NOT NULL,
  `id_alokasi_asal` int DEFAULT NULL,
  `jumlah` int NOT NULL,
  `harga_modal` decimal(15,2) NOT NULL,
  `subtotal_hpp` decimal(15,2) NOT NULL,
  PRIMARY KEY (`id_alokasi`),
  KEY `ix_alokasi_batch` (`id_batch`),
  KEY `ix_alokasi_persediaan` (`id_persediaan`),
  KEY `ix_alokasi_asal` (`id_alokasi_asal`),
  CONSTRAINT `fk_alokasi_asal` FOREIGN KEY (`id_alokasi_asal`) REFERENCES `alokasi_stok` (`id_alokasi`) ON DELETE RESTRICT,
  CONSTRAINT `fk_alokasi_batch` FOREIGN KEY (`id_batch`) REFERENCES `batch_stok` (`id_batch`) ON DELETE RESTRICT,
  CONSTRAINT `fk_alokasi_persediaan` FOREIGN KEY (`id_persediaan`) REFERENCES `persediaan` (`id_persediaan`) ON DELETE RESTRICT,
  CONSTRAINT `ck_alokasi_nilai` CHECK (((`jumlah` > 0)
      and (`harga_modal` >= 0)
      and (`subtotal_hpp` = (`jumlah` * `harga_modal`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
