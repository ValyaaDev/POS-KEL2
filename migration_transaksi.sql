-- Jalankan SEKALI pada database pos_native yang sudah ada.
-- (Instalasi baru cukup import database.sql yang sudah diperbarui.)
USE pos_native;

ALTER TABLE transaksi
  ADD COLUMN subtotal DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER tanggal_transaksi,
  ADD COLUMN diskon DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER subtotal,
  ADD COLUMN pajak DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER diskon,
  ADD COLUMN status ENUM('selesai','batal') NOT NULL DEFAULT 'selesai' AFTER kembalian,
  ADD COLUMN alasan_batal VARCHAR(255) DEFAULT NULL,
  ADD COLUMN dibatalkan_at DATETIME DEFAULT NULL,
  ADD COLUMN dibatalkan_oleh INT DEFAULT NULL,
  ADD CONSTRAINT fk_transaksi_pembatal FOREIGN KEY (dibatalkan_oleh) REFERENCES users(id);

-- Transaksi lama: subtotal = total (belum ada diskon/pajak)
UPDATE transaksi SET subtotal = total_harga WHERE subtotal = 0;
