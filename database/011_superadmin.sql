-- 011_superadmin.sql
-- Dukungan fitur Superadmin: pengelolaan akun, konfigurasi sistem,
-- backup & recovery, pelacakan login, dan pembayaran denda via QRIS.
-- Aditif; data lama tetap dipertahankan.

SET time_zone = '+07:00';

DROP PROCEDURE IF EXISTS velora_add_superadmin_column_011;

DELIMITER //
CREATE PROCEDURE velora_add_superadmin_column_011(IN tbl VARCHAR(64), IN col VARCHAR(64), IN ddl TEXT)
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

CALL velora_add_superadmin_column_011('users', 'created_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
CALL velora_add_superadmin_column_011('users', 'updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
CALL velora_add_superadmin_column_011('users', 'deactivated_at', 'DATETIME NULL');
CALL velora_add_superadmin_column_011('users', 'last_login_at', 'DATETIME NULL');
CALL velora_add_superadmin_column_011('users', 'last_login_ip', 'VARCHAR(45) NULL');
CALL velora_add_superadmin_column_011('denda', 'gambar_qris_snapshot', 'VARCHAR(255) NULL');

DROP PROCEDURE velora_add_superadmin_column_011;

CREATE TABLE IF NOT EXISTS `backup` (
    id_backup        BIGINT        NOT NULL AUTO_INCREMENT,
    nama_file        VARCHAR(255)  NOT NULL,
    ukuran           BIGINT        NOT NULL DEFAULT 0,
    checksum_sha256  CHAR(64)      NOT NULL,
    jenis            VARCHAR(30)   NOT NULL DEFAULT 'Penuh',
    status           VARCHAR(20)   NOT NULL DEFAULT 'Berhasil',
    keterangan       VARCHAR(255)  NULL,
    dibuat_oleh      BIGINT        NULL,
    created_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    dipulihkan_at    DATETIME      NULL,
    dipulihkan_oleh  BIGINT        NULL,
    PRIMARY KEY (id_backup),
    KEY idx_backup_created (created_at),
    CONSTRAINT fk_backup_dibuat_oleh FOREIGN KEY (dibuat_oleh)
        REFERENCES users (id_user) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_backup_dipulihkan_oleh FOREIGN KEY (dipulihkan_oleh)
        REFERENCES users (id_user) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO app_setting (kunci, nilai) VALUES
    ('nama_platform', 'VELORA'),
    ('email_notifikasi', 'notifikasi@velora.id'),
    ('zona_waktu', 'Asia/Jakarta'),
    ('maintenance_mode', '0'),
    ('jam_buka_weekday', '07:00'),
    ('jam_tutup_weekday', '21:00'),
    ('jam_buka_weekend', '09:00'),
    ('jam_tutup_weekend', '18:00'),
    ('tutup_hari_libur', '1'),
    ('batas_durasi_jam', '8'),
    ('batas_pemesanan_hari', '30'),
    ('batas_bayar_jam', '24'),
    ('toleransi_keterlambatan_menit', '15'),
    ('tarif_denda_per_jam', '75000'),
    ('diskon_aktif', '1'),
    ('diskon_minimal_jam', '4'),
    ('diskon_persen_harian', '5'),
    ('diskon_persen_full_day', '10'),
    ('diskon_persen_multihari', '10'),
    ('diskon_persen_mingguan', '15'),
    ('diskon_keterangan', 'Diskon berlaku untuk pemesanan yang memenuhi ketentuan durasi minimum.')
ON DUPLICATE KEY UPDATE kunci = VALUES(kunci);

DROP TRIGGER IF EXISTS booking_after_disetujui;

DELIMITER //
CREATE TRIGGER booking_after_disetujui
AFTER UPDATE ON booking
FOR EACH ROW
BEGIN
    DECLARE paymentId BIGINT DEFAULT NULL;
    DECLARE batasWaktu DATETIME;
    DECLARE jamBayar INT DEFAULT 24;

    IF OLD.status <> 'Disetujui' AND NEW.status = 'Disetujui'
       AND NEW.total_biaya > 0
       AND NEW.perlu_penawaran = 0
       AND NOT EXISTS (SELECT 1 FROM booking_payment WHERE id_booking = NEW.id_booking) THEN
        SELECT CAST(nilai AS UNSIGNED) INTO jamBayar
        FROM app_setting WHERE kunci = 'batas_bayar_jam' LIMIT 1;
        SET jamBayar = COALESCE(jamBayar, 24);

        SET batasWaktu = LEAST(DATE_ADD(NEW.disetujui_at, INTERVAL jamBayar HOUR), NEW.mulai);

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
