-- 006_rating_tiket.sql
-- Rating User, tiket masuk QR, check-in, dan penyelesaian pemesanan.
-- Aditif dan aman dijalankan berulang; tidak menghapus riwayat yang sudah ada.

SET time_zone = '+07:00';

DROP PROCEDURE IF EXISTS velora_add_column_006;

DELIMITER //
CREATE PROCEDURE velora_add_column_006(IN tbl VARCHAR(64), IN col VARCHAR(64), IN ddl TEXT)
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

CALL velora_add_column_006('booking', 'jam_keluar_aktual', 'DATETIME NULL');
CALL velora_add_column_006('booking', 'terlambat', 'TINYINT(1) NOT NULL DEFAULT 0');

DROP PROCEDURE velora_add_column_006;

CREATE TABLE IF NOT EXISTS booking_ticket (
    id_ticket          BIGINT        NOT NULL AUTO_INCREMENT,
    id_booking         BIGINT        NOT NULL,
    token_hash         CHAR(64)      NOT NULL,
    token_ciphertext   TEXT          NOT NULL,
    checked_in_at      DATETIME      NULL,
    checked_in_by      BIGINT        NULL,
    checked_out_at     DATETIME      NULL,
    checked_out_by     BIGINT        NULL,
    email_status       VARCHAR(20)   NOT NULL DEFAULT 'belum_dikirim',
    email_attempts     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    email_attempted_at DATETIME      NULL,
    email_sent_at      DATETIME      NULL,
    email_error        VARCHAR(500)  NULL,
    created_at         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_ticket),
    UNIQUE KEY uq_booking_ticket_booking (id_booking),
    UNIQUE KEY uq_booking_ticket_token (token_hash),
    KEY idx_booking_ticket_email (email_status, email_attempted_at),
    CONSTRAINT fk_booking_ticket_booking FOREIGN KEY (id_booking)
        REFERENCES booking (id_booking) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_booking_ticket_checkin_user FOREIGN KEY (checked_in_by)
        REFERENCES users (id_user) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_booking_ticket_checkout_user FOREIGN KEY (checked_out_by)
        REFERENCES users (id_user) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_booking_ticket_email_status CHECK (
        email_status IN ('belum_dikirim', 'mengirim', 'terkirim', 'gagal')
    ),
    CONSTRAINT chk_booking_ticket_checkout CHECK (
        checked_out_at IS NULL OR checked_in_at IS NOT NULL
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS rating (
    id_rating   BIGINT        NOT NULL AUTO_INCREMENT,
    id_booking  BIGINT        NOT NULL,
    id_user     BIGINT        NOT NULL,
    id_room     INT           NOT NULL,
    nilai       TINYINT UNSIGNED NOT NULL,
    aspek       JSON          NULL,
    ulasan      VARCHAR(500)  NOT NULL DEFAULT '',
    created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_rating),
    UNIQUE KEY uq_rating_booking (id_booking),
    KEY idx_rating_room_created (id_room, created_at),
    KEY idx_rating_user_created (id_user, created_at),
    CONSTRAINT fk_rating_booking FOREIGN KEY (id_booking)
        REFERENCES booking (id_booking) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_rating_user FOREIGN KEY (id_user)
        REFERENCES users (id_user) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_rating_room FOREIGN KEY (id_room)
        REFERENCES room (id_room) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_rating_value CHECK (nilai BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
