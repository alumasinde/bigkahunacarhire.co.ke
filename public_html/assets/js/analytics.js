// Google Analytics 4 cookie banner and events (Consent Mode v2, advanced).
//
// The Google tag itself is printed in <head> by app/Views/layouts/header.php,
// with analytics_storage 'denied' by default, so Google can always detect it
// but no analytics cookies are set until the visitor accepts. Accepting
// switches analytics_storage to 'granted'; declining keeps it denied and
// removes any GA cookies. Pages report events through window.bkTrack(name,
// params), which is always defined and does nothing when GA is off.
(function () {
    'use strict';

    var config = window.bkAnalytics;
    var active = !!(config && config.measurementId && typeof window.gtag === 'function');

    // Returns true when the event was handed to the Google tag.
    window.bkTrack = function (name, params) {
        if (!active) return false;
        window.gtag('event', name, params || {});
        return true;
    };

    if (!active) return;

    var STORAGE_KEY = 'bk_analytics_consent_v1';
    var banner = document.getElementById('consent-bar');
    var choice = null;
    try { choice = window.localStorage.getItem(STORAGE_KEY); } catch (e) { choice = null; }

    function showBanner() { if (banner) banner.hidden = false; }
    function hideBanner() { if (banner) banner.hidden = true; }

    // Remove Google Analytics cookies (_ga, _ga_XXXX) for this site.
    function clearGaCookies() {
        var host = window.location.hostname;
        var domains = ['', host, '.' + host.replace(/^www\./, '')];
        document.cookie.split(';').forEach(function (part) {
            var name = part.split('=')[0].trim();
            if (name !== '_ga' && name.indexOf('_ga_') !== 0) return;
            domains.forEach(function (d) {
                document.cookie = name + '=; Max-Age=0; path=/' + (d ? '; domain=' + d : '');
            });
        });
    }

    function save(value) {
        choice = value;
        try { window.localStorage.setItem(STORAGE_KEY, value); } catch (e) {}
        window.gtag('consent', 'update', { analytics_storage: value === 'granted' ? 'granted' : 'denied' });
        if (value !== 'granted') clearGaCookies();
        hideBanner();
    }

    if (config.consentRequired && choice !== 'granted' && choice !== 'denied') {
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
