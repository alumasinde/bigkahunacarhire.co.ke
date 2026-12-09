<?php
/**
 * Printable partner vehicle agreement, filled from the partner record and
 * their cars. Standalone page (no admin layout). Any missing value prints as
 * a blank line to fill in by hand. Text can be edited on screen before
 * printing; edits are not saved.
 *
 * To change the standard terms for every partner, edit $terms below.
 * Have a Kenyan advocate review this wording before first use.
 */
$terms = [
    'term_months'       => 12,      // initial term, then month to month
    'notice_days'       => 30,      // notice to end the agreement
    'min_fuel'          => 'a quarter tank',
    'service_km'        => '5,000',
    'repair_limit'      => '10,000', // KES Big Kahuna may spend on urgent repairs without asking
    'excess_split'      => '50/50',
    'downtime_pct'      => 50,
    'downtime_days'     => 14,
    'payout_days'       => 7,       // days after each period ends
    'query_days'        => 14,      // days to query a statement
    'non_solicit_months'=> 6,
    'personal_use_days' => 7,
    'return_days'       => 7,
    'final_pay_days'    => 14,
    'liability_months'  => 6,
];

$siteName    = setting('general', 'site_name', 'Big Kahuna Car Hire');
$siteAddress = setting('general', 'address');
$sitePhone   = setting('general', 'phone_primary');
$siteEmail   = setting('general', 'email');
$name        = PartnerService::fullName($partner);

$blank = static fn(int $w = 160): string => '<span class="blank" style="min-width:' . $w . 'px"></span>';
$v = static fn($val, int $w = 160): string => trim((string)$val) !== '' ? '<strong>' . e((string)$val) . '</strong>' : $blank($w);
$d = static fn(?string $val): string => $val ? date('j F Y', strtotime($val)) : '';
$pct = static fn($val): string => rtrim(rtrim(number_format((float)$val, 2), '0'), '.') . '%';

