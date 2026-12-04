/*
 * M-Pesa STK Push payment box (app/Views/partials/mpesa-pay.php).
 * 1. POST the phone number -> the server asks Kopo Kopo to send the PIN prompt.
 * 2. Poll /payments/{id}/status every few seconds until it is completed or failed.
 * 3. Reload the page on success so the booking shows as paid.
 */
(function () {
  'use strict';

  var POLL_MS = 4000;
  var MAX_WAIT_MS = 150000; // M-Pesa prompts expire after about a minute; allow for slow callbacks.

  function init(box) {
    if (box.getAttribute('data-mpesa-ready')) return;
    box.setAttribute('data-mpesa-ready', '1');

    var form = box.querySelector('[data-mpesa-form]');
    var input = form ? form.querySelector('input[name="phone"]') : null;
    var btn = box.querySelector('[data-mpesa-btn]');
    var errorEl = box.querySelector('[data-mpesa-error]');
    var stateEl = box.querySelector('[data-mpesa-state]');
    if (!form || !input || !btn) return;

    var originalBtn = btn.innerHTML;
    var publicToken = box.getAttribute('data-public-token') || '';
    var pollTimer = null;
    var startedAt = 0;

    function showError(msg) {
      if (!errorEl) return;
      errorEl.textContent = msg;
      errorEl.hidden = !msg;
    }

    function showState(icon, title, text) {
      if (!stateEl) return;
      stateEl.hidden = false;
      stateEl.innerHTML = '';
      var i = document.createElement('i');
      i.className = 'fa-solid ' + icon;
      var strong = document.createElement('strong');
      strong.textContent = title;
      var span = document.createElement('span');
      span.textContent = text || '';
      stateEl.appendChild(i);
      stateEl.appendChild(strong);
      stateEl.appendChild(span);
    }

    function hideState() { if (stateEl) stateEl.hidden = true; }

    function setBusy(busy, label) {
      btn.disabled = busy;
      input.readOnly = busy;
      btn.innerHTML = busy ? '<i class="fa-solid fa-spinner fa-spin"></i> ' + label : originalBtn;
    }

    function validPhone(value) {
      var digits = value.replace(/\D+/g, '');
      if (digits.indexOf('254') === 0) digits = '0' + digits.slice(3);
      if (digits.length === 9) digits = '0' + digits;
      return /^0(7|1)\d{8}$/.test(digits);
    }

    function stopPolling() {
      if (pollTimer) clearTimeout(pollTimer);
      pollTimer = null;
    }

    function retryLater(title, text) {
      stopPolling();
      setBusy(false);
      btn.innerHTML = '<i class="fa-solid fa-rotate"></i> Send the prompt again';
      showState('fa-clock', title, text);
    }

    function poll(checkoutId) {
      var url = box.getAttribute('data-status-url') + encodeURIComponent(checkoutId) + '/status';
      if (publicToken) url += '?public_token=' + encodeURIComponent(publicToken);

      fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json().catch(function () { return {}; }); })
        .then(function (d) {
          if (d.status === 'completed') {
            stopPolling();
            showState('fa-circle-check', 'Payment received' + (d.receipt ? ' · ' + d.receipt : ''), box.getAttribute('data-success-text'));
            box.dispatchEvent(new CustomEvent('mpesa:paid', { bubbles: true, detail: d }));
            setTimeout(function () { window.location.reload(); }, 1500);
            return;
          }
          if (d.status === 'failed' || d.status === 'cancelled') {
            stopPolling();
            setBusy(false);
            btn.innerHTML = '<i class="fa-solid fa-rotate"></i> Try again';
            hideState();
            showError(d.resultDesc || 'The payment was not completed. You can try again.');
            return;
          }
          if (d.status === 'forbidden' || d.status === 'not_found') {
            stopPolling();
            setBusy(false);
            showError('We could not check this payment. Please refresh the page.');
            return;
          }
          next(checkoutId);
        })
        .catch(function () { next(checkoutId); });
    }

    function next(checkoutId) {
      if (Date.now() - startedAt > MAX_WAIT_MS) {
        retryLater('Still waiting for M-Pesa', 'If you entered your PIN and received the M-Pesa SMS, your booking will update shortly; there is no need to pay again. If no prompt appeared, send it again.');
        return;
      }
      pollTimer = setTimeout(function () { poll(checkoutId); }, POLL_MS);
    }

    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      showError('');
      var phone = input.value.trim();
      if (!validPhone(phone)) {
        showError('Enter a valid Safaricom M-Pesa number, e.g. 0712 345 678.');
        input.focus();
        return;
      }

      stopPolling();
      setBusy(true, 'Sending M-Pesa prompt…');
      showState('fa-spinner fa-spin', 'Sending the M-Pesa prompt…', 'Keep this page open.');

      var body = new URLSearchParams({ csrf_token: box.getAttribute('data-csrf') || '', phone: phone, public_token: publicToken });
      fetch(box.getAttribute('data-pay-url'), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' },
        body: body.toString()
      })
        .then(function (r) { return r.json().catch(function () { return { success: false, message: 'Unexpected server response. Please try again.' }; }); })
        .then(function (d) {
          if (d.status === 'paid') { window.location.reload(); return; }
          if (!d.success || !d.checkout_request_id) throw new Error(d.message || 'Could not send the M-Pesa prompt.');
          box.dispatchEvent(new CustomEvent('mpesa:sent', { bubbles: true, detail: d }));
          setBusy(true, 'Waiting for your PIN…');
          showState('fa-mobile-screen-button', 'Check your phone', d.message || 'Enter your M-Pesa PIN on your phone to complete the payment.');
          startedAt = Date.now();
          next(d.checkout_request_id);
        })
        .catch(function (e) {
          setBusy(false);
          hideState();
          showError(e.message || 'Could not send the M-Pesa prompt.');
        });
    });
  }

  function boot() {
    var boxes = document.querySelectorAll('[data-mpesa-pay]');
    for (var i = 0; i < boxes.length; i++) init(boxes[i]);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
