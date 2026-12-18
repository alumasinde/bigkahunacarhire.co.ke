<?php view('admin/layout-header', ['seo' => $seo]); ?>

<?php
$settingsTabs = [
    'general'       => ['General', 'fa-sliders'],
    'website'       => ['Website & SEO', 'fa-globe'],
    'payments'      => ['Payments', 'fa-credit-card'],
    'notifications' => ['Notifications & WhatsApp', 'fa-bell'],
    'rentals'       => ['Rental Policy & Legal', 'fa-file-contract'],
    'integrations'  => ['Analytics & Reviews', 'fa-chart-line'],
];
?>
<nav class="settings-tabs" role="tablist" aria-label="Settings sections">
  <?php foreach ($settingsTabs as $key => [$label, $icon]): ?>
    <a href="#<?= e($key) ?>" class="settings-tab" role="tab" id="settings-tab-<?= e($key) ?>" data-settings-tab-link="<?= e($key) ?>" aria-selected="false"><i class="fa-solid <?= e($icon) ?>"></i> <?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<div data-settings-tab="general" class="card">
  <div class="card-header"><h2>General Settings</h2></div>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="general">
    <div class="form-row">
      <?php foreach ($general as $item): ?>
        <div class="form-group">
          <label for="gen-<?= e($item['setting_key']) ?>"><?= e(label_from_key($item['setting_key'])) ?></label>
          <?php if (str_contains($item['setting_key'], 'hours') || str_contains($item['setting_key'], 'embed')): ?>
            <textarea id="gen-<?= e($item['setting_key']) ?>" name="settings[<?= e($item['setting_key']) ?>]"><?= e($item['setting_value']) ?></textarea>
          <?php else: ?>
            <input type="text" id="gen-<?= e($item['setting_key']) ?>" name="settings[<?= e($item['setting_key']) ?>]" value="<?= e($item['setting_value']) ?>">
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save General Settings</button>
  </form>
</div>

<div data-settings-tab="website" class="card">
  <div class="card-header"><h2>Website Content</h2></div>
  <p class="settings-help">All public marketing copy and customer-facing business content is stored here. Update these values without editing PHP files.</p>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="website">
    <div class="form-row">
      <?php foreach ($websiteItems as $item): ?>
        <?php $key = $item['setting_key']; $longText = str_ends_with($key, '_text') || str_contains($key, 'intro') || str_contains($key, 'lead') || str_contains($key, 'note'); ?>
        <div class="form-group">
          <label for="web-<?= e($key) ?>"><?= e(label_from_key($key)) ?></label>
          <?php if ($longText): ?>
            <textarea id="web-<?= e($key) ?>" name="settings[<?= e($key) ?>]" rows="3"><?= e($item['setting_value']) ?></textarea>
          <?php else: ?>
            <input type="text" id="web-<?= e($key) ?>" name="settings[<?= e($key) ?>]" value="<?= e($item['setting_value']) ?>">
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Website Content</button>
  </form>
</div>

<?php
$gaOld = $_SESSION['old_analytics'] ?? [];
unset($_SESSION['old_analytics']);
$gaVal = static fn(string $key, string $default): string => (string) ($gaOld[$key] ?? setting('analytics', $key, $default));
?>
<div data-settings-tab="integrations" class="card" id="analytics-settings">
  <div class="card-header"><h2><i class="fa-brands fa-google"></i> Google Analytics</h2></div>
  <p style="color:var(--color-text-faint);font-size:0.85rem;margin-bottom:16px;">Paste the Measurement ID from Google Analytics → Admin → Data streams → your web stream (it starts with <code>G-</code>). When consent is required, the Google tag is on every page (so Google can detect it) but no analytics cookies are stored until a visitor accepts the cookie banner. Until then Google only receives anonymous, cookieless signals.</p>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="analytics">
    <div class="form-row">
      <div class="form-group">
        <label for="analytics_enabled">Analytics</label>
        <select id="analytics_enabled" name="settings[analytics_enabled]">
          <option value="0" <?= $gaVal('analytics_enabled', '0') !== '1' ? 'selected' : '' ?>>Disabled</option>
          <option value="1" <?= $gaVal('analytics_enabled', '0') === '1' ? 'selected' : '' ?>>Enabled</option>
        </select>
      </div>
      <div class="form-group">
        <label for="ga4_measurement_id">Measurement ID</label>
        <input type="text" id="ga4_measurement_id" name="settings[ga4_measurement_id]" value="<?= e($gaOld['ga4_measurement_id_raw'] ?? setting('analytics', 'ga4_measurement_id')) ?>" placeholder="G-XXXXXXXXXX" maxlength="24" autocomplete="off">
      </div>
      <div class="form-group">
        <label for="analytics_consent_required">Consent before analytics cookies</label>
        <select id="analytics_consent_required" name="settings[analytics_consent_required]">
          <option value="1" <?= $gaVal('analytics_consent_required', '1') !== '0' ? 'selected' : '' ?>>Required (show cookie banner)</option>
          <option value="0" <?= $gaVal('analytics_consent_required', '1') === '0' ? 'selected' : '' ?>>Not required</option>
        </select>
      </div>
    </div>
    <p style="color:var(--color-text-faint);font-size:0.8rem;">Events sent: page views, <code>view_item_list</code>, <code>select_item</code>, <code>view_item</code>, <code>begin_checkout</code>, <code>generate_lead</code> (booking or contact form), <code>booking_submitted</code>, <code>purchase</code> (fully paid), <code>whatsapp_click</code>, <code>contact_click</code> (phone/email) and <code>cta_click</code>.</p>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Analytics Settings</button>
  </form>
</div>

