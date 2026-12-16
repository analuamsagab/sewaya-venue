-- 003_pemesanan_pembayaran.sql
-- Penambahan alur pemesanan per jam dan QRIS simulasi.
-- Aman dijalankan berulang; tidak menghapus booking atau riwayat yang sudah ada.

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

CALL velora_add_booking_column('booking', 'keperluan', 'TEXT NULL');
CALL velora_add_booking_column('booking', 'jumlah_jam', 'SMALLINT UNSIGNED NULL');
CALL velora_add_booking_column('booking', 'harga_per_jam_snapshot', 'DECIMAL(12,2) NULL');
CALL velora_add_booking_column('booking', 'disetujui_at', 'DATETIME NULL');
CALL velora_add_booking_column('booking', 'alasan_pembatalan', 'TEXT NULL');
CALL velora_add_booking_column('booking_status_log', 'id_pelaku', 'BIGINT NULL');
CALL velora_add_booking_column('booking_status_log', 'pelaku', 'VARCHAR(20) NULL');

DROP PROCEDURE velora_add_booking_column;

-- Data lama tetap menyimpan total_biaya historisnya; durasi dapat diturunkan
-- dari waktu booking, sedangkan snapshot tarif dibiarkan NULL jika tidak diketahui.
UPDATE booking
SET jumlah_jam = TIMESTAMPDIFF(HOUR, mulai, selesai)
WHERE jumlah_jam IS NULL AND TIMESTAMPDIFF(HOUR, mulai, selesai) > 0;

CREATE TABLE IF NOT EXISTS booking_payment (
    id_payment       BIGINT        NOT NULL AUTO_INCREMENT,
    id_booking       BIGINT        NOT NULL,
    nominal          DECIMAL(12,2) NOT NULL,
    status           VARCHAR(30)   NOT NULL DEFAULT 'Belum Dibayar',
    nama_merchant    VARCHAR(100)  NOT NULL DEFAULT 'VELORA Demo',
    batas_bayar      DATETIME      NULL,
    lunas_at         DATETIME      NULL,
    token_hash       CHAR(64)      NULL,
    token_expires_at DATETIME      NULL,
    token_used_at    DATETIME      NULL,
    created_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_payment),
    UNIQUE KEY uq_booking_payment_booking (id_booking),
    KEY idx_booking_payment_status_due (status, batas_bayar),
    KEY idx_booking_payment_token (token_hash),
    CONSTRAINT fk_booking_payment_booking FOREIGN KEY (id_booking)
        REFERENCES booking (id_booking) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_booking_payment_amount CHECK (nominal > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS booking_payment_status_log (
    id_log       BIGINT       NOT NULL AUTO_INCREMENT,
    id_payment   BIGINT       NOT NULL,
    status_lama  VARCHAR(30)  NULL,
    status_baru  VARCHAR(30)  NOT NULL,
    id_pelaku    BIGINT       NULL,
    pelaku       VARCHAR(20)  NOT NULL DEFAULT 'Sistem',
    catatan      VARCHAR(255) NULL,
    created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_log),
    KEY idx_payment_logs_payment_time (id_payment, created_at),
    CONSTRAINT fk_payment_logs_payment FOREIGN KEY (id_payment)
        REFERENCES booking_payment (id_payment) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Persetujuan booking otomatis membentuk snapshot tagihan di transaksi yang sama.
-- Koneksi aplikasi mengatur time_zone ke WIB sebelum menjalankan update status.
DROP TRIGGER IF EXISTS booking_before_disetujui;
DROP TRIGGER IF EXISTS booking_after_disetujui;

DELIMITER //
CREATE TRIGGER booking_before_disetujui
BEFORE UPDATE ON booking
FOR EACH ROW
BEGIN
    IF OLD.status <> 'Disetujui' AND NEW.status = 'Disetujui' THEN
        -- DATETIME booking menggunakan WIB; jangan bergantung pada timezone
        -- koneksi admin/phpMyAdmin yang menjalankan UPDATE.
        SET NEW.disetujui_at = COALESCE(NEW.disetujui_at, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 7 HOUR));
    END IF;
END //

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
            (id_booking, nominal, status, nama_merchant, batas_bayar, created_at, updated_at)
        VALUES
            (NEW.id_booking, NEW.total_biaya, 'Belum Dibayar', 'VELORA Demo', batasWaktu, NOW(), NOW());

        SET paymentId = LAST_INSERT_ID();
        INSERT INTO booking_payment_status_log
            (id_payment, status_lama, status_baru, pelaku, catatan, created_at)
        VALUES
            (paymentId, NULL, 'Belum Dibayar', 'Sistem', 'Tagihan dibuat setelah pemesanan disetujui.', NOW());
    END IF;
END //
DELIMITER ;
