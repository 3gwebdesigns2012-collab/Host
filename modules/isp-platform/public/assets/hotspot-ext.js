/* RemitOva hotspot portal — extended feature specification (section AJ + public parts of AN).
   Loaded lazily after the page is interactive (see partials/foot.blade.php), so the buy/voucher flow never waits for it.
   Adds: "Picked for you" strip (AJ.01), unit price under each bundle (AJ.06), grace-offer note (AJ.45), and one extra
   "More" tab holding FAQ, ask-a-question, rate-this-network, my bundle (pause/resume/extend + alerts), wallet, rewards,
   family, devices, scheduled purchases, offers, usage insights, push notifications and install-app. Everything is driven by the
   reseller's switches (/api/portal/{slug}/ext/info): a switched-off feature renders nothing. Plain ES2017, no dependencies. */
(function () {
  'use strict';
  var P = window.__NETBILL_PORTAL__ || {};
  var slug = P.slug || sessionStorage.getItem('client_reseller_slug') || '';
  if (!slug || P.preview) { return; }
  var TOKEN = 'client_session_token';
  var root = '/isp/api/portal/' + encodeURIComponent(slug) + '/ext/';
  var info = null, mounted = false;

  function $(id) { return document.getElementById(id); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function money(minor, cur) { return (cur || 'KES') + ' ' + (Number(minor || 0) / 100).toLocaleString(undefined, { maximumFractionDigits: 2 }); }
  function on(k) { return !!(info && info.switches && info.switches[k]); }
  function signedIn() { return !!sessionStorage.getItem(TOKEN); }
  function when(el, type, fn) { if (el) { el.addEventListener(type, fn); } }
  async function call(url, opts) {
    opts = opts || {};
    var headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
    var t = sessionStorage.getItem(TOKEN); if (t) { headers['Authorization'] = 'Bearer ' + t; }
    // A deadline, so a request that never answers shows a message instead of leaving the card on "Loading…".
    var ctl = typeof AbortController === 'function' ? new AbortController() : null, timer = ctl ? setTimeout(function () { ctl.abort(); }, 20000) : null, r;
    try { r = await fetch(url, Object.assign({}, opts, { signal: ctl ? ctl.signal : undefined, headers: headers })); }
    catch (err) { var net = new Error(err && err.name === 'AbortError' ? 'The network did not answer in time. Try again.' : 'No connection to the network right now. Try again.'); net.status = 0; throw net; }
    finally { if (timer) { clearTimeout(timer); } }
    var j = await r.json().catch(function () { return {}; });
    if (!r.ok) { var e = new Error(j.message || ('Request failed (' + r.status + ')')); e.status = r.status; throw e; }
    return j;
  }
  function post(url, body) { return call(url, { method: 'POST', body: JSON.stringify(body || {}) }); }
  function del(url) { return call(url, { method: 'DELETE' }); }
  function note(text) { return '<p class="hs-note">' + esc(text) + '</p>'; }
  function list(rows, max) {
    rows = (rows || []).slice(0, max || 20);
    if (!rows.length) { return note('Nothing here yet.'); }
    return '<ul class="hx-list">' + rows.map(function (r) { return '<li>' + esc(r) + '</li>'; }).join('') + '</ul>';
  }
  function field(label, name, type, extra) {
    return '<label class="hx-field"><span>' + esc(label) + '</span><input name="' + esc(name) + '" type="' + (type || 'text') + '" ' + (extra || '') + '></label>';
  }
  function read(form) { var o = {}; new FormData(form).forEach(function (v, k) { o[k] = v; }); return o; }

  var css = '.hx-rec{margin:10px 0 4px;padding:12px 14px;border:1px dashed var(--hs-primary);border-radius:var(--hs-radius);background:color-mix(in srgb,var(--hs-primary) 6%,var(--hs-card))}.hx-rec b{display:block;font:800 13px var(--hs-head);margin-bottom:6px}.hx-rec-items{display:flex;flex-wrap:wrap;gap:8px}.hx-rec-items button{border:1px solid var(--hs-line);background:var(--hs-card);color:var(--hs-ink);border-radius:999px;padding:8px 12px;font:700 12px var(--hs-head);min-height:40px;cursor:pointer}.hx-rec-items button[aria-pressed=true]{background:var(--hs-primary);color:#fff;border-color:var(--hs-primary)}.hx-rec small{display:block;margin-top:6px;color:var(--hs-muted);font-size:11.5px}.hx-unit{display:block;font-size:11px;color:var(--hs-muted);margin-top:2px}.hx-grace{font-size:11.5px;color:var(--hs-muted);text-align:center;margin:6px 0 0}.hx-card{border-top:1px solid var(--hs-line);padding:14px 0 6px;margin-top:10px}.hx-card:first-child{border-top:0;margin-top:0}.hx-card h3{font:800 15px var(--hs-head);margin:0 0 6px}.hx-card p,.hx-card li{font-size:13px;line-height:1.5}.hx-list{margin:6px 0;padding-left:18px}.hx-list li{margin:4px 0;overflow-wrap:anywhere}.hx-form{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:10px;margin:8px 0;align-items:end}.hx-field{display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--hs-muted)}.hx-field input,.hx-field select,.hx-field textarea{font:inherit;color:var(--hs-ink);background:var(--hs-card);border:1px solid var(--hs-line);border-radius:10px;padding:11px;min-height:44px;min-width:0;width:100%;box-sizing:border-box}.hx-form .hs-btn{min-height:44px}.hx-row{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0}.hx-row .hs-btn{min-height:44px;font-size:12.5px;padding:9px 13px}.hx-answer{background:color-mix(in srgb,var(--hs-primary) 6%,var(--hs-card));border-radius:10px;padding:10px;margin-top:8px;font-size:13px;line-height:1.5;overflow-wrap:anywhere}.hx-stars{display:flex;gap:6px}.hx-stars button{width:44px;height:44px;border-radius:10px;border:1px solid var(--hs-line);background:var(--hs-card);font-size:18px;cursor:pointer}.hx-kv{display:grid;grid-template-columns:minmax(110px,40%) 1fr;gap:4px 10px;font-size:13px;margin:6px 0}.hx-kv div:nth-child(odd){color:var(--hs-muted)}.hx-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:8px;margin:8px 0}.hx-tile{border:1px solid var(--hs-line);border-radius:10px;padding:8px 10px;min-width:0}.hx-tile b{display:block;font-size:15px;overflow-wrap:anywhere}.hx-tile span{display:block;font-size:11px;color:var(--hs-muted)}.hx-splash{position:fixed;inset:0;z-index:60;display:flex;align-items:center;justify-content:center;padding:20px;background:color-mix(in srgb,var(--hs-ink) 55%,transparent)}.hx-splash>div{background:var(--hs-card);color:var(--hs-ink);border-radius:var(--hs-radius);padding:22px;max-width:420px;width:100%;max-height:80vh;overflow:auto}.hx-splash img{max-width:100%;height:auto;border-radius:10px}.hx-splash p{font-size:14px;line-height:1.5}.hx-err{color:#b3261e;font-size:12.5px;margin:6px 0}';
  var st = document.createElement('style'); st.id = 'hotspot-ext-css'; st.textContent = css; document.head.appendChild(st);

  // ------------------------------------------------------------------ shop decorations (public)
  function selectPackage(id) {
    var sel = $('packages'); if (!sel) { return; }
    sel.value = String(id);
    document.querySelectorAll('[data-package]').forEach(function (c) { c.setAttribute('aria-pressed', String(c.dataset.package === String(id))); });
    try { sel.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) { if (sel.onchange) { sel.onchange(); } }
  }
  function renderRecommendations(doc) {
    var items = (doc.items || []).slice(0, 3);
    if (!items.length) { return; }
    var anchor = $('packageList') || $('checkoutForm'); if (!anchor) { return; }
    var box = document.createElement('div'); box.className = 'hx-rec'; box.id = 'hxRec'; box.setAttribute('aria-live', 'polite');
    box.innerHTML = '<b>' + (doc.personalised ? 'Picked for you' : 'Popular on this network') + '</b><div class="hx-rec-items">' + items.map(function (i) {
      return '<button type="button" data-rec="' + esc(i.package_id) + '" aria-pressed="false">' + esc(i.name) + ' · ' + esc(money(i.price_minor, i.currency)) + '</button>';
    }).join('') + '</div><small>' + esc(doc.because || '') + '</small>';
    anchor.parentNode.insertBefore(box, anchor);
    box.querySelectorAll('[data-rec]').forEach(function (b) { b.addEventListener('click', function () { box.querySelectorAll('[data-rec]').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); }); selectPackage(b.dataset.rec); if (box.scrollIntoView) { box.scrollIntoView({ block: 'nearest' }); } }); });
  }
  function unitPrices() {
    var sel = $('packages'); if (!sel || !on('unit_pricing_enabled')) { return; }
    var prices = {};
    Array.prototype.forEach.call(sel.options, function (o) {
      var m = o.textContent.match(/·\s*(\d+)\s*(minute|hour|day)s?\b/i); if (!m) { return; }
      var km = o.textContent.match(/(KES|USD|EUR|GBP|KSh)\s*([\d,.]+)/); if (!km) { return; }
      var n = Number(km[2].replace(/,/g, '')); var unit = m[2].toLowerCase(); var hours = unit === 'minute' ? Number(m[1]) / 60 : (unit === 'hour' ? Number(m[1]) : Number(m[1]) * 24);
      if (hours > 0) { prices[o.value] = km[1] + ' ' + (n / hours).toFixed(2) + ' per hour'; }
    });
    document.querySelectorAll('[data-package]').forEach(function (c) {
      if (c.querySelector('.hx-unit') || !prices[c.dataset.package]) { return; }
      var small = document.createElement('small'); small.className = 'hx-unit'; small.textContent = prices[c.dataset.package];
      var host = c.querySelector('.hs-pkg-main') || c.querySelector('span:not(.hs-pkg-icon)') || c; if (host !== c) { host.appendChild(small); } else { c.appendChild(small); }
    });
  }
  function graceNote() {
    if (!on('grace_offer_enabled') || $('hxGrace') || !info.limits) { return; }
    var summary = $('orderSummary') || $('checkoutForm'); if (!summary) { return; }
    var p = document.createElement('p'); p.className = 'hx-grace'; p.id = 'hxGrace';
    p.textContent = 'When a bundle ends you still get ' + (info.limits.grace_minutes_free || 10) + ' free minutes to renew before you are signed out.';
    summary.parentNode.insertBefore(p, summary.nextSibling);
  }
  function splash() {
    if (!info.splash || !info.splash.html || $('hxSplash')) { return; }
    var ov = document.createElement('div'); ov.className = 'hx-splash'; ov.id = 'hxSplash'; ov.setAttribute('role', 'dialog'); ov.setAttribute('aria-label', 'Welcome');
    ov.innerHTML = '<div>' + info.splash.html + '<div class="hx-row"><button type="button" class="hs-btn">Continue</button></div></div>';
    document.body.appendChild(ov);
    var close = function () { ov.remove(); };
    ov.querySelector('button').addEventListener('click', close);
    setTimeout(close, Math.max(2, Math.min(30, info.splash.seconds || 5)) * 1000);
  }
  var tracked = {};
  function track(feature, event) {
    if (!on('product_analytics_enabled')) { return; }   // the reseller's own switch (product_analytics_enabled) decides whether beacons are sent at all
    var k = feature + ':' + event; if (tracked[k]) { return; } tracked[k] = true;   // one beacon per feature/event per visit
    post(root + 'track', { feature: feature, event: event, path: location.pathname }).catch(function () {});
  }

  // ------------------------------------------------------------------ "More" tab
  when(document, 'click', function (e) { var b = e.target && e.target.closest ? e.target.closest('[data-hx-retry]') : null; if (b) { location.reload(); } });

  function moreTab() {
    if ($('hxMore')) { return; }
    var bar = document.querySelector('.hs-tabs'); if (!bar) { return; }
    var b = document.createElement('button'); b.type = 'button'; b.id = 'tabMore'; b.setAttribute('role', 'tab'); b.setAttribute('aria-selected', 'false'); b.textContent = 'More';
    bar.appendChild(b);
    var sec = document.createElement('section'); sec.className = 'hs-card hs-extra'; sec.id = 'hxMore'; sec.setAttribute('data-hs-panel', 'more'); sec.hidden = true;
    sec.innerHTML = '<h2>More</h2><div id="hxCards"></div>';
    var ex = $('hsExtras'); if (ex) { ex.appendChild(sec); } else { (document.querySelector('.hs-wrap') || document.body).appendChild(sec); }
    b.addEventListener('click', function () {
      document.querySelectorAll('[data-hs-tab]').forEach(function (t) { t.setAttribute('aria-selected', String(t === b)); });
      var shop = $('shop'), red = $('redeem'); if (shop) { shop.hidden = true; } if (red) { red.hidden = true; }
      document.querySelectorAll('[data-hs-panel]').forEach(function (p) { p.hidden = p !== sec; });
      loadCards(); track('portal_more', 'open');
      if (sec.scrollIntoView) { sec.scrollIntoView({ block: 'start' }); }
    });
  }
  function card(id, title, body) { return '<section class="hx-card" id="' + id + '"><h3>' + esc(title) + '</h3><div class="hx-body">' + body + '</div></section>'; }

  async function loadCards() {
    var host = $('hxCards'); if (!host || host.dataset.loaded) { return; } host.dataset.loaded = '1';
    var html = '';
    if (on('faq_enabled')) {
      html += card('hxFaq', 'Common questions', '<div id="hxFaqList"><p class="hs-note">Loading…</p></div>');
      call(root + 'faq').then(function (j) { var el = $('hxFaqList'); if (!el) { return; } var rows = j.entries || []; el.innerHTML = rows.length ? rows.map(function (e) { return '<details><summary>' + esc(e.question) + '</summary><p>' + esc(e.answer) + '</p></details>'; }).join('') : note('No questions have been published yet.'); }).catch(function () { var el = $('hxFaqList'); if (el) { el.innerHTML = note('Questions are not available right now.'); } });
    }
    html += card('hxChat', 'Ask a question', '<form id="hxChatForm" class="hx-form"><label class="hx-field"><span>Your question</span><input name="message" maxlength="500" required autocomplete="off" placeholder="How do I top up?"></label><button class="hs-btn" type="submit">Ask</button></form><div id="hxChatOut" hidden></div>');
    html += card('hxRate', 'Rate this network', '<div class="hx-stars" id="hxStars">' + [1, 2, 3, 4, 5].map(function (n) { return '<button type="button" data-star="' + n + '" aria-label="' + n + ' star' + (n > 1 ? 's' : '') + '">★</button>'; }).join('') + '</div><form id="hxRateForm" class="hx-form" hidden><label class="hx-field"><span>Tell us more (optional)</span><input name="comment" maxlength="500"></label><button class="hs-btn" type="submit">Send rating</button></form><div id="hxRateOut"></div>');
    if (signedIn()) {
      html += card('hxBundle', 'My bundle', '<div id="hxBundleBody"><p class="hs-note">Loading…</p></div>');
      html += card('hxUsage', 'My usage', '<div id="hxUsageBody"><p class="hs-note">Loading…</p></div>');
      if (on('loyalty_enabled')) { html += card('hxRewards', 'Rewards', '<div id="hxRewardsBody"><p class="hs-note">Loading…</p></div>'); }
      html += card('hxWallet', 'Wallet', '<div id="hxWalletBody"><p class="hs-note">Loading…</p></div>');
      if (on('family_plan_enabled')) { html += card('hxFamily', 'Family plan', '<div id="hxFamilyBody"><p class="hs-note">Loading…</p></div>'); }
      if (on('device_management_enabled')) { html += card('hxDevices', 'This device & others', '<div id="hxDevicesBody"><p class="hs-note">Loading…</p></div>'); }
      if (on('scheduled_purchases_enabled')) { html += card('hxSchedule', 'Schedule a purchase', '<div id="hxScheduleBody"><p class="hs-note">Loading…</p></div>'); }
      if (on('offers_enabled')) { html += card('hxOffers', 'Offers for you', '<div id="hxOffersBody"><p class="hs-note">Loading…</p></div>'); }
      if (info.push_enabled && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window) { html += card('hxPush', 'Notifications on this device', '<p>Get a reminder here when your bundle is about to end. Nothing is sent unless you allow it.</p><div class="hx-row"><button type="button" class="hs-btn" id="hxPushBtn">Allow reminders</button></div><div id="hxPushOut"></div>'); }
    }
    if (window.__hxInstall) { html += card('hxInstall', 'Install this app', '<p>Adds an icon to your home screen so you can reconnect with one tap, even on a slow connection.</p><div class="hx-row"><button type="button" class="hs-btn" id="hxInstallBtn">Install</button></div>'); }
    host.innerHTML = html;
    bindCards();
    // Nothing may stay on "Loading…" for good: after 15 seconds a card that never loaded says so and offers a retry.
    setTimeout(function () {
      Array.prototype.forEach.call(host.querySelectorAll('.hs-note'), function (el) {
        if (/^Loading(\u2026|\.\.\.)?$/i.test((el.textContent || '').trim())) { el.innerHTML = 'This did not load in time. <button type="button" class="hs-btn hs-btn-ghost" data-hx-retry>Try again</button>'; }
      });
    }, 15000);
  }

  function fmtLeft(sec) { var m = Math.floor(sec / 60); if (m >= 60) { return Math.floor(m / 60) + ' h ' + (m % 60) + ' min left'; } return m + ' min left'; }

  async function bindCards() {
    var chat = $('hxChatForm'); if (chat) { chat.addEventListener('submit', async function (e) {
      e.preventDefault(); var out = $('hxChatOut'); out.hidden = false; out.innerHTML = '<div class="hx-answer">Thinking…</div>'; var btn = chat.querySelector('button'); btn.disabled = true;
      try { var j = await post(root + 'chat', { message: read(chat).message }); var src = j.source === 'knowledge' ? 'from this network\u2019s help notes' : (j.source === 'provider' ? 'written by the assistant' : 'general guidance'); out.innerHTML = '<div class="hx-answer">' + esc(j.answer) + '<br><small>' + esc(src) + '</small></div>'; track('portal_chat', 'answered'); }
      catch (x) { out.innerHTML = '<p class="hx-err">' + esc(x.message) + '</p>'; }
      btn.disabled = false;
    }); }
    var rating = 0;
    when($('hxStars'), 'click', function (e) { var b = e.target.closest('[data-star]'); if (!b) { return; } rating = Number(b.dataset.star); $('hxStars').querySelectorAll('[data-star]').forEach(function (x) { x.style.opacity = Number(x.dataset.star) <= rating ? '1' : '.35'; }); $('hxRateForm').hidden = false; });
    when($('hxRateForm'), 'submit', async function (e) {
      e.preventDefault(); if (!rating) { return; } var f = e.target; var btn = f.querySelector('button'); btn.disabled = true;
      try { var j = await post(root + 'feedback', { rating: rating, comment: read(f).comment }); $('hxRateOut').innerHTML = note(j.message || 'Thank you.'); f.hidden = true; }
      catch (x) { $('hxRateOut').innerHTML = '<p class="hx-err">' + esc(x.message) + '</p>'; btn.disabled = false; }
    });
    when($('hxPushBtn'), 'click', async function () {
      var out = $('hxPushOut'); out.innerHTML = note('Asking the browser…');
      try {
        var perm = await Notification.requestPermission(); if (perm !== 'granted') { throw new Error('Notifications were blocked in the browser settings.'); }
        var reg = await navigator.serviceWorker.getRegistration(); if (!reg) { throw new Error('The offline helper is not ready yet. Reload once and try again.'); }
        var sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlB64(info.vapid_public_key) });
        var j = await call('/isp/api/portal/ext/push/subscribe', { method: 'POST', body: JSON.stringify(sub.toJSON()) });
        out.innerHTML = note(j.subscribed ? 'Reminders are on for this device.' : 'Could not turn reminders on.'); track('portal_push', 'subscribed');
      } catch (x) { out.innerHTML = '<p class="hx-err">' + esc(x.message) + '</p>'; }
    });
    when($('hxInstallBtn'), 'click', async function () { var e = window.__hxInstall; if (!e) { return; } e.prompt(); await e.userChoice; window.__hxInstall = null; $('hxInstall').remove(); });
    if (!signedIn()) { return; }

    // My bundle (pause / resume / extend + alerts)
    async function loadBundle() {
      var el = $('hxBundleBody'); if (!el) { return; }
      try {
        var j = await call('/isp/api/portal/ext/session'); var s = j.session, p = j.package || {};
        var h = '<div class="hx-kv">'
          + '<div>Package</div><div>' + esc(p.name || '—') + (p.speed_mbps ? ' · ' + esc(p.speed_mbps) + ' Mbps' : '') + '</div>'
          + '<div>Status</div><div>' + esc(s.status) + (s.paused ? ' (paused)' : '') + '</div>'
          + '<div>Time</div><div>' + (s.status === 'active' ? esc(fmtLeft(s.seconds_left)) + (s.paused ? ' · ' + s.pause_remaining_minutes + ' pause minutes left' : '') : 'No active bundle') + '</div>'
          + '<div>Data</div><div>' + esc(s.used_mb || 0) + ' MB used' + (s.data_cap_mb ? ' of ' + esc(s.data_cap_mb) + ' MB' : ' (unlimited)') + '</div></div>';
        if (j.alerts && j.alerts.length) { h += '<ul class="hx-list">' + j.alerts.map(function (a) { return '<li>' + (a.type === 'data' ? 'You have used ' + Math.round((a.used_mb / a.cap_mb) * 100) + '% of this bundle\u2019s data.' : 'About ' + a.minutes_left + ' minute(s) left. Top up now to stay connected.') + '</li>'; }).join('') + '</ul>'; }
        if (s.status !== 'active' && j.grace && j.grace.enabled && !j.grace.used) { h += '<p class="hs-note">Your bundle has ended. You can claim ' + j.grace.minutes_free + ' free minutes to reconnect and renew.</p>'; }
        h += '<div class="hx-row">';
        if (s.status === 'active' && j.pause && j.pause.enabled) { h += s.paused ? '<button type="button" class="hs-btn" id="hxResume">Resume</button>' : '<button type="button" class="hs-btn hs-btn-ghost" id="hxPause">Pause (max ' + j.pause.max_paused_hours + ' h, ' + j.pause.max_pauses_per_day + ' a day)</button>'; }
        if (s.status !== 'active' && j.grace && j.grace.enabled && !j.grace.used) { h += '<button type="button" class="hs-btn hs-btn-ghost" id="hxGrace">Use ' + j.grace.minutes_free + ' free minutes</button>'; }
        h += '<button type="button" class="hs-btn" id="hxTopup2">Top up</button></div><div id="hxBundleOut"></div>';
        el.innerHTML = h;
        var out = $('hxBundleOut');
        var act = function (id, url, ok, event) { when($(id), 'click', async function () { out.innerHTML = note('Working…'); try { var r = await post(url); out.innerHTML = note(ok(r)); track('portal_session', event); setTimeout(loadBundle, 1200); } catch (x) { out.innerHTML = '<p class="hx-err">' + esc(x.message) + '</p>'; } }); };
        act('hxPause', '/isp/api/portal/ext/session/pause', function (r) { return 'Paused. ' + r.remaining_minutes + ' minutes remain; resume when you are back.'; }, 'pause');
        act('hxResume', '/isp/api/portal/ext/session/resume', function () { return 'Resumed. Open My session and press Connect this device if you were signed out.'; }, 'resume');
        act('hxGrace', '/isp/api/portal/ext/session/extend', function (r) { return 'Added ' + r.added_minutes + ' free minutes. Renew now to stay connected.'; }, 'grace');
        when($('hxTopup2'), 'click', function () { var t = document.querySelector('[data-hs-tab="topup"]'); if (t) { t.click(); } });
      } catch (x) { el.innerHTML = note(x.status === 401 ? 'Sign in from the Buy tab to see your bundle.' : x.message); }
    }
    loadBundle();

    call('/isp/api/portal/ext/usage').then(function (j) {
      var el = $('hxUsageBody'); if (!el) { return; }
      var tiles = [['Sessions', j.sessions], ['Data used', (j.data_mb || 0) + ' MB'], ['Per day', (j.avg_mb_per_day || 0) + ' MB'], ['Peak hour', j.peak_hour !== null ? String(j.peak_hour).padStart(2, '0') + ':00' : '—']];
      el.innerHTML = (j.summary ? '<p>' + esc(j.summary) + '</p>' : '') + '<div class="hx-tiles">' + tiles.map(function (t) { return '<div class="hx-tile"><span>' + esc(t[0]) + '</span><b>' + esc(t[1]) + '</b></div>'; }).join('') + '</div>';
    }).catch(function (x) { var el = $('hxUsageBody'); if (el) { el.innerHTML = note(x.status === 404 ? 'Usage insights are off on this network.' : x.message); } });

    call('/isp/api/portal/ext/wallet').then(function (j) {
      var el = $('hxWalletBody'); if (!el) { return; }
      el.innerHTML = '<div class="hx-kv"><div>Balance</div><div><b>' + esc(money(j.balance_minor, j.currency)) + '</b>' + (j.status !== 'active' ? ' (' + esc(j.status) + ')' : '') + '</div><div>Account credit</div><div>' + esc(money(j.credit_minor, j.currency)) + '</div></div>' + (j.ledger && j.ledger.length ? '<ul class="hx-list">' + j.ledger.slice(0, 6).map(function (l) { return '<li>' + esc(money(l.amount_minor, j.currency)) + ' · ' + esc(l.reason || '') + ' · ' + esc(String(l.created_at || '').slice(0, 10)) + '</li>'; }).join('') + '</ul>' : note('No wallet activity yet.'));
    }).catch(function (x) { var el = $('hxWalletBody'); if (el) { el.innerHTML = note(x.message); } });

    if (on('loyalty_enabled')) { call('/isp/api/portal/ext/loyalty').then(function (j) {
      var el = $('hxRewardsBody'); if (!el) { return; } if (!j.enabled) { el.innerHTML = note('Rewards are not active on this network yet.'); return; }
      var r = j.rules || {}; el.innerHTML = '<div class="hx-kv"><div>Points</div><div><b>' + esc(j.points) + '</b></div><div>Value</div><div>' + esc(money(r.minor_per_point || 0, 'KES')) + ' per point · earn ' + esc(r.points_per_100 || 0) + ' per KES 100 spent</div></div>'
        + (j.points >= (r.min_redemption_points || 20) ? '<div class="hx-row"><button type="button" class="hs-btn" id="hxRedeem">Redeem ' + esc(r.min_redemption_points || 20) + ' points</button></div>' : note('Collect ' + esc((r.min_redemption_points || 20) - j.points) + ' more point(s) to redeem.'))
        + (j.history && j.history.length ? '<ul class="hx-list">' + j.history.slice(0, 6).map(function (h) { return '<li>' + (h.points > 0 ? '+' : '') + esc(h.points) + ' · ' + esc(h.reason || '') + '</li>'; }).join('') + '</ul>' : '') + '<div id="hxRewardsOut"></div>';
      when($('hxRedeem'), 'click', async function () { try { var x = await post('/isp/api/portal/ext/loyalty/redeem', { points: r.min_redemption_points || 20 }); $('hxRewardsOut').innerHTML = note('Redeemed: ' + esc(money(x.minor || 0, 'KES')) + ' credit added to your wallet.'); } catch (e) { $('hxRewardsOut').innerHTML = '<p class="hx-err">' + esc(e.message) + '</p>'; } });
    }).catch(function (x) { var el = $('hxRewardsBody'); if (el) { el.innerHTML = note(x.message); } }); }

    if (on('family_plan_enabled')) { var fam = function () { call('/isp/api/portal/ext/family').then(function (j) {
      var el = $('hxFamilyBody'); if (!el) { return; } if (!j.enabled) { el.innerHTML = note('Family plan is off.'); return; }
      var opts = Array.prototype.map.call(($('packages') || {}).options || [], function (o) { return '<option value="' + esc(o.value) + '">' + esc(o.textContent) + '</option>'; }).join('');
      el.innerHTML = '<p>Share this bundle with up to ' + esc(j.max_members) + ' other numbers. They sign in with their own number on this network.</p>'
        + (j.members && j.members.length ? '<ul class="hx-list">' + j.members.map(function (m) { return '<li>' + esc(m.member_phone) + (m.label ? ' (' + esc(m.label) + ')' : '') + ' <button type="button" class="hs-btn hs-btn-ghost" data-fam-remove="' + esc(m.id) + '">Remove</button></li>'; }).join('') + '</ul>' : '')
        + (opts ? '<form id="hxFamilyForm" class="hx-form"><label class="hx-field"><span>Their mobile number</span><input name="member_phone" required minlength="7" maxlength="32" inputmode="tel"></label><label class="hx-field"><span>Label (optional)</span><input name="label" maxlength="40" placeholder="Mum"></label><button class="hs-btn" type="submit">Add number</button></form><div id="hxFamilyOut"></div>' : '');
      when($('hxFamilyForm'), 'submit', async function (e) { e.preventDefault(); var f = e.target; f.querySelector('button').disabled = true; try { await post('/isp/api/portal/ext/family', read(f)); fam(); } catch (x) { $('hxFamilyOut').innerHTML = '<p class="hx-err">' + esc(x.message) + '</p>'; f.querySelector('button').disabled = false; } });
      el.querySelectorAll('[data-fam-remove]').forEach(function (b) { b.addEventListener('click', async function () { if (!confirm('Remove this number from your family plan?')) { return; } b.disabled = true; try { await del('/isp/api/portal/ext/family/' + b.dataset.famRemove); fam(); } catch (x) { $('hxFamilyOut').innerHTML = '<p class="hx-err">' + esc(x.message) + '</p>'; } }); });
    }).catch(function (x) { var el = $('hxFamilyBody'); if (el) { el.innerHTML = note(x.message); } }); }; fam(); }

    if (on('device_management_enabled')) { var dev = function () { call('/isp/api/portal/ext/devices').then(function (j) {
      var el = $('hxDevicesBody'); if (!el) { return; } if (!j.enabled) { el.innerHTML = note('Device management is off.'); return; }
      var rows = (j.devices || []).map(function (d) { return '<li>' + esc(d.mac_masked || d.mac_address || '') + (d.label ? ' (' + esc(d.label) + ')' : '') + ' · ' + esc(d.status || (d.enabled ? 'active' : 'blocked')) + (d.current ? ' · <b>this device</b>' : '') + '</li>'; }).join('');
      el.innerHTML = '<p>Devices that have used this number. Remove one to sign it out everywhere.</p>' + (rows ? '<ul class="hx-list">' + rows + '</ul>' : note('No device recorded yet.'))
        + '<form id="hxDeviceForm" class="hx-form"><label class="hx-field"><span>Device address</span><input name="mac_address" required placeholder="AA:BB:CC:DD:EE:FF" value="' + esc(j.current_key ? fmtMac(j.current_key) : '') + '"></label><label class="hx-field"><span>Label (optional)</span><input name="label" maxlength="40" placeholder="My phone"></label><button class="hs-btn" type="submit">Trust this device</button></form><div id="hxDeviceOut"></div>';
      when($('hxDeviceForm'), 'submit', async function (e) { e.preventDefault(); var f = e.target; try { await post('/isp/api/portal/ext/devices/trust', read(f)); $('hxDeviceOut').innerHTML = note('Device trusted.'); dev(); } catch (x) { $('hxDeviceOut').innerHTML = '<p class="hx-err">' + esc(x.message) + '</p>'; } });
    }).catch(function (x) { var el = $('hxDevicesBody'); if (el) { el.innerHTML = note(x.message); } }); }; dev(); }

    if (on('scheduled_purchases_enabled')) { var sch = function () { call('/isp/api/portal/ext/schedules').then(function (j) {
      var el = $('hxScheduleBody'); if (!el) { return; } if (!j.enabled) { el.innerHTML = note('Scheduled purchases are off.'); return; }
      var opts = Array.prototype.map.call(($('packages') || {}).options || [], function (o) { return '<option value="' + esc(o.value) + '">' + esc(o.textContent) + '</option>'; }).join('');
      el.innerHTML = '<p>Buy now, start later (for example tomorrow morning). Payment is taken when the schedule is due.</p>'
        + (j.rows && j.rows.length ? '<ul class="hx-list">' + j.rows.map(function (r) { return '<li>' + esc(r.start_at) + ' · ' + esc(r.package) + ' · ' + esc(money(r.price_minor, r.currency)) + (r.due ? ' · <b>due now</b>' : '') + ' <button type="button" class="hs-btn hs-btn-ghost" data-sch-cancel="' + esc(r.id) + '">Cancel</button></li>'; }).join('') + '</ul>' : note('Nothing scheduled.'))
        + (opts ? '<form id="hxScheduleForm" class="hx-form"><label class="hx-field"><span>Package</span><select name="package_id">' + opts + '</select></label><label class="hx-field"><span>Start at</span><input name="start_at" type="text" required placeholder="YYYY-MM-DD HH:MM" inputmode="numeric"></label><button class="hs-btn" type="submit">Schedule</button></form><div id="hxScheduleOut"></div>' : '');
      when($('hxScheduleForm'), 'submit', async function (e) { e.preventDefault(); var f = e.target; var d = read(f); var m = String(d.start_at).trim().match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/); if (!m) { $('hxScheduleOut').innerHTML = '<p class="hx-err">Use the format 2026-12-05 08:00.</p>'; return; } try { await post('/isp/api/portal/ext/schedule', { package_id: Number(d.package_id), start_at: m[1] + '-' + m[2] + '-' + m[3] + ' ' + m[4] + ':' + m[5] }); sch(); } catch (x) { $('hxScheduleOut').innerHTML = '<p class="hx-err">' + esc(x.message) + '</p>'; } });
      el.querySelectorAll('[data-sch-cancel]').forEach(function (b) { b.addEventListener('click', async function () { if (!confirm('Cancel this scheduled purchase?')) { return; } try { await del('/isp/api/portal/ext/schedules/' + b.dataset.schCancel); sch(); } catch (x) { $('hxScheduleOut').innerHTML = '<p class="hx-err">' + esc(x.message) + '</p>'; } }); });
    }).catch(function (x) { var el = $('hxScheduleBody'); if (el) { el.innerHTML = note(x.message); } }); }; sch(); }

    if (on('offers_enabled')) { call('/isp/api/portal/ext/offers').then(function (j) { var el = $('hxOffersBody'); if (!el) { return; } el.innerHTML = !j.enabled || !j.offers || !j.offers.length ? note('No offers right now.') : '<ul class="hx-list">' + j.offers.map(function (o) { return '<li>' + esc(o.kind) + ' · ' + esc(o.reward_type) + ' ' + esc(o.value) + (o.expires_at ? ' · until ' + esc(String(o.expires_at).slice(0, 10)) : '') + '</li>'; }).join('') + '</ul>'; }).catch(function (x) { var el = $('hxOffersBody'); if (el) { el.innerHTML = note(x.message); } }); }
  }
  function fmtMac(m) { var d = String(m).replace(/[^0-9a-f]/gi, ''); return d.length === 12 ? d.toUpperCase().match(/.{2}/g).join(':') : m; }
  function urlB64(s) { var b = atob(String(s).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(b, function (c) { return c.charCodeAt(0); }); }

  // ------------------------------------------------------------------ boot (after load; one request before anything is touched)
  async function boot() {
    if (mounted) { return; } mounted = true;
    try { info = await call(root + 'info'); } catch (e) { return; }
    if (on('splash_enabled')) { splash(); }
    if (on('recommendations_enabled')) { call(root + 'recommendations' + (signedIn() ? '' : '')).then(renderRecommendations).catch(function () {}); }
    unitPrices(); graceNote();
    var list = $('packageList'); if (list && window.MutationObserver && on('unit_pricing_enabled')) { new MutationObserver(function () { unitPrices(); }).observe(list, { childList: true }); }
    moreTab();
    document.querySelectorAll('[data-package]').forEach(function (c) { c.addEventListener('click', function () { track('portal_package', 'select'); }); });
  }
  if (document.readyState === 'complete') { setTimeout(boot, 0); } else { window.addEventListener('load', function () { setTimeout(boot, 0); }); }
})();