<?php
$pxOld = $_SESSION['old_meta_pixel'] ?? [];
unset($_SESSION['old_meta_pixel']);
$pxEnabled = (string) ($pxOld['enabled'] ?? setting('meta_pixel', 'enabled', '0'));
$pxId = setting('meta_pixel', 'pixel_id');
?>
<div data-settings-tab="integrations" class="card" id="meta-pixel-settings">
  <div class="card-header"><h2><i class="fa-brands fa-facebook"></i> Meta (Facebook) Pixel</h2></div>
  <p style="color:var(--color-text-faint);font-size:0.85rem;margin-bottom:16px;">
    Tracks visits and bookings for your Facebook and Instagram ads. Paste the whole Pixel code from
    Meta Events Manager, or just the Pixel ID: the site keeps only the ID and adds the code to every
    public page itself. It follows the same cookie banner as Google Analytics, so nothing is sent
    until a visitor accepts (when consent is required above).
  </p>
  <?php if (meta_pixel_config()): ?>
    <div class="settings-security-note"><i class="fa-solid fa-circle-check"></i><span><strong>Pixel is live</strong> with ID <code><?= e($pxId) ?></code>. Check it in Meta Events Manager → Test events, or with the Meta Pixel Helper browser extension.</span></div>
  <?php endif; ?>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="meta_pixel">
    <div class="form-row">
      <div class="form-group">
        <label for="meta_pixel_enabled">Meta Pixel</label>
        <select id="meta_pixel_enabled" name="settings[enabled]">
          <option value="0" <?= $pxEnabled !== '1' ? 'selected' : '' ?>>Disabled</option>
          <option value="1" <?= $pxEnabled === '1' ? 'selected' : '' ?>>Enabled</option>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label for="meta_pixel_code">Pixel code or Pixel ID</label>
      <textarea id="meta_pixel_code" name="settings[pixel_code]" rows="4" spellcheck="false" autocomplete="off" placeholder="Paste the code that starts with &lt;!-- Facebook Pixel Code --&gt;, or just the ID, e.g. 974987068803765"><?= e((string) ($pxOld['pixel_code'] ?? $pxId)) ?></textarea>
      <small style="color:var(--color-text-faint);">Leave as is to keep the current ID. Only the number is saved; no other script from the paste is added to the site.</small>
    </div>
    <p style="color:var(--color-text-faint);font-size:0.8rem;">Events sent: <code>PageView</code> on every page, <code>ViewContent</code> (car page), <code>InitiateCheckout</code> (booking form), <code>Lead</code> (booking or contact form), <code>AddPaymentInfo</code> (M-Pesa prompt sent), <code>Purchase</code> (booking fully paid) and <code>Contact</code> (WhatsApp, phone or email clicks).</p>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Pixel Settings</button>
  </form>
</div>

<div data-settings-tab="website" class="card">
  <div class="card-header"><h2>SEO Settings</h2></div>
  <p style="color:var(--color-text-faint);font-size:0.85rem;margin-bottom:16px;">Controls page titles, meta descriptions and other SEO metadata across the site. Per-page fields (e.g. <code>home_title</code>) override the site-wide defaults.</p>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="seo">
    <div class="form-row">
      <?php foreach ($seoItems as $item): if (in_array($item['setting_key'], ['google_analytics_id', 'search_console_verified'], true)) continue; // moved to the Google Analytics card ?>
        <div class="form-group">
          <label for="seo-<?= e($item['setting_key']) ?>"><?= e(label_from_key($item['setting_key'])) ?></label>
          <?php if (str_contains($item['setting_key'], 'description')): ?>
            <textarea id="seo-<?= e($item['setting_key']) ?>" name="settings[<?= e($item['setting_key']) ?>]"><?= e($item['setting_value']) ?></textarea>
          <?php else: ?>
            <input type="text" id="seo-<?= e($item['setting_key']) ?>" name="settings[<?= e($item['setting_key']) ?>]" value="<?= e($item['setting_value']) ?>">
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save SEO Settings</button>
  </form>
</div>

