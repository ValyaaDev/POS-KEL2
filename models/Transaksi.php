<?php
class Transaksi
{
    private PDO $db;
    public function __construct(PDO $db) { $this->db = $db; }

    /** Ringkasan hari ini (transaksi yang dibatalkan tidak dihitung). */
    public function todaySummary(): array
    {
        return $this->db->query("SELECT COUNT(*) jumlah, COALESCE(SUM(total_harga),0) omzet FROM transaksi WHERE status='selesai' AND DATE(tanggal_transaksi)=CURDATE()")->fetch();
    }

    public function recent(int $limit = 6): array
    {
        return $this->db->query('SELECT t.*,u.nama nama_kasir FROM transaksi t JOIN users u ON u.id=t.user_id ORDER BY t.id DESC LIMIT ' . (int)$limit)->fetchAll();
    }

    public function report(string $from, string $to): array
    {
        $s = $this->db->prepare('SELECT t.*,u.nama nama_kasir,p.nama_pelanggan FROM transaksi t JOIN users u ON u.id=t.user_id LEFT JOIN pelanggan p ON p.id=t.pelanggan_id WHERE DATE(t.tanggal_transaksi) BETWEEN ? AND ? ORDER BY t.id DESC');
        $s->execute([$from, $to]);
        return $s->fetchAll();
    }

    public function find(int $id)
    {
        $s = $this->db->prepare('SELECT t.*,u.nama nama_kasir,p.nama_pelanggan,ub.nama nama_pembatal FROM transaksi t JOIN users u ON u.id=t.user_id LEFT JOIN pelanggan p ON p.id=t.pelanggan_id LEFT JOIN users ub ON ub.id=t.dibatalkan_oleh WHERE t.id=?');
        $s->execute([$id]);
        return $s->fetch();
    }

    public function details(int $transaksiId): array
    {
        $s = $this->db->prepare('SELECT * FROM detail_transaksi WHERE transaksi_id=?');
        $s->execute([$transaksiId]);
        return $s->fetchAll();
    }

    /**
     * Menghitung diskon, pajak, dan total akhir dari subtotal.
     * Urutan: subtotal -> dikurangi diskon -> ditambah PPN dari (subtotal - diskon).
     * Semua dibulatkan ke rupiah penuh.
     *
     * @param string $tipeDiskon 'nominal' (Rp) atau 'persen' (0-100)
     * @return array [diskon, pajak, total]
     */
    public static function hitungTotal(float $subtotal, string $tipeDiskon, float $nilaiDiskon, float $ppnPersen): array
    {
        if ($nilaiDiskon < 0) throw new Exception('Diskon tidak boleh negatif.');
        if ($tipeDiskon === 'persen') {
            if ($nilaiDiskon > 100) throw new Exception('Diskon persen maksimal 100%.');
            $diskon = round($subtotal * $nilaiDiskon / 100, 0);
        } elseif ($tipeDiskon === 'nominal') {
            $diskon = round($nilaiDiskon, 0);
        } else {
            throw new Exception('Tipe diskon tidak valid.');
        }
        if ($diskon > $subtotal) throw new Exception('Diskon tidak boleh melebihi subtotal belanja.');

        $kenaPajak = $subtotal - $diskon;
        $pajak = round($kenaPajak * $ppnPersen / 100, 0);
        $total = $kenaPajak + $pajak;
        if ($total <= 0) throw new Exception('Total transaksi harus lebih dari nol.');

        return [$diskon, $pajak, $total];
    }

