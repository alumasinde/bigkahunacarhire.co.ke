<?php
/**
 * Printable partner statement (save as PDF from the print dialog).
 * Standalone page: no site layout. $payout is null for a preview of what is
 * ready to pay now.
 */
$siteName = setting('general', 'site_name', 'Big Kahuna Car Hire');
$sitePhone = setting('general', 'phone_primary');
$siteEmail = setting('general', 'email');
$siteAddress = setting('general', 'address');
$name = PartnerService::fullName($partner);
$d = static fn(?string $v): string => $v ? date('d M Y', strtotime($v)) : '—';
$pct = static fn($v): string => rtrim(rtrim(number_format((float)$v, 2), '0'), '.') . '%';
$m = static fn($v): string => setting('general', 'currency', 'KES') . ' ' . number_format((float)$v, 2);
$sum = static fn(string $k): float => round(array_sum(array_column($lines, $k)), 2);
$returned = array_filter(array_column($lines, 'returned_on'));
$period = $returned ? $d(min($returned)) . ' – ' . $d(max($returned)) : '—';
$anyEstimate = (bool)array_filter($lines, static fn($l) => $l['chauffeur_estimated']);
$title = $payout ? 'Payout statement #' . (int)$payout['id'] : 'Statement preview (not yet paid)';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title . ' — ' . $name) ?></title>
<style>
  *{box-sizing:border-box}
  body{margin:0;background:#f4f4f1;color:#1b2021;font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,Arial,sans-serif}
  .page{max-width:880px;margin:24px auto;background:#fff;padding:36px 40px;border:1px solid #e2e1dc;border-radius:10px}
  .top{display:flex;justify-content:space-between;gap:24px;border-bottom:2px solid #111516;padding-bottom:16px;margin-bottom:20px}
  .top h1{margin:0;font-size:20px}
  .top small{display:block;color:#5f6567}
  .doc{text-align:right}
  .doc strong{display:block;font-size:16px}
  .doc .tag{display:inline-block;margin-top:6px;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:700;background:<?= $payout ? '#e7f2ec;color:#1f6b43' : '#fff4d6;color:#7a5a0e' ?>}
  .meta{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:20px}
  .meta div{background:#faf9f6;border:1px solid #efede7;border-radius:8px;padding:10px 12px}
  .meta small{display:block;color:#6b7072;font-size:11px;text-transform:uppercase;letter-spacing:.06em}
  table{width:100%;border-collapse:collapse;font-size:12.5px}
  th,td{padding:8px 6px;border-bottom:1px solid #efede7;text-align:left;vertical-align:top}
  th{font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#6b7072}
  .num{text-align:right;white-space:nowrap}
  tfoot td{font-weight:700;border-top:2px solid #111516;border-bottom:0}
  .total{margin:18px 0 0 auto;max-width:340px}
  .total div{display:flex;justify-content:space-between;padding:4px 0}
  .total .grand{font-size:17px;font-weight:800;border-top:2px solid #111516;margin-top:6px;padding-top:8px}
  .note{color:#5f6567;font-size:12px;margin-top:18px}
  .actions{max-width:880px;margin:16px auto 0;display:flex;gap:8px}
  .actions a,.actions button{padding:9px 16px;border-radius:8px;border:1px solid #111516;background:#111516;color:#fff;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
  .actions a{background:#fff;color:#111516}
  @media print{body{background:#fff}.page{margin:0;border:0;padding:0}.actions{display:none}}
  @media (max-width:640px){.page{padding:20px;margin:0;border-radius:0}.meta{grid-template-columns:1fr}.top{flex-direction:column}.doc{text-align:left}}
</style>
</head>
<body>
<div class="actions">
  <button type="button" onclick="window.print()">Print / Save as PDF</button>
  <a href="<?= base_url('admin/partners/' . (int)$partner['id'] . ($payout ? '#history' : '')) ?>">Back</a>
</div>
<div class="page">
  <div class="top">
    <div>
      <h1><?= e($siteName) ?></h1>
      <small><?= e(implode(' · ', array_filter([$siteAddress, $sitePhone, $siteEmail]))) ?></small>
    </div>
    <div class="doc">
      <strong><?= e($title) ?></strong>
      <small>Issued <?= e(date('d M Y')) ?></small>
      <span class="tag"><?= $payout ? 'Paid ' . e($d($payout['paid_at'])) : 'Not yet paid' ?></span>
    </div>
  </div>

  <div class="meta">
    <div><small>Partner</small><strong><?= e($name) ?></strong><br><?= e($partner['phone']) ?></div>
    <div><small>Rentals returned</small><strong><?= e($period) ?></strong><br><?= count($lines) ?> booking<?= count($lines) === 1 ? '' : 's' ?></div>
    <div><small>Payment</small><?php if ($payout): ?><strong><?= e(PartnerService::METHODS[$payout['method']] ?? $payout['method']) ?></strong><br><?= e($payout['reference'] ?: 'No reference') ?><?php else: ?><strong><?= e(PartnerService::METHODS[$partner['payout_method']] ?? 'M-Pesa') ?></strong><br><?= e($partner['payout_details'] ?: $partner['phone']) ?><?php endif; ?></div>
  </div>

  <table>
    <thead><tr><th>Booking</th><th>Car</th><th>Dates</th><th class="num">Collected</th><th class="num">Driver fee</th><th class="num">Car hire</th><th class="num">Commission</th><th class="num">Your share</th></tr></thead>
    <tbody>
    <?php foreach ($lines as $l): ?>
      <tr>
        <td><?= e($l['booking_ref']) ?><br><small><?= (int)$l['total_days'] ?> day<?= (int)$l['total_days'] === 1 ? '' : 's' ?></small></td>
        <td><?= e($l['car_name']) ?><?= $l['plate_number'] ? '<br><small>' . e($l['plate_number']) . '</small>' : '' ?></td>
        <td><?= e($d($l['pickup_date'])) ?> –<br><?= e($d($l['returned_on'])) ?></td>
        <td class="num"><?= e($m($l['collected'])) ?></td>
        <td class="num"><?= $l['chauffeur'] > 0 ? '−' . e($m($l['chauffeur'])) . ($l['chauffeur_estimated'] ? '*' : '') : '—' ?></td>
        <td class="num"><?= e($m($l['shared'])) ?></td>
        <td class="num">−<?= e($m($l['commission'])) ?><br><small><?= e($pct($l['commission_pct'])) ?></small></td>
        <td class="num"><strong><?= e($m($l['partner_share'])) ?></strong></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$lines): ?><tr><td colspan="8">No bookings.</td></tr><?php endif; ?>
    </tbody>
    <?php if ($lines): ?>
    <tfoot><tr><td colspan="3">Total</td><td class="num"><?= e($m($sum('collected'))) ?></td><td class="num">−<?= e($m($sum('chauffeur'))) ?></td><td class="num"><?= e($m($sum('shared'))) ?></td><td class="num">−<?= e($m($sum('commission'))) ?></td><td class="num"><?= e($m($sum('partner_share'))) ?></td></tr></tfoot>
    <?php endif; ?>
  </table>

  <div class="total">
    <div><span>Car hire collected</span><span><?= e($m($sum('shared'))) ?></span></div>
    <div><span><?= e($siteName) ?> commission</span><span>−<?= e($m($sum('commission'))) ?></span></div>
    <div class="grand"><span><?= $payout ? 'Paid to you' : 'Due to you' ?></span><span><?= e($m($payout ? $payout['amount'] : $sum('partner_share'))) ?></span></div>
  </div>

  <p class="note">
    "Collected" is what customers actually paid for each rental. Driver (chauffeur) fees are paid to drivers and are not shared.
    <?php if ($anyEstimate): ?>* Driver fee estimated from the current daily rate.<?php endif; ?>
    Questions about this statement: <?= e($sitePhone) ?><?= $siteEmail ? ' / ' . e($siteEmail) : '' ?>.
  </p>
</div>
</body>
</html>