<div data-settings-tab="notifications" class="card">
  <div class="card-header"><h2>Notification Settings</h2></div>
  <p class="settings-help">Control operational alerts. Email/SMS credentials remain in <code>.env</code>. WhatsApp is provider-based so booking logic does not need to know which provider you use.</p>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="notifications">

    <?php $tgReady = TelegramService::configured(); ?>
    <h3 style="margin:4px 0 6px;">Who gets new booking &amp; payment alerts</h3>
    <p class="settings-help" style="margin-top:0;">Every admin alert (new booking, quote request, payment received, M-Pesa code to verify) goes to all the emails and numbers below. Separate several with commas.</p>
    <div class="form-row">
      <div class="form-group">
        <label for="admin-alert-emails">Team alert emails</label>
        <textarea id="admin-alert-emails" name="settings[admin_notification_email]" rows="2" placeholder="you@gmail.com, bookings@bigkahunacarhire.co.ke"><?= e(setting('notifications','admin_notification_email','')) ?></textarea>
        <small style="color:var(--color-text-faint);">Free. Use the Gmail app on your phones for instant push notifications.</small>
      </div>
      <div class="form-group">
        <label for="admin-alert-phones">Team alert SMS numbers</label>
        <textarea id="admin-alert-phones" name="settings[admin_notification_phone]" rows="2" placeholder="0712345678, 0722000000"><?= e(setting('notifications','admin_notification_phone','') === '254700000000' ? '' : setting('notifications','admin_notification_phone','')) ?></textarea>
        <small style="color:var(--color-text-faint);">Paid per SMS. Needs <code>AT_USERNAME</code> / <code>AT_API_KEY</code> (Africa's Talking) in .env: <?= (AT_USERNAME !== '' && AT_API_KEY !== '') ? '<strong>set</strong>' : '<strong>missing</strong>' ?>.</small>
      </div>
    </div>
    <div class="form-row">
      <div class="form-group">
        <label for="telegram-enabled">Telegram team group alerts</label>
        <select id="telegram-enabled" name="settings[telegram_enabled]">
          <option value="1" <?= setting('notifications','telegram_enabled','0')==='1'?'selected':'' ?>>Enabled</option>
          <option value="0" <?= setting('notifications','telegram_enabled','0')!=='1'?'selected':'' ?>>Disabled</option>
        </select>
        <small style="color:var(--color-text-faint);">Free and instant for the whole team. Bot token in .env (<code>TELEGRAM_BOT_TOKEN</code>): <strong><?= $tgReady ? 'set' : 'missing' ?></strong>.</small>
      </div>
      <div class="form-group">
        <label for="telegram-chat-id">Telegram group chat ID</label>
        <input type="text" id="telegram-chat-id" name="settings[telegram_chat_id]" value="<?= e(setting('notifications','telegram_chat_id','')) ?>" placeholder="-1001234567890">
        <small style="color:var(--color-text-faint);">Add your bot to the team group, send any message in the group, then open <code>api.telegram.org/bot&lt;token&gt;/getUpdates</code> and copy <code>chat.id</code> (starts with -).</small>
      </div>
    </div>
    <hr style="margin:18px 0;border:0;border-top:1px solid var(--color-border, #e2e1dc);">

    <div class="form-row">
      <div class="form-group"><label>Email Notifications</label><select name="settings[email_enabled]"><option value="1" <?= setting('notifications','email_enabled','1')==='1'?'selected':'' ?>>Enabled</option><option value="0" <?= setting('notifications','email_enabled','1')==='0'?'selected':'' ?>>Disabled</option></select></div>
      <div class="form-group"><label>SMS Notifications</label><select name="settings[sms_enabled]"><option value="1" <?= setting('notifications','sms_enabled','1')==='1'?'selected':'' ?>>Enabled</option><option value="0" <?= setting('notifications','sms_enabled','1')==='0'?'selected':'' ?>>Disabled</option></select></div>
      <div class="form-group"><label>WhatsApp Alerts</label><select name="settings[whatsapp_enabled]"><option value="1" <?= setting('notifications','whatsapp_enabled','0')==='1'?'selected':'' ?>>Enabled</option><option value="0" <?= setting('notifications','whatsapp_enabled','0')==='0'?'selected':'' ?>>Disabled</option></select></div>
      <div class="form-group"><label>WhatsApp Provider</label><select name="settings[whatsapp_provider]"><option value="cloud_api" <?= setting('notifications','whatsapp_provider','callmebot')==='cloud_api'?'selected':'' ?>>WhatsApp Cloud API</option><option value="callmebot" <?= setting('notifications','whatsapp_provider','callmebot')==='callmebot'?'selected':'' ?>>CallMeBot (temporary admin alerts)</option></select></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label>Admin WhatsApp Phone</label><input type="text" name="settings[admin_whatsapp_phone]" value="<?= e(setting('notifications','admin_whatsapp_phone','')) ?>" placeholder="2547XXXXXXXX"></div>
      <div class="form-group"><label>Customer WhatsApp</label><select name="settings[whatsapp_customer_enabled]"><option value="1" <?= setting('notifications','whatsapp_customer_enabled','0')==='1'?'selected':'' ?>>Enabled</option><option value="0" <?= setting('notifications','whatsapp_customer_enabled','0')==='0'?'selected':'' ?>>Disabled</option></select><small>Only works with Cloud API and approved templates.</small></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label>Payment Due Alerts</label><select name="settings[whatsapp_payment_due_enabled]"><option value="1" <?= setting('notifications','whatsapp_payment_due_enabled','1')==='1'?'selected':'' ?>>Enabled</option><option value="0" <?= setting('notifications','whatsapp_payment_due_enabled','1')==='0'?'selected':'' ?>>Disabled</option></select><small>Notify opted-in customers when a balance is still outstanding before pickup.</small></div>
      <div class="form-group"><label>Return Reminders</label><select name="settings[whatsapp_return_reminders_enabled]"><option value="1" <?= setting('notifications','whatsapp_return_reminders_enabled','1')==='1'?'selected':'' ?>>Enabled</option><option value="0" <?= setting('notifications','whatsapp_return_reminders_enabled','1')==='0'?'selected':'' ?>>Disabled</option></select></div>
      <div class="form-group"><label>Post-rental Follow-up</label><select name="settings[whatsapp_post_rental_enabled]"><option value="1" <?= setting('notifications','whatsapp_post_rental_enabled','1')==='1'?'selected':'' ?>>Enabled</option><option value="0" <?= setting('notifications','whatsapp_post_rental_enabled','1')==='0'?'selected':'' ?>>Disabled</option></select></div>
      <div class="form-group"><label>Reminder Hours</label><input type="number" min="1" max="72" name="settings[whatsapp_reminder_hours]" value="<?= e(setting('notifications','whatsapp_reminder_hours','24')) ?>"><small>Pickup reminder lead time.</small></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label>Unfinished booking follow-up</label><select name="settings[unfinished_followup_enabled]"><option value="1" <?= setting('notifications','unfinished_followup_enabled','1')==='1'?'selected':'' ?>>Enabled</option><option value="0" <?= setting('notifications','unfinished_followup_enabled','1')==='0'?'selected':'' ?>>Disabled</option></select><small>One reminder (email, SMS and WhatsApp if enabled) to customers who booked a fixed-price car but have not paid.</small></div>
      <div class="form-group"><label>Send follow-up after (minutes)</label><input type="number" min="15" max="1440" name="settings[unfinished_followup_minutes]" value="<?= e(setting('notifications','unfinished_followup_minutes','60')) ?>"></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label>Template language</label><input type="text" name="settings[whatsapp_template_language]" value="<?= e(setting('notifications','whatsapp_template_language','en_US')) ?>" placeholder="en_US" maxlength="6" pattern="[a-z]{2,3}(_[A-Z]{2})?"><small>Must match the language your templates were approved in (Meta shows it on each template, for example <code>en</code> for English or <code>en_US</code> for English (US)).</small></div>
    </div>
    <div class="whatsapp-template-grid">
      <div class="form-group"><label>Booking received template</label><input type="text" name="settings[whatsapp_template_booking_received]" value="<?= e(setting('notifications','whatsapp_template_booking_received','booking_received')) ?>"></div>
      <div class="form-group"><label>Booking confirmed template</label><input type="text" name="settings[whatsapp_template_booking_confirmed]" value="<?= e(setting('notifications','whatsapp_template_booking_confirmed','booking_confirmed')) ?>"></div>
      <div class="form-group"><label>Payment received template</label><input type="text" name="settings[whatsapp_template_payment_received]" value="<?= e(setting('notifications','whatsapp_template_payment_received','payment_received')) ?>"></div>
      <div class="form-group"><label>Pickup reminder template</label><input type="text" name="settings[whatsapp_template_pickup_reminder]" value="<?= e(setting('notifications','whatsapp_template_pickup_reminder','pickup_reminder')) ?>"></div>
      <div class="form-group"><label>Payment due template</label><input type="text" name="settings[whatsapp_template_payment_due]" value="<?= e(setting('notifications','whatsapp_template_payment_due','payment_due')) ?>"></div>
      <div class="form-group"><label>Return reminder template</label><input type="text" name="settings[whatsapp_template_return_reminder]" value="<?= e(setting('notifications','whatsapp_template_return_reminder','return_reminder')) ?>"></div>
      <div class="form-group"><label>Rental completed template</label><input type="text" name="settings[whatsapp_template_rental_completed]" value="<?= e(setting('notifications','whatsapp_template_rental_completed','rental_completed')) ?>"></div>
      <div class="form-group"><label>Review request template</label><input type="text" name="settings[whatsapp_template_review_request]" value="<?= e(setting('notifications','whatsapp_template_review_request','review_request')) ?>"></div>
      <div class="form-group"><label>Unfinished booking template</label><input type="text" name="settings[whatsapp_template_unfinished_booking]" value="<?= e(setting('notifications','whatsapp_template_unfinished_booking','')) ?>" placeholder="unfinished_booking"><small>4 values: name, reference, car, pay link. Leave blank to send by email and SMS only.</small></div>
      <div class="form-group"><label>Quote ready template</label><input type="text" name="settings[whatsapp_template_quote_ready]" value="<?= e(setting('notifications','whatsapp_template_quote_ready','quote_ready')) ?>"></div>
      <div class="form-group"><label>Admin new booking template</label><input type="text" name="settings[whatsapp_template_admin_new_booking]" value="<?= e(setting('notifications','whatsapp_template_admin_new_booking','admin_new_booking')) ?>"></div>
      <div class="form-group"><label>Admin payment due template</label><input type="text" name="settings[whatsapp_template_admin_payment_due]" value="<?= e(setting('notifications','whatsapp_template_admin_payment_due','admin_payment_due')) ?>"></div>
      <div class="form-group"><label>Admin payment template</label><input type="text" name="settings[whatsapp_template_admin_payment_received]" value="<?= e(setting('notifications','whatsapp_template_admin_payment_received','admin_payment_received')) ?>"></div>
      <div class="form-group"><label>Admin status template</label><input type="text" name="settings[whatsapp_template_admin_status_changed]" value="<?= e(setting('notifications','whatsapp_template_admin_status_changed','admin_status_changed')) ?>"></div>
    </div>
    <?php
      $waChecks = [
        'Access token' => WHATSAPP_CLOUD_ACCESS_TOKEN !== '',
        'Phone number ID' => WHATSAPP_CLOUD_PHONE_NUMBER_ID !== '',
        'App secret (incoming messages)' => WHATSAPP_CLOUD_APP_SECRET !== '',
        'Verify token (incoming messages)' => WHATSAPP_CLOUD_VERIFY_TOKEN !== '',
        'CallMeBot key' => CALLMEBOT_APIKEY !== '',
      ];
    ?>
    <div class="settings-security-note"><i class="fa-solid fa-key"></i><span><strong>Credentials in .env:</strong>
      <?php foreach ($waChecks as $label => $ok): ?>
        <span class="badge <?= $ok ? 'badge-active' : 'badge-inactive' ?>" style="margin:2px 4px 2px 0;"><?= e($label) ?>: <?= $ok ? 'set' : 'missing' ?></span>
      <?php endforeach; ?>
      <br><small>Incoming messages also need the webhook in Meta pointed at <code><?= e(base_url('webhooks/whatsapp')) ?></code>.</small></span></div>
    <div class="settings-security-note"><i class="fa-brands fa-whatsapp"></i><span><strong>Cloud API credentials:</strong> keep <code>WHATSAPP_CLOUD_ACCESS_TOKEN</code>, <code>WHATSAPP_CLOUD_PHONE_NUMBER_ID</code>, <code>WHATSAPP_CLOUD_VERIFY_TOKEN</code> and <code>WHATSAPP_CLOUD_APP_SECRET</code> in <code>.env</code>. Do not store them in MySQL.</span></div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Notification Settings</button>
  </form>
  <form action="<?= base_url('admin/settings/alert-test') ?>" method="post" style="margin-top:12px;">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-bell"></i> Send test alert to the team</button>
    <small style="display:block;color:var(--color-text-faint);margin-top:4px;">Sends a test to every team email, SMS number and the Telegram group, and shows which ones worked. Save your settings first.</small>
  </form>
  <form action="<?= base_url('admin/settings/whatsapp-test') ?>" method="post" style="margin-top:12px;">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-outline"><i class="fa-brands fa-whatsapp"></i> Send test WhatsApp to admin phone</button>
    <small style="display:block;color:var(--color-text-faint);margin-top:4px;">Save your settings first. With the Cloud API this sends your admin new booking template with sample values.</small>
  </form>
</div>

<div data-settings-tab="rentals" class="card">
  <div class="card-header"><h2>Legal Settings</h2></div>
  <p style="color:var(--color-text-faint);font-size:0.85rem;margin-bottom:16px;">
    Manage the public Privacy Policy and Terms of Service, as well as the booking terms and damage disclaimer.
    All public legal pages are database-driven — changes here are reflected on the website without code changes.
  </p>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="legal">

    <?php foreach ($legalItems as $item): ?>
      <?php
        $key = $item['setting_key'];
        $longText = in_array($key, ['terms_and_conditions','terms_of_service','privacy_policy'], true);
        $meta = in_array($key, ['privacy_meta_title','privacy_meta_description','terms_meta_title','terms_meta_description'], true);
      ?>
      <div class="form-group">
        <label for="legal-<?= e($key) ?>"><?= e(label_from_key($key)) ?></label>
        <?php if ($longText): ?>
          <textarea id="legal-<?= e($key) ?>" name="settings[<?= e($key) ?>]" style="min-height:<?= $key === 'privacy_policy' || $key === 'terms_of_service' ? '420px' : '260px' ?>;"><?= e($item['setting_value']) ?></textarea>
        <?php elseif ($meta): ?>
          <input type="text" id="legal-<?= e($key) ?>" name="settings[<?= e($key) ?>]" value="<?= e($item['setting_value']) ?>" maxlength="500">
        <?php else: ?>
          <input type="text" id="legal-<?= e($key) ?>" name="settings[<?= e($key) ?>]" value="<?= e($item['setting_value']) ?>">
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:10px;">
      <a class="btn btn-outline" href="<?= base_url('privacy') ?>" target="_blank"><i class="fa-solid fa-shield-halved"></i> Preview Privacy Policy</a>
      <a class="btn btn-outline" href="<?= base_url('terms') ?>" target="_blank"><i class="fa-solid fa-file-contract"></i> Preview Terms of Service</a>
    </div>

    <button type="submit" class="btn btn-primary" style="margin-top:14px;"><i class="fa-solid fa-floppy-disk"></i> Save Legal Settings</button>
  </form>
</div>

<div data-settings-tab="payments" class="card">
  <div class="card-header"><h2><i class="fa-solid fa-tags"></i> Discounts</h2></div>
  <p style="color:var(--color-text-faint);font-size:0.85rem;margin-bottom:16px;">Long rentals get a percentage off the car hire (chauffeur fees are not discounted). The longest matching tier applies. Promo codes are managed under <a href="<?= base_url('admin/promo-codes') ?>">Promo Codes</a>. Quote-priced cars are not discounted automatically.</p>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="pricing">
    <div class="form-row">
      <div class="form-group"><label>Long-rental discounts</label><select name="settings[long_rental_enabled]"><option value="1" <?= setting('pricing','long_rental_enabled','1')==='1'?'selected':'' ?>>Enabled</option><option value="0" <?= setting('pricing','long_rental_enabled','1')==='0'?'selected':'' ?>>Disabled</option></select></div>
      <div class="form-group"><label>Promo codes on booking form</label><select name="settings[promo_codes_enabled]"><option value="1" <?= setting('pricing','promo_codes_enabled','1')==='1'?'selected':'' ?>>Enabled</option><option value="0" <?= setting('pricing','promo_codes_enabled','1')==='0'?'selected':'' ?>>Disabled</option></select></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label>Weekly rate from (days)</label><input type="number" min="2" max="365" name="settings[weekly_min_days]" value="<?= e(setting('pricing','weekly_min_days','7')) ?>"></div>
      <div class="form-group"><label>Weekly discount (%)</label><input type="number" min="0" max="90" step="0.5" name="settings[weekly_discount_percent]" value="<?= e(setting('pricing','weekly_discount_percent','10')) ?>"></div>
      <div class="form-group"><label>Monthly rate from (days)</label><input type="number" min="2" max="365" name="settings[monthly_min_days]" value="<?= e(setting('pricing','monthly_min_days','30')) ?>"></div>
      <div class="form-group"><label>Monthly discount (%)</label><input type="number" min="0" max="90" step="0.5" name="settings[monthly_discount_percent]" value="<?= e(setting('pricing','monthly_discount_percent','20')) ?>"></div>
    </div>
    <small style="display:block;color:var(--color-text-faint);margin-bottom:12px;">Set a discount to 0 to switch that tier off. Existing bookings keep the price they were booked at.</small>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Discounts</button>
  </form>
</div>

<div data-settings-tab="payments" class="card payment-settings-card">
  <div class="card-header"><h2>M-Pesa Payments (STK prompt)</h2></div>
  <p style="color:var(--color-text-faint);font-size:0.85rem;margin-bottom:16px;">
    Customers type their phone number, get an M-Pesa prompt and enter their PIN. The booking is confirmed
    automatically. The prompt can go through Kopo Kopo (money lands on your Kopo Kopo till) or straight
    through Safaricom Daraja (your own Paybill/Till). All keys stay on the server in <code>.env</code>.
  </p>

  <?php
    $k2Checks = [
        'KOPOKOPO_CLIENT_ID' => KOPOKOPO_CLIENT_ID !== '',
        'KOPOKOPO_CLIENT_SECRET' => KOPOKOPO_CLIENT_SECRET !== '',
        'KOPOKOPO_API_KEY' => KOPOKOPO_API_KEY !== '',
        'KOPOKOPO_TILL_NUMBER' => KOPOKOPO_TILL_NUMBER !== '',
    ];
    $k2Ready = KopoKopoService::configured();
  ?>
  <div class="settings-security-note">
    <i class="fa-solid <?= $k2Ready ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
    <span>
      <strong><?= $k2Ready ? 'Kopo Kopo is connected' : 'Kopo Kopo is not set up yet' ?></strong>
      (<?= KopoKopoService::isSandbox() ? 'sandbox: test payments only' : 'live' ?>).
      <?php foreach ($k2Checks as $name => $ok): ?>
        <code><?= $name ?></code> <?= $ok ? 'set' : '<strong>missing</strong>' ?>;
      <?php endforeach; ?>
      callback URL: <code><?= e(KOPOKOPO_CALLBACK_URL) ?></code>
    </span>
  </div>

  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="payments">

    <div class="form-row">
      <div class="form-group">
        <label for="payments-enabled">M-Pesa payments on the website</label>
        <select id="payments-enabled" name="settings[enabled]">
          <option value="1" <?= setting('payments','enabled','1') === '1' ? 'selected' : '' ?>>Enabled</option>
          <option value="0" <?= setting('payments','enabled','1') === '0' ? 'selected' : '' ?>>Disabled</option>
        </select>
        <small style="color:var(--color-text-faint);">Turn off to hide the M-Pesa payment box (for example during maintenance).</small>
      </div>

      <div class="form-group">
        <label for="payments-deposit">Deposit Percentage</label>
        <input type="number" min="1" max="100" step="1" id="payments-deposit" name="settings[deposit_percentage]" value="<?= e(setting('payments','deposit_percentage','30')) ?>">
        <small style="color:var(--color-text-faint);">Share of the booking total asked for first. The rest is paid before handover.</small>
      </div>
    </div>

    <?php $stkProvider = setting('payments','stk_provider','auto'); ?>
    <div class="form-group">
      <label for="payments-provider">Send M-Pesa prompts through</label>
      <select id="payments-provider" name="settings[stk_provider]">
        <option value="auto" <?= $stkProvider === 'auto' ? 'selected' : '' ?>>Automatic (first gateway that is set up: Kopo Kopo, Daraja, then Pay Hero)</option>
        <option value="kopokopo" <?= $stkProvider === 'kopokopo' ? 'selected' : '' ?>>Kopo Kopo only</option>
        <option value="daraja" <?= $stkProvider === 'daraja' ? 'selected' : '' ?>>Safaricom Daraja (STK) only</option>
        <option value="payhero" <?= $stkProvider === 'payhero' ? 'selected' : '' ?>>Pay Hero only</option>
      </select>
      <small style="color:var(--color-text-faint);">All gateways produce the same M-Pesa PIN prompt on the customer's phone. Pick the one your credentials are for; Automatic uses the first configured gateway in order: Kopo Kopo, Daraja, then Pay Hero.</small>
    </div>

    <div class="form-group">
      <label for="payments-description">Text shown above the payment box</label>
      <textarea id="payments-description" name="settings[checkout_description]" rows="3" maxlength="300"><?= e(setting('payments','checkout_description','Pay with M-Pesa: we send a payment prompt to your phone and you enter your M-Pesa PIN to confirm.')) ?></textarea>
    </div>

    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Payment Settings</button>
  </form>

  <hr style="margin:28px 0;border:0;border-top:1px solid var(--color-border, #e2e1dc);">
  <h3 style="margin:0 0 6px;">Safaricom Daraja (direct STK Push)</h3>
  <?php
    $mpesaChecks = [
        'MPESA_CONSUMER_KEY' => MPESA_CONSUMER_KEY !== '' && MPESA_CONSUMER_KEY !== 'your_daraja_consumer_key',
        'MPESA_CONSUMER_SECRET' => MPESA_CONSUMER_SECRET !== '' && MPESA_CONSUMER_SECRET !== 'your_daraja_consumer_secret',
        'MPESA_SHORTCODE' => MPESA_SHORTCODE !== '',
        'MPESA_PASSKEY' => MPESA_PASSKEY !== '' && MPESA_PASSKEY !== 'your_daraja_lipa_na_mpesa_online_passkey',
    ];
    $darajaReady = !in_array(false, $mpesaChecks, true);
    $darajaOn = setting('mpesa','stk_enabled','0') === '1';
    $darajaCallback = MPESA_CALLBACK_URL !== '' ? MPESA_CALLBACK_URL : base_url('mpesa/callback');
  ?>
  <div class="settings-security-note">
    <i class="fa-solid <?= $darajaReady ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
    <span>
      <strong><?= $darajaReady ? 'Daraja credentials are set' : 'Daraja is not set up yet' ?></strong>
      (<?= MPESA_ENV === 'production' ? 'live' : 'sandbox: test payments only' ?>).
      <?php foreach ($mpesaChecks as $name => $ok): ?>
        <code><?= $name ?></code> <?= $ok ? 'set' : '<strong>missing</strong>' ?>;
      <?php endforeach; ?>
      callback URL: <code><?= e($darajaCallback) ?></code>
      <?php if (!str_starts_with($darajaCallback, 'https://')): ?>
        <strong>Daraja needs a public https callback; on this address payments stay pending until the status check catches up.</strong>
      <?php endif; ?>
    </span>
  </div>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="mpesa">
    <div class="form-row">
      <div class="form-group">
        <label for="mpesa-stk-enabled">Daraja STK prompts</label>
        <select id="mpesa-stk-enabled" name="settings[stk_enabled]">
          <option value="1" <?= $darajaOn ? 'selected' : '' ?>>Enabled</option>
          <option value="0" <?= !$darajaOn ? 'selected' : '' ?>>Disabled</option>
        </select>
        <small style="color:var(--color-text-faint);">Direct Safaricom prompts to your own shortcode. Only used when "Send prompts through" above is Daraja (or Automatic without Kopo Kopo keys).</small>
      </div>
    </div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Daraja STK</button>
  </form>

  <?php
    $payHeroChecks = [
        'PAYHERO_USERNAME'  => PAYHERO_USERNAME !== '',
        'PAYHERO_PASSWORD'  => PAYHERO_PASSWORD !== '',
        'PAYHERO_CHANNEL_ID' => PAYHERO_CHANNEL_ID !== '',
    ];
    $payHeroReady = !in_array(false, $payHeroChecks, true);
    $payHeroCallback = PAYHERO_CALLBACK_URL;
  ?>
  <hr style="margin:28px 0;border:0;border-top:1px solid var(--color-border, #e2e1dc);">
  <h3 style="margin:0 0 6px;">Pay Hero (aggregated M-Pesa)</h3>
  <div class="settings-security-note">
    <i class="fa-solid <?= $payHeroReady ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
    <span>
      <strong><?= $payHeroReady ? 'Pay Hero credentials are set' : 'Pay Hero is not set up yet' ?></strong>.
      Sign up at <code>app.payhero.co.ke</code>, copy your API username, API password and payment
      channel ID (Payment Channels &gt; My Payment Channels) into <code>.env</code> as
      <?php foreach ($payHeroChecks as $name => $ok): ?>
        <code><?= $name ?></code> <?= $ok ? 'set' : '<strong>missing</strong>' ?>;
      <?php endforeach; ?>
      Callback URL to register on the channel: <code><?= e($payHeroCallback) ?></code>
      <?php if (!str_starts_with($payHeroCallback, 'https://')): ?>
        <strong>Pay Hero needs a public https callback; on this address payments stay pending until the status check catches up.</strong>
      <?php endif; ?>
      Collections land in your Pay Hero service wallet; withdraw to M-Pesa/bank from their dashboard.
    </span>
  </div>

  <?php $manualReady = PaymentController::manualAvailable(); $manualType = setting('mpesa', 'manual_type', 'phone'); $manualNumber = setting('mpesa', 'manual_recipient_phone', ''); ?>
  <hr style="margin:28px 0;border:0;border-top:1px solid var(--color-border, #e2e1dc);">
  <h3 style="margin:0 0 6px;">Manual M-Pesa (no API needed)</h3>
  <div class="settings-security-note">
    <i class="fa-solid <?= $manualReady ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
    <span><strong><?= $manualReady ? 'Customers can pay manually' : 'Manual payment is off' ?></strong>.
      Customers pay your Till, Paybill or phone number from their M-Pesa menu, then type the M-Pesa code on their booking page.
      You confirm each code in <a href="<?= base_url('admin/payments') ?>">Payments</a> before the booking counts it as paid.
      Without Kopo Kopo keys this is the only way to pay on the website.</span>
  </div>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="mpesa">
    <div class="form-row">
      <div class="form-group">
        <label for="mpesa-manual-enabled">Manual M-Pesa on the website</label>
        <select id="mpesa-manual-enabled" name="settings[manual_enabled]">
          <option value="1" <?= setting('mpesa','manual_enabled','1') === '1' ? 'selected' : '' ?>>Enabled</option>
          <option value="0" <?= setting('mpesa','manual_enabled','1') === '0' ? 'selected' : '' ?>>Disabled</option>
        </select>
      </div>
      <div class="form-group">
        <label for="mpesa-manual-type">Customers pay to</label>
        <select id="mpesa-manual-type" name="settings[manual_type]">
          <option value="till" <?= $manualType === 'till' ? 'selected' : '' ?>>Till number (Buy Goods)</option>
          <option value="paybill" <?= $manualType === 'paybill' ? 'selected' : '' ?>>Paybill</option>
          <option value="phone" <?= $manualType === 'phone' ? 'selected' : '' ?>>Phone number (Send Money)</option>
        </select>
      </div>
    </div>
    <div class="form-row">
      <div class="form-group">
        <label for="mpesa-manual-number">Till / Paybill / phone number</label>
        <input type="text" id="mpesa-manual-number" name="settings[manual_recipient_phone]" inputmode="numeric" value="<?= e($manualNumber === '254700000000' ? '' : $manualNumber) ?>" placeholder="e.g. 5123456 or 0712345678">
      </div>
      <div class="form-group">
        <label for="mpesa-manual-account">Paybill account number (Paybill only)</label>
        <input type="text" id="mpesa-manual-account" name="settings[manual_account]" maxlength="20" value="<?= e(setting('mpesa','manual_account','')) ?>" placeholder="Leave empty to use the booking reference">
      </div>
    </div>
    <div class="form-group">
      <label for="mpesa-manual-name">Name customers see on the M-Pesa confirmation</label>
      <input type="text" id="mpesa-manual-name" name="settings[manual_recipient_name]" maxlength="80" value="<?= e(setting('mpesa','manual_recipient_name','Big Kahuna Car Hire')) ?>">
      <small style="color:var(--color-text-faint);">Must match what M-Pesa shows before they enter their PIN, so they know they are paying the right business.</small>
    </div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Manual M-Pesa</button>
  </form>
</div>

<div data-settings-tab="integrations" class="card payment-settings-card"><div class="card-header"><h2>Reviews Settings</h2></div><p style="color:var(--color-text-faint);font-size:.85rem;margin-bottom:16px;">Connect Google Business Profile and Tripadvisor so recent reviews can appear on the website. API secrets remain in .env.</p><form action="<?=base_url('admin/settings/save')?>" method="post"><?=csrf_field()?><input type="hidden" name="group" value="reviews"><div class="form-row"><div class="form-group"><label>Reviews on Website</label><select name="settings[enabled]"><option value="1" <?=setting('reviews','enabled','1')==='1'?'selected':''?>>Enabled</option><option value="0" <?=setting('reviews','enabled','1')==='0'?'selected':''?>>Disabled</option></select></div><div class="form-group"><label>Homepage Review Count</label><input type="number" min="1" max="12" name="settings[home_limit]" value="<?=e(setting('reviews','home_limit','6'))?>"></div><div class="form-group"><label>Google Reviews</label><select name="settings[google_enabled]"><option value="1" <?=setting('reviews','google_enabled','1')==='1'?'selected':''?>>Enabled</option><option value="0" <?=setting('reviews','google_enabled','1')==='0'?'selected':''?>>Disabled</option></select></div><div class="form-group"><label>Tripadvisor Reviews</label><select name="settings[tripadvisor_enabled]"><option value="1" <?=setting('reviews','tripadvisor_enabled','1')==='1'?'selected':''?>>Enabled</option><option value="0" <?=setting('reviews','tripadvisor_enabled','1')==='0'?'selected':''?>>Disabled</option></select></div></div><div class="form-row"><div class="form-group"><label>Google Business Account ID</label><input type="text" name="settings[google_account_id]" value="<?=e(setting('reviews','google_account_id',''))?>" placeholder="accounts/123... or numeric ID"><small>Used for review synchronization; .env remains the fallback.</small></div><div class="form-group"><label>Google Location ID</label><input type="text" name="settings[google_location_id]" value="<?=e(setting('reviews','google_location_id',''))?>" placeholder="123456789"><small>Business Profile location ID; .env remains the fallback.</small></div><div class="form-group"><label>Google Place ID</label><input type="text" name="settings[google_place_id]" value="<?=e(setting('reviews','google_place_id',''))?>" placeholder="ChIJ..."><small>Used for the Google write-a-review link if no custom URL is supplied.</small></div><div class="form-group"><label>Google Review URL</label><input type="url" name="settings[google_review_url]" value="<?=e(setting('reviews','google_review_url',''))?>"></div><div class="form-group"><label>Tripadvisor Location ID</label><input type="text" name="settings[tripadvisor_location_id]" value="<?=e(setting('reviews','tripadvisor_location_id',''))?>" placeholder="12345678"><small>Also set TRIPADVISOR_LOCATION_ID in .env for syncing.</small></div><div class="form-group"><label>Tripadvisor Review URL</label><input type="url" name="settings[tripadvisor_review_url]" value="<?=e(setting('reviews','tripadvisor_review_url',''))?>"></div></div><div class="form-group"><label>Review Request CTA</label><select name="settings[request_enabled]"><option value="1" <?=setting('reviews','request_enabled','1')==='1'?'selected':''?>>Show after completed rental</option><option value="0" <?=setting('reviews','request_enabled','1')==='0'?'selected':''?>>Disabled</option></select><small>Completed customers see direct links to leave a Google or Tripadvisor review.</small></div><div class="form-row"><div class="form-group"><label>Automatic review request</label><select name="settings[review_request_enabled]"><option value="1" <?= setting('reviews','review_request_enabled','1')==='1'?'selected':'' ?>>Email and SMS after each completed rental</option><option value="0" <?= setting('reviews','review_request_enabled','1')==='0'?'selected':'' ?>>Disabled</option></select><small>Needs a Google Review URL or Place ID above. WhatsApp follows the Notifications settings.</small></div><div class="form-group"><label>Send review request after (hours)</label><input type="number" min="1" max="168" name="settings[review_request_delay_hours]" value="<?=e(setting('reviews','review_request_delay_hours','24'))?>"></div></div><div class="settings-security-note"><i class="fa-solid fa-key"></i><span><strong>Server credentials:</strong> GOOGLE_REVIEW_CLIENT_ID, GOOGLE_REVIEW_CLIENT_SECRET, GOOGLE_REVIEW_REFRESH_TOKEN, GOOGLE_REVIEW_ACCOUNT_ID, GOOGLE_REVIEW_LOCATION_ID, TRIPADVISOR_API_KEY and TRIPADVISOR_LOCATION_ID belong in .env.</span></div><button class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Review Settings</button></form></div>

<div data-settings-tab="rentals" class="card">
  <div class="card-header"><h2><i class="fa-solid fa-id-card"></i> Booking Form</h2></div>
  <p style="color:var(--color-text-faint);font-size:0.85rem;margin-bottom:16px;">Customers can upload their ID and driving licence when they book, so handover is quicker. Files are stored privately and only staff who can view bookings can open them.</p>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="booking">
    <div class="form-row">
      <div class="form-group"><label>ID and licence upload</label><select name="settings[documents_upload_enabled]"><option value="1" <?= setting('booking','documents_upload_enabled','1')==='1'?'selected':'' ?>>Show on booking form</option><option value="0" <?= setting('booking','documents_upload_enabled','1')==='0'?'selected':'' ?>>Hidden</option></select></div>
      <div class="form-group"><label>Upload required?</label><select name="settings[documents_required]"><option value="0" <?= setting('booking','documents_required','0')==='0'?'selected':'' ?>>Optional (recommended)</option><option value="1" <?= setting('booking','documents_required','0')==='1'?'selected':'' ?>>Required to book</option></select><small>Required uploads can stop some customers booking on slow connections.</small></div>
      <div class="form-group"><label>Availability calendar on car pages</label><select name="settings[car_calendar_enabled]"><option value="1" <?= setting('booking','car_calendar_enabled','1')==='1'?'selected':'' ?>>Show booked dates</option><option value="0" <?= setting('booking','car_calendar_enabled','1')==='0'?'selected':'' ?>>Hidden</option></select><small>Shows only which dates are taken, never who booked.</small></div>
    </div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Booking Form Settings</button>
  </form>
</div>

<div data-settings-tab="rentals" class="card">
  <div class="card-header"><h2>Rental Policy</h2></div>
  <p style="color:var(--color-text-faint);font-size:0.85rem;margin-bottom:16px;">
    Controls vehicle turnaround between bookings and late-return charges. These were previously
    only settable directly in the database — now editable here.
  </p>
  <form action="<?= base_url('admin/settings/save') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="group" value="rental">
    <div class="form-row">
      <div class="form-group">
        <label for="rental-turnaround">Turnaround Buffer (hours)</label>
        <input type="number" min="0" step="1" id="rental-turnaround" name="settings[turnaround_buffer_hours]" value="<?= e(setting('rental', 'turnaround_buffer_hours', '3')) ?>">
        <small style="color:var(--color-text-faint);">Minimum gap enforced between one booking's return and the next booking's pickup for the same vehicle — time for cleaning/inspection. Use 24 for a full one-day gap.</small>
      </div>
      <div class="form-group">
        <label for="rental-grace">Late Return Grace (minutes)</label>
        <input type="number" min="0" step="1" id="rental-grace" name="settings[late_return_grace_minutes]" value="<?= e(setting('rental', 'late_return_grace_minutes', '30')) ?>">
        <small style="color:var(--color-text-faint);">How late a return can be before a late fee is charged at handover.</small>
      </div>
      <div class="form-group">
        <label for="rental-mileage">Extra Mileage Rate (per km)</label>
        <input type="text" id="rental-mileage" name="settings[extra_mileage_rate_per_km]" value="<?= e(setting('rental', 'extra_mileage_rate_per_km', '0')) ?>">
        <small style="color:var(--color-text-faint);">Charged automatically at return if the odometer exceeds the checkout reading. 0 disables mileage charges.</small>
      </div>
    </div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Rental Policy</button>
  </form>
</div>


<script>
(function(){
  // Show one settings group at a time. The tab lives in the URL hash, so a
  // save (which redirects back to #tab) returns you to the same tab.
  var links=[].slice.call(document.querySelectorAll('[data-settings-tab-link]'));
  var cards=[].slice.call(document.querySelectorAll('[data-settings-tab]'));
  if(!links.length)return;
  var keys=links.map(function(l){return l.getAttribute('data-settings-tab-link');});
  function tabFromHash(){
    var hash=(window.location.hash||'').replace('#','');
    if(keys.indexOf(hash)!==-1)return hash;
    // Old anchors such as #analytics-settings open the tab that holds them.
    var target=hash?document.getElementById(hash):null;
    var card=target&&target.closest?target.closest('[data-settings-tab]'):null;
    return card?card.getAttribute('data-settings-tab'):keys[0];
  }
  function show(key){
    cards.forEach(function(c){c.hidden=c.getAttribute('data-settings-tab')!==key;});
    links.forEach(function(l){var on=l.getAttribute('data-settings-tab-link')===key;l.classList.toggle('is-active',on);l.setAttribute('aria-selected',on?'true':'false');});
  }
  links.forEach(function(l){l.addEventListener('click',function(e){
    e.preventDefault();var key=l.getAttribute('data-settings-tab-link');
    history.replaceState(null,'','#'+key);show(key);
  });});
  window.addEventListener('hashchange',function(){show(tabFromHash());});
  show(tabFromHash());
})();
</script>
<?php view('admin/layout-footer'); ?>
