-- ============================================================
-- DATABASE: sistem_peminjaman
-- ============================================================
CREATE DATABASE IF NOT EXISTS sistem_peminjaman CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sistem_peminjaman;

-- Tabel Users
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin','user') NOT NULL DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_role (role)
) ENGINE=InnoDB;

-- Pengaturan aplikasi
CREATE TABLE IF NOT EXISTS app_settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Tabel Kategori
CREATE TABLE IF NOT EXISTS kategori (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_kategori VARCHAR(100) NOT NULL,
    deskripsi TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Tabel Barang
CREATE TABLE IF NOT EXISTS barang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kategori_id INT NOT NULL,
    nama_barang VARCHAR(150) NOT NULL,
    deskripsi TEXT,
    stok_total INT NOT NULL DEFAULT 0,
    stok_tersedia INT NOT NULL DEFAULT 0,
    kondisi ENUM('baik','rusak_ringan','rusak_berat') NOT NULL DEFAULT 'baik',
    gambar VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kategori_id) REFERENCES kategori(id) ON DELETE RESTRICT,
    INDEX idx_barang_kategori (kategori_id),
    INDEX idx_barang_stok (stok_tersedia)
) ENGINE=InnoDB;

-- Tabel Peminjaman (header)
CREATE TABLE IF NOT EXISTS peminjaman (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    tanggal_pinjam DATE NOT NULL,
    tanggal_kembali_rencana DATE NOT NULL,
    tanggal_kembali_aktual DATE DEFAULT NULL,
    keperluan TEXT NOT NULL,
    status ENUM('pending','approved','rejected','borrowed','returned') NOT NULL DEFAULT 'pending',
    alasan_penolakan TEXT DEFAULT NULL,
    catatan_pengembalian TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_peminjaman_user (user_id),
    INDEX idx_peminjaman_status (status),
    INDEX idx_peminjaman_dates (tanggal_pinjam, tanggal_kembali_rencana)
) ENGINE=InnoDB;

-- Tabel Detail Peminjaman
CREATE TABLE IF NOT EXISTS peminjaman_detail (
    id INT AUTO_INCREMENT PRIMARY KEY,
    peminjaman_id INT NOT NULL,
    barang_id INT NOT NULL,
    jumlah INT NOT NULL DEFAULT 1,
    FOREIGN KEY (peminjaman_id) REFERENCES peminjaman(id) ON DELETE CASCADE,
    FOREIGN KEY (barang_id) REFERENCES barang(id) ON DELETE RESTRICT,
    INDEX idx_detail_peminjaman (peminjaman_id),
    INDEX idx_detail_barang (barang_id)
) ENGINE=InnoDB;

-- Insert default admin (password: password)
INSERT INTO users (nama, email, password, role) VALUES
('Administrator', 'admin@admin.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin')
ON DUPLICATE KEY UPDATE nama = VALUES(nama);
