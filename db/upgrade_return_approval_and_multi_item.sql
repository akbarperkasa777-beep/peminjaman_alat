-- Run once on an existing db_peminjaman_alat database before deploying the PHP changes.
USE `db_peminjaman_alat`;

CREATE TABLE IF NOT EXISTS `peminjaman_pengajuan` (
  `id_pengajuan` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `tgl_pengajuan` datetime NOT NULL DEFAULT current_timestamp(),
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  PRIMARY KEY (`id_pengajuan`),
  KEY `idx_pengajuan_user` (`id_user`),
  CONSTRAINT `fk_pengajuan_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `peminjaman`
  ADD COLUMN `id_pengajuan` int(11) DEFAULT NULL AFTER `id_petugas`,
  ADD KEY `idx_peminjaman_pengajuan` (`id_pengajuan`),
  ADD CONSTRAINT `fk_peminjaman_pengajuan` FOREIGN KEY (`id_pengajuan`) REFERENCES `peminjaman_pengajuan` (`id_pengajuan`) ON DELETE SET NULL ON UPDATE CASCADE;

CREATE TABLE IF NOT EXISTS `pengembalian_pengajuan` (
  `id_pengembalian_pengajuan` int(11) NOT NULL AUTO_INCREMENT,
  `id_peminjaman` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `tgl_kembali` date NOT NULL,
  `kondisi_kembali` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `status` enum('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
  `hari_terlambat` int(11) NOT NULL DEFAULT 0,
  `denda` decimal(10,2) NOT NULL DEFAULT 0.00,
  `catatan_penolakan` varchar(255) DEFAULT NULL,
  `id_petugas` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `processed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id_pengembalian_pengajuan`),
  UNIQUE KEY `uq_pengembalian_pengajuan_peminjaman` (`id_peminjaman`),
  KEY `idx_pengembalian_pengajuan_status` (`status`),
  KEY `idx_pengembalian_pengajuan_user` (`id_user`),
  CONSTRAINT `fk_pengembalian_pengajuan_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pengembalian_pengajuan_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pengembalian_pengajuan_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP FUNCTION IF EXISTS `fn_pinjam_aktif`;
DELIMITER $$
CREATE FUNCTION `fn_pinjam_aktif` (`p_id_user` INT) RETURNS INT(11) READS SQL DATA
BEGIN
  DECLARE v_jumlah_aktif INT;

  SELECT COUNT(*)
    INTO v_jumlah_aktif
  FROM peminjaman
  WHERE id_user = p_id_user
    AND status IN ('menunggu', 'disetujui');

  RETURN v_jumlah_aktif;
END$$
DELIMITER ;
