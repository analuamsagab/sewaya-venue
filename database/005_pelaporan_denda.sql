-- 005_pelaporan_denda.sql
-- Pusat pelaporan, tindak lanjut, denda, dan QRIS simulasi denda.
-- Aditif; tidak mengubah atau menghapus data pemesanan/pembayaran yang ada.

SET time_zone = '+07:00';

CREATE TABLE IF NOT EXISTS laporan (
    id_laporan             BIGINT        NOT NULL AUTO_INCREMENT,
    kode                   VARCHAR(32)   NOT NULL,
    id_pelapor             BIGINT        NOT NULL,
    peran_pelapor          VARCHAR(20)   NOT NULL,
    id_pengguna_terlapor   BIGINT        NULL,
    id_booking             BIGINT        NULL,
    kategori               VARCHAR(40)   NOT NULL,
    deskripsi              TEXT          NOT NULL,
    tanggal_kejadian       DATE          NOT NULL,
    bukti_path             VARCHAR(255)  NULL,
    status                 VARCHAR(20)   NOT NULL DEFAULT 'Menunggu',
    hasil_tindak_lanjut    TEXT          NULL,
    created_at             TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_laporan),
    UNIQUE KEY uq_laporan_kode (kode),
    KEY idx_laporan_status_created (status, created_at),
    KEY idx_laporan_pelapor_created (id_pelapor, created_at),
    KEY idx_laporan_target_created (id_pengguna_terlapor, created_at),
    KEY idx_laporan_booking (id_booking),
    CONSTRAINT fk_laporan_pelapor FOREIGN KEY (id_pelapor)
        REFERENCES users (id_user) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_laporan_target FOREIGN KEY (id_pengguna_terlapor)
        REFERENCES users (id_user) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_laporan_booking FOREIGN KEY (id_booking)
        REFERENCES booking (id_booking) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_laporan_kategori CHECK (kategori IN (
        'Kerusakan', 'Kebersihan', 'Ketidaksesuaian Informasi', 'Pelayanan',
        'Kehilangan', 'Keterlambatan', 'Pelanggaran'
    )),
    CONSTRAINT chk_laporan_status CHECK (status IN ('Menunggu', 'Diproses', 'Selesai')),
    CONSTRAINT chk_laporan_peran CHECK (peran_pelapor IN ('User', 'Admin'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS laporan_status_log (
    id_log          BIGINT       NOT NULL AUTO_INCREMENT,
    id_laporan      BIGINT       NOT NULL,
    status_lama     VARCHAR(20)  NULL,
    status_baru     VARCHAR(20)  NOT NULL,
    id_pelaku       BIGINT       NULL,
    peran_pelaku    VARCHAR(20)  NOT NULL,
    catatan         TEXT         NULL,
    dibaca          TINYINT(1)   NOT NULL DEFAULT 0,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_log),
    KEY idx_laporan_logs_report_time (id_laporan, created_at),
    KEY idx_laporan_logs_unread (dibaca, created_at),
    CONSTRAINT fk_laporan_logs_laporan FOREIGN KEY (id_laporan)
        REFERENCES laporan (id_laporan) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_laporan_logs_pelaku FOREIGN KEY (id_pelaku)
        REFERENCES users (id_user) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_laporan_log_status CHECK (status_baru IN ('Menunggu', 'Diproses', 'Selesai')),
    CONSTRAINT chk_laporan_log_role CHECK (peran_pelaku IN ('User', 'Admin', 'Sistem'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS denda (
    id_denda           BIGINT         NOT NULL AUTO_INCREMENT,
    id_laporan         BIGINT         NOT NULL,
    id_user            BIGINT         NOT NULL,
    nominal            DECIMAL(12,2)  NOT NULL,
    alasan             TEXT           NOT NULL,
    status             VARCHAR(20)    NOT NULL DEFAULT 'Belum Dibayar',
    nama_merchant      VARCHAR(100)   NOT NULL DEFAULT 'VELORA Demo',
    token_hash         CHAR(64)       NULL,
    token_expires_at   DATETIME       NULL,
    token_used_at      DATETIME       NULL,
    lunas_at           DATETIME       NULL,
    ditetapkan_oleh    BIGINT         NOT NULL,
    created_at         TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_denda),
    UNIQUE KEY uq_denda_laporan (id_laporan),
    UNIQUE KEY uq_denda_token (token_hash),
    KEY idx_denda_user_status (id_user, status, created_at),
    CONSTRAINT fk_denda_laporan FOREIGN KEY (id_laporan)
        REFERENCES laporan (id_laporan) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_denda_user FOREIGN KEY (id_user)
        REFERENCES users (id_user) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_denda_admin FOREIGN KEY (ditetapkan_oleh)
        REFERENCES users (id_user) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_denda_amount CHECK (nominal > 0),
    CONSTRAINT chk_denda_status CHECK (status IN ('Belum Dibayar', 'Lunas'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS denda_status_log (
    id_log          BIGINT       NOT NULL AUTO_INCREMENT,
    id_denda        BIGINT       NOT NULL,
    status_lama     VARCHAR(20)  NULL,
    status_baru     VARCHAR(20)  NOT NULL,
    id_pelaku       BIGINT       NULL,
    peran_pelaku    VARCHAR(20)  NOT NULL,
    catatan         VARCHAR(255) NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_log),
    KEY idx_denda_logs_denda_time (id_denda, created_at),
    CONSTRAINT fk_denda_logs_denda FOREIGN KEY (id_denda)
        REFERENCES denda (id_denda) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_denda_logs_pelaku FOREIGN KEY (id_pelaku)
        REFERENCES users (id_user) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_denda_log_status CHECK (status_baru IN ('Belum Dibayar', 'Lunas')),
    CONSTRAINT chk_denda_log_role CHECK (peran_pelaku IN ('User', 'Admin', 'Sistem'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
