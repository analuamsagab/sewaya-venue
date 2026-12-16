-- 008_admin_ruangan.sql
-- Pengelolaan ruangan Admin: status aktif, layout, foto, dan jejak perubahan.
-- Aditif; data pemesanan dan spesifikasi demo yang ada tidak diubah.

SET time_zone = '+07:00';

DROP PROCEDURE IF EXISTS velora_add_room_column_008;

DELIMITER //
CREATE PROCEDURE velora_add_room_column_008(IN col VARCHAR(64), IN ddl TEXT)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'room' AND COLUMN_NAME = col
    ) THEN
        SET @sql = CONCAT('ALTER TABLE `room` ADD COLUMN `', col, '` ', ddl);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END //
DELIMITER ;

CALL velora_add_room_column_008('aktif', 'TINYINT(1) NOT NULL DEFAULT 1');
CALL velora_add_room_column_008('tata_letak', 'JSON NULL');
CALL velora_add_room_column_008('ketentuan_vendor', 'TEXT NULL');
CALL velora_add_room_column_008('spesifikasi_terverifikasi', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL velora_add_room_column_008('created_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
CALL velora_add_room_column_008('updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

DROP PROCEDURE velora_add_room_column_008;

DROP PROCEDURE IF EXISTS velora_add_room_index_008;

DELIMITER //
CREATE PROCEDURE velora_add_room_index_008()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'room' AND INDEX_NAME = 'uq_room_nama'
    ) THEN
        ALTER TABLE room ADD UNIQUE KEY uq_room_nama (nama);
    END IF;
END //
DELIMITER ;

CALL velora_add_room_index_008();
DROP PROCEDURE velora_add_room_index_008;

CREATE TABLE IF NOT EXISTS room_photo (
    id_room_photo BIGINT       NOT NULL AUTO_INCREMENT,
    id_room       INT          NOT NULL,
    foto          VARCHAR(255) NOT NULL,
    urutan        TINYINT UNSIGNED NOT NULL,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_room_photo),
    KEY idx_room_photo_order (id_room, urutan),
    CONSTRAINT fk_room_photo_room_008 FOREIGN KEY (id_room)
        REFERENCES room (id_room) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS room_log (
    id_room_log BIGINT       NOT NULL AUTO_INCREMENT,
    id_room     INT          NOT NULL,
    id_admin    BIGINT       NULL,
    aksi        VARCHAR(24)  NOT NULL,
    status_lama VARCHAR(20)  NULL,
    status_baru VARCHAR(20)  NULL,
    aktif_lama  TINYINT(1)   NULL,
    aktif_baru  TINYINT(1)   NULL,
    catatan     VARCHAR(255) NULL,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_room_log),
    KEY idx_room_log_created (id_room, created_at),
    CONSTRAINT fk_room_log_room_008 FOREIGN KEY (id_room)
        REFERENCES room (id_room) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_room_log_admin_008 FOREIGN KEY (id_admin)
        REFERENCES users (id_user) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
