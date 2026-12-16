-- 012_perbaikan_kolom_qris.sql
-- Perbaikan database yang menjalankan versi lama 010_admin_evaluasi.sql:
-- kolom snapshot QRIS pada tagihan belum ada, sementara trigger persetujuan
-- dan halaman pembayaran sudah membacanya (error 1054 pada persetujuan).
-- Aditif dan idempoten; tidak mengubah trigger maupun data lama.

SET time_zone = '+07:00';

DROP PROCEDURE IF EXISTS velora_fix_payment_column_012;

DELIMITER //
CREATE PROCEDURE velora_fix_payment_column_012(IN tbl VARCHAR(64), IN col VARCHAR(64), IN ddl TEXT)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tbl AND COLUMN_NAME = col
    ) THEN
        SET @sql = CONCAT('ALTER TABLE `', tbl, '` ADD COLUMN `', col, '` ', ddl);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END //
DELIMITER ;

CALL velora_fix_payment_column_012('booking_payment', 'gambar_qris_snapshot', 'VARCHAR(255) NULL');

DROP PROCEDURE velora_fix_payment_column_012;
