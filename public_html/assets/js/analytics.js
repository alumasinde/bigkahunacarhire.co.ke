// Google Analytics 4 + Meta (Facebook) Pixel: cookie banner and events.
//
// The Google tag and the Pixel are printed in <head> by
// app/Views/layouts/header.php. With consent required, GA starts with
// analytics_storage 'denied' and the Pixel with fbq('consent','revoke'), so
// neither stores cookies or sends Pixel events until the visitor accepts.
// Pages report events through window.bkTrack(name, params), which is always
// defined; GA gets the GA4 event and the Pixel gets the matching Meta event.
(function () {
    'use strict';

    var config = window.bkAnalytics;
    var pixel = window.bkPixel;
    var gaActive = !!(config && config.measurementId && typeof window.gtag === 'function');
    var pxActive = !!(pixel && pixel.pixelId && typeof window.fbq === 'function');
    var active = gaActive || pxActive;

    // GA4 event name -> Meta standard event.
    var META_EVENTS = {
        view_item: 'ViewContent',
        begin_checkout: 'InitiateCheckout',
        generate_lead: 'Lead',
        add_payment_info: 'AddPaymentInfo',
        purchase: 'Purchase',
        whatsapp_click: 'Contact',
        contact_click: 'Contact'
    };

    function metaParams(params) {
        params = params || {};
        var out = {};
        if (typeof params.value === 'number' && params.value > 0) out.value = params.value;
        if (params.currency) out.currency = params.currency;
        if (params.items && params.items.length) {
            out.content_ids = params.items.map(function (i) { return String(i.item_id); });
            out.content_name = params.items[0].item_name;
            out.content_type = 'product';
        }
        if (params.method) out.content_category = params.method;
        return out;
    }

    // Returns true when the event was handed to GA or the Pixel.
    window.bkTrack = function (name, params) {
        if (!active) return false;
        if (gaActive) window.gtag('event', name, params || {});
        if (pxActive && META_EVENTS[name]) {
            var opts = params && params.transaction_id ? { eventID: name + '_' + params.transaction_id } : undefined;
            window.fbq('track', META_EVENTS[name], metaParams(params), opts);
        }
        return true;
    };

    if (!active) return;
    var consentRequired = !!((config && config.consentRequired) || (pixel && pixel.consentRequired));

    var STORAGE_KEY = 'bk_analytics_consent_v1';
    var banner = document.getElementById('consent-bar');
    var choice = null;
    try { choice = window.localStorage.getItem(STORAGE_KEY); } catch (e) { choice = null; }

    function showBanner() { if (banner) banner.hidden = false; }
    function hideBanner() { if (banner) banner.hidden = true; }

    // Remove Google Analytics (_ga, _ga_XXXX) and Meta Pixel (_fbp, _fbc) cookies.
    function clearGaCookies() {
        var host = window.location.hostname;
        var domains = ['', host, '.' + host.replace(/^www\./, '')];
        document.cookie.split(';').forEach(function (part) {
            var name = part.split('=')[0].trim();
            if (name !== '_ga' && name.indexOf('_ga_') !== 0 && name !== '_fbp' && name !== '_fbc') return;
            domains.forEach(function (d) {
                document.cookie = name + '=; Max-Age=0; path=/' + (d ? '; domain=' + d : '');
            });
        });
    }

    function save(value) {
        choice = value;
        try { window.localStorage.setItem(STORAGE_KEY, value); } catch (e) {}
        if (gaActive) window.gtag('consent', 'update', { analytics_storage: value === 'granted' ? 'granted' : 'denied' });
        if (pxActive) window.fbq('consent', value === 'granted' ? 'grant' : 'revoke');
        if (value !== 'granted') clearGaCookies();
        hideBanner();
    }

    if (consentRequired && choice !== 'granted' && choice !== 'denied') {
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
