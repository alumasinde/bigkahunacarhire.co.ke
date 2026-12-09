<?php view('layouts/header', ['seo' => $seo]); ?>
<section class="track-page">
  <div class="container">
    <div class="track-card">
      <span class="section-eyebrow">TRACK BOOKING</span>
      <h1>Find your booking</h1>
      <p class="track-lead">Check your booking status, pay the deposit or upload your documents.</p>

      <form action="<?= base_url('track') ?>" method="post" class="track-form" novalidate>
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="booking_ref">Booking reference</label>
          <input type="text" id="booking_ref" name="booking_ref" value="<?= e($old['booking_ref'] ?? '') ?>" placeholder="BK-1C85FB57" autocapitalize="characters" autocomplete="off" spellcheck="false" maxlength="20" required>
          <small>It's in the confirmation email or SMS we sent you.</small>
        </div>
        <div class="form-group">
          <label for="phone">Phone number used for the booking</label>
          <input type="tel" id="phone" name="phone" value="<?= e($old['phone'] ?? '') ?>" placeholder="0712 345 678" inputmode="tel" autocomplete="tel" maxlength="20" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block"><i class="fa-solid fa-magnifying-glass"></i> Find my booking</button>
      </form>

      <div class="track-help">
        <?php if ($wa = preg_replace('/\D+/', '', (string)setting('general', 'whatsapp_number', ''))): ?>
          <p>Can't find your reference? <a href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode('Hi Big Kahuna, I need help finding my booking.') ?>" target="_blank" rel="noopener">WhatsApp us</a> and we'll help.</p>
        <?php endif; ?>
        <p class="track-login">Have a customer account? <a href="<?= base_url('account/login') ?>">Log in</a></p>
      </div>
    </div>
  </div>
</section>
<?php view('layouts/footer'); ?>
