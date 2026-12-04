<?php view('layouts/header',['seo'=>$seo]); ?>
<?php $w = static fn(string $key, string $default = ''): string => setting('website', $key, $default); ?>
<div class="container booking-status-page">
  <div class="booking-status-hero">
    <span class="section-eyebrow">BOOKING TRACKER</span>
    <h1><?= e($booking['booking_ref']) ?></h1>
    <p><?= e($w('booking_status_tagline')) ?></p>
  </div>
  <div class="booking-status-grid">
    <section class="card">
      <div class="card-header"><div><h2><?= e($booking['car_name']) ?></h2><small><?= e(ucfirst(str_replace('_',' ',$booking['driver_option']))) ?></small></div><span class="badge badge-<?= e($booking['status']) ?>"><?= e(ucfirst($booking['status'])) ?></span></div>
      <div class="booking-summary-grid">
        <div><small>Pickup</small><strong><?= e(date('d M Y, H:i',strtotime($booking['pickup_date']))) ?></strong><span><?= e($booking['pickup_location']) ?></span></div>
        <div><small>Return</small><strong><?= e(date('d M Y, H:i',strtotime($booking['return_date']))) ?></strong><span><?= e($booking['dropoff_location']) ?></span></div>
        <div><small>Total</small><strong><?= e(booking_total_label($booking)) ?></strong><span><?= (int)$booking['total_days'] ?> day(s)<?php if ($savings = booking_savings_note($booking)): ?><br>Includes <?= e($savings) ?><?php endif; ?></span></div>
        <div><small>Paid</small><strong><?= money($paid) ?></strong><span><?= booking_quote_pending($booking) ? 'Awaiting quote' : ($balance>0 ? money($balance).' balance' : 'Paid in full') ?></span></div>
      </div>
    </section>
    <section class="card">
      <div class="card-header"><h2>Payment</h2></div>
      <?php if(booking_quote_pending($booking)): ?>
        <div class="booking-quote-panel"><strong><i class="fa-solid fa-file-invoice"></i> Quotation in progress</strong><span>We will send the price for your trip shortly. Payment opens here once your quote is ready.</span></div>
      <?php elseif($balance>0): ?>
        <p>Your current outstanding balance is <strong><?= money($balance) ?></strong>.</p>
        <?php if($mpesaEnabled && $nextPayment > 0 && !in_array($booking['status'], ['completed','cancelled'], true)): ?>
          <small class="payment-next-step"><?= $nextPaymentPurpose === 'balance' ? 'Your deposit is covered. Pay the remaining balance to complete the rental.' : 'Pay the required deposit to secure your reservation.' ?></small>
          <?php view('partials/mpesa-pay', [
              'payUrl' => base_url('book/' . (int)$booking['id'] . '/pay'),
              'amount' => $nextPayment,
              'buttonLabel' => $nextPaymentPurpose === 'balance' ? 'Pay balance' : 'Pay deposit',
              'phone' => (string)$booking['phone'],
              'publicToken' => $publicToken,
          ]); ?>
        <?php else: ?>
          <div class="payment-result payment-result-pending">
            <span class="payment-result-icon"><i class="fa-solid fa-clock"></i></span>
            <div><strong>Online payment temporarily unavailable</strong><span>Please contact us and we will help you pay.</span></div>
          </div>
        <?php endif; ?>
      <?php else: ?>
        <div class="empty-state"><i class="fa-solid fa-circle-check"></i><strong>Payment complete</strong><span>Your recorded payments cover the current booking total.</span></div>
      <?php endif; ?>
    </section>
    <?php if (BookingDocumentService::enabled() && !in_array($booking['status'], ['completed', 'cancelled'], true)):
      $haveDocs = BookingDocumentService::make()->typesFor((int) $booking['id']);
      $needLicence = ($booking['driver_option'] ?? '') !== 'with_driver'; ?>
    <section class="card booking-docs-card">
      <div class="card-header"><h2>Your documents</h2></div>
      <p>Upload a clear photo or PDF before pickup to make handover quicker. Files are stored privately and only our team can view them.</p>
      <ul class="booking-docs-status">
        <li class="<?= $haveDocs['id_document'] ? 'is-done' : '' ?>"><i class="fa-solid <?= $haveDocs['id_document'] ? 'fa-circle-check' : 'fa-circle' ?>"></i> ID or passport<?= $haveDocs['id_document'] ? ' received' : '' ?></li>
        <?php if ($needLicence): ?><li class="<?= $haveDocs['driving_licence'] ? 'is-done' : '' ?>"><i class="fa-solid <?= $haveDocs['driving_licence'] ? 'fa-circle-check' : 'fa-circle' ?>"></i> Driving licence<?= $haveDocs['driving_licence'] ? ' received' : '' ?></li><?php endif; ?>
      </ul>
      <form action="<?= base_url('booking/' . rawurlencode($booking['booking_ref']) . '/' . rawurlencode($publicToken) . '/documents') ?>" method="post" enctype="multipart/form-data" class="booking-docs-form">
        <?= csrf_field() ?>
        <label>ID or passport <input type="file" name="id_document" accept="image/jpeg,image/png,image/webp,application/pdf"></label>
        <?php if ($needLicence): ?><label>Driving licence <input type="file" name="driving_licence" accept="image/jpeg,image/png,image/webp,application/pdf"></label><?php endif; ?>
        <small>JPG, PNG, WebP or PDF, up to 5 MB each.</small>
        <button type="submit" class="btn btn-outline btn-on-light"><i class="fa-solid fa-upload"></i> Upload securely</button>
      </form>
    </section>
    <?php endif; ?>
  </div>
  <div class="card booking-status-help"><strong><?= e($w('booking_need_help_title')) ?></strong><span><?= e($w('booking_need_help_text')) ?> <strong><?= e($booking['booking_ref']) ?></strong>.</span></div>
</div>
<?php view('layouts/footer'); ?>
