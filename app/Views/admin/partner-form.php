<?php view('admin/layout-header', ['seo' => $seo]);
$p = $partner ?? [];
$method = $p['payout_method'] ?? 'mpesa';
$active = $p ? !empty($p['is_active']) : true;
?>

<div class="card" style="max-width:820px;">
  <form action="<?= base_url('admin/partners/save') ?>" method="post">
    <?= csrf_field() ?>
    <?php if ($id): ?><input type="hidden" name="id" value="<?= (int)$id ?>"><?php endif; ?>

    <div class="form-row">
      <div class="form-group"><label for="first_name">First name</label><input type="text" id="first_name" name="first_name" value="<?= e($p['first_name'] ?? '') ?>" maxlength="100" required></div>
      <div class="form-group"><label for="last_name">Last name</label><input type="text" id="last_name" name="last_name" value="<?= e($p['last_name'] ?? '') ?>" maxlength="100" required></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label for="phone">Phone</label><input type="tel" id="phone" name="phone" value="<?= e($p['phone'] ?? '') ?>" maxlength="30" placeholder="0712 345 678" required></div>
      <div class="form-group"><label for="email">Email <span style="font-weight:400;color:var(--color-text-faint);">optional</span></label><input type="email" id="email" name="email" value="<?= e($p['email'] ?? '') ?>" maxlength="150"></div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="default_commission_pct">Big Kahuna commission (%)</label>
        <input type="number" id="default_commission_pct" name="default_commission_pct" value="<?= e((string)($p['default_commission_pct'] ?? '30')) ?>" min="0" max="100" step="0.5" required>
        <small style="color:var(--color-text-faint);">Your share of the car hire. With 30%, the owner gets 70%. You can set a different % per car.</small>
      </div>
      <div class="form-group">
        <label for="payout_method">Pay the owner by</label>
        <select id="payout_method" name="payout_method">
          <?php foreach (PartnerService::METHODS as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= $method === $key ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label for="payout_details">Payout details</label>
      <input type="text" id="payout_details" name="payout_details" value="<?= e($p['payout_details'] ?? '') ?>" maxlength="255" placeholder="M-Pesa number, or bank name, account name and number">
      <small style="color:var(--color-text-faint);">For M-Pesa, leave empty to use their phone number.</small>
    </div>
    <div class="form-group">
      <label for="notes">Agreement notes <span style="font-weight:400;color:var(--color-text-faint);">optional, admin only</span></label>
      <textarea id="notes" name="notes" rows="3" maxlength="2000" placeholder="e.g. Owner pays servicing; Big Kahuna pays fuel top-ups; agreement signed 10 Dec 2026"><?= e($p['notes'] ?? '') ?></textarea>
    </div>
    <label style="display:flex;gap:8px;align-items:center;font-weight:400;text-transform:none;margin:6px 0 18px;">
      <input type="checkbox" name="is_active" value="1" <?= $active ? 'checked' : '' ?>> Active partner
    </label>

    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> <?= $id ? 'Save changes' : 'Add partner' ?></button>
    <a href="<?= base_url($id ? 'admin/partners/' . (int)$id : 'admin/partners') ?>" class="btn btn-outline">Cancel</a>
  </form>
</div>

<?php view('admin/layout-footer'); ?>
