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
    var tickTimer = null;
    var startedAt = 0;
    var progressFill = null;
    var elapsedEl = null;
    var POLL_FAST_MS = 2000;   // poll quickly right after sending: fast confirmations feel instant
    var POLL_SLOW_MS = 4000;
    var FAST_UNTIL_MS = 30000;
    var PROMPT_MS = 75000;     // the M-Pesa prompt lives about a minute
    var TICK_MS = 250;
    var STAGE_ORDER = ['sent', 'pin', 'confirmed'];
    var STAGE_LABELS = { sent: 'Prompt sent', pin: 'Enter your PIN', confirmed: 'Confirmed' };

    function showError(msg) {
      if (!errorEl) return;
      errorEl.textContent = msg;
      errorEl.hidden = !msg;
    }

    function el(tag, cls, text) {
      var n = document.createElement(tag);
      if (cls) n.className = cls;
      if (text) n.textContent = text;
      return n;
    }

    function stepsRow(stage) {
      var row = el('div', 'mpesa-steps');
      var cur = STAGE_ORDER.indexOf(stage);
      for (var i = 0; i < STAGE_ORDER.length; i++) {
        var cls = i < cur ? 'is-done' : (i === cur ? 'is-current' : '');
        var step = el('span', cls, STAGE_LABELS[STAGE_ORDER[i]]);
        row.appendChild(step);
      }
      return row;
    }

    // stage: 'sent' (sending), 'pin' (waiting for the customer), 'confirmed'
    function showState(stage, icon, title, text) {
      if (!stateEl) return;
      stateEl.hidden = false;
      stateEl.className = 'payment-waiting payment-inline-state mpesa-waiting';
      stateEl.innerHTML = '';

      var iconWrap = el('span', 'mpesa-state-icon');
      iconWrap.appendChild(el('i', 'fa-solid ' + icon));
      iconWrap.appendChild(el('span', 'mpesa-pulse'));

      var body = el('div', 'mpesa-state-body');
      body.appendChild(el('strong', '', title));
      body.appendChild(el('span', '', text || ''));
      var bar = el('div', 'mpesa-progress');
      progressFill = el('i');
      bar.appendChild(progressFill);
      body.appendChild(bar);
      body.appendChild(stepsRow(stage));
      elapsedEl = el('small', 'mpesa-elapsed', '0s');
      body.appendChild(elapsedEl);

      stateEl.appendChild(iconWrap);
      stateEl.appendChild(body);
    }

    function hideState() {
      if (stateEl) stateEl.hidden = true;
      progressFill = null;
      elapsedEl = null;
    }

    function tick() {
      if (!progressFill && !elapsedEl) return;
      var elapsed = Date.now() - startedAt;
      if (progressFill) {
        progressFill.style.width = Math.min(96, (elapsed / PROMPT_MS) * 100) + '%';
      }
      if (elapsedEl) {
        elapsedEl.textContent = 'Waiting ' + Math.floor(elapsed / 1000) + 's';
      }
    }

    function startTicker() {
      stopTicker();
      tickTimer = setInterval(tick, TICK_MS);
    }

    function stopTicker() {
      if (tickTimer) clearInterval(tickTimer);
      tickTimer = null;
    }

    function completeProgress() {
      if (progressFill) progressFill.style.width = '100%';
      if (elapsedEl) elapsedEl.textContent = '';
      if (stateEl) stateEl.classList.add('is-success');
    }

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
      stopTicker();
    }

    function retryLater(title, text) {
      stopPolling();
      setBusy(false);
      btn.innerHTML = '<i class="fa-solid fa-rotate"></i> Send the prompt again';
      showState('pin', 'fa-clock', title, text);
    }

    function poll(checkoutId) {
      var url = box.getAttribute('data-status-url') + encodeURIComponent(checkoutId) + '/status';
      if (publicToken) url += '?public_token=' + encodeURIComponent(publicToken);

      fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json().catch(function () { return {}; }); })
        .then(function (d) {
          if (d.status === 'completed') {
            stopPolling();
            showState('confirmed', 'fa-circle-check', 'Payment confirmed' + (d.receipt ? ' · ' + d.receipt : ''), box.getAttribute('data-success-text'));
            completeProgress();
            box.dispatchEvent(new CustomEvent('mpesa:paid', { bubbles: true, detail: d }));
            setTimeout(function () { window.location.reload(); }, 1600);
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
      var delay = (Date.now() - startedAt) < FAST_UNTIL_MS ? POLL_FAST_MS : POLL_SLOW_MS;
      pollTimer = setTimeout(function () { poll(checkoutId); }, delay);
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
      showState('sent', 'fa-spinner fa-spin', 'Sending the M-Pesa prompt…', 'Keep this page open.');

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
          if (!d.success) throw new Error(d.message || 'Could not send the M-Pesa prompt.');
          // Poll by checkout id normally; by payment id when the send answer
          // was lost but the prompt may still be on the phone.
          var pollKey = d.checkout_request_id || (d.payment_id ? 'p' + d.payment_id : null);
          if (!pollKey) throw new Error(d.message || 'Could not send the M-Pesa prompt.');
          box.dispatchEvent(new CustomEvent('mpesa:sent', { bubbles: true, detail: d }));
          setBusy(true, 'Waiting for your PIN…');
          if (d.uncertain) {
            showState('pin', 'fa-mobile-screen-button', 'Checking with M-Pesa', d.message || 'If the prompt reached your phone, enter your M-Pesa PIN.');
          } else {
            showState('pin', 'fa-mobile-screen-button', 'Check your phone', d.message || 'Enter your M-Pesa PIN on your phone to complete the payment.');
          }
          startedAt = Date.now();
          startTicker();
          next(pollKey);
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
