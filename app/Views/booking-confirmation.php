<?php view('layouts/header', ['seo' => $seo]); ?>
<?php $w = static fn(string $key, string $default = ''): string => setting('website', $key, $default); ?>

<section>
  <div class="container text-center booking-success-page">
    <div class="booking-success-icon"><i class="fa-solid fa-check"></i></div>
    <?php $isConfirmed = $booking && ($booking['status'] ?? '') === 'confirmed'; ?>
    <h1><?= e($isConfirmed ? $w('confirmation_confirmed_title') : $w('confirmation_received_title')) ?><?= $booking ? ', ' . e($booking['first_name']) : '' ?>!</h1>
    <p class="booking-success-lead"><?= e($booking && booking_quote_pending($booking) ? 'Your quote request is in our system. We will send your price shortly — no payment is needed until then.' : ($isConfirmed ? $w('confirmation_confirmed_lead') : $w('confirmation_received_lead'))) ?></p>

    <?php if ($booking): ?>
      <div class="booking-reference-card">
        <span>Booking reference</span>
        <strong><?= e($booking['booking_ref']) ?></strong>
        <small><?= e($booking['car_name']) ?> &middot; <?= booking_quote_pending($booking) ? 'Quote to follow' : money($booking['total_price']) . ' total' ?><?php if ($savings = booking_savings_note($booking)): ?> &middot; includes <?= e($savings) ?><?php endif; ?></small>
      </div>

      <?php if (!empty($publicToken)):
        $trackerUrl = base_url('booking/' . rawurlencode($booking['booking_ref']) . '/' . rawurlencode($publicToken)); ?>
        <div class="bk-link-card">
          <div class="bk-link-card-copy">
            <span class="bk-link-card-icon"><i class="fa-solid fa-link"></i></span>
            <div>
              <strong>Your private booking page</strong>
              <span>Check status, pay and upload documents here, no login needed. Save it: we also sent it to you.</span>
            </div>
          </div>
          <div class="bk-link-card-actions">
            <a class="btn btn-primary" href="<?= e($trackerUrl) ?>"><i class="fa-solid fa-route"></i> <?= e($w('confirmation_track_booking', 'Track booking')) ?></a>
            <button type="button" class="btn btn-outline btn-on-light" data-copy="<?= e($trackerUrl) ?>"><i class="fa-regular fa-copy"></i> <span>Copy link</span></button>
            <a class="btn btn-outline btn-on-light" href="https://wa.me/?text=<?= rawurlencode('My Big Kahuna booking ' . $booking['booking_ref'] . ': ' . $trackerUrl) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Send to my WhatsApp</a>
          </div>
        </div>
      <?php endif; ?>

      <?php
        $paymentCompleted = $payment && (($payment['status'] ?? '') === 'completed');
        $paidAmount = 0.0;
        if (class_exists('PaymentService')) {
            try {
                $paidAmount = (float) PaymentService::make()->completedTotalForBooking((int)$booking['id']);
            } catch (Throwable $e) {
                $paidAmount = $paymentCompleted ? (float)($payment['amount'] ?? 0) : 0.0;
            }
        }
        $balance = max(0, round((float)$booking['total_price'] - $paidAmount, 2));
        $configuredDeposit = max(1, (int)round((float)$booking['total_price'] * $depositPct / 100));
        $depositRemaining = max(0, round($configuredDeposit - $paidAmount, 2));
        $paymentPurpose = $balance > 0 && $depositRemaining > 0 ? 'deposit' : ($balance > 0 ? 'balance' : 'paid');
        $nextPaymentAmount = $paymentPurpose === 'balance' ? $balance : min($balance, $depositRemaining);
        $paymentLabel = $paymentPurpose === 'balance' ? 'Pay remaining balance' : 'Pay deposit';
      ?>

      <?php if (booking_quote_pending($booking)): ?>
        <div class="bk-next-steps" role="status">
          <h2>What happens next</h2>
          <ol>
            <li class="is-done"><span><i class="fa-solid fa-check"></i></span><div><strong>Request received</strong><small>Your dates and car are noted.</small></div></li>
            <li class="is-current"><span>2</span><div><strong>We send your price</strong><small>This car is priced on request. You will get the quote by phone, WhatsApp or email, usually the same day.</small></div></li>
            <li><span>3</span><div><strong>Pay the deposit</strong><small>Open your booking page and pay with M-Pesa to reserve the car.</small></div></li>
            <li><span>4</span><div><strong>Pick up and drive</strong><small>Bring your ID<?= ($booking['driver_option'] ?? '') !== 'with_driver' ? ' and driving licence' : '' ?>.</small></div></li>
          </ol>
          <p class="bk-next-steps-note"><i class="fa-solid fa-circle-info"></i> Nothing to pay yet.</p>
        </div>

      <?php elseif ($balance <= 0): ?>
        <div class="payment-state payment-state-success">
          <i class="fa-solid fa-circle-check"></i>
          <div>
            <strong><?= e($w('confirmation_payment_complete')) ?></strong>
            <span><?= e($w('confirmation_payment_complete_text')) ?></span>
          </div>
        </div>
        <?php if ($paymentCompleted && !empty($payment['reference'])): ?>
          <div class="payment-reference payment-reference-light">
            <span><?= !empty($payment['mpesa_receipt_number']) ? 'M-Pesa receipt' : 'Payment reference' ?></span><strong><?= e($payment['mpesa_receipt_number'] ?: $payment['reference']) ?></strong>
          </div>
        <?php endif; ?>
        <?php if ($paymentCompleted): ?>
          <a href="<?= base_url('book/' . (int)$booking['id'] . '/receipt') ?>" target="_blank" class="btn btn-outline btn-sm" style="margin-top:10px;">
            <i class="fa-solid fa-receipt"></i> View / Print Receipt
          </a>
        <?php endif; ?>

      <?php elseif ($mpesaEnabled): ?>
        <?php if ($paidAmount > 0): ?>
          <div class="payment-state payment-state-success payment-state-partial">
            <i class="fa-solid fa-circle-check"></i>
            <div>
              <strong>Payment received: <?= money($paidAmount) ?></strong>
              <span>Your payment has been confirmed. <?= money($balance) ?> remains on this booking.</span>
            </div>
          </div>
        <?php endif; ?>
        <?php if ($payment && ($payment['status'] ?? '') === 'failed' && !in_array($payment['result_code'] ?? '', ['superseded', 'NOT_SENT'], true)): ?>
          <div class="payment-result payment-result-failed">
            <span class="payment-result-icon"><i class="fa-solid fa-circle-exclamation"></i></span>
            <div><strong>Last payment attempt not completed</strong><span>You can send the M-Pesa prompt again below.</span></div>
          </div>
        <?php endif; ?>
        <?php view('partials/mpesa-pay', [
            'payUrl' => base_url('book/' . (int)$booking['id'] . '/pay'),
            'amount' => $nextPaymentAmount,
            'buttonLabel' => $paymentLabel,
            'phone' => (string)$booking['phone'],
            'publicToken' => $publicToken ?? '',
            'title' => $paymentLabel . ' · ' . money(ceil($nextPaymentAmount - 0.009)),
            'intro' => e($mpesaDescription) . ' Current balance: <strong>' . money($balance) . '</strong>.',
        ]); ?>
        <?php if (PaymentController::manualAvailable()): ?>
          <?php view('partials/mpesa-manual', ['booking' => $booking, 'amount' => $nextPaymentAmount, 'publicToken' => $publicToken ?? '', 'compact' => true]); ?>
        <?php endif; ?>

      <?php elseif (PaymentController::manualAvailable() && $nextPaymentAmount > 0): ?>
        <?php view('partials/mpesa-manual', [
            'booking' => $booking,
            'amount' => $nextPaymentAmount,
            'publicToken' => $publicToken ?? '',
            'title' => $paymentLabel . ' · ' . money(ceil($nextPaymentAmount - 0.009)),
        ]); ?>

      <?php else: ?>
        <div class="payment-state payment-state-pending">
          <i class="fa-solid fa-clock"></i>
          <div>
            <strong>Online payment is currently unavailable</strong>
            <span>Your booking is saved. Our team will contact you with payment instructions.</span>
          </div>
        </div>
        <?php if (!empty($publicToken)): ?>
          <a class="btn btn-primary btn-sm" style="margin-top:10px;" href="<?= base_url('booking/' . rawurlencode($booking['booking_ref']) . '/' . rawurlencode($publicToken)) ?>">
            <i class="fa-solid fa-credit-card"></i> View Payment Options
          </a>
        <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>

    <?php if (CustomerAuth::check()): ?>
      <div class="confirmation-account-note">
        <i class="fa-solid fa-circle-user"></i>
        <span>Track this rental anytime from your customer account.</span>
        <a href="<?= base_url('account/bookings/' . (int)$booking['id']) ?>">Open My Booking</a>
      </div>
    <?php endif; ?>

    <div class="hero-actions booking-actions">
      <a href="<?= base_url('fleet') ?>" class="btn btn-dark"><?= e($w('confirmation_browse_cars')) ?></a>
      <a href="<?= base_url('/') ?>" class="btn btn-outline" style="color:var(--color-primary-900);border-color:var(--color-primary-900);"><?= e($w('back_home_label')) ?></a>
    </div>
  </div>
