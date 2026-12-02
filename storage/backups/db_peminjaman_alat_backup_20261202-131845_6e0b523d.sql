-- STERIDA-DATABASE-BACKUP v1
-- Database: db_peminjaman_alat
-- Type: backup
-- Created: 2026-12-02T13:18:46+07:00
SET NAMES utf8mb4;

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `alat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `alat` (
  `id_alat` int(11) NOT NULL AUTO_INCREMENT,
  `id_kategori` int(11) NOT NULL,
  `kode_alat` varchar(20) NOT NULL,
  `kode_aset_prefix` varchar(10) DEFAULT NULL,
  `barcode` varchar(30) DEFAULT NULL,
  `nama_alat` varchar(100) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `kondisi` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `tingkat_pelabelan` enum('unit','bendera','boks') NOT NULL DEFAULT 'unit',
  `keterangan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_alat`),
  UNIQUE KEY `uq_alat_kode` (`kode_alat`),
  UNIQUE KEY `uq_alat_barcode` (`barcode`),
  KEY `fk_alat_kategori` (`id_kategori`),
  KEY `idx_alat_nama_alat` (`nama_alat`),
  CONSTRAINT `fk_alat_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `alat` WRITE;
/*!40000 ALTER TABLE `alat` DISABLE KEYS */;
INSERT INTO `alat` VALUES (1,1,'ALT-001','LPT','ALT-001','Laptop Praktik',15,'baik','unit',NULL),(2,1,'ALT-002','MSE','ALT-002','Mouse USB',15,'baik','unit',NULL),(3,2,'ALT-003','RTR','ALT-003','Router MikroTik',5,'baik','unit',NULL),(4,2,'ALT-004','SWT','ALT-004','Switch 8 Port',6,'baik','unit',NULL),(5,2,'ALT-005','TLS','ALT-005','Crimping Tool',8,'baik','unit',NULL),(6,3,'ALT-006','MTR','ALT-006','Multimeter Digital',6,'baik','unit',NULL),(7,3,'ALT-007','TLS','ALT-007','Solder Set',5,'rusak ringan','unit',NULL),(8,4,'ALT-008','PRJ','ALT-008','Proyektor',3,'baik','unit',NULL),(9,1,'ALT-009','KBD','ALT-009','Keyboard USB',11,'baik','unit',NULL),(16,1,'ALT-010','PC','ALT-010','PC GAMING',11,'baik','unit','PC GAMING'),(17,5,'ALT-011','PRBT','ALT-011','MEJA',5,'baik','unit','KAYU JATI');
/*!40000 ALTER TABLE `alat` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_alat_bi_barcode` BEFORE INSERT ON `alat` FOR EACH ROW BEGIN
  IF NEW.barcode IS NULL OR TRIM(NEW.barcode) = '' THEN
    SET NEW.barcode = NEW.kode_alat;
  END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_alat_bu_cek_stok` BEFORE UPDATE ON `alat` FOR EACH ROW BEGIN
  IF NEW.stok < 0 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Stok alat tidak boleh negatif';
  END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `alat_unit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `alat_unit` (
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
  CONSTRAINT `fk_unit_alat` FOREIGN KEY (`id_alat`) REFERENCES `alat` (`id_alat`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=59 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `alat_unit` WRITE;
/*!40000 ALTER TABLE `alat_unit` DISABLE KEYS */;
INSERT INTO `alat_unit` VALUES (1,1,'LPT-0001','SN-LPT24-001',2024,'Lab RPL 1','RPL1-M01','unit','tersedia','baik','Unit meja praktik 01','2026-12-01 01:07:14','2026-12-01 01:07:14'),(2,1,'LPT-0002','SN-LPT24-002',2024,'Lab RPL 1','RPL1-M02','unit','tersedia','baik','Unit meja praktik 02','2026-12-01 01:07:14','2026-12-01 01:07:14'),(3,3,'RTR-0001','MK-RB941-001',2024,'Lab Jaringan','JRG-R01','unit','tersedia','baik','Router praktik siswa','2026-12-01 01:07:14','2026-12-01 01:07:14'),(4,4,'SWT-0001','TP-SG108-001',2024,'Lab Jaringan','JRG-R01','unit','tersedia','baik','Switch 8 port','2026-12-01 01:07:14','2026-12-01 01:07:14'),(5,6,'MTR-0001','FLUKE-115-01',2023,'Lab Elektronika','ELK-M01','unit','dipinjam','baik','Dipinjam oleh Andi Pratama','2026-12-01 01:07:14','2026-12-01 01:07:14'),(6,8,'PRJ-0001','EPS-EBX51-01',2024,'Lab RPL 1','RPL1-DEPAN','unit','tersedia','baik','Proyektor utama lab','2026-12-01 01:07:14','2026-12-01 01:07:14'),(12,2,'MSE-0001',NULL,2026,'Lab RPL 1','RPL1-M01','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 01:00:33','2026-12-02 01:00:33'),(14,7,'TLS-0001',NULL,2026,'Lab RPL 1','RPL1-M01','unit','tersedia','rusak ringan','Auto-generate dari Cetak Stiker Label','2026-12-02 01:16:03','2026-12-02 01:16:03'),(20,5,'TLS-0002',NULL,2026,'Lab RPL 1','RPL1-M01','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 03:54:56','2026-12-02 03:54:56'),(21,5,'TLS-0003',NULL,2026,'Lab RPL 1','RPL1-M02','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 03:55:00','2026-12-02 03:55:00'),(22,5,'TLS-0004',NULL,2026,'Lab RPL 1','RPL1-M03','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 03:55:00','2026-12-02 03:55:00'),(23,9,'KBD-0001',NULL,2026,'Lab RPL 1','RPL1-M01','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 03:55:11','2026-12-02 03:55:11'),(24,9,'KBD-0002',NULL,2026,'Lab RPL 1','RPL1-M02','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 03:55:34','2026-12-02 03:55:34'),(25,9,'KBD-0003',NULL,2026,'Lab RPL 1','RPL1-M03','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 03:55:37','2026-12-02 03:55:37'),(26,5,'TLS-0005',NULL,2026,'Lab RPL 1','RPL1-M04','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:51','2026-12-02 04:07:51'),(27,5,'TLS-0006',NULL,2026,'Lab RPL 1','RPL1-M05','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:52','2026-12-02 04:07:52'),(28,5,'TLS-0007',NULL,2026,'Lab RPL 1','RPL1-M06','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:52','2026-12-02 04:07:52'),(29,5,'TLS-0008',NULL,2026,'Lab RPL 1','RPL1-M07','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:52','2026-12-02 04:07:52'),(30,5,'TLS-0009',NULL,2026,'Lab RPL 1','RPL1-M08','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:52','2026-12-02 04:07:52'),(31,5,'TLS-0010',NULL,2026,'Lab RPL 1','RPL1-M09','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:52','2026-12-02 04:07:52'),(32,5,'TLS-0011',NULL,2026,'Lab RPL 1','RPL1-M10','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:53','2026-12-02 04:07:53'),(33,5,'TLS-0012',NULL,2026,'Lab RPL 1','RPL1-M11','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:53','2026-12-02 04:07:53'),(34,5,'TLS-0013',NULL,2026,'Lab RPL 1','RPL1-M12','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:53','2026-12-02 04:07:53'),(35,5,'TLS-0014',NULL,2026,'Lab RPL 1','RPL1-M13','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:53','2026-12-02 04:07:53'),(36,5,'TLS-0015',NULL,2026,'Lab RPL 1','RPL1-M14','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:53','2026-12-02 04:07:53'),(37,5,'TLS-0016',NULL,2026,'Lab RPL 1','RPL1-M15','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:53','2026-12-02 04:07:53'),(38,5,'TLS-0017',NULL,2026,'Lab RPL 1','RPL1-M16','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:53','2026-12-02 04:07:53'),(39,5,'TLS-0018',NULL,2026,'Lab RPL 1','RPL1-M17','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:53','2026-12-02 04:07:53'),(40,5,'TLS-0019',NULL,2026,'Lab RPL 1','RPL1-M18','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:53','2026-12-02 04:07:53'),(41,5,'TLS-0020',NULL,2026,'Lab RPL 1','RPL1-M19','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(42,5,'TLS-0021',NULL,2026,'Lab RPL 1','RPL1-M20','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(43,5,'TLS-0022',NULL,2026,'Lab RPL 1','RPL1-M21','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(44,5,'TLS-0023',NULL,2026,'Lab RPL 1','RPL1-M22','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(45,5,'TLS-0024',NULL,2026,'Lab RPL 1','RPL1-M23','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(46,5,'TLS-0025',NULL,2026,'Lab RPL 1','RPL1-M24','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(47,5,'TLS-0026',NULL,2026,'Lab RPL 1','RPL1-M25','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(48,5,'TLS-0027',NULL,2026,'Lab RPL 1','RPL1-M26','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(49,5,'TLS-0028',NULL,2026,'Lab RPL 1','RPL1-M27','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(50,5,'TLS-0029',NULL,2026,'Lab RPL 1','RPL1-M28','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(51,5,'TLS-0030',NULL,2026,'Lab RPL 1','RPL1-M29','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(52,5,'TLS-0031',NULL,2026,'Lab RPL 1','RPL1-M30','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(53,5,'TLS-0032',NULL,2026,'Lab RPL 1','RPL1-M31','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(54,5,'TLS-0033',NULL,2026,'Lab RPL 1','RPL1-M32','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(55,5,'TLS-0034',NULL,2026,'Lab RPL 1','RPL1-M33','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:07:55','2026-12-02 04:07:55'),(56,2,'MSE-0003',NULL,2026,'Lab RPL 1','RPL1-M02','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:09:55','2026-12-02 04:09:55'),(57,16,'PC-0001',NULL,2026,'Lab RPL 1','RPL1-M01','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 04:10:57','2026-12-02 04:10:57'),(58,17,'PRBT-0001',NULL,2026,'Lab RPL 1','RPL1-M01','unit','tersedia','baik','Auto-generate dari Cetak Stiker Label','2026-12-02 06:08:02','2026-12-02 06:08:02');
/*!40000 ALTER TABLE `alat_unit` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `aset_counter`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `aset_counter` (
  `prefix` varchar(10) NOT NULL,
  `last_number` int(11) NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`prefix`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `aset_counter` WRITE;
/*!40000 ALTER TABLE `aset_counter` DISABLE KEYS */;
INSERT INTO `aset_counter` VALUES ('BKS',0,'2026-12-02 05:52:08'),('KBD',3,'2026-12-02 03:55:37'),('KBL',0,'2026-12-02 05:52:08'),('LPT',2,'2026-12-01 01:07:14'),('MON',0,'2026-12-01 01:07:13'),('MSE',3,'2026-12-02 04:09:55'),('MTR',5,'2026-12-02 01:00:24'),('PC',1,'2026-12-02 04:10:57'),('PRBT',1,'2026-12-02 06:08:02'),('PRJ',1,'2026-12-01 01:07:14'),('RTR',1,'2026-12-01 01:07:14'),('SWT',1,'2026-12-01 01:07:14'),('TLS',34,'2026-12-02 04:07:55');
/*!40000 ALTER TABLE `aset_counter` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `aset_prefix`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `aset_prefix` (
  `id_prefix` int(11) NOT NULL AUTO_INCREMENT,
  `prefix` varchar(10) NOT NULL,
  `nama_jenis` varchar(100) NOT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_prefix`),
  UNIQUE KEY `uq_aset_prefix_kode` (`prefix`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `aset_prefix` WRITE;
/*!40000 ALTER TABLE `aset_prefix` DISABLE KEYS */;
INSERT INTO `aset_prefix` VALUES (1,'PC','PC / Komputer Desktop','Unit komputer desktop laboratorium','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(2,'LPT','Laptop / Notebook','Perangkat laptop / notebook praktik','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(3,'MON','Monitor / Display','Layar monitor komputer dan display','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(4,'RTR','Router / Access Point','Perangkat routing dan wireless AP','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(5,'SWT','Switch / Hub Jaringan','Perangkat switch jaringan LAN','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(6,'KBD','Keyboard','Perangkat input keyboard USB/wireless','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(7,'MSE','Mouse','Perangkat input mouse USB/wireless','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(8,'PRJ','Proyektor / Presentasi','LCD proyektor dan perangkat presentasi','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(9,'MTR','Multimeter / Alat Ukur','Alat ukur kelistrikan & elektronika','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(10,'TLS','Perkakas / Solder / Crimping','Peralatan bengkel, crimping tool, solder','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(11,'KBL','Kabel / Adaptor (Bendera)','Kabel LAN/power & adaptor berlabel bendera','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(12,'BKS','Barang Habis Pakai / Boks','Komponen massal / boks habis pakai','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08'),(13,'PRBT','Perabotan / Benda Mati','Meja praktik, kursi, lemari, rak inventaris','aktif','2026-12-02 05:52:08','2026-12-02 05:52:08');
/*!40000 ALTER TABLE `aset_prefix` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `kategori`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `kategori` (
  `id_kategori` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kategori` varchar(50) NOT NULL,
  `kode_kategori` varchar(10) DEFAULT NULL,
  `warna_strip` varchar(20) NOT NULL DEFAULT '#2563eb',
  `deskripsi` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_kategori`),
  UNIQUE KEY `uq_kategori_nama` (`nama_kategori`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `kategori` WRITE;
/*!40000 ALTER TABLE `kategori` DISABLE KEYS */;
INSERT INTO `kategori` VALUES (1,'Komputer','PC','#2563eb','Perangkat komputer dan aksesoris'),(2,'Jaringan','RTR','#0891b2','Perangkat dan peralatan jaringan komputer'),(3,'Elektronika','MTR','#d97706','Alat ukur dan perlengkapan elektronika'),(4,'Presentasi','PRJ','#7c3aed','Perangkat pendukung presentasi'),(5,'Perabotan','PRBT','#753500','Barang mati');
/*!40000 ALTER TABLE `kategori` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `log_aktivitas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `log_aktivitas` (
  `id_log` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) DEFAULT NULL,
  `aktivitas` varchar(100) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_log`),
  KEY `fk_log_user` (`id_user`),
  KEY `idx_log_aktivitas_waktu` (`waktu`),
  CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=234 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `log_aktivitas` WRITE;
/*!40000 ALTER TABLE `log_aktivitas` DISABLE KEYS */;
INSERT INTO `log_aktivitas` VALUES (1,4,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=1, id_alat=3, jumlah=2','2026-11-30 02:39:55'),(2,2,'STATUS DISETUJUI','Perubahan status peminjaman ID=1 dari menunggu menjadi disetujui','2026-11-30 02:40:01'),(3,2,'STATUS DIKEMBALIKAN','Perubahan status peminjaman ID=1 dari disetujui menjadi dikembalikan','2026-11-30 02:40:13'),(4,3,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=2, id_alat=8, jumlah=5','2026-11-30 02:40:39'),(5,2,'STATUS DITOLAK','Perubahan status peminjaman ID=2 dari menunggu menjadi ditolak','2026-11-30 02:40:52'),(6,3,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=3, id_alat=1, jumlah=1','2026-11-30 02:41:01'),(7,3,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=4, id_alat=2, jumlah=1','2026-11-30 02:41:08'),(8,3,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=5, id_alat=4, jumlah=1','2026-11-30 02:41:15'),(9,4,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=6, id_alat=6, jumlah=1','2026-11-30 02:44:15'),(10,1,'LOGIN SISTEM','Administrator admin berhasil masuk ke sistem','2026-12-01 01:07:33'),(11,1,'LOGIN SISTEM','Administrator admin berhasil masuk ke sistem','2026-12-01 23:51:11'),(12,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 00:56:15'),(13,1,'LOGIN SISTEM','Administrator admin berhasil masuk ke sistem','2026-12-02 00:58:03'),(14,1,'TAMBAH ALAT','Menambahkan model ALT-010 - wkwkwk (prefix=MTR, barcode=ALT-010, stok=12)','2026-12-02 00:59:44'),(15,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit wkwkwk (MTR-0002 s.d. MTR-0002) dari halaman Cetak Stiker Label','2026-12-02 01:00:12'),(16,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit wkwkwk (MTR-0003 s.d. MTR-0003) dari halaman Cetak Stiker Label','2026-12-02 01:00:23'),(17,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit wkwkwk (MTR-0004 s.d. MTR-0004) dari halaman Cetak Stiker Label','2026-12-02 01:00:23'),(18,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit wkwkwk (MTR-0005 s.d. MTR-0005) dari halaman Cetak Stiker Label','2026-12-02 01:00:24'),(19,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Mouse USB (MSE-0001 s.d. MSE-0001) dari halaman Cetak Stiker Label','2026-12-02 01:00:33'),(20,1,'TAMBAH ALAT','Menambahkan model ALT-011 - wkwk (prefix=MSE, barcode=ALT-011, stok=12)','2026-12-02 01:01:05'),(21,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit wkwk (MSE-0002 s.d. MSE-0002) dari halaman Cetak Stiker Label','2026-12-02 01:04:06'),(22,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 01:14:59'),(23,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 01:15:04'),(24,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 01:15:07'),(25,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 01:15:09'),(26,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 01:15:13'),(27,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 01:15:32'),(28,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Solder Set (TLS-0001 s.d. TLS-0001) dari halaman Cetak Stiker Label','2026-12-02 01:16:03'),(29,1,'TAMBAH ALAT','Menambahkan model ALT-012 - ssss (prefix=KBD, barcode=ALT-012, stok=12)','2026-12-02 01:16:24'),(30,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit ssss (KBD-0001 s.d. KBD-0001) dari halaman Cetak Stiker Label','2026-12-02 01:16:31'),(31,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit ssss (KBD-0002 s.d. KBD-0002) dari halaman Cetak Stiker Label','2026-12-02 01:16:33'),(32,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit ssss (KBD-0003 s.d. KBD-0003) dari halaman Cetak Stiker Label','2026-12-02 01:16:34'),(33,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit ssss (KBD-0004 s.d. KBD-0004) dari halaman Cetak Stiker Label','2026-12-02 01:16:34'),(34,1,'EDIT ALAT','Memperbarui alat ID=10 (ALT-010 - wkwkwk, stok=12)','2026-12-02 01:17:47'),(35,1,'HAPUS ALAT','Menghapus alat ALT-010 - wkwkwk','2026-12-02 01:29:50'),(36,1,'HAPUS ALAT','Menghapus alat ALT-011 - wkwk','2026-12-02 01:29:57'),(37,1,'HAPUS ALAT','Menghapus alat ALT-012 - ssss','2026-12-02 01:30:01'),(38,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 01:33:52'),(39,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 01:34:34'),(40,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 01:34:59'),(41,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 01:35:33'),(42,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 01:35:48'),(52,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 01:41:47'),(53,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 01:42:03'),(54,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 01:45:56'),(55,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 01:45:58'),(56,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 01:46:48'),(57,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 01:46:50'),(58,7,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=11, id_alat=9, jumlah=1','2026-12-02 01:47:02'),(59,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 01:47:04'),(60,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 01:47:07'),(61,6,'STATUS DISETUJUI','Perubahan status peminjaman ID=11 dari menunggu menjadi disetujui','2026-12-02 01:47:17'),(62,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 01:47:19'),(63,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 01:47:21'),(64,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 01:48:41'),(65,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 01:48:43'),(66,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 01:55:02'),(67,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 01:55:04'),(68,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 02:03:45'),(69,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 02:03:49'),(70,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 02:11:04'),(71,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 02:11:07'),(72,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 02:11:21'),(73,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 02:11:23'),(74,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 02:21:06'),(75,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 02:21:09'),(76,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 02:22:45'),(77,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 02:22:56'),(81,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 02:24:26'),(82,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 02:24:36'),(86,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 02:25:44'),(87,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 02:25:54'),(88,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 02:31:43'),(89,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 02:31:45'),(90,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 02:31:59'),(91,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 02:32:02'),(92,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 02:33:22'),(93,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 02:33:24'),(94,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 02:39:27'),(95,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 02:44:54'),(96,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 02:45:03'),(97,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 02:45:29'),(100,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 03:16:09'),(101,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 03:16:15'),(102,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 03:16:45'),(103,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 03:16:46'),(104,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 03:18:05'),(105,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 03:18:42'),(106,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 03:18:43'),(107,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 03:20:15'),(108,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 03:20:16'),(109,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 03:24:29'),(110,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 03:25:23'),(111,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 03:25:23'),(112,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 03:25:24'),(113,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 03:25:31'),(114,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 03:25:36'),(115,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 03:33:01'),(116,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 03:33:04'),(117,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 03:33:24'),(118,9,'LOGIN SISTEM','Peminjam mikail berhasil masuk ke sistem','2026-12-02 03:34:09'),(119,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 03:34:33'),(120,9,'LOGOUT SISTEM','User mikail keluar dari sistem','2026-12-02 03:35:56'),(121,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 03:35:58'),(122,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 03:36:27'),(123,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 03:36:29'),(124,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 03:48:40'),(125,9,'LOGIN SISTEM','Peminjam mikail berhasil masuk ke sistem','2026-12-02 03:48:49'),(126,9,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=14, id_alat=9, jumlah=1','2026-12-02 03:49:27'),(127,9,'LOGOUT SISTEM','User mikail keluar dari sistem','2026-12-02 03:49:34'),(128,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 03:49:36'),(129,6,'STATUS DISETUJUI','Perubahan status peminjaman ID=14 dari menunggu menjadi disetujui','2026-12-02 03:49:51'),(130,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 03:50:09'),(131,9,'LOGIN SISTEM','Peminjam mikail berhasil masuk ke sistem','2026-12-02 03:50:16'),(132,6,'STATUS DIKEMBALIKAN','Perubahan status peminjaman ID=14 dari disetujui menjadi dikembalikan','2026-12-02 03:50:31'),(133,9,'PENGEMBALIAN MANDIRI','Pengembalian mandiri peminjaman ID=14','2026-12-02 03:50:31'),(134,9,'LOGOUT SISTEM','User mikail keluar dari sistem','2026-12-02 03:50:44'),(135,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 03:50:46'),(136,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 03:51:10'),(137,9,'LOGIN SISTEM','Peminjam mikail berhasil masuk ke sistem','2026-12-02 03:51:18'),(138,9,'LOGOUT SISTEM','User mikail keluar dari sistem','2026-12-02 03:54:46'),(139,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 03:54:48'),(140,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0002 s.d. TLS-0002) dari halaman Cetak Stiker Label','2026-12-02 03:54:57'),(141,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0003 s.d. TLS-0003) dari halaman Cetak Stiker Label','2026-12-02 03:55:00'),(142,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0004 s.d. TLS-0004) dari halaman Cetak Stiker Label','2026-12-02 03:55:00'),(143,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Keyboard USB (KBD-0001 s.d. KBD-0001) dari halaman Cetak Stiker Label','2026-12-02 03:55:11'),(144,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Keyboard USB (KBD-0002 s.d. KBD-0002) dari halaman Cetak Stiker Label','2026-12-02 03:55:34'),(145,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Keyboard USB (KBD-0003 s.d. KBD-0003) dari halaman Cetak Stiker Label','2026-12-02 03:55:37'),(146,1,'TAMBAH KATEGORI','Menambahkan kategori Perabotan (kode=PRBT)','2026-12-02 04:00:58'),(147,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0005 s.d. TLS-0005) dari halaman Cetak Stiker Label','2026-12-02 04:07:51'),(148,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0006 s.d. TLS-0006) dari halaman Cetak Stiker Label','2026-12-02 04:07:52'),(149,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0007 s.d. TLS-0007) dari halaman Cetak Stiker Label','2026-12-02 04:07:52'),(150,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0008 s.d. TLS-0008) dari halaman Cetak Stiker Label','2026-12-02 04:07:52'),(151,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0009 s.d. TLS-0009) dari halaman Cetak Stiker Label','2026-12-02 04:07:52'),(152,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0010 s.d. TLS-0010) dari halaman Cetak Stiker Label','2026-12-02 04:07:52'),(153,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0011 s.d. TLS-0011) dari halaman Cetak Stiker Label','2026-12-02 04:07:53'),(154,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0012 s.d. TLS-0012) dari halaman Cetak Stiker Label','2026-12-02 04:07:53'),(155,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Crimping Tool (TLS-0013 s.d. TLS-0013) dari halaman Cetak Stiker Label','2026-12-02 04:07:53'),(156,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 6 unit Crimping Tool (TLS-0014 s.d. TLS-0019) dari halaman Cetak Stiker Label','2026-12-02 04:07:53'),(157,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 15 unit Crimping Tool (TLS-0020 s.d. TLS-0034) dari halaman Cetak Stiker Label','2026-12-02 04:07:55'),(158,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit Mouse USB (MSE-0003 s.d. MSE-0003) dari halaman Cetak Stiker Label','2026-12-02 04:09:55'),(159,1,'TAMBAH ALAT','Menambahkan model ALT-010 - PC GAMING (prefix=PC, barcode=ALT-010, stok=12)','2026-12-02 04:10:50'),(160,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit PC GAMING (PC-0001 s.d. PC-0001) dari halaman Cetak Stiker Label','2026-12-02 04:10:57'),(165,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 04:31:44'),(166,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 04:31:44'),(169,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 04:32:43'),(170,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 04:32:46'),(171,7,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=18, id_alat=1, jumlah=1','2026-12-02 04:33:38'),(172,7,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=19, id_alat=5, jumlah=1','2026-12-02 04:33:38'),(173,7,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=20, id_alat=6, jumlah=1','2026-12-02 04:33:38'),(174,7,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=21, id_alat=9, jumlah=1','2026-12-02 04:33:38'),(175,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 04:33:41'),(176,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 04:33:43'),(178,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 04:33:50'),(179,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 04:33:50'),(181,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 04:34:12'),(182,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 04:34:12'),(183,6,'PENOLAKAN PENGEMBALIAN','Menolak pengajuan pengembalian ID=2: Uji penolakan','2026-12-02 04:34:16'),(184,6,'STATUS DITOLAK','Perubahan status peminjaman ID=21 dari menunggu menjadi ditolak','2026-12-02 04:34:20'),(185,6,'STATUS DITOLAK','Perubahan status peminjaman ID=20 dari menunggu menjadi ditolak','2026-12-02 04:34:29'),(186,6,'STATUS DITOLAK','Perubahan status peminjaman ID=19 dari menunggu menjadi ditolak','2026-12-02 04:34:44'),(187,6,'STATUS DITOLAK','Perubahan status peminjaman ID=18 dari menunggu menjadi ditolak','2026-12-02 04:34:57'),(188,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 04:35:00'),(189,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 04:35:09'),(190,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 04:35:34'),(191,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 04:35:34'),(192,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 04:41:50'),(193,9,'LOGIN SISTEM','Peminjam mikail berhasil masuk ke sistem','2026-12-02 04:41:57'),(194,9,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=23, id_alat=16, jumlah=1','2026-12-02 04:42:10'),(195,9,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=24, id_alat=6, jumlah=1','2026-12-02 04:42:16'),(196,9,'LOGOUT SISTEM','User mikail keluar dari sistem','2026-12-02 04:42:18'),(197,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 04:42:20'),(198,6,'STATUS DISETUJUI','Perubahan status peminjaman ID=24 dari menunggu menjadi disetujui','2026-12-02 04:42:35'),(199,6,'STATUS DISETUJUI','Perubahan status peminjaman ID=23 dari menunggu menjadi disetujui','2026-12-02 04:42:37'),(200,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 04:43:06'),(201,9,'LOGIN SISTEM','Peminjam mikail berhasil masuk ke sistem','2026-12-02 04:43:16'),(202,9,'PENGAJUAN PENGEMBALIAN','Pengajuan pengembalian mandiri peminjaman ID=24','2026-12-02 04:43:51'),(203,9,'LOGOUT SISTEM','User mikail keluar dari sistem','2026-12-02 04:43:56'),(204,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 04:43:57'),(205,6,'STATUS DIKEMBALIKAN','Perubahan status peminjaman ID=24 dari disetujui menjadi dikembalikan','2026-12-02 04:44:08'),(206,6,'PERSETUJUAN PENGEMBALIAN','Menyetujui pengembalian peminjaman ID=24','2026-12-02 04:44:08'),(207,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 04:44:23'),(208,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 04:44:26'),(209,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 04:48:02'),(210,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 04:48:02'),(211,7,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=25, id_alat=5, jumlah=1','2026-12-02 04:48:21'),(212,7,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=26, id_alat=9, jumlah=1','2026-12-02 04:48:21'),(213,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 05:28:39'),(214,9,'LOGIN SISTEM','Peminjam mikail berhasil masuk ke sistem','2026-12-02 05:28:48'),(215,9,'LOGOUT SISTEM','User mikail keluar dari sistem','2026-12-02 05:35:44'),(216,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 05:35:50'),(217,7,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=27, id_alat=1, jumlah=1','2026-12-02 05:35:55'),(218,7,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID=28, id_alat=2, jumlah=1','2026-12-02 05:35:55'),(219,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 05:40:24'),(220,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 05:40:27'),(221,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 05:40:33'),(222,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 05:40:36'),(223,1,'EDIT ALAT','Memperbarui alat ID=1 (ALT-001 - Laptop Praktik, stok=15)','2026-12-02 05:59:11'),(224,1,'LOGOUT SISTEM','User admin keluar dari sistem','2026-12-02 05:59:25'),(225,6,'LOGIN SISTEM','Petugas petugas berhasil masuk ke sistem','2026-12-02 05:59:28'),(226,6,'LOGOUT SISTEM','User petugas keluar dari sistem','2026-12-02 06:00:25'),(227,7,'LOGIN SISTEM','Peminjam siswa berhasil masuk ke sistem','2026-12-02 06:00:27'),(228,7,'LOGOUT SISTEM','User siswa keluar dari sistem','2026-12-02 06:00:55'),(229,1,'LOGIN SISTEM','Admin admin berhasil masuk ke sistem','2026-12-02 06:00:59'),(230,1,'TAMBAH ALAT','Menambahkan model ALT-011 - MEJA (prefix=PRBT, barcode=ALT-011, stok=5)','2026-12-02 06:07:57'),(231,1,'AUTO GENERATE UNIT LABEL','Menambahkan otomatis 1 unit MEJA (PRBT-0001 s.d. PRBT-0001) dari halaman Cetak Stiker Label','2026-12-02 06:08:02');
/*!40000 ALTER TABLE `log_aktivitas` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `opname_detail`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `opname_detail` (
  `id_opname_detail` int(11) NOT NULL AUTO_INCREMENT,
  `id_opname` int(11) NOT NULL,
  `id_unit` int(11) NOT NULL,
  `hasil` enum('cocok','pindah_lokasi','rusak','hilang') NOT NULL DEFAULT 'cocok',
  `lokasi_ditemukan` varchar(60) DEFAULT NULL,
  `kondisi_ditemukan` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `catatan` varchar(255) DEFAULT NULL,
  `waktu_scan` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_opname_detail`),
  UNIQUE KEY `uq_opname_unit` (`id_opname`,`id_unit`),
  KEY `fk_od_unit` (`id_unit`),
  CONSTRAINT `fk_od_sesi` FOREIGN KEY (`id_opname`) REFERENCES `opname_sesi` (`id_opname`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_od_unit` FOREIGN KEY (`id_unit`) REFERENCES `alat_unit` (`id_unit`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `opname_detail` WRITE;
/*!40000 ALTER TABLE `opname_detail` DISABLE KEYS */;
/*!40000 ALTER TABLE `opname_detail` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `opname_sesi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `opname_sesi` (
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
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `opname_sesi` WRITE;
/*!40000 ALTER TABLE `opname_sesi` DISABLE KEYS */;
/*!40000 ALTER TABLE `opname_sesi` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `peminjaman`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `peminjaman` (
  `id_peminjaman` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `id_alat` int(11) NOT NULL,
  `id_petugas` int(11) DEFAULT NULL,
  `id_pengajuan` int(11) DEFAULT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `tgl_pengajuan` datetime NOT NULL DEFAULT current_timestamp(),
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dikembalikan') NOT NULL DEFAULT 'menunggu',
  `catatan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_peminjaman`),
  KEY `fk_pinjam_user` (`id_user`),
  KEY `fk_pinjam_alat` (`id_alat`),
  KEY `fk_pinjam_petugas` (`id_petugas`),
  KEY `idx_peminjaman_status` (`status`),
  KEY `idx_peminjaman_pengajuan` (`id_pengajuan`),
  CONSTRAINT `fk_peminjaman_pengajuan` FOREIGN KEY (`id_pengajuan`) REFERENCES `peminjaman_pengajuan` (`id_pengajuan`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pinjam_alat` FOREIGN KEY (`id_alat`) REFERENCES `alat` (`id_alat`) ON UPDATE CASCADE,
  CONSTRAINT `fk_pinjam_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pinjam_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=31 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `peminjaman` WRITE;
/*!40000 ALTER TABLE `peminjaman` DISABLE KEYS */;
INSERT INTO `peminjaman` VALUES (1,4,3,2,NULL,2,'2026-11-30 09:39:55','2026-11-30','2026-12-02','dikembalikan',NULL),(2,3,8,2,NULL,5,'2026-11-30 09:40:39','2026-11-30','2026-12-02','ditolak','Stok tidak mencukupi'),(3,3,1,NULL,NULL,1,'2026-11-30 09:41:01','2026-11-30','2026-12-03','menunggu',NULL),(4,3,2,NULL,NULL,1,'2026-11-30 09:41:08','2026-11-30','2026-12-03','menunggu',NULL),(5,3,4,NULL,NULL,1,'2026-11-30 09:41:15','2026-11-30','2026-12-03','menunggu',NULL),(6,4,6,2,NULL,1,'2026-11-30 09:44:15','2026-11-20','2026-11-25','disetujui',NULL),(11,7,9,6,NULL,1,'2026-12-02 08:47:02','2026-12-02','2026-12-05','disetujui',NULL),(14,9,9,6,NULL,1,'2026-12-02 10:49:27','2026-12-02','2026-12-05','dikembalikan',NULL),(18,7,1,6,2,1,'2026-12-02 11:33:38','2026-12-02','2026-12-05','ditolak','kosong'),(19,7,5,6,2,1,'2026-12-02 11:33:38','2026-12-02','2026-12-05','ditolak','kosong'),(20,7,6,6,2,1,'2026-12-02 11:33:38','2026-12-02','2026-12-05','ditolak','kosong'),(21,7,9,6,2,1,'2026-12-02 11:33:38','2026-12-02','2026-12-05','ditolak','kosong'),(23,9,16,6,3,1,'2026-12-02 11:42:10','2026-12-02','2026-12-05','disetujui',NULL),(24,9,6,6,4,1,'2026-12-02 11:42:16','2026-12-02','2026-12-05','dikembalikan',NULL);
/*!40000 ALTER TABLE `peminjaman` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_peminjaman_ai_log` AFTER INSERT ON `peminjaman` FOR EACH ROW BEGIN
  INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
  VALUES (
    NEW.id_user,
    'PENGAJUAN PEMINJAMAN',
    CONCAT('Pengajuan peminjaman ID=', NEW.id_peminjaman, ', id_alat=', NEW.id_alat, ', jumlah=', NEW.jumlah)
  );
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_peminjaman_au_log` AFTER UPDATE ON `peminjaman` FOR EACH ROW BEGIN
  IF OLD.status <> NEW.status THEN
    INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
    VALUES (
      COALESCE(NEW.id_petugas, NEW.id_user),
      CONCAT('STATUS ', UPPER(NEW.status)),
      CONCAT('Perubahan status peminjaman ID=', NEW.id_peminjaman, ' dari ', OLD.status, ' menjadi ', NEW.status)
    );
  END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `peminjaman_pengajuan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `peminjaman_pengajuan` (
  `id_pengajuan` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `tgl_pengajuan` datetime NOT NULL DEFAULT current_timestamp(),
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  PRIMARY KEY (`id_pengajuan`),
  KEY `idx_pengajuan_user` (`id_user`),
  CONSTRAINT `fk_pengajuan_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `peminjaman_pengajuan` WRITE;
/*!40000 ALTER TABLE `peminjaman_pengajuan` DISABLE KEYS */;
INSERT INTO `peminjaman_pengajuan` VALUES (2,7,'2026-12-02 11:33:38','2026-12-02','2026-12-05'),(3,9,'2026-12-02 11:42:10','2026-12-02','2026-12-05'),(4,9,'2026-12-02 11:42:16','2026-12-02','2026-12-05');
/*!40000 ALTER TABLE `peminjaman_pengajuan` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `peminjaman_unit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `peminjaman_unit` (
  `id_peminjaman_unit` int(11) NOT NULL AUTO_INCREMENT,
  `id_peminjaman` int(11) NOT NULL,
  `id_unit` int(11) NOT NULL,
  PRIMARY KEY (`id_peminjaman_unit`),
  UNIQUE KEY `uq_pu_pair` (`id_peminjaman`,`id_unit`),
  KEY `idx_pu_peminjaman` (`id_peminjaman`),
  KEY `idx_pu_unit` (`id_unit`),
  CONSTRAINT `fk_pu_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pu_unit` FOREIGN KEY (`id_unit`) REFERENCES `alat_unit` (`id_unit`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `peminjaman_unit` WRITE;
/*!40000 ALTER TABLE `peminjaman_unit` DISABLE KEYS */;
INSERT INTO `peminjaman_unit` VALUES (1,6,5);
/*!40000 ALTER TABLE `peminjaman_unit` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `pengembalian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pengembalian` (
  `id_pengembalian` int(11) NOT NULL AUTO_INCREMENT,
  `id_peminjaman` int(11) NOT NULL,
  `id_petugas` int(11) DEFAULT NULL,
  `tgl_kembali` date NOT NULL,
  `kondisi_kembali` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `hari_terlambat` int(11) NOT NULL DEFAULT 0,
  `denda` decimal(10,2) NOT NULL DEFAULT 0.00,
  `catatan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_pengembalian`),
  UNIQUE KEY `uq_kembali_peminjaman` (`id_peminjaman`),
  KEY `fk_kembali_petugas` (`id_petugas`),
  CONSTRAINT `fk_kembali_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  CONSTRAINT `fk_kembali_pinjam` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pengembalian` WRITE;
/*!40000 ALTER TABLE `pengembalian` DISABLE KEYS */;
INSERT INTO `pengembalian` VALUES (1,1,2,'2026-12-06','baik',4,16000.00,NULL),(6,14,NULL,'2026-12-02','baik',0,0.00,NULL),(8,24,6,'2026-12-02','baik',0,0.00,NULL);
/*!40000 ALTER TABLE `pengembalian` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_pengembalian_ai` AFTER INSERT ON `pengembalian` FOR EACH ROW BEGIN
  DECLARE v_id_alat INT;
  DECLARE v_jumlah INT;

  SELECT id_alat, jumlah
    INTO v_id_alat, v_jumlah
  FROM peminjaman
  WHERE id_peminjaman = NEW.id_peminjaman;

  UPDATE alat
     SET stok = stok + v_jumlah
   WHERE id_alat = v_id_alat;

  UPDATE peminjaman
     SET status = 'dikembalikan'
   WHERE id_peminjaman = NEW.id_peminjaman;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `pengembalian_pengajuan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pengembalian_pengajuan` (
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
  KEY `fk_pengembalian_pengajuan_petugas` (`id_petugas`),
  CONSTRAINT `fk_pengembalian_pengajuan_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pengembalian_pengajuan_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pengembalian_pengajuan_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pengembalian_pengajuan` WRITE;
/*!40000 ALTER TABLE `pengembalian_pengajuan` DISABLE KEYS */;
INSERT INTO `pengembalian_pengajuan` VALUES (3,24,9,'2026-12-02','baik','disetujui',0,0.00,NULL,6,'2026-12-02 11:43:51','2026-12-02 11:44:08');
/*!40000 ALTER TABLE `pengembalian_pengajuan` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id_user` int(11) NOT NULL AUTO_INCREMENT,
  `nama_lengkap` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','petugas','peminjam') NOT NULL DEFAULT 'peminjam',
  `no_telp` varchar(15) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'Administrator Uji','admin','$2y$10$vlAo99DDI.kiDb.NwgmsvuRQakT9qhlmcvIiiI.UMXuqkveGKtYzW','admin','081200000001','aktif','2026-11-30 02:36:26'),(2,'Budi Petugas','petugas1','2dad904f71aa0dcf6ea1addaa084a5865ffe448e4d3f900668e1cc7e7b6153d7','petugas','081200000002','aktif','2026-11-30 02:36:26'),(3,'Siti Aminah','siswa1','ca82d8a67832679fdc39c9156f087e31236b833ee7371eb3d6e081aeb90016c9','peminjam','081200000003','aktif','2026-11-30 02:36:26'),(4,'Andi Pratama','siswa2','ca82d8a67832679fdc39c9156f087e31236b833ee7371eb3d6e081aeb90016c9','peminjam','081200000004','aktif','2026-11-30 02:36:26'),(6,'Petugas Uji','petugas','$2y$10$aSuLRcgXFya4hlpjgZEBiOA0W2WdwnqUdSW1mfXxR0/0Z3DdUBsaS','petugas',NULL,'aktif','2026-12-02 01:12:47'),(7,'Peminjam Uji','siswa','$2y$10$GT8qjwYpCIxVCyKFKkDg7uOeoYbq4Cps923GQdatzLhaoZuOVqrPS','peminjam',NULL,'aktif','2026-12-02 01:12:47'),(9,'mikail','mikail','$2y$10$uxWqph04vj7uSofhI92OmOURjj3AtW1uRDgWeFn/N0oCp/C.Uf95a','peminjam','098786776','aktif','2026-12-02 03:33:59');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `v_inventaris_alat`;
/*!50001 DROP VIEW IF EXISTS `v_inventaris_alat`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_inventaris_alat` AS SELECT
 1 AS `id_alat`,
  1 AS `kode_alat`,
  1 AS `barcode`,
  1 AS `nama_alat`,
  1 AS `nama_kategori`,
  1 AS `kondisi`,
  1 AS `stok_tersedia`,
  1 AS `sedang_dipinjam`,
  1 AS `total_aset` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_laporan_peminjaman`;
/*!50001 DROP VIEW IF EXISTS `v_laporan_peminjaman`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_laporan_peminjaman` AS SELECT
 1 AS `id_peminjaman`,
  1 AS `peminjam`,
  1 AS `nama_alat`,
  1 AS `nama_kategori`,
  1 AS `jumlah`,
  1 AS `tgl_pinjam`,
  1 AS `tgl_kembali_rencana`,
  1 AS `tgl_kembali`,
  1 AS `denda`,
  1 AS `status` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_unit_aset`;
/*!50001 DROP VIEW IF EXISTS `v_unit_aset`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_unit_aset` AS SELECT
 1 AS `id_unit`,
  1 AS `id_alat`,
  1 AS `kode_aset`,
  1 AS `nomor_seri`,
  1 AS `tahun_perolehan`,
  1 AS `lokasi`,
  1 AS `kode_meja`,
  1 AS `tingkat_label`,
  1 AS `status_unit`,
  1 AS `kondisi`,
  1 AS `catatan`,
  1 AS `created_at`,
  1 AS `kode_alat`,
  1 AS `barcode_pabrik`,
  1 AS `nama_alat`,
  1 AS `kode_aset_prefix`,
  1 AS `id_kategori`,
  1 AS `nama_kategori`,
  1 AS `kode_kategori`,
  1 AS `warna_strip` */;
SET character_set_client = @saved_cs_client;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP FUNCTION IF EXISTS `fn_hitung_denda` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = cp850 */ ;
/*!50003 SET character_set_results = cp850 */ ;
/*!50003 SET collation_connection  = cp850_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_hitung_denda`(`p_rencana` DATE,
    `p_kembali` DATE,
    `p_jumlah` INT
) RETURNS decimal(10,2)
    DETERMINISTIC
BEGIN
    DECLARE v_selisih_hari INT;
    SET v_selisih_hari = DATEDIFF(p_kembali, p_rencana);

    IF v_selisih_hari > 0 THEN
        RETURN v_selisih_hari * p_jumlah * 2000;
    END IF;

    RETURN 0;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP FUNCTION IF EXISTS `fn_pinjam_aktif` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = cp850 */ ;
/*!50003 SET character_set_results = cp850 */ ;
/*!50003 SET collation_connection  = cp850_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_pinjam_aktif`(`p_id_user` INT) RETURNS int(11)
    READS SQL DATA
BEGIN
  DECLARE v_jumlah_aktif INT;

  SELECT COUNT(*)
    INTO v_jumlah_aktif
  FROM peminjaman
  WHERE id_user = p_id_user
    AND status IN ('menunggu', 'disetujui');

  RETURN v_jumlah_aktif;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50001 DROP VIEW IF EXISTS `v_inventaris_alat`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_inventaris_alat` AS select `a`.`id_alat` AS `id_alat`,`a`.`kode_alat` AS `kode_alat`,`a`.`barcode` AS `barcode`,`a`.`nama_alat` AS `nama_alat`,`k`.`nama_kategori` AS `nama_kategori`,`a`.`kondisi` AS `kondisi`,`a`.`stok` AS `stok_tersedia`,coalesce(`p_aktif`.`dipinjam`,0) AS `sedang_dipinjam`,`a`.`stok` + coalesce(`p_aktif`.`dipinjam`,0) AS `total_aset` from ((`alat` `a` join `kategori` `k` on(`a`.`id_kategori` = `k`.`id_kategori`)) left join (select `peminjaman`.`id_alat` AS `id_alat`,sum(`peminjaman`.`jumlah`) AS `dipinjam` from `peminjaman` where `peminjaman`.`status` = 'disetujui' group by `peminjaman`.`id_alat`) `p_aktif` on(`a`.`id_alat` = `p_aktif`.`id_alat`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_laporan_peminjaman`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_laporan_peminjaman` AS select `p`.`id_peminjaman` AS `id_peminjaman`,`u`.`nama_lengkap` AS `peminjam`,`a`.`nama_alat` AS `nama_alat`,`k`.`nama_kategori` AS `nama_kategori`,`p`.`jumlah` AS `jumlah`,`p`.`tgl_pinjam` AS `tgl_pinjam`,`p`.`tgl_kembali_rencana` AS `tgl_kembali_rencana`,`pg`.`tgl_kembali` AS `tgl_kembali`,coalesce(`pg`.`denda`,0) AS `denda`,`p`.`status` AS `status` from ((((`peminjaman` `p` join `users` `u` on(`p`.`id_user` = `u`.`id_user`)) join `alat` `a` on(`p`.`id_alat` = `a`.`id_alat`)) join `kategori` `k` on(`a`.`id_kategori` = `k`.`id_kategori`)) left join `pengembalian` `pg` on(`p`.`id_peminjaman` = `pg`.`id_peminjaman`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_unit_aset`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_unit_aset` AS select `u`.`id_unit` AS `id_unit`,`u`.`id_alat` AS `id_alat`,`u`.`kode_aset` AS `kode_aset`,`u`.`nomor_seri` AS `nomor_seri`,`u`.`tahun_perolehan` AS `tahun_perolehan`,`u`.`lokasi` AS `lokasi`,`u`.`kode_meja` AS `kode_meja`,`u`.`tingkat_label` AS `tingkat_label`,`u`.`status_unit` AS `status_unit`,`u`.`kondisi` AS `kondisi`,`u`.`catatan` AS `catatan`,`u`.`created_at` AS `created_at`,`a`.`kode_alat` AS `kode_alat`,`a`.`barcode` AS `barcode_pabrik`,`a`.`nama_alat` AS `nama_alat`,`a`.`kode_aset_prefix` AS `kode_aset_prefix`,`k`.`id_kategori` AS `id_kategori`,`k`.`nama_kategori` AS `nama_kategori`,`k`.`kode_kategori` AS `kode_kategori`,`k`.`warna_strip` AS `warna_strip` from ((`alat_unit` `u` join `alat` `a` on(`u`.`id_alat` = `a`.`id_alat`)) join `kategori` `k` on(`a`.`id_kategori` = `k`.`id_kategori`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

