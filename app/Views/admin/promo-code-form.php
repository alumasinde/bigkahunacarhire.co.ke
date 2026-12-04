<?php view('admin/layout-header', ['seo' => $seo]);
$c = $code ?? [];
$dt = static fn($v) => !empty($v) && strtotime((string) $v) ? date('Y-m-d\TH:i', strtotime((string) $v)) : '';
$isActive = $c ? !empty($c['is_active']) : true;
?>

<div class="card">
  <form action="<?= base_url('admin/promo-codes/save') ?>" method="post">
    <?= csrf_field() ?>
    <?php if ($id): ?><input type="hidden" name="id" value="<?= (int) $id ?>"><?php endif; ?>

    <div class="form-row">
      <div class="form-group">
        <label for="code">Code</label>
        <input type="text" id="code" name="code" value="<?= e($c['code'] ?? '') ?>" maxlength="40" pattern="[A-Za-z0-9_\-]{3,40}" required style="text-transform:uppercase;" placeholder="EASTER10">
        <small style="color:var(--color-text-faint);">Letters, numbers, dashes or underscores. Customers can type it in any case.</small>
      </div>
      <div class="form-group">
        <label for="description">Note (admin only)</label>
        <input type="text" id="description" name="description" value="<?= e($c['description'] ?? '') ?>" maxlength="190" placeholder="Easter campaign 2027">
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="discount_type">Discount type</label>
        <select id="discount_type" name="discount_type">
          <option value="percent" <?= ($c['discount_type'] ?? 'percent') === 'percent' ? 'selected' : '' ?>>Percentage off</option>
          <option value="fixed" <?= ($c['discount_type'] ?? '') === 'fixed' ? 'selected' : '' ?>>Fixed amount off (<?= e(setting('general', 'currency', 'KES')) ?>)</option>
        </select>
      </div>
      <div class="form-group">
        <label for="discount_value">Discount value</label>
        <input type="number" id="discount_value" name="discount_value" min="0.01" step="0.01" value="<?= e((string) ($c['discount_value'] ?? '')) ?>" required>
      </div>
      <div class="form-group">
        <label for="max_discount">Maximum discount (<?= e(setting('general', 'currency', 'KES')) ?>) <span style="font-weight:400;color:var(--color-text-faint);">optional</span></label>
        <input type="number" id="max_discount" name="max_discount" min="0" step="1" value="<?= e((string) ($c['max_discount'] ?? '')) ?>" placeholder="No cap">
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="min_days">Minimum rental (days)</label>
        <input type="number" id="min_days" name="min_days" min="1" max="365" value="<?= e((string) ($c['min_days'] ?? '1')) ?>">
      </div>
      <div class="form-group">
        <label for="max_uses">Maximum uses <span style="font-weight:400;color:var(--color-text-faint);">optional</span></label>
        <input type="number" id="max_uses" name="max_uses" min="1" value="<?= e((string) ($c['max_uses'] ?? '')) ?>" placeholder="Unlimited">
        <?php if ($id && isset($c['used_count'])): ?><small style="color:var(--color-text-faint);">Used <?= (int) $c['used_count'] ?> time(s) so far.</small><?php endif; ?>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="starts_at">Starts <span style="font-weight:400;color:var(--color-text-faint);">optional</span></label>
        <input type="datetime-local" id="starts_at" name="starts_at" value="<?= e($dt($c['starts_at'] ?? '')) ?>">
      </div>
      <div class="form-group">
        <label for="expires_at">Expires <span style="font-weight:400;color:var(--color-text-faint);">optional</span></label>
        <input type="datetime-local" id="expires_at" name="expires_at" value="<?= e($dt($c['expires_at'] ?? '')) ?>">
      </div>
    </div>

    <div class="form-group">
      <label><input type="checkbox" name="is_active" value="1" style="width:auto;" <?= $isActive ? 'checked' : '' ?>> Active</label>
    </div>

    <p style="color:var(--color-text-faint);font-size:.85rem;">The promo applies after any weekly or monthly discount, and never to quote-priced cars. Each booking that uses the code counts as one use.</p>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Promo Code</button>
    <a href="<?= base_url('admin/promo-codes') ?>" class="btn btn-outline">Cancel</a>
  </form>
</div>

<?php view('admin/layout-footer'); ?>
