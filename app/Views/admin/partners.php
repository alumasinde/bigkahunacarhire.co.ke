<?php view('admin/layout-header', ['seo' => $seo]);
$initials = static fn(array $p): string => mb_strtoupper(mb_substr($p['first_name'], 0, 1) . mb_substr($p['last_name'], 0, 1));
$owed = array_sum($readyTotals);
?>

<section class="card team-card">
  <div class="team-head">
    <div>
      <h2>Partners</h2>
      <p>Car owners whose cars you rent out for a commission<?= $owed > 0 ? ' · <strong>' . money($owed) . '</strong> ready to pay out' : '' ?>.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a href="<?= base_url('admin/partners/report') ?>" class="btn btn-outline"><i class="fa-solid fa-chart-column"></i> Payout report</a>
      <a href="<?= base_url('admin/partners/new') ?>" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Add partner</a>
    </div>
  </div>

  <?php if (!$partners): ?>
    <div class="partner-empty">
      <p><strong>No partners yet.</strong> Add a partner, then open one of their cars under Fleet → Edit and choose them as the owner.</p>
    </div>
  <?php else: ?>
    <ul class="team-list">
      <?php foreach ($partners as $p): $ready = $readyTotals[(int)$p['id']] ?? 0; ?>
        <li class="team-row partner-row<?= $p['is_active'] ? '' : ' is-suspended' ?>">
          <span class="team-avatar team-avatar--manager"><?= e($initials($p)) ?></span>
          <div class="team-who">
            <strong><?= e(PartnerService::fullName($p)) ?></strong>
            <span><?= e($p['phone']) ?><?= $p['email'] ? ' · ' . e($p['email']) : '' ?></span>
          </div>
          <div class="team-meta">
            <span class="team-pill"><?= (int)$p['cars_count'] ?> car<?= (int)$p['cars_count'] === 1 ? '' : 's' ?></span>
            <span class="team-pill"><?= e(rtrim(rtrim(number_format((float)$p['default_commission_pct'], 2), '0'), '.')) ?>% commission</span>
            <?php if (!$p['is_active']): ?><span class="team-pill team-pill--off">Inactive</span><?php endif; ?>
          </div>
          <div class="partner-owed<?= $ready > 0 ? ' has-money' : '' ?>">
            <small>Ready to pay</small>
            <strong><?= money($ready) ?></strong>
          </div>
          <div class="team-actions">
            <a href="<?= base_url('admin/partners/' . (int)$p['id']) ?>" class="btn btn-outline btn-sm">Open</a>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<?php view('admin/layout-footer'); ?>
