<?php view('admin/layout-header', ['seo' => $seo]);
$pid = (int)$partner['id'];
$ready = $statement['ready'];
$waiting = $statement['waiting'];
$paidOutTotal = array_sum(array_map(static fn($po) => (float)$po['amount'], $payouts));
$waitingShare = array_sum(array_column($waiting, 'partner_share'));
$pct = static fn($v): string => rtrim(rtrim(number_format((float)$v, 2), '0'), '.') . '%';
$d = static fn(?string $v): string => $v ? date('d M Y', strtotime($v)) : '—';
$anyEstimate = (bool)array_filter(array_merge($ready, $waiting), static fn($l) => $l['chauffeur_estimated']);
?>

<section class="card team-card">
  <div class="team-head">
    <div>
      <h2><?= e(PartnerService::fullName($partner)) ?><?= $partner['is_active'] ? '' : ' <span class="team-pill team-pill--off">Inactive</span>' ?></h2>
      <p><?= e($partner['phone']) ?><?= $partner['email'] ? ' · ' . e($partner['email']) : '' ?> · Paid by <?= e(PartnerService::METHODS[$partner['payout_method']] ?? 'M-Pesa') ?><?= $partner['payout_details'] ? ' (' . e($partner['payout_details']) . ')' : '' ?> · Default commission <?= e($pct($partner['default_commission_pct'])) ?></p>
    </div>
    <div class="partner-head-actions">
      <a href="<?= base_url('admin/partners/' . $pid . '/agreement') ?>" target="_blank" class="btn btn-outline"><i class="fa-solid fa-file-signature"></i> Agreement</a>
      <a href="<?= base_url('admin/partners/' . $pid . '/edit') ?>" class="btn btn-outline"><i class="fa-solid fa-pen"></i> Edit</a>
    </div>
  </div>
  <div class="partner-tiles">
    <div class="partner-tile is-main"><small>Ready to pay</small><strong><?= money($statement['total']) ?></strong><span><?= count($ready) ?> completed booking<?= count($ready) === 1 ? '' : 's' ?>, fully paid by customers</span></div>
    <div class="partner-tile"><small>Waiting for customer payment</small><strong><?= money($waitingShare) ?></strong><span><?= count($waiting) ?> booking<?= count($waiting) === 1 ? '' : 's' ?> with a balance due</span></div>
    <div class="partner-tile"><small>Paid out so far</small><strong><?= money($paidOutTotal) ?></strong><span><?= count($payouts) ?> payout<?= count($payouts) === 1 ? '' : 's' ?></span></div>
  </div>
  <?php if ($partner['notes']): ?><p class="partner-notes"><i class="fa-solid fa-file-contract"></i> <?= nl2br(e($partner['notes'])) ?></p><?php endif; ?>
</section>

<nav class="settings-tabs" role="tablist" aria-label="Partner sections">
  <a href="#pay" class="settings-tab" data-settings-tab-link="pay"><i class="fa-solid fa-money-bill-wave"></i> To pay <span class="team-count"><?= count($ready) ?></span></a>
  <a href="#cars" class="settings-tab" data-settings-tab-link="cars"><i class="fa-solid fa-car"></i> Cars &amp; bookings</a>
  <a href="#history" class="settings-tab" data-settings-tab-link="history"><i class="fa-solid fa-receipt"></i> Payout history</a>
</nav>

