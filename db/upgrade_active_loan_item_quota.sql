-- Apply once to an existing db_peminjaman_alat database.
-- Active applications count each peminjaman row, including each item in a batch.
USE `db_peminjaman_alat`;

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
