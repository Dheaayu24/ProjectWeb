<?php
/**
 * View: Halaman Ambil Antrean
 * File: app/views/queues/create.php
 * Variabel dari Controller: $restaurant (array), $user (array|null), $error (string|null)
 */
$title = 'Ambil Antrean – Mochi Mood';
include __DIR__ . '/../layouts/header.php';

$isOpen = ($restaurant['status'] ?? 'open') === 'open';
?>

<div class="container" style="padding: 40px 24px 80px;">
  <div style="max-width: 680px; margin: 0 auto;">
    
    <div style="text-align: center; margin-bottom: 24px;">
      <span class="badge badge-sage" style="margin-bottom: 8px;">🍩 Mochi Mood Queue</span>
      <h1 style="font-size: 28px; color: var(--deep-forest-green); margin-bottom: 4px;">Ambil Antrean</h1>
      <p style="font-size: 14px; color: var(--dark-olive);">Pilih jenis kunjungan dan dapatkan nomor urut Anda.</p>
    </div>

    <div class="card" style="padding: 34px 28px;">
      <?php if (!empty($error)): ?>
        <div class="alert alert-danger">
          <span>⚠️</span>
          <span><?= htmlspecialchars($error) ?></span>
        </div>
      <?php endif; ?>

      <?php if (!$isOpen): ?>
        <div class="alert alert-danger" style="margin-bottom: 20px;">
          <span>🔴</span>
          <span>Maaf, saat ini Mochi Mood sedang tutup dan tidak menerima antrean baru.</span>
        </div>
      <?php endif; ?>

      <form method="POST" action="index.php?url=queues/create">
        <?= Csrf::field() ?>
        <!-- Pilihan Dine-In atau Takeaway -->
        <label class="form-label" style="margin-bottom: 10px;">Pilihan Kunjungan</label>
        <input type="hidden" name="type" id="visit_type_input" value="dine_in">
        
        <div class="type-toggle-group">
          <div class="type-toggle-card active" id="toggle_dine" onclick="QueueBites.setType('dine_in')">
            🍽️ Dine-In<br><small style="font-size: 11.5px; opacity: 0.85;">Makan di Tempat</small>
          </div>
          <div class="type-toggle-card" id="toggle_takeaway" onclick="QueueBites.setType('takeaway')">
            🛍️ Takeaway<br><small style="font-size: 11.5px; opacity: 0.85;">Bawa Pulang</small>
          </div>
        </div>

        <!-- Nama Pemesan -->
        <div class="form-group">
          <label class="form-label">Nama Pemesan</label>
          <input type="text" name="customer_name" class="form-control" placeholder="Nama Anda" required value="<?= htmlspecialchars($user['name'] ?? 'Khansa') ?>">
        </div>

        <!-- Nomor Telepon / WhatsApp -->
        <div class="form-group">
          <label class="form-label">Nomor WhatsApp / HP</label>
          <input type="tel" name="customer_phone" class="form-control" placeholder="08xxxxxxxxxx" required value="<?= htmlspecialchars($user['phone'] ?? '081234567890') ?>">
        </div>

        <!-- Jumlah Pengunjung (Tampil saat Dine-In) -->
        <div class="form-group" id="people_count_wrapper">
          <label class="form-label">Jumlah Pengunjung</label>
          <select name="people_count" class="form-control">
            <option value="1">1 Orang (Solo)</option>
            <option value="2" selected>2 Orang (Duet)</option>
            <option value="3">3 Orang</option>
            <option value="4">4 Orang (Family Table)</option>
            <option value="5">5 Orang</option>
            <option value="6">6+ Orang (Rombongan Besar)</option>
          </select>
        </div>

        <!-- Pilih Pesanan Menu (Pre-Order) -->
        <?php if (!empty($menuItems)): ?>
          <div style="margin-top: 24px; padding-top: 20px; border-top: 1px dashed var(--border-color);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 8px; flex-wrap: wrap;">
              <div>
                <label class="form-label" style="margin-bottom: 2px;">Pilih Pesanan Menu (Pre-Order)</label>
                <div style="font-size: 12px; color: var(--dark-olive);">Opsional — pesan dulu agar sampai di cafe tinggal ambil.</div>
              </div>
              <span class="badge badge-sage" id="preorder_summary_badge" style="font-size: 12px;">0 Item • Rp 0</span>
            </div>

            <div style="max-height: 320px; overflow-y: auto; display: flex; flex-direction: column; gap: 10px; padding-right: 4px;">
              <?php foreach ($menuItems as $item): ?>
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 12px; background: var(--soft-white);">
                  <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
                    <img src="<?= htmlspecialchars($item['image_url']) ?>" alt="<?= htmlspecialchars($item['name']) ?>" style="width: 46px; height: 46px; border-radius: 10px; object-fit: cover; flex-shrink: 0;">
                    <div style="min-width: 0;">
                      <div style="font-size: 13.5px; font-weight: 700; color: var(--deep-forest-green); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                        <?= htmlspecialchars($item['name']) ?>
                      </div>
                      <div style="font-size: 12px; font-weight: 600; color: var(--dark-olive);">
                        Rp <?= number_format((int)$item['price'], 0, ',', '.') ?>
                      </div>
                    </div>
                  </div>

                  <div style="display: flex; align-items: center; gap: 6px; flex-shrink: 0;">
                    <button type="button" class="btn btn-white btn-sm" style="padding: 4px 10px; min-width: 30px;" onclick="updatePreorderQty(<?= (int)$item['id'] ?>, -1)">−</button>
                    <input type="number"
                           name="items[<?= (int)$item['id'] ?>]"
                           id="qty_item_<?= (int)$item['id'] ?>"
                           class="preorder-qty-input"
                           data-price="<?= (int)$item['price'] ?>"
                           value="0"
                           min="0"
                           max="50"
                           onchange="recalcPreorder()"
                           style="width: 44px; text-align: center; border: 1px solid var(--border-color); border-radius: 8px; padding: 4px 2px; font-weight: 700; font-size: 13px;">
                    <button type="button" class="btn btn-secondary btn-sm" style="padding: 4px 10px; min-width: 30px;" onclick="updatePreorderQty(<?= (int)$item['id'] ?>, 1)">+</button>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <script>
            function updatePreorderQty(itemId, delta) {
              var input = document.getElementById('qty_item_' + itemId);
              if (!input) return;
              var val = parseInt(input.value || '0', 10) + delta;
              if (val < 0) val = 0;
              if (val > 50) val = 50;
              input.value = val;
              recalcPreorder();
            }

            function recalcPreorder() {
              var inputs = document.querySelectorAll('.preorder-qty-input');
              var totalQty = 0;
              var totalPrice = 0;
              inputs.forEach(function(inp) {
                var q = Math.max(0, parseInt(inp.value || '0', 10));
                var p = parseInt(inp.getAttribute('data-price') || '0', 10);
                totalQty += q;
                totalPrice += q * p;
              });
              var badge = document.getElementById('preorder_summary_badge');
              if (badge) {
                badge.textContent = totalQty + ' Item • Rp ' + totalPrice.toLocaleString('id-ID');
              }
            }
          </script>
        <?php endif; ?>

        <!-- Tombol Konfirmasi Antrean -->
        <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top: 14px;" <?= !$isOpen ? 'disabled style="opacity:0.6; cursor:not-allowed;"' : '' ?>>
          Konfirmasi Antrean 🎫
        </button>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>

