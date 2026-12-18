/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */
/**
 * Parts 30 & 32 — Remitova Client Experience Kit:
 *  - window.kadToast(message, type) floating toast notifications
 *  - Branded confirmation / delete modal for elements with [data-confirm]
 *  - Thin top reading/scroll progress bar
 *  - Self-hosted TinyMCE Community initializer (zero API key, direct upload-only) with graceful fallback toolbar
 */
(function () {
    'use strict';

    // 1. Toast container
    function ensureToastHost() {
        var host = document.getElementById('kad-toast-host');
        if (!host) {
            host = document.createElement('div');
            host.id = 'kad-toast-host';
            host.style.cssText = 'position:fixed;bottom:1.25rem;right:1.25rem;z-index:9999;display:flex;flex-direction:column;gap:0.5rem;max-width:340px;pointer-events:none;';
            document.body.appendChild(host);
        }
        return host;
    }

    window.kadToast = function (msg, type) {
        var colors = {
            success: 'background:#065f46;color:#fff;border-left:4px solid #34d399;',
            error: 'background:#991b1b;color:#fff;border-left:4px solid #f87171;',
            warning: 'background:#92400e;color:#fff;border-left:4px solid #fbbf24;',
            info: 'background:#0f172a;color:#fff;border-left:4px solid #38bdf8;'
        };
        var el = document.createElement('div');
        el.style.cssText = (colors[type] || colors.info) + 'padding:0.75rem 1rem;border-radius:0.75rem;font-size:13px;font-weight:600;box-shadow:0 10px 25px rgba(0,0,0,0.22);pointer-events:auto;transition:opacity .25s,transform .25s;';
        el.textContent = msg;
        ensureToastHost().appendChild(el);
        setTimeout(function () {
            el.style.opacity = '0';
            el.style.transform = 'translateY(8px)';
            setTimeout(function () { el.remove(); }, 280);
        }, 3800);
    };

    // 2. Branded confirmation modal for [data-confirm] forms/buttons
    var pendingForm = null;
    function showConfirmModal(message, onOk) {
        var modal = document.getElementById('kad-confirm-modal');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'kad-confirm-modal';
            modal.style.cssText = 'position:fixed;inset:0;z-index:9998;background:rgba(15,23,42,.65);backdrop-filter:blur(2px);display:flex;align-items:center;justify-content:center;padding:1rem;';
            modal.innerHTML =
                '<div style="background:#fff;border-radius:1rem;max-width:420px;width:100%;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,.3);">' +
                '  <div style="background:#0f172a;color:#fff;padding:1rem 1.25rem;font-weight:800;font-size:15px;">⚠️ Confirm Action</div>' +
                '  <div id="kad-confirm-msg" style="padding:1.25rem;font-size:14px;color:#334155;line-height:1.5;"></div>' +
                '  <div style="padding:0.85rem 1.25rem;background:#f8fafc;display:flex;justify-content:flex-end;gap:0.5rem;">' +
                '    <button type="button" id="kad-confirm-cancel" style="padding:0.5rem 1rem;border-radius:0.6rem;border:1px solid #cbd5e1;background:#fff;font-weight:700;font-size:13px;cursor:pointer;">Cancel</button>' +
                '    <button type="button" id="kad-confirm-ok" style="padding:0.5rem 1rem;border-radius:0.6rem;border:0;background:#dc2626;color:#fff;font-weight:700;font-size:13px;cursor:pointer;">Confirm</button>' +
                '  </div>' +
                '</div>';
            document.body.appendChild(modal);
            modal.querySelector('#kad-confirm-cancel').addEventListener('click', function () {
                modal.style.display = 'none';
                pendingForm = null;
            });
        }
        modal.querySelector('#kad-confirm-msg').textContent = message;
        modal.style.display = 'flex';
        var okBtn = modal.querySelector('#kad-confirm-ok');
        var fresh = okBtn.cloneNode(true);
        okBtn.parentNode.replaceChild(fresh, okBtn);
        fresh.addEventListener('click', function () {
            modal.style.display = 'none';
            onOk();
        });
    }

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (form && form.dataset && form.dataset.confirm && form.dataset.confirmed !== '1') {
            e.preventDefault();
            pendingForm = form;
            showConfirmModal(form.dataset.confirm, function () {
                if (pendingForm) {
                    pendingForm.dataset.confirmed = '1';
                    pendingForm.submit();
                }
            });
        }
    });

    // 3. Top scroll progress indicator
    function initScrollBar() {
        var bar = document.createElement('div');
        bar.id = 'kad-scroll-progress';
        bar.style.cssText = 'position:fixed;top:0;left:0;height:2.5px;width:0%;background:linear-gradient(90deg,#dc2626,#059669);z-index:9997;pointer-events:none;transition:width .08s linear;';
        document.body.appendChild(bar);
        window.addEventListener('scroll', function () {
            var doc = document.documentElement;
            var max = Math.max(1, doc.scrollHeight - doc.clientHeight);
            bar.style.width = Math.min(100, (window.scrollY / max) * 100) + '%';
        }, { passive: true });
    }

    // 4. Self-hosted TinyMCE Community boot with built-in upload-only image/file picker
    window.kadInitEditors = function (cfg) {
        var nodes = document.querySelectorAll('textarea[data-kad-editor]');
        if (!nodes.length) return;
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        if (window.tinymce && cfg && cfg.mode === 'self_hosted') {
            window.tinymce.init({
                selector: 'textarea[data-kad-editor]',
                license_key: 'gpl',
                promotion: false,
                branding: false,
                height: cfg.height || 360,
                plugins: cfg.plugins || 'lists link image table code wordcount autolink',
                toolbar: cfg.toolbar || 'undo redo | blocks | bold italic underline | bullist numlist | image table | removeformat',
                automatic_uploads: true,
                image_title: true,
                images_upload_handler: function (blobInfo) {
                    return new Promise(function (resolve, reject) {
                        var fd = new FormData();
                        fd.append('file', blobInfo.blob(), blobInfo.filename());
                        fetch('/editor/upload-image', {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                            body: fd
                        })
                            .then(function (r) { return r.json(); })
                            .then(function (d) { d.location ? resolve(d.location) : reject(d.error || 'Upload failed'); })
                            .catch(function (err) { reject(String(err)); });
                    });
                }
            });
            return;
        }

        // Graceful zero-dependency upload-only toolbar when self-hosted TinyMCE files are not yet placed in /public/vendor/tinymce/
        nodes.forEach(function (ta) {
            if (ta.dataset.kadFallbackInit === '1') return;
            ta.dataset.kadFallbackInit = '1';
            var bar = document.createElement('div');
            bar.style.cssText = 'display:flex;flex-wrap:wrap;gap:4px;padding:6px 8px;background:#f1f5f9;border:1px solid #cbd5e1;border-bottom:0;border-radius:10px 10px 0 0;font-size:12px;';
            [['B', '<strong>', '</strong>'], ['I', '<em>', '</em>'], ['H3', '<h3>', '</h3>'], ['• List', '<ul>\n<li>', '</li>\n</ul>']].forEach(function (t) {
                var b = document.createElement('button');
                b.type = 'button';
                b.textContent = t[0];
                b.style.cssText = 'padding:2px 8px;border:1px solid #cbd5e1;background:#fff;border-radius:6px;font-weight:700;cursor:pointer;';
                b.addEventListener('click', function () {
                    var s = ta.selectionStart || 0, e = ta.selectionEnd || 0;
                    var sel = ta.value.slice(s, e) || 'text';
                    ta.value = ta.value.slice(0, s) + t[1] + sel + t[2] + ta.value.slice(e);
                    ta.focus();
                });
                bar.appendChild(b);
            });
            var upLabel = document.createElement('label');
            upLabel.style.cssText = 'padding:2px 8px;border:1px solid #10b981;background:#ecfdf5;color:#065f46;border-radius:6px;font-weight:700;cursor:pointer;margin-left:auto;';
            upLabel.textContent = '📤 Upload Image';
            var upInput = document.createElement('input');
            upInput.type = 'file';
            upInput.accept = 'image/*';
            upInput.style.display = 'none';
            upInput.addEventListener('change', function () {
                if (!upInput.files || !upInput.files[0]) return;
                var fd = new FormData();
                fd.append('file', upInput.files[0]);
                fetch('/editor/upload-image', { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (d.location) {
                            ta.value += '\n<img src="' + d.location + '" alt="Uploaded image" />';
                            window.kadToast('Image uploaded & watermarked!', 'success');
                        } else {
                            window.kadToast(d.error || 'Upload failed', 'error');
                        }
                    });
            });
            upLabel.appendChild(upInput);
            bar.appendChild(upLabel);
            ta.style.borderTopLeftRadius = '0';
            ta.style.borderTopRightRadius = '0';
            ta.parentNode.insertBefore(bar, ta);
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initScrollBar);
    } else {
        initScrollBar();
    }
})();
