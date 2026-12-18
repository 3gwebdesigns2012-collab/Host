/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */
(function () {
    'use strict';

    function formatBytes(bytes) {
        if (!bytes || bytes < 1024) return (bytes || 0) + ' B';
        if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    }

    /**
     * Fast browser-side <canvas> downscaler/compressor so 5–18 MB smartphone photos upload in < 1 second.
     * Falls back seamlessly to the original File when already small, animated GIF, SVG, or unsupported.
     */
    function compressImageFile(file, opts) {
        opts = opts || {};
        var maxDim = opts.maxDim || 1600;
        var quality = typeof opts.quality === 'number' ? opts.quality : 0.84;
        var minBytes = typeof opts.minBytes === 'number' ? opts.minBytes : 350 * 1024;

        return new Promise(function (resolve) {
            try {
                if (!file || !file.size || file.size <= minBytes) {
                    return resolve(file);
                }
                var name = (file.name || '').toLowerCase();
                var mime = (file.type || '').toLowerCase();
                if (mime === 'image/gif' || mime === 'image/svg+xml' || /\.(gif|svg|ico)$/i.test(name)) {
                    return resolve(file);
                }
                if (mime && mime.indexOf('image/') !== 0 && !/\.(jpe?g|png|webp|bmp)$/i.test(name)) {
                    return resolve(file);
                }
                if (typeof document === 'undefined' || typeof URL === 'undefined' || !URL.createObjectURL) {
                    return resolve(file);
                }

                var objUrl = URL.createObjectURL(file);
                var img = new Image();
                var done = false;
                var finish = function (out) {
                    if (done) return;
                    done = true;
                    try { URL.revokeObjectURL(objUrl); } catch (e) {}
                    resolve(out || file);
                };

                // Safety timer: never hang user selection if browser fails to decode exotic formats (e.g. HEIC)
                var timer = setTimeout(function () { finish(file); }, 5000);

                img.onload = function () {
                    clearTimeout(timer);
                    try {
                        var w = img.naturalWidth || img.width;
                        var h = img.naturalHeight || img.height;
                        if (!w || !h) return finish(file);

                        var scale = Math.min(1, maxDim / Math.max(w, h));
                        var nw = Math.max(1, Math.round(w * scale));
                        var nh = Math.max(1, Math.round(h * scale));

                        var canvas = document.createElement('canvas');
                        canvas.width = nw;
                        canvas.height = nh;
                        var ctx = canvas.getContext('2d');
                        if (!ctx) return finish(file);

                        // White matte for transparent PNGs converted to JPEG unless explicitly keeping PNG
                        var keepPng = opts.keepAlpha && (mime === 'image/png' || /\.png$/i.test(name));
                        var outMime = keepPng ? 'image/png' : 'image/jpeg';
                        if (!keepPng) {
                            ctx.fillStyle = '#ffffff';
                            ctx.fillRect(0, 0, nw, nh);
                        }
                        ctx.drawImage(img, 0, 0, nw, nh);

                        if (!canvas.toBlob) return finish(file);
                        canvas.toBlob(function (blob) {
                            if (!blob || blob.size === 0 || blob.size >= file.size) {
                                return finish(file);
                            }
                            var ext = keepPng ? '.png' : '.jpg';
                            var newName = (file.name || 'photo').replace(/\.[^/.]+$/, '') + ext;
                            try {
                                var compressed = new File([blob], newName, {
                                    type: outMime,
                                    lastModified: file.lastModified || Date.now()
                                });
                                finish(compressed);
                            } catch (e) {
                                finish(file);
                            }
                        }, outMime, quality);
                    } catch (e) {
                        finish(file);
                    }
                };
                img.onerror = function () {
                    clearTimeout(timer);
                    finish(file);
                };
                img.src = objUrl;
            } catch (e) {
                resolve(file);
            }
        });
    }

    window.kadCompressImageFile = compressImageFile;

    function canReplaceFiles() {
        try {
            var dt = new DataTransfer();
            return !!dt && !!dt.items;
        } catch (e) {
            return false;
        }
    }

    function setBadge(input, text, cls) {
        var next = input.nextElementSibling;
        if (!next || !next.hasAttribute('data-kad-upload-badge')) {
            next = document.createElement('div');
            next.setAttribute('data-kad-upload-badge', '1');
            input.parentNode && input.parentNode.insertBefore(next, input.nextSibling);
        }
        next.className = 'mt-1 text-[11px] font-semibold ' + (cls || 'text-emerald-700');
        next.textContent = text;
    }

    function initSingleImageInputs() {
        var supportsDT = canReplaceFiles();
        var pendingForms = new WeakMap();

        document.addEventListener('change', function (ev) {
            var input = ev.target;
            if (!input || input.tagName !== 'INPUT' || input.type !== 'file') return;
            if (input.multiple || input.hasAttribute('data-no-compress') || input.dataset.kadInternal === '1') return;
            if (!input.files || input.files.length !== 1) return;

            var accept = (input.getAttribute('accept') || '').toLowerCase();
            var nameAttr = (input.getAttribute('name') || '').toLowerCase();
            var file = input.files[0];
            var isImageInput = accept.indexOf('image') !== -1
                || /avatar|photo|logo|favicon|banner|image|thumbnail|cover/i.test(nameAttr)
                || (file.type && file.type.indexOf('image/') === 0);
            if (!isImageInput) return;

            // Keep crisp alpha on brand logos/favicons
            var isLogo = /logo|favicon|watermark|icon/i.test(nameAttr);
            var isAvatar = /avatar|photo_file/i.test(nameAttr);
            var maxDim = isAvatar ? 800 : (isLogo ? 1200 : 1600);
            var minBytes = isAvatar ? 220 * 1024 : 380 * 1024;

            if (!supportsDT || file.size <= minBytes) {
                if (file.size > 15 * 1024 * 1024) {
                    setBadge(input, '⚠ File is ' + formatBytes(file.size) + ' (max 15 MB). Please choose a smaller photo.', 'text-red-600');
                } else {
                    setBadge(input, '✓ Ready to upload (' + formatBytes(file.size) + ')', 'text-emerald-700');
                }
                return;
            }

            var origSize = file.size;
            var form = input.form;
            setBadge(input, '⏳ Optimizing ' + formatBytes(origSize) + ' photo for fast upload…', 'text-amber-700');

            var task = compressImageFile(file, {
                maxDim: maxDim,
                quality: isAvatar ? 0.85 : 0.84,
                minBytes: minBytes,
                keepAlpha: isLogo
            }).then(function (optimized) {
                try {
                    if (optimized && optimized !== file && optimized.size < origSize) {
                        var dt = new DataTransfer();
                        dt.items.add(optimized);
                        input.dataset.kadInternal = '1';
                        input.files = dt.files;
                        input.dataset.kadInternal = '0';
                        setBadge(
                            input,
                            '✓ Optimized: ' + formatBytes(optimized.size) + ' (compressed from ' + formatBytes(origSize) + ')',
                            'text-emerald-700'
                        );
                    } else {
                        setBadge(input, '✓ Ready to upload (' + formatBytes(origSize) + ')', 'text-emerald-700');
                    }
                } catch (e) {
                    setBadge(input, '✓ Ready to upload (' + formatBytes(origSize) + ')', 'text-emerald-700');
                }
            });

            if (form) {
                var list = pendingForms.get(form) || [];
                list.push(task);
                pendingForms.set(form, list);
            }
        });

        // Show clear uploading feedback on multipart forms with selected files, waiting briefly if compression is in progress
        document.addEventListener('submit', function (ev) {
            var form = ev.target;
            if (!form || form.tagName !== 'FORM') return;
            var enc = (form.getAttribute('enctype') || '').toLowerCase();
            if (enc.indexOf('multipart/form-data') === -1) return;

            var tasks = pendingForms.get(form);
            if (tasks && tasks.length && form.dataset.kadUploadReady !== '1') {
                ev.preventDefault();
                Promise.all(tasks).then(function () {
                    pendingForms.delete(form);
                    form.dataset.kadUploadReady = '1';
                    form.submit();
                });
                return;
            }

            var hasSelectedFile = false;
            var fileInputs = form.querySelectorAll('input[type="file"]');
            for (var i = 0; i < fileInputs.length; i++) {
                if (fileInputs[i].files && fileInputs[i].files.length > 0) {
                    hasSelectedFile = true;
                    break;
                }
            }
            if (!hasSelectedFile) return;

            var btn = form.querySelector('button[type="submit"]:not([disabled]), input[type="submit"]:not([disabled])');
            if (btn && !btn.dataset.kadUploading) {
                btn.dataset.kadUploading = '1';
                if (btn.tagName === 'BUTTON') {
                    btn.dataset.kadOrigText = btn.innerHTML;
                    btn.innerHTML = '⏳ Uploading photo(s)… please wait';
                }
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSingleImageInputs);
    } else {
        initSingleImageInputs();
    }
})();
