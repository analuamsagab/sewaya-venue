-- Skema dasar untuk database development baru.
-- database/001_init.sql dan 002_katalog.sql menambahkan kolom/tabel aplikasi.

SET time_zone = '+07:00';

CREATE TABLE IF NOT EXISTS role (
    id_role    INT          NOT NULL AUTO_INCREMENT,
    nama_role  VARCHAR(50)  NOT NULL,
    permission JSON         NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_role),
    UNIQUE KEY uq_role_nama (nama_role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS room (
    id_room   INT          NOT NULL AUTO_INCREMENT,
    nama      VARCHAR(100) NOT NULL,
    deskripsi VARCHAR(100) NOT NULL,
    kapasitas INT          NOT NULL,
    PRIMARY KEY (id_room)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS users (
    id_user      BIGINT       NOT NULL AUTO_INCREMENT,
    id_role      INT          NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL,
    email        VARCHAR(100) NOT NULL,
    no_telp      VARCHAR(14)  NOT NULL,
    password     VARCHAR(255) NOT NULL,
    status       VARCHAR(20)  NOT NULL,
    PRIMARY KEY (id_user),
    UNIQUE KEY uq_users_email (email),
    CONSTRAINT fk_users_role FOREIGN KEY (id_role) REFERENCES role (id_role)
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
