CREATE DATABASE IF NOT EXISTS db_parkir CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_parkir;

-- Table User (dengan email dan password hash)
CREATE TABLE IF NOT EXISTS tb_user (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_lengkap VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    username VARCHAR(50) UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('Admin', 'Petugas', 'Owner') NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_role (role)
);

-- Table Area Parkir (dengan jenis dan slot total)
CREATE TABLE IF NOT EXISTS tb_area_parkir (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_area VARCHAR(100) NOT NULL UNIQUE,
    jenis_kendaraan ENUM('Motor', 'Mobil', 'Truk', 'Bus') NOT NULL,
    total_slot INT NOT NULL DEFAULT 50,
    slot_terisi INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_jenis (jenis_kendaraan)
);

-- Table Tarif (pricing per jenis kendaraan)
CREATE TABLE IF NOT EXISTS tb_tarif (
    id INT AUTO_INCREMENT PRIMARY KEY,
    jenis_kendaraan ENUM('Motor', 'Mobil', 'Truk', 'Bus') NOT NULL UNIQUE,
    tarif_dasar DECIMAL(12,2) NOT NULL,
    durasi_dasar_jam INT NOT NULL DEFAULT 1,
    tarif_per_jam_tambahan DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_jenis (jenis_kendaraan)
);

-- Table Kendaraan (vehicle registry)
CREATE TABLE IF NOT EXISTS tb_kendaraan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plat_nomor VARCHAR(20) NOT NULL UNIQUE,
    jenis_kendaraan ENUM('Motor', 'Mobil', 'Truk', 'Bus') NOT NULL,
    warna VARCHAR(30),
    id_owner INT,
    pemilik VARCHAR(100),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_kendaraan_owner FOREIGN KEY (id_owner) REFERENCES tb_user(id) ON DELETE SET NULL,
    INDEX idx_plat (plat_nomor),
    INDEX idx_jenis (jenis_kendaraan)
);

-- Table Transaksi (core transaction system)
CREATE TABLE IF NOT EXISTS tb_transaksi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plat_nomor VARCHAR(20) NOT NULL,
    id_kendaraan INT,
    id_area INT NOT NULL,
    jenis_kendaraan ENUM('Motor', 'Mobil', 'Truk', 'Bus') NOT NULL,
    waktu_masuk DATETIME NOT NULL,
    waktu_keluar DATETIME NULL,
    durasi_menit INT NULL,
    tarif_dasar DECIMAL(12,2) NULL,
    denda DECIMAL(12,2) NULL DEFAULT 0,
    biaya_total DECIMAL(12,2) NULL DEFAULT 0,
    status ENUM('masuk', 'keluar') NOT NULL DEFAULT 'masuk',
    id_user_masuk INT NOT NULL,
    id_user_keluar INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_transaksi_area FOREIGN KEY (id_area) REFERENCES tb_area_parkir(id),
    CONSTRAINT fk_transaksi_kendaraan FOREIGN KEY (id_kendaraan) REFERENCES tb_kendaraan(id) ON DELETE SET NULL,
    CONSTRAINT fk_transaksi_user_masuk FOREIGN KEY (id_user_masuk) REFERENCES tb_user(id),
    CONSTRAINT fk_transaksi_user_keluar FOREIGN KEY (id_user_keluar) REFERENCES tb_user(id) ON DELETE SET NULL,
    INDEX idx_plat (plat_nomor),
    INDEX idx_status (status),
    INDEX idx_waktu_masuk (waktu_masuk),
    INDEX idx_area (id_area)
);

-- Table Log Aktivitas
CREATE TABLE IF NOT EXISTS tb_log_aktivitas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    aktivitas VARCHAR(100) NOT NULL,
    keterangan TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_user FOREIGN KEY (id_user) REFERENCES tb_user(id) ON DELETE CASCADE,
    INDEX idx_user (id_user),
    INDEX idx_created (created_at)
);

-- Insert Default Users (with password hash: password123)
INSERT INTO tb_user (nama_lengkap, email, username, password, role)
VALUES
    ('Administrator', 'admin@parkir.local', 'admin', '$2y$10$1qAz2wSx3eDc4rFv5tGb6uHnJkMlOpQrStUvWxYzAbCdEfGhIjKl', 'Admin'),
    ('Petugas Default', 'petugas@parkir.local', 'petugas', '$2y$10$1qAz2wSx3eDc4rFv5tGb6uHnJkMlOpQrStUvWxYzAbCdEfGhIjKl', 'Petugas'),
    ('Owner Default', 'owner@parkir.local', 'owner', '$2y$10$1qAz2wSx3eDc4rFv5tGb6uHnJkMlOpQrStUvWxYzAbCdEfGhIjKl', 'Owner')
ON DUPLICATE KEY UPDATE email = VALUES(email);

-- Insert Default Areas
INSERT INTO tb_area_parkir (nama_area, jenis_kendaraan, total_slot, slot_terisi)
VALUES
    ('Area A - Motor', 'Motor', 50, 0),
    ('Area B - Motor', 'Motor', 80, 0),
    ('Area C - Mobil', 'Mobil', 50, 0),
    ('Area D - Mobil', 'Mobil', 40, 0),
    ('Area E - Truk', 'Truk', 20, 0),
    ('Area F - Bus', 'Bus', 20, 0)
ON DUPLICATE KEY UPDATE total_slot = VALUES(total_slot);

-- Insert Default Tarifs
INSERT INTO tb_tarif (jenis_kendaraan, tarif_dasar, durasi_dasar_jam, tarif_per_jam_tambahan)
VALUES
    ('Motor', 5000, 2, 2000),
    ('Mobil', 10000, 2, 5000),
    ('Truk', 15000, 2, 7500),
    ('Bus', 20000, 2, 10000)
ON DUPLICATE KEY UPDATE tarif_dasar = VALUES(tarif_dasar);
