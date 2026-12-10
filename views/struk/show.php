<?php if (!$tr): ?><div class="alert danger">Transaksi tidak ditemukan.</div><?php else: ?>
      <?php $batal = ($tr['status'] ?? 'selesai') === 'batal'; ?>
      <div class="receipt-wrap"><div class="receipt"><div class="receipt-center"><div class="brand-icon">P</div><h2>POSKU STORE</h2><p>Struk Pembelian</p><?php if($batal): ?><p><b>*** TRANSAKSI DIBATALKAN ***</b></p><?php endif; ?></div><hr>
      <p>No: <b><?=e($tr['kode_transaksi'])?></b><br>Tanggal: <?=e(date('d/m/Y H:i',strtotime($tr['tanggal_transaksi'])))?><br>Kasir: <?=e($tr['nama_kasir'])?><br>Pelanggan: <?=e($tr['nama_pelanggan']??'Umum')?></p><hr>
      <?php foreach($details as $d): ?><div class="receipt-line"><span><?=e($d['nama_produk'])?><br><?=e($d['jumlah'])?> × <?=rupiah($d['harga_satuan'])?></span><b><?=rupiah($d['subtotal'])?></b></div><?php endforeach; ?>
      <hr>
      <?php if((float)$tr['diskon']>0 || (float)$tr['pajak']>0): ?>
      <div class="receipt-line"><span>Subtotal</span><b><?=rupiah($tr['subtotal'])?></b></div>
      <?php if((float)$tr['diskon']>0): ?><div class="receipt-line"><span>Diskon</span><b>- <?=rupiah($tr['diskon'])?></b></div><?php endif; ?>
      <?php if((float)$tr['pajak']>0): ?><div class="receipt-line"><span>PPN</span><b><?=rupiah($tr['pajak'])?></b></div><?php endif; ?>
      <?php endif; ?>
      <div class="receipt-line"><b>Total</b><b><?=rupiah($tr['total_harga'])?></b></div><div class="receipt-line"><span>Metode</span><b><?=e($tr['metode_pembayaran'])?></b></div><div class="receipt-line"><span>Bayar</span><b><?=rupiah($tr['bayar'])?></b></div><div class="receipt-line"><span>Kembalian</span><b><?=rupiah($tr['kembalian'])?></b></div>
      <?php if($batal): ?><hr><p>Dibatalkan: <?=e(date('d/m/Y H:i',strtotime($tr['dibatalkan_at'])))?><br>Oleh: <?=e($tr['nama_pembatal']??'-')?><br>Alasan: <?=e($tr['alasan_batal'])?></p><?php endif; ?>
      <hr><div class="receipt-center"><b>Terima kasih telah berbelanja!</b></div></div>
      <div class="receipt-actions"><button class="btn primary" onclick="window.print()">Cetak Struk</button><a class="btn light" href="index.php?page=pos">Transaksi Baru</a></div>
      <?php if(!$batal && ($_SESSION['user']['role']??'')==='admin'): ?>
      <form method="post" class="receipt-actions" onsubmit="return confirm('Batalkan transaksi ini? Stok produk akan dikembalikan.');"><?=csrf_field()?><input type="hidden" name="action" value="void_transaction"><input type="hidden" name="id" value="<?=(int)$tr['id']?>"><input type="text" name="alasan" placeholder="Alasan pembatalan" maxlength="255" required><button class="btn light" type="submit">Batalkan Transaksi</button></form>
      <?php endif; ?></div>
<?php endif; ?>
