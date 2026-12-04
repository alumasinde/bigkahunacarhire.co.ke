<?php view('admin/layout-header', ['seo' => $seo]); ?>

<div class="card">
  <div class="card-header">
    <h2>Promo Codes (<?= count($codes) ?>)</h2>
    <a href="<?= base_url('admin/promo-codes/new') ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> Add Promo Code</a>
  </div>
  <p class="card-muted-text">Customers enter these on the booking form. Weekly and monthly discounts are set in <a href="<?= base_url('admin/settings#payments') ?>">Settings → Payments</a>.<?php if (setting('pricing', 'promo_codes_enabled', '0') !== '1'): ?> <strong>The promo code box is currently switched off there.</strong><?php endif; ?></p>

  <?php if (empty($codes)): ?>
    <p class="card-muted-text">No promo codes yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Code</th><th>Discount</th><th>Rules</th><th>Used</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($codes as $c):
            $expired = !empty($c['expires_at']) && strtotime($c['expires_at']) < time();
            $notStarted = !empty($c['starts_at']) && strtotime($c['starts_at']) > time();
            $usedUp = $c['max_uses'] !== null && (int) $c['used_count'] >= (int) $c['max_uses'];
            [$label, $class] = !$c['is_active'] ? ['Off', 'inactive'] : ($expired ? ['Expired', 'cancelled'] : ($usedUp ? ['Used up', 'cancelled'] : ($notStarted ? ['Scheduled', 'pending'] : ['Active', 'active'])));
          ?>
            <tr>
              <td><strong><?= e($c['code']) ?></strong><?php if ($c['description']): ?><br><small class="table-thumb"><?= e($c['description']) ?></small><?php endif; ?></td>
              <td><?= e(PromoCodeService::describe($c)) ?></td>
              <td><small><?= (int) $c['min_days'] > 1 ? (int) $c['min_days'] . '+ days' : 'Any length' ?><?= $c['starts_at'] ? '<br>From ' . e(date('d M Y', strtotime($c['starts_at']))) : '' ?><?= $c['expires_at'] ? '<br>Until ' . e(date('d M Y, H:i', strtotime($c['expires_at']))) : '' ?></small></td>
              <td><?= (int) $c['used_count'] ?><?= $c['max_uses'] !== null ? ' / ' . (int) $c['max_uses'] : '' ?></td>
              <td><span class="badge badge-<?= $class ?>"><?= $label ?></span></td>
              <td>
                <a href="<?= base_url('admin/promo-codes/' . (int) $c['id'] . '/edit') ?>" class="btn btn-outline btn-sm">Edit</a>
                <form action="<?= base_url('admin/promo-codes/' . (int) $c['id'] . '/delete') ?>" method="post" style="display:inline;" onsubmit="return confirm('Delete promo code <?= e($c['code']) ?>? Bookings that used it keep their discount.');">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-danger btn-sm" aria-label="Delete <?= e($c['code']) ?>"><i class="fa-solid fa-trash"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php view('admin/layout-footer'); ?>
