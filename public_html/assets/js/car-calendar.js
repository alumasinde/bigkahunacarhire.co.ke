// Two-month availability calendar on car pages. Reads booked dates from
// /fleet/{slug}/availability (dates only) and links free days to the booking
// form with the pickup date filled in.
(function () {
    'use strict';
    var box = document.getElementById('car-calendar');
    if (!box || !window.fetch) return;
    var monthsEl = box.querySelector('[data-cal-months]');
    var prev = box.querySelector('[data-cal-prev]');
    var next = box.querySelector('[data-cal-next]');
    var today = new Date(); today.setHours(0, 0, 0, 0);
    var first = new Date(today.getFullYear(), today.getMonth(), 1);
    var offset = 0, maxOffset = 10, cache = {};

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function monthKey(off) { var d = new Date(first.getFullYear(), first.getMonth() + off, 1); return d.getFullYear() + '-' + pad(d.getMonth() + 1); }

    function renderMonth(year, month, days, inMaintenance) {
        var start = new Date(year, month, 1);
        var label = start.toLocaleDateString('en-KE', { month: 'long', year: 'numeric' });
        var html = '<div class="car-calendar-month"><div class="car-calendar-title">' + label + '</div><div class="car-calendar-grid" role="group" aria-label="' + label + '">';
        ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'].forEach(function (d) { html += '<span class="car-calendar-dow" aria-hidden="true">' + d + '</span>'; });
        var lead = (start.getDay() + 6) % 7;
        for (var i = 0; i < lead; i++) html += '<span></span>';
        var count = new Date(year, month + 1, 0).getDate();
        for (var day = 1; day <= count; day++) {
            var date = new Date(year, month, day), key = ymd(date);
            var state = date < today ? 'past' : (inMaintenance ? 'booked' : (days[key] || 'free'));
            var text = date.toLocaleDateString('en-KE', { weekday: 'long', day: 'numeric', month: 'long' });
            if (state === 'free' || state === 'partial') {
                html += '<a class="car-calendar-day is-' + state + '" href="' + box.dataset.bookUrl + '&pickup=' + key + '" aria-label="' + text + (state === 'partial' ? ', partly booked' : ', free') + '. Book from this date">' + day + '</a>';
            } else {
                html += '<span class="car-calendar-day is-' + state + '" aria-label="' + text + (state === 'booked' ? ', booked' : '') + '">' + day + '</span>';
            }
        }
        return html + '</div></div>';
    }

    function load() {
        var key = monthKey(offset);
        prev.disabled = offset <= 0;
        next.disabled = offset >= maxOffset;
        var done = function (data) {
            var a = new Date(first.getFullYear(), first.getMonth() + offset, 1);
            var b = new Date(first.getFullYear(), first.getMonth() + offset + 1, 1);
            monthsEl.innerHTML = renderMonth(a.getFullYear(), a.getMonth(), data.days || {}, data.inMaintenance)
                + renderMonth(b.getFullYear(), b.getMonth(), data.days || {}, data.inMaintenance);
            box.hidden = false;
        };
        if (cache[key]) { done(cache[key]); return; }
        fetch(box.dataset.url + '?month=' + key, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) { if (data && data.ok) { cache[key] = data; done(data); } })
            .catch(function () { /* calendar is optional; the booking form still checks availability */ });
    }

    prev.addEventListener('click', function () { if (offset > 0) { offset -= 2; if (offset < 0) offset = 0; load(); } });
    next.addEventListener('click', function () { if (offset < maxOffset) { offset += 2; load(); } });
    load();
})();