<!-- To pay -->
<section data-settings-tab="pay" class="card team-card">
  <div class="team-head">
    <div><h2>Ready to pay</h2><p>Completed rentals the customer has paid in full<?= $upTo ? ', returned on or before ' . e($d($upTo)) : '' ?>. Tick what you are paying now.</p></div>
    <form method="get" action="<?= base_url('admin/partners/' . $pid) ?>" class="partner-upto">
      <label for="upto">Returned up to</label>
      <input type="date" id="upto" name="upto" value="<?= e($upTo ?? '') ?>">
      <button class="btn btn-outline btn-sm" type="submit">Filter</button>
      <?php if ($upTo): ?><a class="btn btn-outline btn-sm" href="<?= base_url('admin/partners/' . $pid) ?>">Clear</a><?php endif; ?>
    </form>
  </div>

  <?php if (!$ready): ?>
    <div class="partner-empty"><p>Nothing to pay right now.</p></div>
  <?php else: ?>
    <form action="<?= base_url('admin/partners/' . $pid . '/payout') ?>" method="post" id="payout-form">
      <?= csrf_field() ?>
      <div class="table-wrap">
        <table class="data-table partner-table">
          <thead><tr>
            <th><input type="checkbox" id="pick-all" checked aria-label="Select all"></th>
            <th>Booking</th><th>Car</th><th>Returned</th><th class="num">Collected</th><th class="num">Driver fee</th><th class="num">Car hire</th><th class="num">Commission</th><th class="num">Owner gets</th>
          </tr></thead>
          <tbody>
          <?php foreach ($ready as $l): ?>
            <tr>
              <td><input type="checkbox" name="booking_ids[]" value="<?= (int)$l['id'] ?>" data-share="<?= e((string)$l['partner_share']) ?>" checked aria-label="Pay <?= e($l['booking_ref']) ?>"></td>
              <td><a href="<?= base_url('admin/bookings/' . (int)$l['id']) ?>"><?= e($l['booking_ref']) ?></a><br><small><?= e(trim($l['first_name'] . ' ' . $l['last_name'])) ?> · <?= (int)$l['total_days'] ?>d</small></td>
              <td><?= e($l['car_name']) ?><?= $l['plate_number'] ? '<br><small>' . e($l['plate_number']) . '</small>' : '' ?></td>
              <td><?= e($d($l['returned_on'])) ?></td>
              <td class="num"><?= money($l['collected']) ?></td>
              <td class="num"><?= $l['chauffeur'] > 0 ? '−' . money($l['chauffeur']) . ($l['chauffeur_estimated'] ? '*' : '') : '—' ?></td>
              <td class="num"><?= money($l['shared']) ?></td>
              <td class="num">−<?= money($l['commission']) ?> <small>(<?= e($pct($l['commission_pct'])) ?>)</small></td>
              <td class="num"><strong><?= money($l['partner_share']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($anyEstimate): ?><p class="partner-foot">* Driver fee estimated from today's rate (booking made before partner tracking, or a quoted price).</p><?php endif; ?>

      <div class="partner-payout">
        <div class="partner-payout-total"><small>Paying now</small><strong id="payout-total"><?= money($statement['total']) ?></strong><span id="payout-count"><?= count($ready) ?> booking<?= count($ready) === 1 ? '' : 's' ?></span></div>
        <div class="partner-payout-fields">
          <div class="form-group"><label for="method">Paid by</label><select id="method" name="method"><?php foreach (PartnerService::METHODS as $k => $lab): ?><option value="<?= e($k) ?>" <?= $partner['payout_method'] === $k ? 'selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?></select></div>
          <div class="form-group"><label for="reference">Reference</label><input type="text" id="reference" name="reference" maxlength="60" placeholder="M-Pesa code or bank ref"></div>
          <div class="form-group"><label for="paid_at">Date paid</label><input type="date" id="paid_at" name="paid_at" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
        </div>
        <div class="form-group"><label for="notes">Note <span style="font-weight:400;color:var(--color-text-faint);">optional</span></label><input type="text" id="notes" name="notes" maxlength="255"></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button type="submit" class="btn btn-primary" onclick="return confirm('Record this payout? The ticked bookings will be marked as paid to <?= e($partner['first_name']) ?>.');"><i class="fa-solid fa-circle-check"></i> Record payout</button>
          <a href="<?= base_url('admin/partners/' . $pid . '/statement') ?>" target="_blank" class="btn btn-outline"><i class="fa-solid fa-print"></i> Preview statement</a>
        </div>
        <small style="color:var(--color-text-faint);display:block;margin-top:8px;">Send the money first (M-Pesa or bank), then record it here with the reference. Amounts are recalculated when you save.</small>
      </div>
    </form>
  <?php endif; ?>

  <?php if ($waiting): ?>
    <div class="partner-sub">
      <h3>Waiting for customer payment</h3>
      <p>Completed, but the customer still owes money. These become payable once the balance is paid.</p>
      <div class="table-wrap"><table class="data-table partner-table">
        <thead><tr><th>Booking</th><th>Car</th><th>Returned</th><th class="num">Customer owes</th><th class="num">Owner share so far</th></tr></thead>
        <tbody><?php foreach ($waiting as $l): ?>
          <tr><td><a href="<?= base_url('admin/bookings/' . (int)$l['id']) ?>"><?= e($l['booking_ref']) ?></a></td><td><?= e($l['car_name']) ?></td><td><?= e($d($l['returned_on'])) ?></td><td class="num"><?= money($l['customer_owes']) ?></td><td class="num"><?= money($l['partner_share']) ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    </div>
  <?php endif; ?>
</section>

<!-- Cars & bookings -->
<section data-settings-tab="cars" class="card team-card" hidden>
  <div class="team-head"><div><h2>Cars</h2><p>To add a car, open it under Fleet → Edit and choose <?= e($partner['first_name']) ?> as the owner.</p></div></div>
  <?php if (!$cars): ?>
    <div class="partner-empty"><p>No cars assigned yet.</p></div>
  <?php else: ?>
    <ul class="team-list">
      <?php foreach ($cars as $c): ?>
        <li class="team-row partner-car-row">
          <span class="team-avatar"><i class="fa-solid fa-car"></i></span>
          <div class="team-who"><strong><?= e($c['name']) ?></strong><span><?= e($c['plate_number'] ?: 'No plate') ?> · <?= e(ucfirst((string)$c['status'])) ?></span></div>
          <div class="team-meta"><span class="team-pill"><?= e($pct($c['partner_commission_pct'] ?? $partner['default_commission_pct'])) ?> commission</span></div>
          <div class="team-actions"><a class="btn btn-outline btn-sm" href="<?= base_url('admin/cars/' . (int)$c['id'] . '/edit') ?>">Edit car</a></div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <div class="partner-sub">
    <h3>Upcoming and on hire</h3>
    <?php if (!$upcoming): ?><p>No upcoming bookings.</p><?php else: ?>
      <div class="table-wrap"><table class="data-table partner-table">
        <thead><tr><th>Booking</th><th>Car</th><th>Pickup</th><th>Return</th><th>Status</th></tr></thead>
        <tbody><?php foreach ($upcoming as $u): ?>
          <tr><td><?= e($u['booking_ref']) ?></td><td><?= e($u['car_name']) ?></td><td><?= e($d($u['pickup_date'])) ?></td><td><?= e($d($u['return_date'])) ?></td><td><span class="badge badge-<?= e($u['status']) ?>"><?= e(ucfirst($u['status'])) ?></span></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </div>
</section>

<!-- History -->
<section data-settings-tab="history" class="card team-card" hidden>
  <div class="team-head"><div><h2>Payout history</h2><p>Every payout and the bookings it covered. Print a statement to send to <?= e($partner['first_name']) ?>.</p></div></div>
  <?php if (!$payouts): ?>
    <div class="partner-empty"><p>No payouts yet.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="data-table partner-table">
      <thead><tr><th>Date</th><th class="num">Amount</th><th>Bookings</th><th>Method</th><th>Reference</th><th>Recorded by</th><th></th></tr></thead>
      <tbody><?php foreach ($payouts as $po): ?>
        <tr>
          <td><?= e($d($po['paid_at'])) ?></td>
          <td class="num"><strong><?= money($po['amount']) ?></strong></td>
          <td><?= (int)$po['bookings_count'] ?></td>
          <td><?= e(PartnerService::METHODS[$po['method']] ?? $po['method']) ?></td>
          <td><?= e($po['reference'] ?: '—') ?></td>
          <td><?= e(trim((string)$po['recorded_by']) ?: '—') ?></td>
          <td><a class="btn btn-outline btn-sm" target="_blank" href="<?= base_url('admin/partners/' . $pid . '/statement?payout=' . (int)$po['id']) ?>"><i class="fa-solid fa-print"></i> Statement</a></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</section>

<script>
(function(){
  var links=[].slice.call(document.querySelectorAll('[data-settings-tab-link]'));
  var panes=[].slice.call(document.querySelectorAll('[data-settings-tab]'));
  var keys=links.map(function(l){return l.getAttribute('data-settings-tab-link');});
  function current(){var h=(location.hash||'').slice(1);return keys.indexOf(h)!==-1?h:keys[0];}
  function show(k){panes.forEach(function(p){p.hidden=p.getAttribute('data-settings-tab')!==k;});links.forEach(function(l){var on=l.getAttribute('data-settings-tab-link')===k;l.classList.toggle('is-active',on);l.setAttribute('aria-selected',on?'true':'false');});}
  links.forEach(function(l){l.addEventListener('click',function(e){e.preventDefault();var k=l.getAttribute('data-settings-tab-link');history.replaceState(null,'','#'+k);show(k);});});
  window.addEventListener('hashchange',function(){show(current());});
  show(current());

  // Live total of ticked bookings.
  var form=document.getElementById('payout-form');if(!form)return;
  var boxes=[].slice.call(form.querySelectorAll('input[name="booking_ids[]"]'));
  var all=document.getElementById('pick-all');
  var cur=<?= json_encode(setting('general', 'currency', 'KES')) ?>;
  function refresh(){
    var sum=0,n=0;boxes.forEach(function(b){if(b.checked){sum+=Number(b.dataset.share)||0;n++;}});
    document.getElementById('payout-total').textContent=cur+' '+Math.round(sum).toLocaleString('en-KE');
    document.getElementById('payout-count').textContent=n+' booking'+(n===1?'':'s');
    all.checked=n===boxes.length;all.indeterminate=n>0&&n<boxes.length;
    form.querySelector('button[type=submit]').disabled=n===0;
  }
  boxes.forEach(function(b){b.addEventListener('change',refresh);});
  all.addEventListener('change',function(){boxes.forEach(function(b){b.checked=all.checked;});refresh();});
  refresh();
})();
</script>

<?php view('admin/layout-footer'); ?>
