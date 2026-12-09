/*
 * Manual M-Pesa box (app/Views/partials/mpesa-manual.php).
 * Sends the M-Pesa transaction code to /book/{id}/manual-pay. Staff verify
 * it in Admin -> Payments; nothing here marks the booking as paid.
 */
(function () {
  'use strict';

  function validPhone(value) {
    var digits = value.replace(/\D+/g, '');
    if (digits.indexOf('254') === 0) digits = '0' + digits.slice(3);
    if (digits.length === 9) digits = '0' + digits;
    return /^0(7|1)\d{8}$/.test(digits);
  }

  function init(box) {
    if (box.getAttribute('data-manual-ready')) return;
    box.setAttribute('data-manual-ready', '1');

    var form = box.querySelector('[data-manual-form]');
    var btn = box.querySelector('[data-manual-btn]');
    var errorEl = box.querySelector('[data-manual-error]');
    var stateEl = box.querySelector('[data-manual-state]');
    if (!form || !btn) return;
    var receiptInput = form.querySelector('input[name="receipt"]');
    var phoneInput = form.querySelector('input[name="phone"]');
    var originalBtn = btn.innerHTML;

    function showError(msg) {
      if (!errorEl) return;
      errorEl.textContent = msg || '';
      errorEl.hidden = !msg;
    }

    function showDone(text) {
      if (!stateEl) return;
      stateEl.hidden = false;
      stateEl.innerHTML = '';
      var i = document.createElement('i');
      i.className = 'fa-solid fa-circle-check';
      var strong = document.createElement('strong');
      strong.textContent = 'Code received, thank you';
      var span = document.createElement('span');
      span.textContent = text;
      stateEl.appendChild(i);
      stateEl.appendChild(strong);
      stateEl.appendChild(span);
    }

    receiptInput.addEventListener('input', function () {
      var pos = receiptInput.selectionStart;
      receiptInput.value = receiptInput.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
      try { receiptInput.setSelectionRange(pos, pos); } catch (e) {}
    });

    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      showError('');
      var receipt = receiptInput.value.trim().toUpperCase();
      if (!/^[A-Z0-9]{8,20}$/.test(receipt)) {
        showError('Enter the M-Pesa code exactly as shown in your confirmation SMS.');
        receiptInput.focus();
        return;
      }
      if (!validPhone(phoneInput.value)) {
        showError('Enter the Safaricom number you paid from, e.g. 0712 345 678.');
        phoneInput.focus();
        return;
      }

      var body = new FormData();
      body.append('receipt', receipt);
      body.append('phone', phoneInput.value.trim());
      body.append('csrf_token', box.getAttribute('data-csrf') || '');
      body.append('public_token', box.getAttribute('data-public-token') || '');

      btn.disabled = true;
      btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Submitting…';

      fetch(box.getAttribute('data-pay-url'), {
        method: 'POST',
        body: body,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
      })
        .then(function (res) { return res.json().catch(function () { return { success: false }; }); })
        .then(function (data) {
          if (data && data.success) {
            form.hidden = true;
            var pending = box.querySelector('[data-manual-pending]');
            if (pending) pending.hidden = true;
            showDone(data.message || 'We will confirm your payment shortly.');
            if (window.bkTrack) {
              try { window.bkTrack('manual_payment_submitted', {}); } catch (e) {}
            }
            return;
          }
          btn.disabled = false;
          btn.innerHTML = originalBtn;
          showError((data && data.message) || 'Could not submit the code. Please try again or contact us on WhatsApp.');
        })
        .catch(function () {
          btn.disabled = false;
          btn.innerHTML = originalBtn;
          showError('Network problem. Check your connection and try again.');
        });
    });
  }

  function boot() {
    var boxes = document.querySelectorAll('[data-mpesa-manual]');
    for (var i = 0; i < boxes.length; i++) init(boxes[i]);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
