/**
 * Admin photo uploads (car photos, guide covers).
 *
 * As soon as photos are chosen they are resized in the browser to at most
 * 2000 px wide and re-saved as JPEG (or WebP for PNGs with transparency), so
 * a 5 MB phone / WhatsApp photo becomes a few hundred KB and fits the
 * server's upload limit. The server still checks and optimises every file.
 *
 * Markup: <form data-image-upload data-limits='{"post":..,"file":..,"count":..}'>
 *         <input type="file" data-compress ...>
 *         <p data-upload-status hidden></p>  <button type="submit" data-save-button>
 */
(function () {
    'use strict';
    var MAX_WIDTH = 2000;
    var MIN_WIDTH = 1000;

    function mb(bytes) { return (bytes / 1048576).toFixed(1).replace(/\.0$/, '') + ' MB'; }

    function loadImage(file) {
        if (window.createImageBitmap) {
            return createImageBitmap(file, { imageOrientation: 'from-image' }).catch(function () { return loadWithImg(file); });
        }
        return loadWithImg(file);
    }

    function loadWithImg(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
            img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('unreadable')); };
            img.src = url;
        });
    }

    function toBlob(canvas, type, quality) {
        return new Promise(function (resolve) { canvas.toBlob(resolve, type, quality); });
    }

    /** Returns a smaller File, or the original when it is already small enough. */
    function compress(file, targetBytes) {
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return Promise.resolve(file);
        return loadImage(file).then(function (img) {
            var w = img.width, h = img.height;
            if (file.size <= targetBytes && w <= MAX_WIDTH) return file;
            var keepAlpha = file.type !== 'image/jpeg';
            var type = keepAlpha ? 'image/webp' : 'image/jpeg';
            var width = Math.min(MAX_WIDTH, w);
            var quality = 0.85;
            var attempt = function () {
                var canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = Math.max(1, Math.round(h * width / w));
                var ctx = canvas.getContext('2d');
                if (!keepAlpha) { ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height); }
                ctx.imageSmoothingQuality = 'high';
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                return toBlob(canvas, type, quality).then(function (blob) {
                    if (!blob || blob.type !== type) {
                        // Browser cannot write WebP: fall back to JPEG.
                        if (type !== 'image/jpeg') { type = 'image/jpeg'; keepAlpha = false; return attempt(); }
                        return file;
                    }
                    if (blob.size > targetBytes && (quality > 0.6 || width > MIN_WIDTH)) {
                        if (quality > 0.6) quality -= 0.1; else width = Math.max(MIN_WIDTH, Math.round(width * 0.8));
                        return attempt();
                    }
                    if (blob.size >= file.size && w <= MAX_WIDTH) return file;
                    var name = file.name.replace(/\.[^.]+$/, '') + (type === 'image/jpeg' ? '.jpg' : '.webp');
                    return new File([blob], name, { type: type, lastModified: Date.now() });
                });
            };
            return attempt().then(function (result) { if (img.close) img.close(); return result; });
        }).catch(function () { return file; });
    }

    document.querySelectorAll('form[data-image-upload]').forEach(function (form) {
        var limits = JSON.parse(form.getAttribute('data-limits') || '{}');
        var status = form.querySelector('[data-upload-status]');
        var button = form.querySelector('[data-save-button]');
        var pending = 0;
        // Aim well under the per-file limit; never above 1.8 MB so batches fit too.
        var target = Math.min(limits.file ? limits.file * 0.85 : 1887436, 1887436);

        function say(text) { if (!status) return; status.hidden = !text; status.textContent = text || ''; }

        form.querySelectorAll('input[type=file][data-compress]').forEach(function (input) {
            input.addEventListener('change', function () {
                var files = Array.prototype.slice.call(input.files || []);
                if (!files.length || !window.DataTransfer) return;
                var before = files.reduce(function (t, f) { return t + f.size; }, 0);
                pending++;
                if (button) button.disabled = true;
                say('Preparing ' + files.length + ' photo' + (files.length > 1 ? 's' : '') + '…');
                Promise.all(files.map(function (f) { return compress(f, target); })).then(function (out) {
                    var dt = new DataTransfer();
                    out.forEach(function (f) { dt.items.add(f); });
                    input.files = dt.files;
                    var after = out.reduce(function (t, f) { return t + f.size; }, 0);
                    pending--;
                    if (button && !pending) button.disabled = false;
                    say(after < before
                        ? out.length + ' photo' + (out.length > 1 ? 's' : '') + ' ready: compressed from ' + mb(before) + ' to ' + mb(after) + '.'
                        : out.length + ' photo' + (out.length > 1 ? 's' : '') + ' ready (' + mb(after) + ').');
                });
            });
        });

        form.addEventListener('submit', function (ev) {
            if (pending) { ev.preventDefault(); say('Still preparing photos, one moment…'); return; }
            var files = [];
            form.querySelectorAll('input[type=file]').forEach(function (i) { Array.prototype.push.apply(files, i.files || []); });
            var total = 0, problem = '';
            files.forEach(function (f) { total += f.size; if (!problem && limits.file && f.size > limits.file) problem = f.name + ' is still ' + mb(f.size) + ' after compressing; the server accepts up to ' + mb(limits.file) + ' per photo. Please use a smaller photo.'; });
            if (!problem && limits.count > 0 && files.length > limits.count) problem = 'You selected ' + files.length + ' photos; the server accepts ' + limits.count + ' per save. Save them in smaller batches.';
            if (!problem && limits.post > 0 && total > limits.post * 0.95) problem = 'These photos add up to ' + mb(total) + ', more than the server accepts in one save (' + mb(limits.post) + '). Save them in smaller batches.';
            if (problem) { ev.preventDefault(); alert(problem); return; }
            if (button) { button.disabled = true; button.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving…'; }
            if (files.length) say('Uploading ' + files.length + ' photo' + (files.length > 1 ? 's' : '') + ' (' + mb(total) + '). Please keep this page open.');
        });
    });
})();
