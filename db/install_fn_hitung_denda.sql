-- Jalankan pada database db_peminjaman_alat saat fn_hitung_denda belum tersedia.
USE `db_peminjaman_alat`;

DROP FUNCTION IF EXISTS `fn_hitung_denda`;

DELIMITER $$
CREATE FUNCTION `fn_hitung_denda` (
    `p_rencana` DATE,
    `p_kembali` DATE,
    `p_jumlah` INT
)
RETURNS DECIMAL(10,2)
DETERMINISTIC
BEGIN
    DECLARE v_selisih_hari INT;
    SET v_selisih_hari = DATEDIFF(p_kembali, p_rencana);

    IF v_selisih_hari > 0 THEN
        RETURN v_selisih_hari * p_jumlah * 2000;
    END IF;

    RETURN 0;
END$$
DELIMITER ;

SELECT ROUTINE_SCHEMA, ROUTINE_NAME, DATA_TYPE
FROM information_schema.ROUTINES
WHERE ROUTINE_SCHEMA = DATABASE()
  AND ROUTINE_NAME = 'fn_hitung_denda'
  AND ROUTINE_TYPE = 'FUNCTION';

SELECT
    `fn_hitung_denda`('2026-01-03', '2026-01-01', 2) AS kembali_lebih_awal,
    `fn_hitung_denda`('2026-01-01', '2026-01-01', 2) AS kembali_tepat_waktu,
    `fn_hitung_denda`('2026-01-01', '2026-01-03', 2) AS kembali_terlambat;
