/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */
/**
 * Remitova — Global Logo Watermark & Image Protection.
 * Reads admin flags injected via <meta name="kad-watermark"> and <meta name="kad-protect-images">.
 */
(function () {
    'use strict';

    const wmEnabled = document.querySelector('meta[name="kad-watermark"]')?.content !== '0';
    const wmLogo = document.querySelector('meta[name="kad-watermark-logo"]')?.content || '';
    const wmBrand = document.querySelector('meta[name="kad-watermark-brand"]')?.content || 'REMITOVA';
    const protectImages = document.querySelector('meta[name="kad-protect-images"]')?.content !== '0';

    function isContentImage(img) {
        if (!img || img.tagName !== 'IMG') return false;
        if (img.dataset.noWatermark === '1' || img.classList.contains('kad-no-wm')) return false;
        const src = (img.getAttribute('src') || '').toLowerCase();
        if (!src || src.startsWith('data:image/svg+xml')) return false;
        // Skip small icons/avatars/logos inside header
        if (img.closest('header, nav, .kad-wm-badge')) return false;
        const rect = img.getBoundingClientRect();
        if ((rect.width > 0 && rect.width < 110) || (rect.height > 0 && rect.height < 75)) return false;
        return true;
    }

    function applyBottomLeftWatermark(img) {
        if (!wmEnabled || img.dataset.kadWmDone === '1') return;
        if (!isContentImage(img)) return;
        const parent = img.parentElement;
        if (!parent || parent.querySelector(':scope > .kad-wm-badge')) {
            img.dataset.kadWmDone = '1';
            return;
        }

        const style = window.getComputedStyle(parent);
        if (style.position === 'static') {
            parent.style.position = 'relative';
        }
        if (style.overflow === 'visible') {
            parent.style.overflow = 'hidden';
        }

        const badge = document.createElement('span');
        badge.className = 'kad-wm-badge';
        badge.setAttribute('aria-hidden', 'true');
        if (wmLogo) {
            const logoEl = document.createElement('img');
            logoEl.src = wmLogo;
            logoEl.alt = '';
            logoEl.draggable = false;
            logoEl.className = 'kad-wm-logo-img kad-no-wm';
            badge.appendChild(logoEl);
        } else {
            const bar = document.createElement('span');
            bar.className = 'kad-wm-ke-bar';
            const txt = document.createElement('span');
            txt.textContent = wmBrand;
            badge.appendChild(bar);
            badge.appendChild(txt);
        }
        parent.appendChild(badge);
        img.dataset.kadWmDone = '1';
    }

    function isDownloadAllowed(el) {
        if (!el) return false;
        if (el.dataset && el.dataset.allowDownload === '1') return true;
        if (el.classList && el.classList.contains('kad-allow-download')) return true;
        return typeof el.closest === 'function' && !!el.closest('[data-allow-download="1"], .kad-allow-download');
    }

    function hardenImageElement(img) {
        if (!protectImages || !img || isDownloadAllowed(img)) return;
        img.setAttribute('draggable', 'false');
        img.setAttribute('controlsList', 'nodownload');
        img.style.webkitUserDrag = 'none';
        img.style.webkitTouchCallout = 'none';
        img.style.userSelect = 'none';
    }

    function scanAllImages() {
        document.querySelectorAll('img').forEach(function (img) {
            hardenImageElement(img);
            if (img.complete) {
                applyBottomLeftWatermark(img);
            } else {
                img.addEventListener('load', function () {
                    applyBottomLeftWatermark(img);
                }, { once: true });
            }
        });
    }

    if (protectImages) {
        // Block right-click save-image context menu on images and media containers
        document.addEventListener('contextmenu', function (e) {
            if (e.target && isDownloadAllowed(e.target)) {
                return true;
            }
            if (e.target && (e.target.tagName === 'IMG' || e.target.tagName === 'VIDEO' || e.target.closest('.kad-protected-media'))) {
                e.preventDefault();
                showNotice('Image downloading is disabled to protect user-provided service content.');
                return false;
            }
        }, true);

        // Block drag-to-desktop saving of images
        document.addEventListener('dragstart', function (e) {
            if (e.target && isDownloadAllowed(e.target)) {
                return true;
            }
            if (e.target && (e.target.tagName === 'IMG' || e.target.tagName === 'VIDEO')) {
                e.preventDefault();
                return false;
            }
        }, true);

        // Block Ctrl/Cmd+S page/image save shortcut (never interfere with typing in form fields)
        document.addEventListener('keydown', function (e) {
            const key = (e.key || '').toLowerCase();
            if ((e.ctrlKey || e.metaKey) && key === 's') {
                e.preventDefault();
                showNotice('Saving media from this page is disabled.');
                return false;
            }
        });
    }

    let noticeTimer = null;
    function showNotice(msg) {
        let el = document.getElementById('kad-media-guard-toast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'kad-media-guard-toast';
            el.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:99999;background:#0b1325;color:#fff;font-size:12px;font-weight:700;padding:10px 16px;border-radius:12px;border:1px solid #dc2626;box-shadow:0 12px 28px rgba(0,0,0,.35);opacity:0;transition:opacity .2s;pointer-events:none;max-width:300px;';
            document.body.appendChild(el);
        }
        el.textContent = '🔒 ' + msg;
        el.style.opacity = '1';
        clearTimeout(noticeTimer);
        noticeTimer = setTimeout(function () { el.style.opacity = '0'; }, 2400);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scanAllImages);
    } else {
        scanAllImages();
    }

    // Re-apply after Livewire / AJAX DOM updates
    const obs = new MutationObserver(function (mutations) {
        let found = false;
        for (const m of mutations) {
            if (m.addedNodes && m.addedNodes.length > 0) {
                found = true;
                break;
            }
        }
        if (found) scanAllImages();
    });
    if (document.body) {
        obs.observe(document.body, { childList: true, subtree: true });
    } else {
        document.addEventListener('DOMContentLoaded', function () {
            if (document.body) obs.observe(document.body, { childList: true, subtree: true });
        });
    }
})();
