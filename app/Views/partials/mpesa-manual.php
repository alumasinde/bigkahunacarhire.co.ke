<?php
/**
 * Manual M-Pesa payment box: the customer pays the business Till, Paybill
 * or phone number from their own phone, then submits the M-Pesa
 * transaction code here. Staff confirm it in Admin -> Payments before the
 * booking counts it as paid. Used when there is no Kopo Kopo / Daraja
 * prompt (or as a fallback under the prompt).
 *
 * Variables:
 *   $booking      booking row (id, booking_ref, phone)
 *   $amount       amount due now (KES)
 *   $publicToken  booking link token ('' for logged-in pages)
 *   $title        optional heading
 *   $compact      true when shown under the STK prompt (collapsed)
 */
$details = PaymentController::manualDetails();
$amountWhole = (int)ceil((float)$amount - 0.009);
$ref = (string)$booking['booking_ref'];
$boxId = 'mpesa-manual-' . (int)$booking['id'] . '-' . substr(md5(uniqid('', true)), 0, 5);
$pending = PaymentService::make()->latestPendingManualForBooking((int)$booking['id']);
$pendingCode = $pending && !empty($pending['mpesa_receipt_number']) ? (string)$pending['mpesa_receipt_number'] : '';
$phoneValue = (string)($booking['phone'] ?? '');
if (preg_match('/^\+?254(\d{9})$/', preg_replace('/\s+/', '', $phoneValue) ?? '', $m)) {
    $phoneValue = '0' . $m[1];
}
$compact = !empty($compact);
?>
<?php if ($compact): ?><details class="payment-manual-toggle"><summary>Prefer to pay from your M-Pesa menu? Pay manually</summary><?php endif; ?>
<div class="payment-card payment-card-manual" id="<?= e($boxId) ?>"
     data-mpesa-manual
     data-pay-url="<?= e(base_url('book/' . (int)$booking['id'] . '/manual-pay')) ?>"
     data-public-token="<?= e((string)($publicToken ?? '')) ?>"
     data-csrf="<?= e(csrf_token()) ?>">
  <?php if (!empty($title)): ?>
    <div class="payment-card-header">
      <span class="payment-icon"><i class="fa-solid fa-mobile-screen-button"></i></span>
      <div>
        <span class="section-eyebrow">PAY WITH M-PESA</span>
        <h2><?= e($title) ?></h2>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($pendingCode !== ''): ?>
    <div class="payment-result payment-result-pending" data-manual-pending>
      <span class="payment-result-icon"><i class="fa-solid fa-hourglass-half"></i></span>
      <div><strong>We are checking your payment</strong><span>M-Pesa code <?= e($pendingCode) ?> was received. We will confirm it shortly. You can submit a corrected code below if needed.</span></div>
    </div>
  <?php endif; ?>

  <ol class="payment-manual-steps">
    <?php if ($details['type'] === 'till'): ?>
      <li>Open <strong>M-Pesa</strong> and choose <strong>Lipa na M-Pesa</strong> &rarr; <strong>Buy Goods and Services</strong>.</li>
      <li>Till number: <strong class="payment-manual-number"><?= e($details['number']) ?></strong></li>
    <?php elseif ($details['type'] === 'paybill'): ?>
      <li>Open <strong>M-Pesa</strong> and choose <strong>Lipa na M-Pesa</strong> &rarr; <strong>Pay Bill</strong>.</li>
      <li>Business number: <strong class="payment-manual-number"><?= e($details['number']) ?></strong></li>
      <li>Account number: <strong class="payment-manual-number"><?= e($details['account'] !== '' ? $details['account'] : $ref) ?></strong></li>
    <?php else: ?>
      <li>Open <strong>M-Pesa</strong> and choose <strong>Send Money</strong>.</li>
      <li>Phone number: <strong class="payment-manual-number"><?= e($details['number_display']) ?></strong></li>
    <?php endif; ?>
    <li>Amount: <strong class="payment-manual-number"><?= money($amountWhole) ?></strong></li>
    <li>Check the name shows <strong><?= e($details['name']) ?></strong>, enter your PIN and send.</li>
    <li>Type the M-Pesa code from the confirmation SMS below (for example <em>SLK4H7XQ2P</em>).</li>
  </ol>

  <form class="payment-manual-form" data-manual-form novalidate>
    <div class="payment-manual-fields">
      <label>M-Pesa code
        <input type="text" name="receipt" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20" placeholder="e.g. SLK4H7XQ2P" required>
      </label>
      <label>Phone that paid
        <input type="tel" name="phone" inputmode="tel" autocomplete="tel" maxlength="16" value="<?= e($phoneValue) ?>" placeholder="0712 345 678" required>
      </label>
    </div>
    <button type="submit" class="btn btn-primary btn-block" data-manual-btn><i class="fa-solid fa-paper-plane"></i> I have paid, submit code</button>
  </form>
  <p class="field-error" data-manual-error role="alert" hidden></p>
  <div class="payment-waiting payment-inline-state" data-manual-state hidden aria-live="polite"></div>
  <small class="payment-manual-note">Your booking shows as paid once our team confirms the transaction, usually within a few minutes during working hours.</small>
</div>
<?php if ($compact): ?></details><?php endif; ?>
<script src="<?= asset('js/mpesa-manual.js') ?>" defer></script>
