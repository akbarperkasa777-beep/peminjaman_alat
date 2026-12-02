USE `db_peminjaman_alat`;

ALTER TABLE `pengembalian`
    MODIFY COLUMN `id_petugas` INT(11) NULL DEFAULT NULL;
