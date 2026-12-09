/*
 * Booking tracker + confirmation helpers: [data-copy] buttons copy their
 * value (booking link or reference) and show "Copied".
 */
(function () {
  'use strict';

  function fallbackCopy(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    return ok;
  }

  function flash(btn, ok) {
    var label = btn.querySelector('span');
    if (!label) return;
    var original = label.getAttribute('data-label') || label.textContent;
    label.setAttribute('data-label', original);
    label.textContent = ok ? 'Copied' : 'Press and hold to copy';
    btn.classList.toggle('is-copied', ok);
    setTimeout(function () {
      label.textContent = original;
      btn.classList.remove('is-copied');
    }, 2000);
  }

  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest ? ev.target.closest('[data-copy]') : null;
    if (!btn) return;
    ev.preventDefault();
    var text = btn.getAttribute('data-copy') || '';
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () { flash(btn, true); }, function () { flash(btn, fallbackCopy(text)); });
    } else {
      flash(btn, fallbackCopy(text));
    }
  });
})();
