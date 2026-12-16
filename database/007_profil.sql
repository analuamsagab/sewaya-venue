-- 007_profil.sql
-- Foto profil User dan audit log minimal untuk perubahan profil Admin/Superadmin.
-- Aditif, aman dijalankan berulang, dan tidak menghapus data akun.

SET time_zone = '+07:00';

DROP PROCEDURE IF EXISTS velora_add_column_007;

DELIMITER //
CREATE PROCEDURE velora_add_column_007(IN tbl VARCHAR(64), IN col VARCHAR(64), IN ddl TEXT)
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

CALL velora_add_column_007('users', 'foto_profil', 'VARCHAR(255) NULL');

DROP PROCEDURE velora_add_column_007;

CREATE TABLE IF NOT EXISTS activity_log (
    id_log      BIGINT       NOT NULL AUTO_INCREMENT,
    id_user     BIGINT       NULL,
    nama_aktor  VARCHAR(100) NOT NULL,
    aksi        VARCHAR(80)  NOT NULL,
    detail      JSON         NOT NULL,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_log),
    KEY idx_activity_user_created (id_user, created_at),
    KEY idx_activity_action_created (aksi, created_at),
    CONSTRAINT fk_activity_log_user FOREIGN KEY (id_user)
        REFERENCES users (id_user) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
