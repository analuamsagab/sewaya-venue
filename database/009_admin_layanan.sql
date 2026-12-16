-- 009_admin_layanan.sql
-- Katalog add-on global, metadata paket konsumsi, dan kebijakan vendor global.
-- Data lama dan snapshot booking tetap disimpan.

SET time_zone = '+07:00';

CREATE TABLE IF NOT EXISTS service_addon (
    id_addon            BIGINT          NOT NULL AUTO_INCREMENT,
    nama                VARCHAR(100)    NOT NULL,
    kategori            VARCHAR(60)     NOT NULL,
    deskripsi           TEXT            NOT NULL,
    harga_satuan        DECIMAL(12,2)   NOT NULL DEFAULT 0,
    satuan              VARCHAR(30)     NOT NULL DEFAULT 'unit',
    satuan_stok         VARCHAR(30)     NOT NULL DEFAULT 'unit',
    stok_total          INT UNSIGNED    NOT NULL DEFAULT 0,
    stok_tak_terbatas   TINYINT(1)      NOT NULL DEFAULT 0,
    tersedia            TINYINT(1)      NOT NULL DEFAULT 1,
    aktif               TINYINT(1)      NOT NULL DEFAULT 1,
    konflik_data        TINYINT(1)      NOT NULL DEFAULT 0,
    perlu_verifikasi    TINYINT(1)      NOT NULL DEFAULT 0,
    created_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_addon),
    UNIQUE KEY uq_service_addon_identity (nama, satuan, harga_satuan),
    KEY idx_service_addon_status (aktif, tersedia),
    CONSTRAINT chk_service_addon_price CHECK (harga_satuan >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP PROCEDURE IF EXISTS velora_admin_layanan_column_009;

DELIMITER //
CREATE PROCEDURE velora_admin_layanan_column_009(IN tbl VARCHAR(64), IN col VARCHAR(64), IN ddl TEXT)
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

CALL velora_admin_layanan_column_009('booking_item', 'id_addon', 'BIGINT NULL');
CALL velora_admin_layanan_column_009('consumption_package', 'kategori', 'VARCHAR(60) NULL');
CALL velora_admin_layanan_column_009('consumption_package', 'menu', 'TEXT NULL');
CALL velora_admin_layanan_column_009('consumption_package', 'catatan', 'TEXT NULL');
CALL velora_admin_layanan_column_009('consumption_package', 'minimum_porsi', 'INT UNSIGNED NOT NULL DEFAULT 1');

DROP PROCEDURE velora_admin_layanan_column_009;

DROP PROCEDURE IF EXISTS velora_admin_layanan_rel_009;

DELIMITER //
CREATE PROCEDURE velora_admin_layanan_rel_009()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'booking_item' AND INDEX_NAME = 'idx_booking_item_addon_global'
    ) THEN
        ALTER TABLE booking_item ADD KEY idx_booking_item_addon_global (id_addon);
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'booking_item' AND CONSTRAINT_NAME = 'fk_booking_item_addon_global'
    ) THEN
        ALTER TABLE booking_item ADD CONSTRAINT fk_booking_item_addon_global
            FOREIGN KEY (id_addon) REFERENCES service_addon (id_addon)
            ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END //
DELIMITER ;

CALL velora_admin_layanan_rel_009();
DROP PROCEDURE velora_admin_layanan_rel_009;

-- Entri lama per ruangan digabung menjadi inventaris global. Karena asalnya
-- data demo, item impor harus ditinjau dan diaktifkan Admin sebelum ditawarkan.
INSERT INTO service_addon
    (nama, kategori, deskripsi, harga_satuan, satuan, satuan_stok, stok_total,
     stok_tak_terbatas, tersedia, aktif, konflik_data, perlu_verifikasi)
SELECT g.nama, 'Belum dikategorikan', '', g.harga, g.satuan, g.satuan, g.stok,
       0, 0, 1,
       ((SELECT COUNT(DISTINCT LOWER(TRIM(r2.satuan)), r2.harga_satuan)
         FROM room_addon r2 WHERE LOWER(TRIM(r2.nama)) = g.nama_normal) > 1),
       1
FROM (
    SELECT LOWER(TRIM(nama)) AS nama_normal,
           MIN(nama) AS nama,
           MIN(satuan) AS satuan,
           harga_satuan AS harga,
           SUM(stok_total) AS stok
    FROM room_addon
    GROUP BY LOWER(TRIM(nama)), LOWER(TRIM(satuan)), harga_satuan
) AS g
WHERE NOT EXISTS (
    SELECT 1 FROM service_addon a
    WHERE LOWER(TRIM(a.nama)) = g.nama_normal
      AND LOWER(TRIM(a.satuan)) = LOWER(TRIM(g.satuan))
      AND a.harga_satuan = g.harga
);

-- Hubungkan item lama ke katalog baru untuk perhitungan stok lintas ruangan.
-- id_room_addon dan seluruh snapshot tetap dipertahankan sebagai data historis.
UPDATE booking_item bi
JOIN room_addon lama ON lama.id_room_addon = bi.id_room_addon
JOIN service_addon global
  ON LOWER(TRIM(global.nama)) = LOWER(TRIM(lama.nama))
 AND LOWER(TRIM(global.satuan)) = LOWER(TRIM(lama.satuan))
 AND global.harga_satuan = lama.harga_satuan
SET bi.id_addon = global.id_addon
WHERE bi.id_addon IS NULL AND bi.jenis = 'addon';

-- Kebijakan vendor memuat teks yang lebih panjang daripada nilai konfigurasi lain.
ALTER TABLE app_setting MODIFY COLUMN nilai TEXT NOT NULL;

INSERT INTO app_setting (kunci, nilai)
VALUES ('vendor_policy_configured', '0')
ON DUPLICATE KEY UPDATE kunci = VALUES(kunci);
