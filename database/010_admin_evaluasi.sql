-- 010_admin_evaluasi.sql
-- Pengaturan QRIS, snapshot gambar pada tagihan baru, dan dukungan fitur evaluasi Admin.
-- Aditif; tagihan dan riwayat lama tetap dipertahankan.

SET time_zone = '+07:00';

DROP PROCEDURE IF EXISTS velora_add_payment_column_010;

DELIMITER //
CREATE PROCEDURE velora_add_payment_column_010(IN tbl VARCHAR(64), IN col VARCHAR(64), IN ddl TEXT)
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

CALL velora_add_payment_column_010('booking_payment', 'gambar_qris_snapshot', 'VARCHAR(255) NULL');

DROP PROCEDURE velora_add_payment_column_010;

INSERT INTO app_setting (kunci, nilai)
VALUES ('qris_nama_merchant', 'VELORA Demo'), ('qris_gambar', '')
ON DUPLICATE KEY UPDATE kunci = VALUES(kunci);

DROP TRIGGER IF EXISTS booking_after_disetujui;

DELIMITER //
CREATE TRIGGER booking_after_disetujui
AFTER UPDATE ON booking
FOR EACH ROW
BEGIN
    DECLARE paymentId BIGINT DEFAULT NULL;
    DECLARE batasWaktu DATETIME;

    IF OLD.status <> 'Disetujui' AND NEW.status = 'Disetujui'
       AND NEW.total_biaya > 0
       AND NOT EXISTS (SELECT 1 FROM booking_payment WHERE id_booking = NEW.id_booking) THEN
        SET batasWaktu = LEAST(DATE_ADD(NEW.disetujui_at, INTERVAL 24 HOUR), NEW.mulai);

        INSERT INTO booking_payment
            (id_booking, nominal, status, nama_merchant, gambar_qris_snapshot, batas_bayar, created_at, updated_at)
        VALUES
            (NEW.id_booking, NEW.total_biaya, 'Belum Dibayar',
             COALESCE((SELECT NULLIF(nilai, '') FROM app_setting WHERE kunci = 'qris_nama_merchant' LIMIT 1), 'VELORA Demo'),
             (SELECT NULLIF(nilai, '') FROM app_setting WHERE kunci = 'qris_gambar' LIMIT 1),
             batasWaktu, NOW(), NOW());

        SET paymentId = LAST_INSERT_ID();
        INSERT INTO booking_payment_status_log
            (id_payment, status_lama, status_baru, pelaku, catatan, created_at)
        VALUES
            (paymentId, NULL, 'Belum Dibayar', 'Sistem', 'Tagihan dibuat setelah pemesanan disetujui.', NOW());
    END IF;
END //
DELIMITER ;
