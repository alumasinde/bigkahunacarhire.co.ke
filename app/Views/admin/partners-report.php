<?php view('admin/layout-header', ['seo' => $seo]);
$q = http_build_query(array_filter(['from' => $from, 'to' => $to, 'partner_id' => $partnerId]));
$sum = static fn(string $k): float => round(array_sum(array_column($byPartner, $k)), 2);
$d = static fn(?string $v): string => $v ? date('d M Y', strtotime($v)) : '—';
?>

<section class="card team-card">
  <div class="team-head">
    <div><h2>Partner payout report</h2><p>Completed rentals of partner cars, by the date the car was returned.</p></div>
    <a href="<?= base_url('admin/partners/report.csv?' . $q) ?>" class="btn btn-primary"><i class="fa-solid fa-file-csv"></i> Download CSV</a>
  </div>
  <form method="get" action="<?= base_url('admin/partners/report') ?>" class="partner-filters">
    <div class="form-group"><label for="from">From</label><input type="date" id="from" name="from" value="<?= e($from) ?>"></div>
    <div class="form-group"><label for="to">To</label><input type="date" id="to" name="to" value="<?= e($to) ?>"></div>
    <div class="form-group"><label for="partner_id">Partner</label>
      <select id="partner_id" name="partner_id"><option value="">All partners</option>
        <?php foreach ($partners as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)$partnerId === (int)$p['id'] ? 'selected' : '' ?>><?= e(PartnerService::fullName($p)) ?></option><?php endforeach; ?>
      </select></div>
    <button type="submit" class="btn btn-outline">Show</button>
  </form>

  <?php if (!$byPartner): ?>
    <div class="partner-empty"><p>No completed partner rentals between <?= e($d($from)) ?> and <?= e($d($to)) ?>.</p></div>
  <?php else: ?>
    <div class="partner-tiles">
      <div class="partner-tile"><small>Car hire collected</small><strong><?= money($sum('shared')) ?></strong><span><?= count($lines) ?> rental<?= count($lines) === 1 ? '' : 's' ?></span></div>
      <div class="partner-tile is-main"><small>Big Kahuna commission</small><strong><?= money($sum('commission')) ?></strong><span>Your earnings from partner cars</span></div>
      <div class="partner-tile"><small>Owners' share</small><strong><?= money($sum('partner_share')) ?></strong><span><?= money($sum('paid_out')) ?> paid · <?= money($sum('unpaid')) ?> not yet</span></div>
    </div>
    <div class="table-wrap"><table class="data-table partner-table">
      <thead><tr><th>Partner</th><th class="num">Rentals</th><th class="num">Collected</th><th class="num">Car hire</th><th class="num">Commission</th><th class="num">Owner share</th><th class="num">Paid out</th><th class="num">Not yet paid</th></tr></thead>
      <tbody><?php foreach ($byPartner as $pid => $t): ?>
        <tr>
          <td><a href="<?= base_url('admin/partners/' . (int)$pid) ?>"><?= e($t['name']) ?></a></td>
          <td class="num"><?= (int)$t['bookings'] ?></td>
          <td class="num"><?= money($t['collected']) ?></td>
          <td class="num"><?= money($t['shared']) ?></td>
          <td class="num"><?= money($t['commission']) ?></td>
          <td class="num"><strong><?= money($t['partner_share']) ?></strong></td>
          <td class="num"><?= money($t['paid_out']) ?></td>
          <td class="num"><?= $t['unpaid'] > 0 ? '<strong>' . money($t['unpaid']) . '</strong>' : money(0) ?></td>
        </tr>
      <?php endforeach; ?></tbody>
      <tfoot><tr><td>Total</td><td class="num"><?= count($lines) ?></td><td class="num"><?= money($sum('collected')) ?></td><td class="num"><?= money($sum('shared')) ?></td><td class="num"><?= money($sum('commission')) ?></td><td class="num"><?= money($sum('partner_share')) ?></td><td class="num"><?= money($sum('paid_out')) ?></td><td class="num"><?= money($sum('unpaid')) ?></td></tr></tfoot>
    </table></div>
    <p class="partner-foot">"Not yet paid" includes rentals where the customer still owes money; those become payable on the partner's page once fully paid. The CSV lists every booking.</p>
  <?php endif; ?>
</section>

<?php view('admin/layout-footer'); ?>
