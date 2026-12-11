CREATE TABLE `idempotency_keys` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key_hash` binary(32) NOT NULL,
  `operation` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id_user` int NOT NULL,
  `fingerprint` binary(32) DEFAULT NULL,
  `id_transaksi` int DEFAULT NULL,
  `result` json DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_idempotency_key_hash` (`key_hash`),
  KEY `ix_idempotency_user` (`id_user`),
  KEY `ix_idempotency_transaction` (`id_transaksi`),
  CONSTRAINT `fk_idempotency_transaction` FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi` (`id_transaksi`) ON DELETE RESTRICT,
  CONSTRAINT `fk_idempotency_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT,
  CONSTRAINT `ck_idempotency_result` CHECK ((((`fingerprint` is null) and (`id_transaksi` is null) and (`result` is null)) or ((`fingerprint` is not null) and (`id_transaksi` is not null) and (`result` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE `transaksi` DROP CHECK `ck_transaksi_identitas`, ADD CONSTRAINT `ck_transaksi_identitas` CHECK ((((`jenis` = _utf8mb4'servis')
      and (`id_pelanggan` is not null)
      and (`id_kendaraan` is not null)
      and (`no_polisi` is not null))
      or ((`jenis` = _utf8mb4'retail')
      and (`id_kendaraan` is null)
      and (`no_polisi` is null)
      and ((`status_pembayaran` = _utf8mb4'lunas')
      or (`id_pelanggan` is not null)
      or ((`status_transaksi` = _utf8mb4'proses') and (`status_pembayaran` = _utf8mb4'belum_bayar'))))));
