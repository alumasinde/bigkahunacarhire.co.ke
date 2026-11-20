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
    </div>
  </div>
</footer>

<?php if (setting('seo', 'google_analytics_id')): ?>
<div class="consent-bar" id="consent-bar" role="dialog" aria-label="Analytics consent" hidden>
  <p>We use analytics cookies to understand how visitors use this site. You can accept or decline.</p>
  <div class="consent-actions">
    <button type="button" class="btn btn-outline btn-sm" data-consent="denied">Decline</button>
    <button type="button" class="btn btn-primary btn-sm" data-consent="granted">Accept</button>
  </div>
</div>
<?php endif; ?>
<script src="<?= asset('js/main.js') ?>"></script>
<script>
(function(){
  window.bkTrack=function(name,params){if(typeof gtag==='function')gtag('event',name,params||{});};
  var bar=document.getElementById('consent-bar');
  var choice=null;
  try{choice=localStorage.getItem('bk_consent');}catch(e){}
  if(bar&&!choice){bar.hidden=false;}
  if(bar){bar.addEventListener('click',function(e){
    var btn=e.target.closest('[data-consent]');if(!btn)return;
    var v=btn.getAttribute('data-consent');
    try{localStorage.setItem('bk_consent',v);}catch(e){}
    bar.hidden=true;
    if(typeof gtag==='function')gtag('consent','update',{analytics_storage:v==='granted'?'granted':'denied'});
  });}
  document.addEventListener('click',function(e){
    var a=e.target.closest('a');if(!a)return;
    var href=a.getAttribute('href')||'';
    if(href.indexOf('tel:')===0){window.bkTrack('contact_click',{method:'phone'});}
    else if(href.indexOf('https://wa.me/')===0){window.bkTrack('contact_click',{method:'whatsapp'});}
  },true);
})();
</script>
</body>
</html>