    /**
     * Menyimpan transaksi dalam satu database transaction dan mengurangi stok.
     * - Harga selalu diambil dari database (bukan dari browser).
     * - Item produk yang sama digabung, baris produk dikunci berurut id (hindari deadlock & oversell).
     * - Melempar Exception bila data tidak valid; transaksi otomatis di-rollback.
     *
     * @param array $items [['id'=>int,'qty'=>int], ...]
     * @return array [id transaksi, kode transaksi]
     */
    public function checkout(
        int $userId, ?int $customer, string $method, float $paid, array $items,
        string $tipeDiskon = 'nominal', float $nilaiDiskon = 0, float $ppnPersen = 0
    ): array {
        // Gabungkan item yang sama & validasi bentuk data sebelum menyentuh database.
        $merged = [];
        foreach ($items as $item) {
            if (!is_array($item)) throw new Exception('Item transaksi tidak valid.');
            $pid = (int)($item['id'] ?? 0);
            $qty = (int)($item['qty'] ?? 0);
            if ($pid < 1 || $qty < 1) throw new Exception('Item transaksi tidak valid.');
            $merged[$pid] = ($merged[$pid] ?? 0) + $qty;
        }
        if (!$merged) throw new Exception('Keranjang masih kosong.');
        ksort($merged);

        try {
            $this->db->beginTransaction();

            if ($customer !== null) {
                $c = $this->db->prepare('SELECT id FROM pelanggan WHERE id=?');
                $c->execute([$customer]);
                if (!$c->fetch()) throw new Exception('Pelanggan tidak ditemukan.');
            }

            // Kunci & baca produk, hitung subtotal dari harga di database.
            $lock = $this->db->prepare('SELECT id,nama_produk,harga,stok FROM produk WHERE id=? FOR UPDATE');
            $subtotal = 0.0;
            $lines = [];
            foreach ($merged as $pid => $qty) {
                $lock->execute([$pid]);
                $product = $lock->fetch();
                if (!$product) throw new Exception('Produk tidak ditemukan.');
                if ((int)$product['stok'] < $qty) {
                    throw new Exception('Stok ' . $product['nama_produk'] . ' tidak mencukupi (tersisa ' . (int)$product['stok'] . ').');
                }
                $lineTotal = round((float)$product['harga'] * $qty, 2);
                $subtotal += $lineTotal;
                $lines[] = ['product' => $product, 'qty' => $qty, 'subtotal' => $lineTotal];
            }

            [$diskon, $pajak, $total] = self::hitungTotal($subtotal, $tipeDiskon, $nilaiDiskon, $ppnPersen);

            if ($method === 'Tunai') {
                if ($paid < $total) throw new Exception('Uang pembayaran kurang dari total belanja.');
            } else {
                $paid = $total; // non-tunai: dibayar pas
            }
            $change = max(0, $paid - $total);

            // Simpan header transaksi (retry jika kode kebetulan bentrok).
            $insert = $this->db->prepare('INSERT INTO transaksi(kode_transaksi,user_id,pelanggan_id,subtotal,diskon,pajak,total_harga,metode_pembayaran,bayar,kembalian) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $code = '';
            $saved = false;
            for ($try = 0; $try < 5 && !$saved; $try++) {
                $code = 'TRX' . date('YmdHis') . random_int(100, 999);
                try {
                    $insert->execute([$code, $userId, $customer, $subtotal, $diskon, $pajak, $total, $method, $paid, $change]);
                    $saved = true;
                } catch (PDOException $ex) {
                    if ((int)($ex->errorInfo[1] ?? 0) !== 1062) throw $ex; // 1062 = duplicate entry
                }
            }
            if (!$saved) throw new Exception('Gagal membuat kode transaksi, silakan coba lagi.');
            $transactionId = (int)$this->db->lastInsertId();

            // Simpan detail & kurangi stok.
            $detail = $this->db->prepare('INSERT INTO detail_transaksi(transaksi_id,produk_id,nama_produk,jumlah,harga_satuan,subtotal) VALUES(?,?,?,?,?,?)');
            $stock = $this->db->prepare('UPDATE produk SET stok=stok-? WHERE id=?');
            foreach ($lines as $line) {
                $p = $line['product'];
                $detail->execute([$transactionId, $p['id'], $p['nama_produk'], $line['qty'], $p['harga'], $line['subtotal']]);
                $stock->execute([$line['qty'], $p['id']]);
            }

            $this->db->commit();
            return [$transactionId, $code];
        } catch (Throwable $ex) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $ex;
        }
    }

    /**
     * Membatalkan (void) transaksi: stok dikembalikan, status menjadi 'batal'.
     * Data transaksi tidak dihapus agar jejak audit tetap ada.
     */
    public function batal(int $id, int $userId, string $alasan): void
    {
        $alasan = trim($alasan);
        if (mb_strlen($alasan) < 3) throw new Exception('Alasan pembatalan wajib diisi (minimal 3 karakter).');
        if (mb_strlen($alasan) > 255) throw new Exception('Alasan pembatalan maksimal 255 karakter.');

        try {
            $this->db->beginTransaction();

            $s = $this->db->prepare('SELECT id,status FROM transaksi WHERE id=? FOR UPDATE');
            $s->execute([$id]);
            $tr = $s->fetch();
            if (!$tr) throw new Exception('Transaksi tidak ditemukan.');
            if ($tr['status'] === 'batal') throw new Exception('Transaksi ini sudah dibatalkan sebelumnya.');

            // Kembalikan stok, urut id produk agar konsisten dengan checkout.
            $d = $this->db->prepare('SELECT produk_id, SUM(jumlah) qty FROM detail_transaksi WHERE transaksi_id=? GROUP BY produk_id ORDER BY produk_id');
            $d->execute([$id]);
            $restore = $this->db->prepare('UPDATE produk SET stok=stok+? WHERE id=?');
            foreach ($d->fetchAll() as $row) {
                $restore->execute([(int)$row['qty'], (int)$row['produk_id']]);
            }

            $u = $this->db->prepare("UPDATE transaksi SET status='batal', alasan_batal=?, dibatalkan_at=NOW(), dibatalkan_oleh=? WHERE id=?");
            $u->execute([$alasan, $userId, $id]);

            $this->db->commit();
        } catch (Throwable $ex) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $ex;
        }
    }
}
