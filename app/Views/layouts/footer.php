</main>
<?php $w = static fn(string $key, string $default = ''): string => setting('website', $key, $default); ?>

<footer class="site-footer">
  <div class="container">
    <div class="footer-grid">
      <div class="footer-brand">
        <a href="<?= base_url('/') ?>" class="brand">
          <span class="brand-mark"><i class="fa-solid fa-water"></i></span>
          <span class="brand-text" style="color:var(--color-white)"><?= e($w('footer_brand_name', setting('general', 'site_name'))) ?></span>
        </a>
        <p><?= e(setting('general', 'tagline')) ?></p>
        <div class="footer-social">
          <?php if ($u = setting('general', 'facebook_url')): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener" aria-label="Facebook"><i class="fa-brands fa-facebook"></i></a><?php endif; ?>
          <?php if ($u = setting('general', 'instagram_url')): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a><?php endif; ?>
          <?php if ($u = setting('general', 'whatsapp_number')): ?><a href="https://wa.me/<?= e($u) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a><?php endif; ?>
        </div>
      </div>
      <div>
        <h3><?= e($w('footer_quick_links_title', 'Quick Links')) ?></h3>
        <ul>
          <li><a href="<?= base_url('/') ?>"><?= e($w('nav_home_label', 'Home')) ?></a></li>
          <li><a href="<?= base_url('fleet') ?>"><?= e($w('nav_fleet_label', 'Fleet')) ?></a></li>
          <li><a href="<?= base_url('about') ?>"><?= e($w('nav_about_label', 'About')) ?></a></li>
          <li><a href="<?= base_url('book') ?>"><?= e($w('hero_book_label', 'Book Your Car')) ?></a></li>
          <li><a href="<?= base_url('guides') ?>"><?= e($w('nav_guides_label', 'Travel Guides')) ?></a></li>
        </ul>
      </div>
      <div>
        <h3><?= e($w('footer_support_title', 'Support')) ?></h3>
        <ul>
          <li><a href="<?= base_url('contact') ?>">Contact Us</a></li>
          <li><a href="<?= base_url('privacy') ?>">Privacy Policy</a></li>
          <li><a href="<?= base_url('terms') ?>">Terms of Service</a></li>
          <li><a href="<?= base_url('fleet?category=economy') ?>">Economy Cars</a></li>
          <li><a href="<?= base_url('fleet?category=suv') ?>">SUVs</a></li>
          <li><a href="<?= base_url('fleet?category=luxury') ?>">Luxury Cars</a></li>
        </ul>
      </div>
      <div>
        <h3><?= e($w('footer_contact_title', 'Get In Touch')) ?></h3>
        <ul>
          <li><i class="fa-solid fa-location-dot"></i> <?= e(setting('general', 'address')) ?></li>
          <li><i class="fa-solid fa-phone"></i> <a href="<?= e(tel_href(setting('general', 'phone_primary'))) ?>"><?= e(setting('general', 'phone_primary')) ?></a></li>
          <li><i class="fa-solid fa-envelope"></i> <?= e(setting('general', 'email')) ?></li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      &copy; <?= date('Y') ?> <?= e(setting('general', 'site_name')) ?>. All rights reserved. <?= e($w('footer_credit', '')) ?>
      <?php if (tracking_consent_required()): ?> · <a href="#cookie-settings" data-consent-settings>Cookie settings</a><?php endif; ?>
    </div>
  </div>
</footer>

<?php if (tracking_consent_required()):
  $trackers = array_filter([analytics_config() ? 'Google Analytics' : null, meta_pixel_config() ? 'Meta (Facebook) Pixel' : null]); ?>
<div class="consent-bar" id="consent-bar" role="dialog" aria-label="Analytics consent" hidden>
  <p>We use <?= e(implode(' and ', $trackers)) ?> cookies to understand how visitors use our site, which cars are most popular<?= meta_pixel_config() ? ' and how our Facebook and Instagram ads perform' : '' ?>. No such cookies are stored on your device unless you agree. Learn more in our <a href="<?= base_url('privacy') ?>">Privacy Policy</a>.</p>
  <div class="consent-actions">
    <button type="button" class="btn btn-outline btn-sm" data-consent="denied">Decline</button>
    <button type="button" class="btn btn-primary btn-sm" data-consent="granted">Accept analytics</button>
  </div>
</div>
<?php endif; ?>
<?php if ($waFloat = setting('general', 'whatsapp_number')): ?>
<a class="bk-wa-float" href="https://wa.me/<?= e(preg_replace('/\D+/', '', $waFloat)) ?>?text=<?= rawurlencode("Hi Big Kahuna, I'd like to hire a car.") ?>" target="_blank" rel="noopener" aria-label="Chat with us on WhatsApp"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i><span>WhatsApp us</span></a>
<?php endif; ?>
<script src="<?= asset('js/main.js') ?>" defer></script>
<script src="<?= asset('js/analytics.js') ?>" defer></script>
</body>
</html>
