// Google Analytics 4 with consent, matching the AlbaTech Solutions setup.
//
// The layout prints window.bkAnalytics = {measurementId, consentRequired} only
// when analytics is enabled in Admin -> Settings -> Google Analytics. Google's
// script is not requested at all until the visitor accepts the banner (unless
// consent is switched off in admin). Pages report events through
// window.bkTrack(name, params), which is always defined and does nothing
// until GA has loaded.
(function () {
    'use strict';

    var loaded = false;
    // Returns true when the event was handed to GA, false when GA is not loaded.
    window.bkTrack = function (name, params) {
        if (!loaded || typeof window.gtag !== 'function') return false;
        window.gtag('event', name, params || {});
        return true;
    };

    var config = window.bkAnalytics;
    if (!config || !config.measurementId) return;

    var STORAGE_KEY = 'bk_analytics_consent_v1';
    var banner = document.getElementById('consent-bar');
    var choice = null;
    try { choice = window.localStorage.getItem(STORAGE_KEY); } catch (e) { choice = null; }

    function load() {
        if (loaded) return;
        loaded = true;
        window.dataLayer = window.dataLayer || [];
        window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
        window.gtag('consent', 'default', {
            analytics_storage: 'denied',
            ad_storage: 'denied',
            ad_user_data: 'denied',
            ad_personalization: 'denied'
        });
        window.gtag('js', new Date());
        window.gtag('consent', 'update', { analytics_storage: 'granted' });
        window.gtag('config', config.measurementId);
        var script = document.createElement('script');
        script.async = true;
        script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(config.measurementId);
        document.head.appendChild(script);
    }

    function showBanner() { if (banner) banner.hidden = false; }
    function hideBanner() { if (banner) banner.hidden = true; }

    function save(value) {
        choice = value;
        try { window.localStorage.setItem(STORAGE_KEY, value); } catch (e) {}
        if (value === 'granted') {
            load();
        } else if (loaded) {
            window.gtag('consent', 'update', { analytics_storage: 'denied' });
        }
        hideBanner();
    }

    if (!config.consentRequired || choice === 'granted') {
        load();
    } else if (choice !== 'denied') {
        showBanner();
    }

    if (banner) {
        banner.addEventListener('click', function (event) {
            var button = event.target.closest('[data-consent]');
            if (!button) return;
            save(button.getAttribute('data-consent') === 'granted' ? 'granted' : 'denied');
        });
    }

    document.querySelectorAll('[data-consent-settings]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            event.preventDefault();
            showBanner();
            var accept = banner ? banner.querySelector('[data-consent="granted"]') : null;
            if (accept) accept.focus();
        });
    });

    // Contact and call-to-action clicks across the whole site.
    document.addEventListener('click', function (event) {
        var link = event.target.closest ? event.target.closest('a') : null;
        if (!link) return;
        var href = link.getAttribute('href') || '';
        var text = (link.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 80);
        var pagePath = window.location.pathname;
        if (href.indexOf('wa.me/') !== -1 || href.indexOf('api.whatsapp.com') !== -1) {
            window.bkTrack('whatsapp_click', { link_text: text, page_path: pagePath });
        } else if (href.indexOf('tel:') === 0) {
            window.bkTrack('contact_click', { method: 'phone', page_path: pagePath });
        } else if (href.indexOf('mailto:') === 0) {
            window.bkTrack('contact_click', { method: 'email', page_path: pagePath });
        } else if (link.classList.contains('btn-primary') || link.hasAttribute('data-analytics-cta')) {
            window.bkTrack('cta_click', { link_text: text, page_path: pagePath });
        }
    }, true);

    // Contact form sent (ContactController redirects to /contact?sent=1).
    try {
        var params = new URLSearchParams(window.location.search);
        if (params.get('sent') === '1' && !window.sessionStorage.getItem('bk_contact_lead_reported')) {
            window.sessionStorage.setItem('bk_contact_lead_reported', '1');
            window.bkTrack('generate_lead', { form: 'contact', page_path: window.location.pathname });
        }
    } catch (e) {}
})();
