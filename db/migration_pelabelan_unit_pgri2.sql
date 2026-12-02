-- =============================================================================
-- Migrasi Sistem Pelabelan Aset Dua Lapis & Unit Fisik (SMK PGRI 2 Ponorogo)
-- Database target: db_peminjaman_alat (Peminjaman Alat STERIDA)
-- Kompatibel dengan MariaDB 10.4+ / MySQL 8+
-- =============================================================================

USE `db_peminjaman_alat`;

-- 1. Penambahan metadata kode kategori & warna strip stiker pada tabel kategori
ALTER TABLE `kategori`
  ADD COLUMN IF NOT EXISTS `kode_kategori` varchar(10) DEFAULT NULL AFTER `nama_kategori`,
  ADD COLUMN IF NOT EXISTS `warna_strip` varchar(20) NOT NULL DEFAULT '#2563eb' AFTER `kode_kategori`;

UPDATE `kategori` SET `kode_kategori` = 'PC',  `warna_strip` = '#2563eb' WHERE `nama_kategori` = 'Komputer'    AND (`kode_kategori` IS NULL OR `kode_kategori` = '');
UPDATE `kategori` SET `kode_kategori` = 'RTR', `warna_strip` = '#0891b2' WHERE `nama_kategori` = 'Jaringan'    AND (`kode_kategori` IS NULL OR `kode_kategori` = '');
UPDATE `kategori` SET `kode_kategori` = 'MTR', `warna_strip` = '#d97706' WHERE `nama_kategori` = 'Elektronika' AND (`kode_kategori` IS NULL OR `kode_kategori` = '');
UPDATE `kategori` SET `kode_kategori` = 'PRJ', `warna_strip` = '#7c3aed' WHERE `nama_kategori` = 'Presentasi'  AND (`kode_kategori` IS NULL OR `kode_kategori` = '');

-- 2. Penambahan prefix aset & tingkat pelabelan pada lapisan Model/Jenis Alat (`alat`)
--    Kolom `alat.barcode` tetap berfungsi sebagai Barcode Pabrik / Model Jenis Alat.
ALTER TABLE `alat`
  ADD COLUMN IF NOT EXISTS `kode_aset_prefix` varchar(10) DEFAULT NULL AFTER `kode_alat`,
  ADD COLUMN IF NOT EXISTS `tingkat_pelabelan` enum('unit','bendera','boks') NOT NULL DEFAULT 'unit' AFTER `kondisi`;

UPDATE `alat` SET `kode_aset_prefix` = 'LPT', `tingkat_pelabelan` = 'unit'    WHERE `kode_alat` = 'ALT-001' AND `kode_aset_prefix` IS NULL;
UPDATE `alat` SET `kode_aset_prefix` = 'MSE', `tingkat_pelabelan` = 'unit'    WHERE `kode_alat` = 'ALT-002' AND `kode_aset_prefix` IS NULL;
UPDATE `alat` SET `kode_aset_prefix` = 'RTR', `tingkat_pelabelan` = 'unit'    WHERE `kode_alat` = 'ALT-003' AND `kode_aset_prefix` IS NULL;
UPDATE `alat` SET `kode_aset_prefix` = 'SWT', `tingkat_pelabelan` = 'unit'    WHERE `kode_alat` = 'ALT-004' AND `kode_aset_prefix` IS NULL;
UPDATE `alat` SET `kode_aset_prefix` = 'TLS', `tingkat_pelabelan` = 'unit'    WHERE `kode_alat` = 'ALT-005' AND `kode_aset_prefix` IS NULL;
UPDATE `alat` SET `kode_aset_prefix` = 'MTR', `tingkat_pelabelan` = 'unit'    WHERE `kode_alat` = 'ALT-006' AND `kode_aset_prefix` IS NULL;
UPDATE `alat` SET `kode_aset_prefix` = 'TLS', `tingkat_pelabelan` = 'unit'    WHERE `kode_alat` = 'ALT-007' AND `kode_aset_prefix` IS NULL;
UPDATE `alat` SET `kode_aset_prefix` = 'PRJ', `tingkat_pelabelan` = 'unit'    WHERE `kode_alat` = 'ALT-008' AND `kode_aset_prefix` IS NULL;
UPDATE `alat` SET `kode_aset_prefix` = 'KBD', `tingkat_pelabelan` = 'unit'    WHERE `kode_alat` = 'ALT-009' AND `kode_aset_prefix` IS NULL;

