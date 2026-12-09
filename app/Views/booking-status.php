<?php view('layouts/header',['seo'=>$seo]); ?>
<?php
$w = static fn(string $key, string $default = ''): string => setting('website', $key, $default);
$progress = booking_progress($booking, (float)$paid, (float)$depositTarget, !empty($manualPending));
$closed = in_array($booking['status'], ['completed','cancelled'], true);
$canPay = !booking_quote_pending($booking) && $balance > 0 && $nextPayment > 0 && !$closed;
$waNumber = preg_replace('/\D+/', '', (string)setting('general', 'whatsapp_number', ''));
$phone = (string)setting('general', 'phone_primary', '');
$waText = rawurlencode('Hi Big Kahuna, about my booking ' . $booking['booking_ref'] . ': ');
$pickupTs = strtotime((string)$booking['pickup_date']);
$returnTs = strtotime((string)$booking['return_date']);
$trackerUrl = $trackerUrl ?? '';
?>
<div class="bk-tracker">
  <section class="bk-tracker-hero bk-tracker-hero--<?= e($progress['tone']) ?>">
    <div class="container">
      <div class="bk-tracker-hero-top">
        <span class="section-eyebrow">BOOKING TRACKER</span>
        <span class="bk-tracker-pill bk-tracker-pill--<?= e($progress['tone']) ?>"><?= e($progress['pill']) ?></span>
      </div>
      <h1><?= e($progress['title']) ?></h1>
      <p class="bk-tracker-lead"><?= e($progress['text']) ?></p>
      <div class="bk-tracker-hero-actions">
        <?php if ($canPay): ?>
          <a href="#pay" class="btn btn-primary"><i class="fa-solid fa-mobile-screen-button"></i> Pay <?= money(ceil($nextPayment - 0.009)) ?> with M-Pesa</a>
        <?php endif; ?>
        <?php if ($waNumber !== ''): ?>
          <a href="https://wa.me/<?= e($waNumber) ?>?text=<?= $waText ?>" target="_blank" rel="noopener" class="btn <?= $canPay ? 'btn-outline' : 'btn-primary' ?>"><i class="fa-brands fa-whatsapp"></i> WhatsApp us</a>
        <?php endif; ?>
        <?php if ($phone !== ''): ?>
          <a href="<?= e(tel_href($phone)) ?>" class="btn btn-outline"><i class="fa-solid fa-phone"></i> Call</a>
        <?php endif; ?>
      </div>
      <div class="bk-tracker-ref">
        <span>Reference</span>
        <strong><?= e($booking['booking_ref']) ?></strong>
        <button type="button" class="bk-copy-btn" data-copy="<?= e($booking['booking_ref']) ?>" aria-label="Copy booking reference"><i class="fa-regular fa-copy" aria-hidden="true"></i><span>Copy</span></button>
      </div>
    </div>
  </section>

  <div class="container">
    <?php if (!$progress['cancelled']): ?>
      <ol class="bk-progress" aria-label="Booking progress">
        <?php foreach ($progress['steps'] as $i => $step): ?>
          <li class="bk-progress-step bk-progress-step--<?= e($step['state']) ?>"<?= $step['state'] === 'current' ? ' aria-current="step"' : '' ?>>
            <span class="bk-progress-dot"><?php if ($step['state'] === 'done'): ?><i class="fa-solid fa-check" aria-hidden="true"></i><?php else: ?><?= $i + 1 ?><?php endif; ?></span>
            <span class="bk-progress-label"><?= e($step['label']) ?></span>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>

    <div class="bk-tracker-grid">
      <div class="bk-tracker-main">
        <section class="bk-tracker-card bk-trip-card">
          <div class="bk-trip-car">
            <div class="bk-trip-photo">
              <?php if (!empty($booking['car_image'])): ?>
                <?= car_image_picture($booking['car_image'], $booking['car_name'], ['sizes' => '(max-width: 700px) 100vw, 320px', 'width' => 480, 'height' => 300, 'loading' => 'eager']) ?>
              <?php else: ?>
                <div class="car-card-placeholder"><i class="fa-solid fa-car"></i></div>
              <?php endif; ?>
            </div>
            <div>
              <h2><?= e($booking['car_name']) ?></h2>
              <div class="bk-trip-tags">
                <span><i class="fa-solid <?= ($booking['driver_option'] ?? '') === 'with_driver' ? 'fa-user-tie' : 'fa-car' ?>"></i> <?= e(booking_driver_label($booking['driver_option'] ?? null)) ?></span>
                <?php if (!empty($booking['car_seats'])): ?><span><i class="fa-solid fa-users"></i> <?= (int)$booking['car_seats'] ?> seats</span><?php endif; ?>
                <?php if (!empty($booking['car_transmission'])): ?><span><i class="fa-solid fa-gears"></i> <?= e(ucfirst((string)$booking['car_transmission'])) ?></span><?php endif; ?>
                <span><i class="fa-solid fa-calendar-days"></i> <?= (int)$booking['total_days'] ?> day<?= (int)$booking['total_days'] === 1 ? '' : 's' ?></span>
              </div>
            </div>
          </div>

          <div class="bk-trip-route">
            <div class="bk-trip-stop">
              <span class="bk-trip-stop-icon"><i class="fa-solid fa-location-dot"></i></span>
              <div><small>Pickup</small><strong><?= e(date('D d M Y', $pickupTs)) ?> &middot; <?= e(date('H:i', $pickupTs)) ?></strong><span><?= e($booking['pickup_location']) ?></span></div>
            </div>
            <div class="bk-trip-stop">
              <span class="bk-trip-stop-icon"><i class="fa-solid fa-flag-checkered"></i></span>
              <div><small>Return</small><strong><?= e(date('D d M Y', $returnTs)) ?> &middot; <?= e(date('H:i', $returnTs)) ?></strong><span><?= e($booking['dropoff_location']) ?></span></div>
            </div>
          </div>

          <dl class="bk-trip-money">
            <div><dt>Total</dt><dd><?= e(booking_total_label($booking)) ?></dd><?php if ($savings = booking_savings_note($booking)): ?><small>Includes <?= e($savings) ?></small><?php endif; ?></div>
            <div><dt>Paid</dt><dd><?= money($paid) ?></dd></div>
            <div class="<?= $balance > 0 && !booking_quote_pending($booking) ? 'is-due' : '' ?>"><dt>Balance</dt><dd><?= booking_quote_pending($booking) ? '—' : ($balance > 0 ? money($balance) : 'Paid in full') ?></dd></div>
          </dl>
        </section>

        <?php if (BookingDocumentService::enabled() && !$closed):
          $haveDocs = BookingDocumentService::make()->typesFor((int) $booking['id']);
          $needLicence = ($booking['driver_option'] ?? '') !== 'with_driver'; ?>
        <section class="bk-tracker-card booking-docs-card">
          <div class="bk-card-head"><h2><i class="fa-solid fa-id-card"></i> Your documents</h2><small>Speeds up handover</small></div>
          <ul class="booking-docs-status">
            <li class="<?= $haveDocs['id_document'] ? 'is-done' : '' ?>"><i class="fa-solid <?= $haveDocs['id_document'] ? 'fa-circle-check' : 'fa-circle' ?>"></i> ID or passport<?= $haveDocs['id_document'] ? ' received' : '' ?></li>
            <?php if ($needLicence): ?><li class="<?= $haveDocs['driving_licence'] ? 'is-done' : '' ?>"><i class="fa-solid <?= $haveDocs['driving_licence'] ? 'fa-circle-check' : 'fa-circle' ?>"></i> Driving licence<?= $haveDocs['driving_licence'] ? ' received' : '' ?></li><?php endif; ?>
          </ul>
          <?php if (!$haveDocs['id_document'] || ($needLicence && !$haveDocs['driving_licence'])): ?>
          <form action="<?= base_url('booking/' . rawurlencode($booking['booking_ref']) . '/' . rawurlencode($publicToken) . '/documents') ?>" method="post" enctype="multipart/form-data" class="booking-docs-form">
            <?= csrf_field() ?>
            <?php if (!$haveDocs['id_document']): ?><label>ID or passport <input type="file" name="id_document" accept="image/jpeg,image/png,image/webp,application/pdf"></label><?php endif; ?>
            <?php if ($needLicence && !$haveDocs['driving_licence']): ?><label>Driving licence <input type="file" name="driving_licence" accept="image/jpeg,image/png,image/webp,application/pdf"></label><?php endif; ?>
            <small>A clear photo or PDF, up to 5 MB each. Stored privately; only our team can view them.</small>
            <button type="submit" class="btn btn-outline btn-on-light"><i class="fa-solid fa-upload"></i> Upload securely</button>
          </form>
          <?php endif; ?>
        </section>
        <?php endif; ?>
      </div>

      <aside class="bk-tracker-side">
        <section class="bk-tracker-card bk-pay-card" id="pay">
          <div class="bk-card-head"><h2><i class="fa-solid fa-wallet"></i> Payment</h2></div>
          <?php if (booking_quote_pending($booking)): ?>
            <div class="booking-quote-panel"><strong><i class="fa-solid fa-file-invoice"></i> Quote on the way</strong><span>We will send the price for your dates shortly. Payment opens here as soon as it is ready, and we will message you.</span></div>
          <?php elseif ($balance <= 0): ?>
            <div class="bk-paid-state"><i class="fa-solid fa-circle-check"></i><div><strong>Paid in full</strong><span>Nothing more to pay for this booking.</span></div></div>
          <?php elseif ($closed): ?>
            <p class="bk-muted">This booking is closed. Contact us about the remaining <?= money($balance) ?>.</p>
          <?php elseif ($mpesaEnabled && $nextPayment > 0): ?>
            <small class="payment-next-step"><?= $nextPaymentPurpose === 'balance' ? 'Your deposit is covered. Pay the remaining balance before handover.' : 'Pay the deposit to secure your car.' ?></small>
            <?php view('partials/mpesa-pay', [
                'payUrl' => base_url('book/' . (int)$booking['id'] . '/pay'),
                'amount' => $nextPayment,
                'buttonLabel' => $nextPaymentPurpose === 'balance' ? 'Pay balance' : 'Pay deposit',
                'phone' => (string)$booking['phone'],
                'publicToken' => $publicToken,
            ]); ?>
            <?php if (PaymentController::manualAvailable()): ?>
              <?php view('partials/mpesa-manual', ['booking' => $booking, 'amount' => $nextPayment, 'publicToken' => $publicToken, 'compact' => true]); ?>
            <?php endif; ?>
          <?php elseif (PaymentController::manualAvailable() && $nextPayment > 0): ?>
            <small class="payment-next-step"><?= $nextPaymentPurpose === 'balance' ? 'Your deposit is covered. Pay the remaining balance before handover.' : 'Pay the deposit to secure your car.' ?></small>
            <?php view('partials/mpesa-manual', ['booking' => $booking, 'amount' => $nextPayment, 'publicToken' => $publicToken]); ?>
          <?php else: ?>
            <div class="payment-result payment-result-pending">
              <span class="payment-result-icon"><i class="fa-solid fa-clock"></i></span>
              <div><strong>Pay through our team</strong><span>Online payment is not available right now. WhatsApp or call us and we will help you pay <?= money($nextPayment) ?>.</span></div>
            </div>
          <?php endif; ?>
          <?php if ((float)$paid > 0): ?>
            <a href="<?= base_url('book/' . (int)$booking['id'] . '/receipt?token=' . rawurlencode($publicToken)) ?>" target="_blank" class="bk-link-btn"><i class="fa-solid fa-receipt"></i> View / print receipt</a>
          <?php endif; ?>
        </section>

        <?php if ($trackerUrl !== ''): ?>
        <section class="bk-tracker-card bk-save-card">
          <div class="bk-card-head"><h2><i class="fa-solid fa-bookmark"></i> Keep this page</h2></div>
          <p>This private link is how you check status, pay and upload documents, without an account. Don't share it publicly.</p>
          <div class="bk-save-actions">
            <button type="button" class="btn btn-dark btn-sm" data-copy="<?= e($trackerUrl) ?>"><i class="fa-regular fa-copy"></i> <span>Copy link</span></button>
            <a class="btn btn-outline btn-sm btn-on-light" href="https://wa.me/?text=<?= rawurlencode('My Big Kahuna booking ' . $booking['booking_ref'] . ': ' . $trackerUrl) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Send to my WhatsApp</a>
          </div>
        </section>
        <?php endif; ?>

        <section class="bk-tracker-card bk-help-card">
          <strong><?= e($w('booking_need_help_title', 'Need help?')) ?></strong>
          <span><?= e($w('booking_need_help_text', 'Contact our team with your booking reference.')) ?> <strong><?= e($booking['booking_ref']) ?></strong>.</span>
        </section>
      </aside>
    </div>
  </div>
</div>
<script src="<?= asset('js/booking-tracker.js') ?>" defer></script>
<?php view('layouts/footer'); ?>
