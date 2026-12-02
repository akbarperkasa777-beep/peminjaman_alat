-- =============================================================================
-- Migrasi Master Prefix Kode Aset Unit (`aset_prefix`)
-- Database target: db_peminjaman_alat (Peminjaman Alat STERIDA - SMK PGRI 2 Ponorogo)
-- =============================================================================

USE `db_peminjaman_alat`;

CREATE TABLE IF NOT EXISTS `aset_prefix` (
  `id_prefix` int(11) NOT NULL AUTO_INCREMENT,
  `prefix` varchar(10) NOT NULL,
  `nama_jenis` varchar(100) NOT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_prefix`),
  UNIQUE KEY `uq_aset_prefix_kode` (`prefix`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Data awal prefix standar yang sudah digunakan + contoh prefix perabotan (PRBT)
INSERT IGNORE INTO `aset_prefix` (`prefix`, `nama_jenis`, `keterangan`, `status`) VALUES
('PC',   'PC / Komputer Desktop',          'Unit komputer desktop laboratorium', 'aktif'),
('LPT',  'Laptop / Notebook',              'Perangkat laptop / notebook praktik', 'aktif'),
('MON',  'Monitor / Display',              'Layar monitor komputer dan display', 'aktif'),
('RTR',  'Router / Access Point',          'Perangkat routing dan wireless AP', 'aktif'),
('SWT',  'Switch / Hub Jaringan',          'Perangkat switch jaringan LAN', 'aktif'),
('KBD',  'Keyboard',                       'Perangkat input keyboard USB/wireless', 'aktif'),
('MSE',  'Mouse',                          'Perangkat input mouse USB/wireless', 'aktif'),
('PRJ',  'Proyektor / Presentasi',         'LCD proyektor dan perangkat presentasi', 'aktif'),
('MTR',  'Multimeter / Alat Ukur',         'Alat ukur kelistrikan & elektronika', 'aktif'),
('TLS',  'Perkakas / Solder / Crimping',   'Peralatan bengkel, crimping tool, solder', 'aktif'),
('KBL',  'Kabel / Adaptor (Bendera)',      'Kabel LAN/power & adaptor berlabel bendera', 'aktif'),
('BKS',  'Barang Habis Pakai / Boks',      'Komponen massal / boks habis pakai', 'aktif'),
('PRBT', 'Perabotan / Benda Mati',         'Meja praktik, kursi, lemari, rak inventaris', 'aktif');

-- Pastikan prefix kustom yang sudah ada di alat, kategori, atau aset_counter ikut tercatat
INSERT IGNORE INTO `aset_prefix` (`prefix`, `nama_jenis`, `keterangan`, `status`)
SELECT DISTINCT UPPER(TRIM(kode_aset_prefix)), CONCAT('Jenis Aset ', UPPER(TRIM(kode_aset_prefix))), 'Sinkronisasi otomatis dari tabel alat', 'aktif'
FROM `alat`
WHERE `kode_aset_prefix` IS NOT NULL AND TRIM(`kode_aset_prefix`) <> '';

INSERT IGNORE INTO `aset_prefix` (`prefix`, `nama_jenis`, `keterangan`, `status`)
SELECT DISTINCT UPPER(TRIM(kode_kategori)), CONCAT('Jenis Aset ', UPPER(TRIM(kode_kategori))), 'Sinkronisasi otomatis dari tabel kategori', 'aktif'
FROM `kategori`
WHERE `kode_kategori` IS NOT NULL AND TRIM(`kode_kategori`) <> '';

INSERT IGNORE INTO `aset_prefix` (`prefix`, `nama_jenis`, `keterangan`, `status`)
SELECT DISTINCT UPPER(TRIM(prefix)), CONCAT('Jenis Aset ', UPPER(TRIM(prefix))), 'Sinkronisasi otomatis dari tabel aset_counter', 'aktif'
FROM `aset_counter`
WHERE `prefix` IS NOT NULL AND TRIM(`prefix`) <> '';

-- Pastikan setiap prefix memiliki baris counter di aset_counter
INSERT IGNORE INTO `aset_counter` (`prefix`, `last_number`)
SELECT `prefix`, 0 FROM `aset_prefix`;
