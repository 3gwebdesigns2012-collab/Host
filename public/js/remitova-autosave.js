/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

/**
 * Remitova persistent form auto-save and save-as-draft engine (24-hour local TTL + DB sync for signed-in users).
 * Protects clients, organizations and specialists from losing form data when they leave a form unfinished.
 * NEVER stores passwords, CSRF tokens, card numbers, or secrets.
 */
(function () {
    'use strict';

    var TTL_MS = 24 * 3600 * 1000; // 24 hours (well over 2 hours!)
    var authMeta = document.querySelector('meta[name="remitova-user-auth"]') || document.querySelector('meta[name="kad-user-auth"]');
    var isAuth = !!authMeta && authMeta.content === '1';
    var csrf = ((document.querySelector('meta[name="csrf-token"]') || {}).content || '');

    function isSensitive(name, type) {
        if (type === 'password' || type === 'file' || type === 'submit' || type === 'button' || type === 'reset') return true;
        if (!name) return true;
        return /(_token|_method|csrf|password|secret|api_key|passkey|cvv|card_number|kad_hp_|kad_captcha|kad_form_ts)/i.test(name);
    }

    function formKeyFor(form, idx) {
        if (form.dataset.draftKey) return form.dataset.draftKey;
        var path = window.location.pathname.replace(/[^a-z0-9]+/gi, '_').replace(/^_|_$/g, '') || 'home';
        return 'kad_draft_' + path + '_' + (form.id || idx);
    }

    function shouldAttach(form) {
        if (!form || form.dataset.noAutosave === '1') return false;
        var method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method === 'GET') return false;
        var action = (form.getAttribute('action') || '');
        if (/\/(logout|login|delete|unmark-sold|block-ip|unblock-ip)\b/i.test(action)) return false;
        var inputs = form.querySelectorAll('input:not([type="hidden"]):not([type="password"]):not([type="file"]), textarea, select');
        return inputs.length >= 2 || form.hasAttribute('data-autosave');
    }

    function collect(form) {
        var data = {};
        var els = form.elements;
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            if (!el.name || el.disabled || isSensitive(el.name, el.type)) continue;
            if (el.type === 'checkbox') {
                data[el.name] = el.checked ? (el.value || '1') : '__unchecked__';
            } else if (el.type === 'radio') {
                if (el.checked) data[el.name] = el.value;
            } else if (el.tagName === 'SELECT' && el.multiple) {
                data[el.name] = Array.from(el.selectedOptions).map(function (o) { return o.value; });
            } else {
                data[el.name] = el.value;
            }
        }
        return data;
    }

    function apply(form, payload) {
        if (!payload || typeof payload !== 'object') return 0;
        var restored = 0;
        var els = form.elements;
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            if (!el.name || isSensitive(el.name, el.type)) continue;
            if (!(el.name in payload)) continue;
            var val = payload[el.name];
            if (el.type === 'checkbox') {
                el.checked = (val !== '__unchecked__' && val !== false);
                restored++;
            } else if (el.type === 'radio') {
                el.checked = (String(el.value) === String(val));
                if (el.checked) restored++;
            } else if (el.tagName === 'SELECT' && el.multiple && Array.isArray(val)) {
                Array.from(el.options).forEach(function (o) { o.selected = val.indexOf(o.value) !== -1; });
                restored++;
            } else if (val !== null && val !== undefined && String(val) !== '' && String(el.value) === '') {
                el.value = val;
                el.dispatchEvent(new Event('input', { bubbles: true }));
                el.dispatchEvent(new Event('change', { bubbles: true }));
                restored++;
            }
        }
        return restored;
    }

    function syncServer(key, payload) {
        if (!isAuth || !csrf) return;
        fetch('/api/v1/drafts/save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            body: JSON.stringify({ form_key: key, page_url: window.location.pathname, payload: payload })
        }).catch(function () {});
    }

    function clearDraft(key) {
        try { localStorage.removeItem(key); } catch (e) {}
        if (isAuth && csrf) {
            fetch('/api/v1/drafts/' + encodeURIComponent(key), {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
            }).catch(function () {});
        }
    }

    function addDraftBar(form, key, restoredCount) {
        if (form.querySelector('.kad-draft-bar')) return;
        var bar = document.createElement('div');
        bar.className = 'kad-draft-bar';
        bar.style.cssText = 'display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;padding:6px 10px;margin-bottom:10px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;font-size:11.5px;color:#065f46;';
        bar.innerHTML =
            '<span>💾 <strong>Auto-Save Active</strong>' + (restoredCount > 0 ? (' · Restored ' + restoredCount + ' saved field(s)') : ' · Your progress is safely preserved for 24h') + '</span>' +
            '<span style="display:flex;gap:8px;align-items:center;">' +
            '  <button type="button" class="kad-save-now" style="background:#059669;color:#fff;border:0;border-radius:6px;padding:3px 9px;font-size:11px;font-weight:700;cursor:pointer;">Save Draft</button>' +
            (restoredCount > 0 ? '  <button type="button" class="kad-clear-draft" style="background:transparent;color:#991b1b;border:0;font-size:11px;font-weight:700;cursor:pointer;text-decoration:underline;">Clear</button>' : '') +
            '</span>';
        form.insertBefore(bar, form.firstChild);

        bar.querySelector('.kad-save-now').addEventListener('click', function () {
            var payload = collect(form);
            try { localStorage.setItem(key, JSON.stringify({ ts: Date.now(), payload: payload })); } catch (e) {}
            syncServer(key, payload);
            if (window.kadToast) window.kadToast('💾 Draft saved! You can return anytime within 24 hours.', 'success');
        });
        var clr = bar.querySelector('.kad-clear-draft');
        if (clr) {
            clr.addEventListener('click', function () {
                clearDraft(key);
                form.reset();
                bar.remove();
                if (window.kadToast) window.kadToast('Saved draft cleared.', 'info');
            });
        }
    }

    function boot() {
        var forms = document.querySelectorAll('form');
        var idx = 0;
        forms.forEach(function (form) {
            if (!shouldAttach(form)) return;
            var key = formKeyFor(form, idx++);
            var localSaved = null;
            try {
                var raw = localStorage.getItem(key);
                if (raw) {
                    var parsed = JSON.parse(raw);
                    if (parsed && parsed.ts && (Date.now() - parsed.ts) < TTL_MS) {
                        localSaved = parsed.payload;
                    } else {
                        localStorage.removeItem(key);
                    }
                }
            } catch (e) {}

            var restored = localSaved ? apply(form, localSaved) : 0;
            if (restored > 0 || form.hasAttribute('data-autosave')) {
                addDraftBar(form, key, restored);
            } else if (isAuth && form.querySelectorAll('input:not([type="hidden"]), textarea, select').length >= 4) {
                fetch('/api/v1/drafts/load?form_key=' + encodeURIComponent(key), { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (d && d.found && d.payload) {
                            var rc = apply(form, d.payload);
                            if (rc > 0) addDraftBar(form, key, rc);
                        }
                    }).catch(function () {});
            }

            var timer = null;
            var serverTimer = null;
            function onEdit() {
                clearTimeout(timer);
                timer = setTimeout(function () {
                    var payload = collect(form);
                    try { localStorage.setItem(key, JSON.stringify({ ts: Date.now(), payload: payload })); } catch (e) {}
                }, 400);
                clearTimeout(serverTimer);
                serverTimer = setTimeout(function () {
                    syncServer(key, collect(form));
                }, 2500);
            }
            form.addEventListener('input', onEdit);
            form.addEventListener('change', onEdit);
            form.addEventListener('submit', function () {
                clearDraft(key);
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