</section>

<?php if ($booking && $mpesaEnabled && !booking_quote_pending($booking)): ?>
<script>
document.addEventListener('mpesa:sent', function () {
  if (typeof window.bkTrack !== 'function') return;
  window.bkTrack('add_payment_info', {
    currency: <?= json_encode(setting('general','currency','KES')) ?>,
    value: <?= json_encode((float)$nextPaymentAmount) ?>,
    payment_type: 'M-Pesa',
    items: [{item_id: <?= json_encode((string)$booking['car_id']) ?>, item_name: <?= json_encode((string)$booking['car_name']) ?>, item_category: 'car_rental', price: <?= json_encode((float)$booking['total_price']) ?>, quantity: 1}]
  });
});
</script>
<?php endif; ?>


<script src="<?= asset('js/booking-tracker.js') ?>" defer></script>
<?php view('layouts/footer'); ?>
<?php if ($booking): ?>
<script>
(function(){
  if(typeof window.bkTrack!=='function')return;
  // Report each booking once per browser session, not on every page reload.
  // Only remembered once actually sent, so accepting analytics later and reloading still reports it.
  var once=function(key,send){try{if(sessionStorage.getItem(key))return;}catch(e){}if(send()){try{sessionStorage.setItem(key,'1');}catch(e){}}};
  var ref=<?= json_encode((string)$booking['booking_ref']) ?>;
  var items=[{item_id:<?= json_encode((string)$booking['car_id']) ?>,item_name:<?= json_encode((string)$booking['car_name']) ?>,item_category:'car_rental',price:<?= json_encode((float)$booking['total_price']) ?>,quantity:1}];
  var currency=<?= json_encode(setting('general','currency','KES')) ?>;
  var total=<?= json_encode((float)$booking['total_price']) ?>;
  once('bk_lead_'+ref,function(){
    if(!bkTrack('generate_lead',{form:'booking',quote_request:<?= booking_quote_pending($booking) ? 'true' : 'false' ?>,currency:currency,value:total}))return false;
    bkTrack('booking_submitted',{currency:currency,value:total,transaction_id:ref,items:items});
    return true;
  });
  <?php if ($balance <= 0 && !booking_quote_pending($booking)): ?>
  once('bk_purchase_'+ref,function(){return bkTrack('purchase',{currency:currency,value:<?= json_encode((float)$paidAmount) ?>,transaction_id:ref,items:items});});
  <?php endif; ?>
})();
</script>
<?php endif; ?>
