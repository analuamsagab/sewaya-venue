-- 004_pemesanan_varian.sql
-- Tarif sesi/harian, opsi tambahan, snapshot biaya, dan biaya layanan yang dapat dikonfigurasi.
-- Aditif dan aman dijalankan berulang; tidak menghapus riwayat pemesanan.

SET time_zone = '+07:00';

DROP PROCEDURE IF EXISTS velora_add_booking_column;

DELIMITER //
CREATE PROCEDURE velora_add_booking_column(IN tbl VARCHAR(64), IN col VARCHAR(64), IN ddl TEXT)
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

CALL velora_add_booking_column('room', 'harga_per_sesi', 'DECIMAL(12,2) NULL DEFAULT NULL');
CALL velora_add_booking_column('room', 'harga_per_hari', 'DECIMAL(12,2) NULL DEFAULT NULL');
CALL velora_add_booking_column('room', 'vendor_luar_diizinkan', 'TINYINT(1) NOT NULL DEFAULT 1');
CALL velora_add_booking_column('room', 'corkage_fee', 'DECIMAL(12,2) NULL DEFAULT NULL');

ALTER TABLE room ALTER COLUMN vendor_luar_diizinkan SET DEFAULT 1;

CALL velora_add_booking_column('booking', 'jenis_sesi', 'VARCHAR(20) NULL');
CALL velora_add_booking_column('booking', 'periode_sesi', 'VARCHAR(20) NULL');
CALL velora_add_booking_column('booking', 'jumlah_hari', 'SMALLINT UNSIGNED NULL');
CALL velora_add_booking_column('booking', 'harga_per_sesi_snapshot', 'DECIMAL(12,2) NULL');
CALL velora_add_booking_column('booking', 'harga_per_hari_snapshot', 'DECIMAL(12,2) NULL');
CALL velora_add_booking_column('booking', 'nilai_sewa_snapshot', 'DECIMAL(12,2) NULL');
CALL velora_add_booking_column('booking', 'diskon_persen_snapshot', 'DECIMAL(5,2) NOT NULL DEFAULT 0');
CALL velora_add_booking_column('booking', 'nilai_diskon_snapshot', 'DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL velora_add_booking_column('booking', 'biaya_layanan_snapshot', 'DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL velora_add_booking_column('booking', 'biaya_addon_snapshot', 'DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL velora_add_booking_column('booking', 'biaya_konsumsi_snapshot', 'DECIMAL(12,2) NULL');
CALL velora_add_booking_column('booking', 'corkage_fee_snapshot', 'DECIMAL(12,2) NULL');
CALL velora_add_booking_column('booking', 'perlu_penawaran', 'TINYINT(1) NOT NULL DEFAULT 0');

DROP PROCEDURE velora_add_booking_column;

CREATE TABLE IF NOT EXISTS room_addon (
    id_room_addon BIGINT       NOT NULL AUTO_INCREMENT,
    id_room       INT          NOT NULL,
    nama          VARCHAR(100) NOT NULL,
    satuan        VARCHAR(30)  NOT NULL,
    harga_satuan  DECIMAL(12,2) NOT NULL,
    stok_total    INT UNSIGNED NOT NULL DEFAULT 0,
    aktif         TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_room_addon),
    UNIQUE KEY uq_room_addon_name (id_room, nama),
    KEY idx_room_addon_active (id_room, aktif),
    CONSTRAINT fk_room_addon_room FOREIGN KEY (id_room)
        REFERENCES room (id_room) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_room_addon_price CHECK (harga_satuan >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS consumption_package (
    id_package       BIGINT       NOT NULL AUTO_INCREMENT,
    nama             VARCHAR(100) NOT NULL,
    harga_per_porsi  DECIMAL(12,2) NULL,
    aktif            TINYINT(1)   NOT NULL DEFAULT 1,
    created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_package),
    UNIQUE KEY uq_consumption_package_name (nama),
    CONSTRAINT chk_consumption_package_price CHECK (harga_per_porsi IS NULL OR harga_per_porsi >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS booking_item (
    id_booking_item          BIGINT        NOT NULL AUTO_INCREMENT,
    id_booking               BIGINT        NOT NULL,
    id_room_addon            BIGINT        NULL,
    id_package               BIGINT        NULL,
    jenis                    VARCHAR(24)   NOT NULL,
    nama_snapshot            VARCHAR(150)  NOT NULL,
    jumlah                   INT UNSIGNED  NOT NULL DEFAULT 1,
    satuan_snapshot          VARCHAR(30)   NULL,
    harga_satuan_snapshot    DECIMAL(12,2) NULL,
    subtotal_snapshot        DECIMAL(12,2) NULL,
    perlu_penawaran          TINYINT(1)    NOT NULL DEFAULT 0,
    metadata                 JSON          NULL,
    created_at               TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_booking_item),
    KEY idx_booking_item_booking (id_booking),
    KEY idx_booking_item_addon (id_room_addon),
    KEY idx_booking_item_package (id_package),
    CONSTRAINT fk_booking_item_booking FOREIGN KEY (id_booking)
        REFERENCES booking (id_booking) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_booking_item_addon FOREIGN KEY (id_room_addon)
        REFERENCES room_addon (id_room_addon) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_booking_item_package FOREIGN KEY (id_package)
        REFERENCES consumption_package (id_package) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_booking_item_quantity CHECK (jumlah > 0),
    CONSTRAINT chk_booking_item_amounts CHECK (
        (harga_satuan_snapshot IS NULL OR harga_satuan_snapshot >= 0)
        AND (subtotal_snapshot IS NULL OR subtotal_snapshot >= 0)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS app_setting (
    kunci       VARCHAR(80)  NOT NULL,
    nilai       VARCHAR(255) NOT NULL,
    updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (kunci)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO app_setting (kunci, nilai)
VALUES ('biaya_layanan', '0')
ON DUPLICATE KEY UPDATE kunci = VALUES(kunci);

-- Tarif add-on adalah angka demo yang telah dipilih; stok dicatat per ruangan.
INSERT INTO room_addon (id_room, nama, satuan, harga_satuan, stok_total)
SELECT r.id_room, 'Proyektor Tambahan', 'sesi', 150000, 3
FROM room r
WHERE NOT EXISTS (
    SELECT 1 FROM room_addon a WHERE a.id_room = r.id_room AND a.nama = 'Proyektor Tambahan'
);
INSERT INTO room_addon (id_room, nama, satuan, harga_satuan, stok_total)
SELECT r.id_room, 'Sound System', 'sesi', 200000, 2
FROM room r
WHERE NOT EXISTS (
    SELECT 1 FROM room_addon a WHERE a.id_room = r.id_room AND a.nama = 'Sound System'
);
INSERT INTO room_addon (id_room, nama, satuan, harga_satuan, stok_total)
SELECT r.id_room, 'Kursi Tambahan', 'kursi', 150000, 24
FROM room r
WHERE NOT EXISTS (
    SELECT 1 FROM room_addon a WHERE a.id_room = r.id_room AND a.nama = 'Kursi Tambahan'
);

-- Harga paket belum diberikan; paket dapat diminta, tetapi memerlukan penawaran Admin.
INSERT INTO consumption_package (nama, harga_per_porsi)
VALUES ('Makan Siang', NULL), ('Snack', NULL), ('Buah-Buahan', NULL), ('Air Mineral', NULL)
ON DUPLICATE KEY UPDATE nama = VALUES(nama);

-- Jangan buat tagihan QRIS untuk permintaan yang masih menunggu harga/validasi opsi.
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
       AND NEW.perlu_penawaran = 0
       AND NOT EXISTS (SELECT 1 FROM booking_payment WHERE id_booking = NEW.id_booking) THEN
        SET batasWaktu = LEAST(DATE_ADD(NEW.disetujui_at, INTERVAL 24 HOUR), NEW.mulai);

        INSERT INTO booking_payment
            (id_booking, nominal, status, nama_merchant, batas_bayar, created_at, updated_at)
        VALUES
            (NEW.id_booking, NEW.total_biaya, 'Belum Dibayar', 'VELORA Demo', batasWaktu, NOW(), NOW());

        SET paymentId = LAST_INSERT_ID();
        INSERT INTO booking_payment_status_log
            (id_payment, status_lama, status_baru, pelaku, catatan, created_at)
        VALUES
            (paymentId, NULL, 'Belum Dibayar', 'Sistem', 'Tagihan dibuat setelah pemesanan disetujui dan harganya final.', NOW());
    END IF;
END //
DELIMITER ;