$defaultPct = $pct($partner['default_commission_pct']);
$cycleWords = ['weekly' => 'every week', 'biweekly' => 'every two weeks', 'monthly' => 'every month'][$partner['payout_cycle'] ?? 'monthly'] ?? 'every month';
$method     = $partner['payout_method'] ?? 'mpesa';
$payDetails = $partner['payout_details'] ?: ($method === 'mpesa' ? $partner['phone'] : '');
$start      = $d($partner['agreement_start'] ?? null);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e('Partner Vehicle Agreement — ' . $name) ?></title>
<style>
  *{box-sizing:border-box}
  body{margin:0;background:#f4f4f1;color:#1b2021;font:14px/1.6 Georgia,"Times New Roman",serif}
  .page{max-width:820px;margin:16px auto 32px;background:#fff;padding:48px 56px;border:1px solid #e2e1dc;border-radius:10px}
  .page:focus{outline:none}
  h1{font-size:21px;text-align:center;margin:0 0 4px;letter-spacing:.02em}
  .sub{text-align:center;color:#5f6567;margin:0 0 28px;font-size:13px}
  h2{font-size:15px;margin:26px 0 8px;text-transform:uppercase;letter-spacing:.05em}
  p{margin:0 0 10px}
  ol{margin:0 0 10px;padding-left:24px}
  ol ol{list-style:lower-alpha;margin-top:4px}
  li{margin-bottom:6px}
  .blank{display:inline-block;border-bottom:1px solid #1b2021;height:1em;vertical-align:baseline}
  table{width:100%;border-collapse:collapse;font-size:13px;margin:6px 0 12px}
  th,td{border:1px solid #cfcdc6;padding:7px 8px;text-align:left;vertical-align:top}
  th{background:#f6f5f1;font-weight:700}
  td.sign{height:46px}
  .signatures th:first-child{width:22%}
  .example td:last-child,.example th:last-child{text-align:right;white-space:nowrap}
  .toolbar{max-width:820px;margin:16px auto 0;display:flex;gap:8px;align-items:center;flex-wrap:wrap;font:13px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,Arial,sans-serif}
  .toolbar button,.toolbar a{padding:9px 16px;border-radius:8px;border:1px solid #111516;background:#111516;color:#fff;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
  .toolbar a{background:#fff;color:#111516}
  .toolbar span{color:#5f6567}
  .keep{break-inside:avoid}
  @media print{
    @page{margin:18mm 16mm}
    body{background:#fff;font-size:12pt}
    .page{margin:0;border:0;padding:0;max-width:none}
    .toolbar{display:none}
    h2{break-after:avoid}
  }
  @media (max-width:640px){.page{padding:22px;margin:0;border-radius:0}}
</style>
</head>
<body>
<div class="toolbar">
  <button type="button" onclick="window.print()">Print / Save as PDF</button>
  <a href="<?= base_url('admin/partners/' . (int)$partner['id'] . '/edit') ?>">Edit partner details</a>
  <a href="<?= base_url('admin/partners/' . (int)$partner['id']) ?>">Back</a>
  <span>Click any text to change it before printing. Changes here are not saved.</span>
</div>

<div class="page" contenteditable="true" spellcheck="false">
  <h1>Partner Vehicle Agreement</h1>
  <p class="sub"><?= e($siteName) ?> and <?= e($name) ?></p>

  <h2>1. Parties</h2>
  <p>This Agreement is made on <?= $start !== '' ? '<strong>' . e($start) . '</strong>' : $blank(170) ?> between:</p>
  <ol>
    <li><strong><?= e($siteName) ?></strong>, registration no. <?= $blank(140) ?>, of <?= $v($siteAddress, 220) ?>, phone <?= $v($sitePhone, 120) ?>, email <?= $v($siteEmail, 160) ?> (<strong>“Big Kahuna”</strong>); and</li>
    <li><strong><?= e($name) ?></strong>, ID/Passport no. <?= $v($partner['id_number'] ?? '', 130) ?>, KRA PIN <?= $v($partner['kra_pin'] ?? '', 120) ?>, of <?= $v($partner['address'] ?? '', 220) ?>, phone <strong><?= e($partner['phone']) ?></strong><?= !empty($partner['email']) ? ', email <strong>' . e($partner['email']) . '</strong>' : '' ?> (<strong>“the Owner”</strong>).</li>
  </ol>
  <p>The Owner owns the vehicle(s) in Schedule A. Big Kahuna runs a car hire business and rents vehicles to customers through bigkahunacarhire.co.ke and its other channels. The Owner places the vehicle(s) with Big Kahuna to rent to customers. Big Kahuna keeps a commission and pays the Owner the balance, as set out below.</p>

  <h2>2. Definitions</h2>
  <ol>
    <li><strong>Booking total</strong>: the full amount on a booking, before extras charged afterwards.</li>
    <li><strong>Driver fee</strong>: the part of a booking total for a Big Kahuna driver or chauffeur. It belongs to Big Kahuna in full.</li>
    <li><strong>Car hire amount</strong>: booking total minus the driver fee.</li>
    <li><strong>Collected car hire</strong>: the share of the car hire amount the customer has actually paid, worked out in proportion to what the customer paid and never more than the booking total.</li>
    <li><strong>Commission</strong>: the percentage in Schedule B that Big Kahuna keeps from the collected car hire.</li>
    <li><strong>Owner’s share</strong>: collected car hire minus commission.</li>
    <li><strong>Completed booking</strong>: a booking where the vehicle has been returned, the booking is marked completed, and the customer owes nothing.</li>
    <li><strong>Extras</strong>: charges outside the booking total, such as fuel, cleaning, late return, mileage, traffic fines, damage and excess recoveries.</li>
  </ol>

  <h2>3. Vehicle, handover and documents</h2>
  <ol>
    <li>The Owner hands over each vehicle on the start date clean, roadworthy, fully serviced and with at least <?= e($terms['min_fuel']) ?> of fuel.</li>
    <li>Both parties sign a handover checklist with dated photos of all sides, the interior, the odometer, the spare tyre, jack and tools, and any existing damage. This record decides later damage disputes.</li>
    <li>Before handover, the Owner gives Big Kahuna copies of: the logbook (and the financier’s written consent if the vehicle is on a loan); the current insurance certificate and policy schedule; the inspection certificate where the law requires one; and the Owner’s ID and KRA PIN.</li>
    <li>The Owner keeps ownership of the vehicle. Nothing in this Agreement transfers or charges the vehicle to Big Kahuna.</li>
    <li>Big Kahuna may brand the vehicle with removable stickers or magnets, and removes them when the vehicle is returned.</li>
  </ol>

  <h2>4. Owner’s obligations</h2>
  <ol>
    <li><strong>Insurance.</strong> The Owner keeps a comprehensive commercial / self-drive hire policy on each vehicle for the whole term. A private-use policy is not enough. The policy must cover hire to third parties and drivers Big Kahuna approves, name Big Kahuna as an interested party where the insurer allows it, and be renewed with a copy sent to Big Kahuna at least 7 days before expiry.</li>
    <li>If the insurance lapses, Big Kahuna takes the vehicle off hire until valid cover is shown. Lost bookings are the Owner’s loss.</li>
    <li>The Owner keeps the vehicle’s registration, inspection, licences and any loan repayments up to date.</li>
    <li>The Owner pays for tyres, batteries, brakes, mechanical and electrical faults, and parts worn through normal use, unless clause 7 says otherwise.</li>
    <li>The Owner tells Big Kahuna at once about any loan default, sale, transfer, repossession risk or court order affecting the vehicle.</li>
    <li>The Owner does not rent the vehicle directly to a customer Big Kahuna introduced, during this Agreement or for <?= (int)$terms['non_solicit_months'] ?> months after it ends.</li>
  </ol>

  <h2>5. Big Kahuna’s obligations</h2>
  <ol>
    <li>Big Kahuna lists, markets and rents the vehicle under the Big Kahuna name, and sets the daily rates, discounts and booking rules. Customers deal only with Big Kahuna.</li>
    <li>Big Kahuna vets every customer before handover, including a valid driving licence, ID or passport, and a deposit where its policy requires one.</li>
    <li>Big Kahuna collects all payments from customers and issues receipts in its own name.</li>
    <li>Big Kahuna does routine care between hires (washing, interior cleaning, tyre-pressure and fluid checks) and tells the Owner about any fault it finds.</li>
    <li>Big Kahuna keeps a record of every booking of the vehicle and gives the Owner a statement with each payout.</li>
  </ol>

  <h2>6. Commission, payouts and statements</h2>
  <ol>
    <li>For each booking of the vehicle, the Owner earns the Owner’s share: collected car hire minus commission.</li>
    <li>Driver fees stay with Big Kahuna in full. Big Kahuna pays its drivers.</li>
    <li>Extras are not shared unless Schedule B says otherwise. Damage and excess recoveries go first to repairing the vehicle.</li>
    <li>A booking becomes payable only once it is a completed booking. Bookings where the customer still owes money are shown on the statement as waiting for customer payment, and are paid once the customer pays.</li>
    <li>Big Kahuna pays the Owner <strong><?= e($cycleWords) ?></strong>, by the method in Schedule C, within <?= (int)$terms['payout_days'] ?> days of each period ending. Each payout comes with a statement listing every booking, the driver fee, the commission, the amount paid and the payout reference (M-Pesa code or bank reference).</li>
    <li>A booking keeps the commission rate in force when it was made. A new rate applies only to bookings not yet completed when the change is agreed in writing.</li>
    <li>Big Kahuna may deduct from a payout, with a written breakdown: repair or service costs it paid on the Owner’s behalf (with receipts); refunds owed to customers because the vehicle broke down or was unavailable; and any tax the law requires it to withhold.</li>
    <li>The Owner has <?= (int)$terms['query_days'] ?> days from receiving a statement to query it in writing. After that, the statement is treated as accepted.</li>
    <li>Each party pays its own taxes. The Owner declares income from the vehicle to KRA.</li>
  </ol>
  <table class="example keep">
    <thead><tr><th>Example: 3-day booking with a driver, <?= e($defaultPct) ?> commission</th><th>KES</th></tr></thead>
    <?php
      $exTotal = 36000; $exDriver = 6000; $exHire = $exTotal - $exDriver;
      $exComm = round($exHire * (float)$partner['default_commission_pct'] / 100, 2);
      $n = static fn($x): string => number_format($x, (floor($x) == $x) ? 0 : 2);
    ?>
    <tbody>
      <tr><td>Booking total paid by customer</td><td><?= $n($exTotal) ?></td></tr>
      <tr><td>Less driver fee (Big Kahuna)</td><td><?= $n($exDriver) ?></td></tr>
      <tr><td>Car hire amount</td><td><?= $n($exHire) ?></td></tr>
      <tr><td>Less commission <?= e($defaultPct) ?></td><td><?= $n($exComm) ?></td></tr>
      <tr><td><strong>Owner’s share</strong></td><td><strong><?= $n($exHire - $exComm) ?></strong></td></tr>
    </tbody>
  </table>

  <h2>7. Maintenance, damage, accidents and theft</h2>
  <ol>
    <li>Scheduled service is due every <?= e($terms['service_km']) ?> km or as the manufacturer says. Big Kahuna arranges it at a garage both parties agree on. The Owner pays for it, directly or by deduction under clause 6.7.</li>
    <li>Big Kahuna may approve urgent repairs up to KES <?= e($terms['repair_limit']) ?> without asking, to keep the vehicle safe or get a customer moving. Anything above that needs the Owner’s approval, which the Owner gives or refuses within 24 hours.</li>
    <li>Damage during a hire is recovered from the customer under Big Kahuna’s rental terms and deposit. Where a claim goes to the insurer, the excess is paid from the customer’s deposit or recovery first, and any part Big Kahuna cannot recover is shared <?= e($terms['excess_split']) ?> between Big Kahuna and the Owner.</li>
    <li>Damage caused by Big Kahuna’s staff or drivers is Big Kahuna’s cost, after any insurance payout.</li>
    <li>After an accident or theft, Big Kahuna tells the Owner within 24 hours, reports to the police and the insurer, obtains the police abstract, and supports the claim with booking records, customer details and tracker data.</li>
    <li>Nothing is owed to the Owner for days the vehicle is off the road for repair, unless Big Kahuna’s staff caused the damage. Then Big Kahuna pays <?= (int)$terms['downtime_pct'] ?>% of the vehicle’s average daily Owner’s share for the downtime, for up to <?= (int)$terms['downtime_days'] ?> days.</li>
  </ol>

  <h2>8. Use, tracking and availability</h2>
  <ol>
    <li>The vehicle is used only for Big Kahuna hires, servicing and moving between locations. Staff may not use it privately.</li>
    <li>Big Kahuna’s rental terms bind every customer and ban off-road use, racing, sub-letting, carrying goods for hire, and leaving Kenya without written approval.</li>
    <li>A GPS tracker is fitted for the whole term, paid for by <?= $blank(130) ?>. Both parties may see its location. The Owner does not contact customers directly.</li>
    <li>The Owner may block dates for personal use with <?= (int)$terms['personal_use_days'] ?> days’ notice. Dates with a confirmed booking cannot be blocked.</li>
    <li>Big Kahuna does not promise any minimum number of bookings or income.</li>
  </ol>

  <h2>9. Term and ending the agreement</h2>
  <ol>
    <li>This Agreement starts on <?= $start !== '' ? '<strong>' . e($start) . '</strong>' : $blank(150) ?> and runs for <?= (int)$terms['term_months'] ?> months. It then continues month to month until either party ends it.</li>
    <li>Either party may end it with <?= (int)$terms['notice_days'] ?> days’ written notice.</li>
    <li>Either party may end it at once by written notice if the other commits a serious breach and does not fix it within 7 days of notice, becomes insolvent, or acts fraudulently.</li>
    <li>Big Kahuna may also end it at once if the vehicle’s insurance, inspection or registration lapses, or the vehicle is repossessed or seized.</li>
    <li>When it ends, Big Kahuna finishes any confirmed bookings (unless the Owner agrees to cancel them and pays any customer refunds), returns the vehicle within <?= (int)$terms['return_days'] ?> days with a signed return checklist, and pays all money due with a final statement within <?= (int)$terms['final_pay_days'] ?> days of the last booking being completed.</li>
  </ol>

  <h2>10. Liability, data, disputes and general</h2>
  <ol>
    <li>Each party is responsible for losses caused by its own breach or negligence. Neither is liable for lost profits or indirect loss. Big Kahuna’s total liability is capped at the Owner’s share paid in the <?= (int)$terms['liability_months'] ?> months before the claim, except for fraud or damage under clause 7.4.</li>
    <li>The Owner covers Big Kahuna against claims caused by a false document, a defect the Owner knew about, or a third party’s claim to the vehicle. Big Kahuna covers the Owner against claims caused by its own staff’s negligence.</li>
    <li>Customer data belongs to Big Kahuna. Each party handles personal data in line with the Data Protection Act, 2019, and the Owner uses customer or tracker data only to protect the vehicle.</li>
    <li>Rates, commission and customer details stay confidential, except where the law requires disclosure.</li>
    <li>The parties first try to settle any dispute by talking, within 14 days. If that fails, it goes to a single arbitrator in Nairobi under the Arbitration Act, 1995. Claims within the Small Claims Court limit may go there instead.</li>
    <li>The laws of Kenya govern this Agreement.</li>
    <li>Notices go to the addresses, emails or phone numbers in clause 1. An email or WhatsApp message counts as written notice once the recipient acknowledges it.</li>
    <li>This Agreement and its Schedules replace all earlier discussions. Changes must be in writing and signed by both parties.</li>
    <li>This Agreement creates no partnership, employment or agency. The Owner may not assign it without Big Kahuna’s written consent.</li>
  </ol>

  <h2>Schedule A: Vehicles</h2>
  <table class="keep">
    <thead><tr><th>Make &amp; model</th><th>Year</th><th>Reg. no.</th><th>Colour</th><th>Chassis no.</th><th>Odometer at handover</th><th>Commission</th></tr></thead>
    <tbody>
    <?php foreach ($cars as $c): ?>
      <tr>
        <td><?= e(trim(($c['brand'] ?? '') . ' ' . ($c['model'] ?? '')) ?: $c['name']) ?></td>
        <td><?= e((string)($c['year'] ?? '')) ?></td>
        <td><?= e((string)($c['plate_number'] ?? '')) ?></td>
        <td></td><td></td><td></td>
        <td><?= e($pct($c['partner_commission_pct'] ?? $partner['default_commission_pct'])) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php for ($i = count($cars); $i < max(2, count($cars) + 1); $i++): ?>
      <tr><td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
    <?php endfor; ?>
    </tbody>
  </table>

  <h2>Schedule B: Commission and special terms</h2>
  <ol>
    <li>Big Kahuna’s commission: <strong><?= e($defaultPct) ?></strong> of collected car hire, unless a different rate is shown for a vehicle in Schedule A.</li>
    <li>Payout cycle: <strong><?= e(PartnerService::CYCLES[$partner['payout_cycle'] ?? 'monthly'] ?? 'Every month') ?></strong>.</li>
    <li>Extras shared with the Owner: <strong>none</strong>, unless written here: <?= $blank(220) ?></li>
    <li>Other agreed terms: <?= !empty($partner['notes']) ? e($partner['notes']) : $blank(360) ?></li>
  </ol>

  <h2>Schedule C: Payout details</h2>
  <ol>
    <li>Method: <strong><?= e(PartnerService::METHODS[$method] ?? 'M-Pesa') ?></strong></li>
    <li><?= $method === 'bank' ? 'Bank, branch, account name and number' : ($method === 'cash' ? 'Paid in cash against a signed receipt' : 'M-Pesa number') ?>: <?= $method === 'cash' ? '' : $v($payDetails, 260) ?></li>
    <li>The Owner tells Big Kahuna in writing before any change to these details. Payments sent to the details above count as paid.</li>
  </ol>

  <h2>Signatures</h2>
  <table class="keep signatures">
    <thead><tr><th></th><th><?= e($siteName) ?></th><th>Owner</th></tr></thead>
    <tbody>
      <tr><th>Name</th><td></td><td><?= e($name) ?></td></tr>
      <tr><th>Title / ID no.</th><td></td><td><?= e((string)($partner['id_number'] ?? '')) ?></td></tr>
      <tr><th>Signature</th><td class="sign"></td><td class="sign"></td></tr>
      <tr><th>Date</th><td></td><td></td></tr>
      <tr><th>Witness name &amp; signature</th><td class="sign"></td><td class="sign"></td></tr>
    </tbody>
  </table>
</div>
</body>
</html>