-- 3. Tabel Counter Monotonik per Prefix Kode Aset
--    Menjamin nomor urut TIDAK PERNAH dipakai ulang meski unit dihapus/dinonaktifkan.
CREATE TABLE IF NOT EXISTS `aset_counter` (
  `prefix` varchar(10) NOT NULL,
  `last_number` int(11) NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`prefix`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `aset_counter` (`prefix`, `last_number`) VALUES
('PC', 0), ('RTR', 0), ('MON', 0), ('SWT', 0), ('KBD', 0),
('PRJ', 0), ('MSE', 0), ('MTR', 0), ('LPT', 0), ('TLS', 0);

-- 4. Tabel Lapisan Kedua: Unit Aset Fisik (`alat_unit`)
--    Kode aset unik berformat KATEGORI-NOMOR (contoh: PC-0007), bebas dari nama ruang/tahun.
CREATE TABLE IF NOT EXISTS `alat_unit` (
  `id_unit` int(11) NOT NULL AUTO_INCREMENT,
  `id_alat` int(11) NOT NULL,
  `kode_aset` varchar(30) NOT NULL,
  `nomor_seri` varchar(80) DEFAULT NULL,
  `tahun_perolehan` year(4) DEFAULT NULL,
  `lokasi` varchar(60) DEFAULT NULL,
  `kode_meja` varchar(30) DEFAULT NULL,
  `tingkat_label` enum('unit','bendera','boks') NOT NULL DEFAULT 'unit',
  `status_unit` enum('tersedia','dipinjam','maintenance','rusak','dihapus') NOT NULL DEFAULT 'tersedia',
  `kondisi` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `catatan` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_unit`),
  UNIQUE KEY `uq_unit_kode_aset` (`kode_aset`),
  KEY `idx_unit_alat` (`id_alat`),
  KEY `idx_unit_status` (`status_unit`),
  KEY `idx_unit_meja` (`kode_meja`),
  CONSTRAINT `fk_unit_alat` FOREIGN KEY (`id_alat`) REFERENCES `alat` (`id_alat`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 5. Tabel Relasi Peminjaman <-> Unit Fisik (Opsional per transaksi)
CREATE TABLE IF NOT EXISTS `peminjaman_unit` (
  `id_peminjaman_unit` int(11) NOT NULL AUTO_INCREMENT,
  `id_peminjaman` int(11) NOT NULL,
  `id_unit` int(11) NOT NULL,
  PRIMARY KEY (`id_peminjaman_unit`),
  UNIQUE KEY `uq_pu_pair` (`id_peminjaman`, `id_unit`),
  KEY `idx_pu_peminjaman` (`id_peminjaman`),
  KEY `idx_pu_unit` (`id_unit`),
  CONSTRAINT `fk_pu_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pu_unit` FOREIGN KEY (`id_unit`) REFERENCES `alat_unit` (`id_unit`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 6. Tabel Sesi & Detail Stock Opname Unit Aset
CREATE TABLE IF NOT EXISTS `opname_sesi` (
  `id_opname` int(11) NOT NULL AUTO_INCREMENT,
  `kode_opname` varchar(30) NOT NULL,
  `id_admin` int(11) NOT NULL,
  `lokasi_target` varchar(60) DEFAULT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `status` enum('berjalan','selesai') NOT NULL DEFAULT 'berjalan',
  `tgl_mulai` datetime NOT NULL DEFAULT current_timestamp(),
  `tgl_selesai` datetime DEFAULT NULL,
  PRIMARY KEY (`id_opname`),
  UNIQUE KEY `uq_opname_kode` (`kode_opname`),
  KEY `fk_opname_admin` (`id_admin`),
  CONSTRAINT `fk_opname_admin` FOREIGN KEY (`id_admin`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `opname_detail` (
  `id_opname_detail` int(11) NOT NULL AUTO_INCREMENT,
  `id_opname` int(11) NOT NULL,
  `id_unit` int(11) NOT NULL,
  `hasil` enum('cocok','pindah_lokasi','rusak','hilang') NOT NULL DEFAULT 'cocok',
  `lokasi_ditemukan` varchar(60) DEFAULT NULL,
  `kondisi_ditemukan` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `catatan` varchar(255) DEFAULT NULL,
  `waktu_scan` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_opname_detail`),
  UNIQUE KEY `uq_opname_unit` (`id_opname`, `id_unit`),
  KEY `fk_od_unit` (`id_unit`),
  CONSTRAINT `fk_od_sesi` FOREIGN KEY (`id_opname`) REFERENCES `opname_sesi` (`id_opname`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_od_unit` FOREIGN KEY (`id_unit`) REFERENCES `alat_unit` (`id_unit`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 7. View Gabungan Unit Aset (`v_unit_aset`)
CREATE OR REPLACE VIEW `v_unit_aset` AS
SELECT
  u.id_unit,
  u.id_alat,
  u.kode_aset,
  u.nomor_seri,
  u.tahun_perolehan,
  u.lokasi,
  u.kode_meja,
  u.tingkat_label,
  u.status_unit,
  u.kondisi,
  u.catatan,
  u.created_at,
  a.kode_alat,
  a.barcode AS barcode_pabrik,
  a.nama_alat,
  a.kode_aset_prefix,
  k.id_kategori,
  k.nama_kategori,
  k.kode_kategori,
  k.warna_strip
FROM `alat_unit` u
JOIN `alat` a ON u.id_alat = a.id_alat
JOIN `kategori` k ON a.id_kategori = k.id_kategori;

-- 8. Seed Contoh Unit Fisik Awal (hanya dijalankan jika tabel alat_unit masih kosong)
INSERT INTO `alat_unit` (`id_alat`, `kode_aset`, `nomor_seri`, `tahun_perolehan`, `lokasi`, `kode_meja`, `tingkat_label`, `status_unit`, `kondisi`, `catatan`)
SELECT 1, 'LPT-0001', 'SN-LPT24-001', 2024, 'Lab RPL 1', 'RPL1-M01', 'unit', 'tersedia', 'baik', 'Unit meja praktik 01'
WHERE NOT EXISTS (SELECT 1 FROM `alat_unit` LIMIT 1);

INSERT IGNORE INTO `alat_unit` (`id_alat`, `kode_aset`, `nomor_seri`, `tahun_perolehan`, `lokasi`, `kode_meja`, `tingkat_label`, `status_unit`, `kondisi`, `catatan`) VALUES
(1, 'LPT-0002', 'SN-LPT24-002', 2024, 'Lab RPL 1', 'RPL1-M02', 'unit', 'tersedia', 'baik', 'Unit meja praktik 02'),
(3, 'RTR-0001', 'MK-RB941-001', 2024, 'Lab Jaringan', 'JRG-R01', 'unit', 'tersedia', 'baik', 'Router praktik siswa'),
(4, 'SWT-0001', 'TP-SG108-001', 2024, 'Lab Jaringan', 'JRG-R01', 'unit', 'tersedia', 'baik', 'Switch 8 port'),
(6, 'MTR-0001', 'FLUKE-115-01', 2023, 'Lab Elektronika', 'ELK-M01', 'unit', 'dipinjam', 'baik', 'Dipinjam oleh Andi Pratama'),
(8, 'PRJ-0001', 'EPS-EBX51-01', 2024, 'Lab RPL 1', 'RPL1-DEPAN', 'unit', 'tersedia', 'baik', 'Proyektor utama lab');

-- Sinkronkan peminjaman aktif #6 (Andi Pratama - Multimeter) ke unit MTR-0001 bila ada
INSERT IGNORE INTO `peminjaman_unit` (`id_peminjaman`, `id_unit`)
SELECT 6, u.id_unit FROM `alat_unit` u
JOIN `peminjaman` p ON p.id_peminjaman = 6 AND p.status = 'disetujui'
WHERE u.kode_aset = 'MTR-0001';

-- Sinkronkan counter agar nomor urut berikutnya tidak menabrak data seed
UPDATE `aset_counter` SET `last_number` = GREATEST(`last_number`, 2) WHERE `prefix` = 'LPT';
UPDATE `aset_counter` SET `last_number` = GREATEST(`last_number`, 1) WHERE `prefix` IN ('RTR', 'SWT', 'MTR', 'PRJ');
