    <div class="pos-layout"><div class="panel"><div class="panel-head"><div><h3>Pilih Produk</h3><p>Klik produk untuk memasukkan ke keranjang</p></div></div>
    <input id="productSearch" class="search-input" placeholder="Cari produk...">
    <div class="product-grid" id="productGrid"><?php foreach($products as $p): ?><button type="button" class="product-tile" data-id="<?=$p['id']?>" data-code="<?=e(strtolower($p['kode_produk']))?>" data-name="<?=e(strtolower($p['nama_produk']))?>" data-price="<?=$p['harga']?>" data-stock="<?=$p['stok']?>" data-title="<?=e($p['nama_produk'])?>"><span class="tile-icon">◇</span><b><?=e($p['nama_produk'])?></b><small><?=e($p['kode_produk'])?> · Stok <?=e($p['stok'])?></small><strong><?=rupiah($p['harga'])?></strong></button><?php endforeach; ?></div>
    <?php if(!$products): ?><div class="empty">Belum ada produk dengan stok tersedia. Admin perlu menambahkan produk terlebih dahulu.</div><?php endif; ?></div>
    <div class="panel cart-panel"><div class="panel-head"><div><h3>Keranjang</h3><p>Rincian belanja pelanggan</p></div><button type="button" class="link-danger" id="clearCart">Kosongkan</button></div>
    <div id="cartItems" class="cart-items"><div class="empty">Belum ada produk dipilih.</div></div>
    <form method="post" id="checkoutForm" class="checkout-form"><?=csrf_field()?><input type="hidden" name="action" value="checkout"><input type="hidden" name="cart_json" id="cartJson">
    <label>Pelanggan</label><select name="pelanggan_id"><option value="">Pelanggan umum</option><?php foreach($customers as $c): ?><option value="<?=$c['id']?>"><?=e($c['nama_pelanggan'])?></option><?php endforeach; ?></select>
    <label>Metode Pembayaran</label><select name="metode_pembayaran" id="paymentMethod"><option>Tunai</option><option>QRIS</option><option>Transfer</option><option>Debit</option></select>
    <label>Diskon</label><div style="display:flex;gap:8px"><select name="diskon_tipe" id="discountType" style="flex:0 0 40%"><option value="nominal">Rp</option><option value="persen">%</option></select><input type="number" name="diskon_nilai" id="discountInput" min="0" step="any" value="0"></div>
    <div class="total-row"><span>Subtotal</span><strong id="subTotal">Rp 0</strong></div>
    <div class="total-row"><span>Diskon</span><strong id="discountTotal">- Rp 0</strong></div>
    <?php if(PPN_PERSEN > 0): ?><div class="total-row"><span>PPN (<?=e(rtrim(rtrim(number_format(PPN_PERSEN,2,'.',''),'0'),'.'))?>%)</span><strong id="taxTotal">Rp 0</strong></div><?php endif; ?>
    <div class="total-row"><span>Total</span><strong id="grandTotal">Rp 0</strong></div>
    <label>Uang Dibayar (Rp)</label><input type="number" name="bayar" id="paidInput" min="0" value="0" required>
    <div class="total-row change"><span>Kembalian</span><strong id="changeTotal">Rp 0</strong></div>
    <button class="btn primary full" type="submit" id="checkoutButton" disabled>Proses Pembayaran</button></form></div></div>
    <script>
    const PPN = <?=json_encode((float)PPN_PERSEN)?>;
    const cart = {};
    const fmt = n => 'Rp ' + Number(n).toLocaleString('id-ID', {maximumFractionDigits: 0});
    const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const $ = id => document.getElementById(id);
    const itemsEl = $('cartItems');

    // Ringkasan angka: sama dengan rumus di server (Transaksi::hitungTotal).
    function calc() {
      const subtotal = Object.values(cart).reduce((s, p) => s + p.price * p.qty, 0);
      const nilai = Math.max(0, Number($('discountInput').value || 0));
      let diskon = $('discountType').value === 'persen'
        ? Math.round(subtotal * Math.min(nilai, 100) / 100)
        : Math.round(nilai);
      diskon = Math.min(diskon, subtotal);
      const pajak = Math.round((subtotal - diskon) * PPN / 100);
      return {subtotal, diskon, pajak, total: subtotal - diskon + pajak};
    }

    function renderCart() {
      let html = '';
      Object.values(cart).forEach(p => {
        html += `<div class="cart-line"><div><b>${esc(p.title)}</b><small>${fmt(p.price)} × ${p.qty}</small></div><div class="qty"><button type="button" data-id="${esc(p.id)}" data-delta="-1">−</button><b>${p.qty}</b><button type="button" data-id="${esc(p.id)}" data-delta="1">+</button></div><strong>${fmt(p.price * p.qty)}</strong></div>`;
      });
      itemsEl.innerHTML = html || '<div class="empty">Belum ada produk dipilih.</div>';
      $('cartJson').value = JSON.stringify(Object.values(cart).map(p => ({id: p.id, qty: p.qty})));
      updateTotals();
    }

    function updateTotals() {
      const t = calc();
      $('subTotal').textContent = fmt(t.subtotal);
      $('discountTotal').textContent = '- ' + fmt(t.diskon);
      if ($('taxTotal')) $('taxTotal').textContent = fmt(t.pajak);
      $('grandTotal').textContent = fmt(t.total);

      const cash = $('paymentMethod').value === 'Tunai';
      $('paidInput').readOnly = !cash;
      if (!cash) $('paidInput').value = t.total;          // non-tunai: dibayar pas
      const paid = Number($('paidInput').value || 0);
      $('changeTotal').textContent = fmt(Math.max(0, paid - t.total));
      $('checkoutButton').disabled = t.total <= 0;
    }

    document.querySelectorAll('.product-tile').forEach(btn => btn.addEventListener('click', () => {
      const id = btn.dataset.id, stock = Number(btn.dataset.stock);
      if (!cart[id]) cart[id] = {id, title: btn.dataset.title, price: Number(btn.dataset.price), qty: 0, stock};
      if (cart[id].qty < stock) cart[id].qty++;
      else alert('Jumlah melebihi stok tersedia.');
      renderCart();
    }));
    itemsEl.addEventListener('click', ev => {
      const b = ev.target.closest('button[data-id]'); if (!b) return;
      const p = cart[b.dataset.id]; p.qty += Number(b.dataset.delta);
      if (p.qty <= 0) delete cart[b.dataset.id];
      else if (p.qty > p.stock) { p.qty = p.stock; alert('Stok tidak mencukupi.'); }
      renderCart();
    });
    $('clearCart').addEventListener('click', () => { Object.keys(cart).forEach(k => delete cart[k]); renderCart(); });
    ['paidInput', 'discountInput'].forEach(id => $(id).addEventListener('input', updateTotals));
    ['paymentMethod', 'discountType'].forEach(id => $(id).addEventListener('change', updateTotals));
    $('productSearch').addEventListener('input', ev => {
      const q = ev.target.value.toLowerCase();
      document.querySelectorAll('.product-tile').forEach(b => b.hidden = !(b.dataset.name.includes(q) || b.dataset.code.includes(q)));
    });
    $('checkoutForm').addEventListener('submit', ev => {
      if (!Object.keys(cart).length) { ev.preventDefault(); alert('Keranjang masih kosong.'); return; }
      const t = calc();
      if ($('discountType').value === 'persen' && Number($('discountInput').value) > 100) {
        ev.preventDefault(); alert('Diskon persen maksimal 100%.'); return;
      }
      if (t.total <= 0) { ev.preventDefault(); alert('Total transaksi harus lebih dari nol.'); return; }
      if ($('paymentMethod').value === 'Tunai' && Number($('paidInput').value) < t.total) {
        ev.preventDefault(); alert('Uang pembayaran kurang.');
      }
    });
    renderCart();
    </script>
