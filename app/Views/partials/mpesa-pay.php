<?php
/**
 * M-Pesa STK Push payment box (Kopo Kopo). The customer types the phone
 * number, taps Pay, gets the M-Pesa PIN prompt on that phone and this box
 * waits for the result (public_html/assets/js/mpesa-pay.js).
 *
 * Variables:
 *   $payUrl       POST endpoint that sends the prompt
 *   $amount       amount that will be requested (KES)
 *   $buttonLabel  e.g. "Pay deposit"
 *   $phone        number to pre-fill (booking phone)
 *   $publicToken  booking link token ('' for logged-in/admin pages)
 *   $title        optional heading (omit to render only the form)
 *   $intro        optional text under the heading
 *   $note         optional help text under the phone field
 *   $successText  optional message shown once paid (before the page reloads)
 */
$mpesaId = 'mpesa-' . substr(md5((string)$payUrl), 0, 8);
$amountWhole = (int)ceil((float)$amount - 0.009);
$phoneValue = (string)($phone ?? '');
if (preg_match('/^\+?254(\d{9})$/', preg_replace('/\s+/', '', $phoneValue) ?? '', $m)) {
    $phoneValue = '0' . $m[1];
}
?>
<div class="payment-card payment-card-mpesa" id="<?= e($mpesaId) ?>"
     data-mpesa-pay
     data-pay-url="<?= e($payUrl) ?>"
     data-status-url="<?= e(base_url('payments/')) ?>"
     data-public-token="<?= e((string)($publicToken ?? '')) ?>"
     data-csrf="<?= e(csrf_token()) ?>"
     data-amount="<?= $amountWhole ?>"
     data-success-text="<?= e((string)($successText ?? 'Payment received. Updating your booking…')) ?>">
  <?php if (!empty($title)): ?>
    <div class="payment-card-header">
      <span class="payment-icon"><i class="fa-solid fa-mobile-screen-button"></i></span>
      <div>
        <span class="section-eyebrow">PAY WITH M-PESA</span>
        <h2><?= e($title) ?></h2>
        <?php if (!empty($intro)): ?><p><?= $intro /* trusted markup from the view */ ?></p><?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <form class="payment-mpesa-form" data-mpesa-form novalidate>
    <label for="<?= e($mpesaId) ?>-phone">M-Pesa phone number</label>
    <input type="tel" id="<?= e($mpesaId) ?>-phone" name="phone" inputmode="tel" autocomplete="tel"
           value="<?= e($phoneValue) ?>" placeholder="0712 345 678" maxlength="16" required>
    <small><?= e((string)($note ?? 'We will send an M-Pesa prompt to this phone. Enter your M-Pesa PIN on the phone to pay.')) ?></small>
    <button type="submit" class="btn btn-primary btn-block payment-pay-btn" data-mpesa-btn>
      <i class="fa-solid fa-mobile-screen-button"></i> <?= e($buttonLabel) ?> <?= money($amountWhole) ?>
    </button>
  </form>
  <p class="field-error" data-mpesa-error role="alert" hidden></p>
  <div class="payment-waiting payment-inline-state" data-mpesa-state hidden aria-live="polite"></div>

  <div class="payment-trust-row">
    <span><i class="fa-solid fa-mobile-screen-button"></i> Lipa na M-Pesa</span>
    <span><i class="fa-solid fa-shield-halved"></i> PIN entered on your phone</span>
    <span><i class="fa-solid fa-bolt"></i> Confirmed instantly</span>
  </div>
</div>
<script src="<?= asset('js/mpesa-pay.js') ?>" defer></script>
