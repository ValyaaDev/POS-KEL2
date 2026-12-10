FITUR
- Login Admin dan Kasir berbasis session.
- Dashboard ringkasan omzet, transaksi, jumlah produk, dan stok menipis.
- CRUD kategori, produk, dan pelanggan (khusus admin).
- Kasir: keranjang, hitung total, metode pembayaran, uang bayar, kembalian.
- Checkout menyimpan transaksi dan detail transaksi serta mengurangi stok.
- Laporan berdasarkan rentang tanggal dan cetak struk.
- Diskon (nominal/persen) dan PPN (atur PPN_PERSEN di config.php).
- Pembatalan (void) transaksi oleh admin: stok dikembalikan, data tetap tersimpan untuk audit.
- Harga selalu diambil dari database saat checkout, item produk sama digabung, stok dikunci (anti oversell).
- Prepared statement, password hashing, CSRF token, dan database transaction.

UPGRADE DARI VERSI SEBELUMNYA
Jalankan migration_transaksi.sql satu kali pada database pos_native.

AKUN AWAL
Admin : admin / admin123
Kasir : kasir / kasir123

Catatan:
- Akun awal dibuat otomatis ketika tabel users masih kosong.
- Ganti password akun awal sebelum aplikasi dipakai sungguhan.
- Contoh ini ditujukan untuk pembelajaran/lokal, belum untuk deployment publik.
- Untuk keamanan produksi, tambahkan pengelolaan user, pembatasan akses yang lebih rinci,
  backup database, validasi tambahan, dan konfigurasi HTTPS.

CC : ValyaDev
