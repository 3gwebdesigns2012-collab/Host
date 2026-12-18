/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

/**
 * Cross-Browser PWA Install Prompt (max once per 24h per device; NEVER shown once installed),
 * Desktop Pin / Bookmark Helper, and Browser/VAPID Push Notification Permission Manager.
 */
(function () {
    'use strict';

    var metaEnabled = (document.querySelector('meta[name="kad-pwa-enabled"]') || {}).content;
    if (metaEnabled === '0') return;

    var intervalHours = parseInt(((document.querySelector('meta[name="kad-pwa-interval"]') || {}).content || '24'), 10) || 24;
    var appName = ((document.querySelector('meta[name="kad-app-name"]') || {}).content || 'Remitova');
    var pushEnabled = ((document.querySelector('meta[name="kad-push-enabled"]') || {}).content !== '0');
    var vapidKey = ((document.querySelector('meta[name="kad-vapid-public"]') || {}).content || '').trim();
    var csrf = ((document.querySelector('meta[name="csrf-token"]') || {}).content || '');

    var KEY_INSTALLED = 'kad_pwa_installed_v1';
    var KEY_LAST_SHOWN = 'kad_pwa_last_prompt_ts_v1';
    var deferredPrompt = null;

    function isAlreadyInstalled() {
        try {
            if (localStorage.getItem(KEY_INSTALLED) === '1') return true;
        } catch (e) {}
        if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) return true;
        if (window.matchMedia && window.matchMedia('(display-mode: minimal-ui)').matches) return true;
        if (window.navigator.standalone === true) return true;
        if (document.referrer && document.referrer.indexOf('android-app://') === 0) return true;
        return false;
    }

    function shownWithinInterval() {
        try {
            var last = parseInt(localStorage.getItem(KEY_LAST_SHOWN) || '0', 10);
            if (last > 0 && (Date.now() - last) < (intervalHours * 3600 * 1000)) return true;
        } catch (e) {}
        return false;
    }

    function markShownNow() {
        try { localStorage.setItem(KEY_LAST_SHOWN, String(Date.now())); } catch (e) {}
    }

    function markInstalled() {
        try { localStorage.setItem(KEY_INSTALLED, '1'); } catch (e) {}
        var el = document.getElementById('kad-pwa-banner');
        if (el) el.remove();
    }

    function isIOS() {
        return /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;
    }

    function isMobile() {
        return /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
    }

    function urlBase64ToUint8Array(base64String) {
        var padding = '='.repeat((4 - base64String.length % 4) % 4);
        var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        var raw = window.atob(base64);
        var out = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; ++i) out[i] = raw.charCodeAt(i);
        return out;
    }

    window.kadEnablePushNotifications = function () {
        if (!('Notification' in window)) {
            if (window.kadToast) window.kadToast('Browser notifications are not supported on this device.', 'warning');
            return;
        }
        Notification.requestPermission().then(function (perm) {
            if (perm !== 'granted') {
                if (window.kadToast) window.kadToast('Notification permission was not granted.', 'info');
                return;
            }
            // Free browser notification confirmation + optional VAPID service worker subscription
            if ('serviceWorker' in navigator && vapidKey.length > 20) {
                navigator.serviceWorker.ready.then(function (reg) {
                    return reg.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlBase64ToUint8Array(vapidKey)
                    });
                }).then(function (sub) {
                    var j = sub.toJSON ? sub.toJSON() : {};
                    fetch('/api/v1/push/subscribe', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        body: JSON.stringify({
                            endpoint: sub.endpoint,
                            public_key: j.keys ? j.keys.p256dh : null,
                            auth_token: j.keys ? j.keys.auth : null,
                            device_type: isMobile() ? 'mobile' : 'desktop'
                        })
                    }).catch(function () {});
                }).catch(function () {});
            } else {
                // Free browser-only registration record
                fetch('/api/v1/push/subscribe', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                    body: JSON.stringify({
                        endpoint: 'browser://' + window.location.hostname + '/' + (navigator.platform || 'web') + '/' + Date.now(),
                        device_type: isMobile() ? 'mobile' : 'desktop'
                    })
                }).catch(function () {});
            }
            if (window.kadToast) window.kadToast('🔔 Alerts enabled! You will receive price drops & instant updates.', 'success');
            var pBtn = document.getElementById('kad-push-cta');
            if (pBtn) pBtn.style.display = 'none';
        });
    };

    window.kadBookmarkSite = function () {
        var isMac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
        var shortcut = isMac ? 'Cmd + D' : 'Ctrl + D';
        if (window.sidebar && window.sidebar.addPanel) {
            window.sidebar.addPanel(document.title, window.location.href, '');
        } else if (window.kadToast) {
            window.kadToast('⭐ Press ' + shortcut + ' to bookmark ' + appName + ' (or pin this tab in your browser)!', 'info');
        }
    };

    function renderPrompt(forceShow) {
        if (!forceShow && (isAlreadyInstalled() || shownWithinInterval())) return;
        if (document.getElementById('kad-pwa-banner')) return;

        markShownNow();

        var mobile = isMobile();
        var ios = isIOS();
        var wantsPush = pushEnabled && ('Notification' in window) && Notification.permission === 'default';

        var title = mobile ? ('Install ' + appName + ' App') : ('Install, Pin or Bookmark ' + appName);
        var desc = deferredPrompt
            ? 'Get instant app-like speed, offline browsing & 1-tap access from your home screen or taskbar.'
            : (ios
                ? 'Tap the Share icon (⬆️) in Safari, then choose "Add to Home Screen".'
                : 'Install to desktop, pin this tab, or bookmark for instant 1-click access anytime.');

        var wrap = document.createElement('div');
        wrap.id = 'kad-pwa-banner';
        wrap.style.cssText = 'position:fixed;bottom:4.5rem;left:1rem;right:1rem;max-width:440px;margin:0 auto;z-index:9990;background:#0b1325;color:#fff;border:1px solid #334155;border-radius:1rem;padding:0.95rem 1rem;box-shadow:0 20px 50px rgba(0,0,0,.42);font-family:inherit;';
        wrap.innerHTML =
            '<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:0.75rem;">' +
            '  <div>' +
            '    <div style="font-size:13px;font-weight:800;display:flex;align-items:center;gap:6px;">📲 <span>' + title + '</span></div>' +
            '    <div style="font-size:11.5px;color:#cbd5e1;margin-top:3px;line-height:1.4;">' + desc + '</div>' +
            '  </div>' +
            '  <button type="button" id="kad-pwa-close" aria-label="Dismiss" style="background:transparent;border:0;color:#94a3b8;font-size:16px;cursor:pointer;line-height:1;padding:2px;">✕</button>' +
            '</div>' +
            '<div style="display:flex;flex-wrap:wrap;gap:0.45rem;margin-top:0.75rem;">' +
            (deferredPrompt
                ? '<button type="button" id="kad-pwa-install" style="background:#dc2626;color:#fff;border:0;border-radius:0.6rem;padding:0.45rem 0.9rem;font-size:12px;font-weight:800;cursor:pointer;">⬇ Install App</button>'
                : '') +
            (!mobile
                ? '<button type="button" id="kad-pwa-bookmark" style="background:#1e293b;color:#fff;border:1px solid #475569;border-radius:0.6rem;padding:0.45rem 0.8rem;font-size:11.5px;font-weight:700;cursor:pointer;">⭐ Pin / Bookmark</button>'
                : '') +
            (wantsPush
                ? '<button type="button" id="kad-push-cta" style="background:#059669;color:#fff;border:0;border-radius:0.6rem;padding:0.45rem 0.85rem;font-size:11.5px;font-weight:700;cursor:pointer;">🔔 Enable Alerts</button>'
                : '') +
            '  <button type="button" id="kad-pwa-later" style="background:transparent;color:#94a3b8;border:0;padding:0.45rem 0.5rem;font-size:11px;cursor:pointer;margin-left:auto;">Remind tomorrow</button>' +
            '</div>';

        document.body.appendChild(wrap);

        wrap.querySelector('#kad-pwa-close').addEventListener('click', function () { wrap.remove(); });
        wrap.querySelector('#kad-pwa-later').addEventListener('click', function () { wrap.remove(); });
        var bm = wrap.querySelector('#kad-pwa-bookmark');
        if (bm) bm.addEventListener('click', window.kadBookmarkSite);
        var pb = wrap.querySelector('#kad-push-cta');
        if (pb) pb.addEventListener('click', window.kadEnablePushNotifications);
        var ib = wrap.querySelector('#kad-pwa-install');
        if (ib) {
            ib.addEventListener('click', function () {
                if (!deferredPrompt) return;
                deferredPrompt.prompt();
                deferredPrompt.userChoice.then(function (choice) {
                    if (choice && choice.outcome === 'accepted') markInstalled();
                    else wrap.remove();
                    deferredPrompt = null;
                });
            });
        }
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
        setTimeout(function () { renderPrompt(false); }, 3500);
    });

    window.addEventListener('appinstalled', markInstalled);

    // Expose manual trigger for footer / header "Install App / Bookmark" button
    window.kadOpenInstallPrompt = function () { renderPrompt(true); };

    // On Safari/iOS/Firefox/Desktop where beforeinstallprompt does not fire, show once per day after 6s
    if (!isAlreadyInstalled() && !shownWithinInterval()) {
        window.addEventListener('load', function () {
            setTimeout(function () {
                if (!document.getElementById('kad-pwa-banner')) {
                    renderPrompt(false);
                }
            }, 6000);
        });
    }
})();
