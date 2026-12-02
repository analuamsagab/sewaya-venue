-- 002_katalog.sql
-- Menambahkan atribut katalog. Data luas dan fasilitas di bawah hanya dummy demo.
-- Nilai yang sudah diisi tidak ditimpa saat migrasi dijalankan ulang.

SET time_zone = '+07:00';

DROP PROCEDURE IF EXISTS sewaya_add_column;

DELIMITER //
CREATE PROCEDURE sewaya_add_column(IN tbl VARCHAR(64), IN col VARCHAR(64), IN ddl TEXT)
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

CALL sewaya_add_column('room', 'luas',      'SMALLINT UNSIGNED NULL');
CALL sewaya_add_column('room', 'fasilitas', 'JSON NULL');

DROP PROCEDURE sewaya_add_column;

UPDATE room
SET luas = COALESCE(luas, CASE id_room
        WHEN 1 THEN 48
        WHEN 2 THEN 180
        WHEN 3 THEN 24
    END),
    fasilitas = COALESCE(fasilitas, CASE id_room
        WHEN 1 THEN JSON_ARRAY('Wi-Fi', 'AC', 'Proyektor', 'Papan tulis')
        WHEN 2 THEN JSON_ARRAY('Wi-Fi', 'AC', 'Proyektor', 'Sound system', 'Panggung')
        WHEN 3 THEN JSON_ARRAY('Wi-Fi', 'AC', 'TV', 'Papan tulis')
    END)
WHERE id_room IN (1, 2, 3)
  AND (luas IS NULL OR fasilitas IS NULL);
