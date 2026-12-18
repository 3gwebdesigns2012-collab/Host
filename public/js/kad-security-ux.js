/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */
/**
 * Part 31 — Remitova Global Password UX Enhancer
 * Automatically attaches to EVERY <input type="password"> across public, auth & admin pages:
 *  - Show/hide eye toggle button
 *  - Caps Lock warning badge
 *  - Strength meter bar (on inputs with [data-strength] or name="password" outside login forms)
 *  - Strong password generator button (on inputs with [data-generator])
 */
(function () {
    'use strict';

    function scorePassword(val) {
        if (!val) return { pct: 0, label: '', color: '#cbd5e1' };
        var score = 0;
        if (val.length >= 8) score++;
        if (val.length >= 12) score++;
        if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
        if (/[0-9]/.test(val)) score++;
        if (/[^A-Za-z0-9]/.test(val)) score++;
        if (score <= 1) return { pct: 22, label: 'Weak', color: '#dc2626' };
        if (score === 2) return { pct: 45, label: 'Fair', color: '#f59e0b' };
        if (score === 3 || score === 4) return { pct: 75, label: 'Good', color: '#0284c7' };
        return { pct: 100, label: 'Strong', color: '#059669' };
    }

    function generatePassword(len) {
        var upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        var lower = 'abcdefghijkmnopqrstuvwxyz';
        var nums = '23456789';
        var syms = '!@#$%&*?+-';
        var all = upper + lower + nums + syms;
        var out = [
            upper[Math.floor(Math.random() * upper.length)],
            lower[Math.floor(Math.random() * lower.length)],
            nums[Math.floor(Math.random() * nums.length)],
            syms[Math.floor(Math.random() * syms.length)]
        ];
        var arr = new Uint32Array(Math.max(12, len || 16) - 4);
        if (window.crypto && window.crypto.getRandomValues) {
            window.crypto.getRandomValues(arr);
        }
        for (var i = 0; i < arr.length; i++) {
            out.push(all[(arr[i] || Math.floor(Math.random() * 1000)) % all.length]);
        }
        for (var j = out.length - 1; j > 0; j--) {
            var k = Math.floor(Math.random() * (j + 1));
            var tmp = out[j]; out[j] = out[k]; out[k] = tmp;
        }
        return out.join('');
    }

    function enhanceInput(input) {
        if (!input || input.dataset.kadPwEnhanced === '1') return;
        if (input.dataset.noEye === '1') return;
        input.dataset.kadPwEnhanced = '1';

        var wrapper = document.createElement('div');
        wrapper.style.position = 'relative';
        wrapper.style.width = '100%';
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        input.style.paddingRight = '2.6rem';

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.setAttribute('aria-label', 'Toggle password visibility');
        btn.title = 'Show / Hide password';
        btn.style.cssText = 'position:absolute;right:0.55rem;top:50%;transform:translateY(-50%);background:transparent;border:0;cursor:pointer;color:#64748b;padding:0.2rem;line-height:1;font-size:0.95rem;';
        btn.innerHTML = '👁️';
        btn.addEventListener('click', function () {
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = show ? '🙈' : '👁️';
            input.focus();
        });
        wrapper.appendChild(btn);

        // Caps Lock warning
        var caps = document.createElement('div');
        caps.style.cssText = 'display:none;font-size:11px;font-weight:700;color:#b45309;margin-top:3px;';
        caps.textContent = '⚠ Caps Lock is ON';
        wrapper.parentNode.insertBefore(caps, wrapper.nextSibling);

        function checkCaps(ev) {
            if (ev && typeof ev.getModifierState === 'function') {
                caps.style.display = ev.getModifierState('CapsLock') ? 'block' : 'none';
            }
        }
        input.addEventListener('keyup', checkCaps);
        input.addEventListener('keydown', checkCaps);
        input.addEventListener('blur', function () { caps.style.display = 'none'; });

        // Strength meter + optional generator on registration / reset / change password inputs
        var isConfirm = /confirm/i.test(input.name || '');
        var formAction = (input.form && input.form.getAttribute('action')) || '';
        var isLogin = /\/login\b/i.test(formAction);
        var wantsStrength = input.hasAttribute('data-strength') || (!isLogin && !isConfirm && input.name === 'password');
        if (wantsStrength) {
            var meter = document.createElement('div');
            meter.style.cssText = 'margin-top:5px;';
            meter.innerHTML =
                '<div style="height:5px;border-radius:999px;background:#e2e8f0;overflow:hidden;">' +
                '  <div class="kad-pw-bar" style="height:100%;width:0%;background:#cbd5e1;transition:width .2s,background .2s;"></div>' +
                '</div>' +
                '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:3px;font-size:11px;">' +
                '  <span class="kad-pw-lbl" style="font-weight:700;color:#64748b;"></span>' +
                '  <button type="button" class="kad-pw-gen" style="background:none;border:0;color:#059669;font-weight:700;cursor:pointer;padding:0;">⚡ Generate strong password</button>' +
                '</div>';
            caps.parentNode.insertBefore(meter, caps.nextSibling);

            var bar = meter.querySelector('.kad-pw-bar');
            var lbl = meter.querySelector('.kad-pw-lbl');
            var genBtn = meter.querySelector('.kad-pw-gen');

            function refresh() {
                var s = scorePassword(input.value);
                bar.style.width = s.pct + '%';
                bar.style.background = s.color;
                lbl.textContent = s.label ? ('Strength: ' + s.label) : '';
                lbl.style.color = s.color;
            }
            input.addEventListener('input', refresh);
            genBtn.addEventListener('click', function () {
                var pw = generatePassword(16);
                input.value = pw;
                input.type = 'text';
                btn.innerHTML = '🙈';
                refresh();
                if (input.form) {
                    var cf = input.form.querySelector('input[name="password_confirmation"]');
                    if (cf) { cf.value = pw; }
                }
                if (window.kadToast) window.kadToast('Strong password generated & filled!', 'success');
            });
        }
    }

    function scan() {
        document.querySelectorAll('input[type="password"]').forEach(enhanceInput);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scan);
    } else {
        scan();
    }
})();
