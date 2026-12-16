-- 013_notifikasi.sql
-- Menambahkan penanda baca pada riwayat status pembayaran agar perubahan
-- status pembayaran dapat tampil sebagai notifikasi pengguna.
-- Aditif dan idempoten; baris lama ditandai sudah dibaca hanya saat kolom baru dibuat.

SET time_zone = '+07:00';

SET @velora_payment_log_dibaca_baru = (
    SELECT COUNT(*) = 0
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'booking_payment_status_log'
      AND COLUMN_NAME = 'dibaca'
);

DROP PROCEDURE IF EXISTS velora_add_payment_log_dibaca_013;

DELIMITER //
CREATE PROCEDURE velora_add_payment_log_dibaca_013()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'booking_payment_status_log'
          AND COLUMN_NAME = 'dibaca'
    ) THEN
        ALTER TABLE booking_payment_status_log
            ADD COLUMN dibaca TINYINT(1) NOT NULL DEFAULT 0 AFTER catatan,
            ADD KEY idx_payment_logs_unread (dibaca, created_at);
    END IF;
END //
DELIMITER ;

CALL velora_add_payment_log_dibaca_013();

DROP PROCEDURE IF EXISTS velora_add_payment_log_dibaca_013;

UPDATE booking_payment_status_log
SET dibaca = 1
WHERE @velora_payment_log_dibaca_baru = 1;

SET @velora_payment_log_dibaca_baru = NULL;
