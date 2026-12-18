/* RemitOva hotspot portal — shared behaviour for every captive-portal template.
   Layouts only provide markup with the IDs below; this file owns all logic (checkout, voucher,
   session status, receipts, tickets, profile, privacy). No inline handlers: CSP nonce-free asset. */
(function () {
  'use strict';
  var slug = window.__NETBILL_PORTAL__ ? window.__NETBILL_PORTAL__.slug : '';
  var msg = document.getElementById('message');
  var tokenKey = 'client_session_token';
  if (slug) sessionStorage.setItem('client_reseller_slug', slug);
  var receiptPage = 1, ticketPage = 1, receiptRecords = [];
  function $(id) { return document.getElementById(id); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function setMsg(text, ok) { if (!msg) return; msg.textContent = text || ''; msg.className = 'hs-msg' + (ok ? ' ok' : ''); }
  function show(id, visible) { var el = $(id); if (el) el.classList.toggle('hidden', !visible); }

  async function call(url, opts) {
    opts = opts || {};
    var t = sessionStorage.getItem(tokenKey);
    var headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
    if (t) headers['Authorization'] = 'Bearer ' + t;
    Object.assign(headers, opts.headers || {});
    var r = await fetch(url, Object.assign({}, opts, { headers: headers }));
    var j = await r.json().catch(function () { return {}; });
    if (r.status === 401) { sessionStorage.removeItem(tokenKey); if (slug) location.replace('/isp/connect/' + encodeURIComponent(slug)); throw new Error('Your session has ended. Sign in or reconnect.'); }
    if (!r.ok) { var err = new Error(j.message || 'Request failed'); err.status = r.status; err.data = j; throw err; }
    return j;
  }

  function drawPager(id, result, setPage) {
    var node = $(id); if (!node) return; node.replaceChildren();
    if (!result || result.last_page <= 1) return;
    var prev = document.createElement('button'), next = document.createElement('button'), label = document.createElement('span');
    prev.type = next.type = 'button'; prev.textContent = 'Previous'; next.textContent = 'Next';
    label.textContent = ' Page ' + result.current_page + ' of ' + result.last_page + ' ';
    prev.disabled = result.current_page <= 1; next.disabled = result.current_page >= result.last_page;
    prev.onclick = function () { setPage(result.current_page - 1); }; next.onclick = function () { setPage(result.current_page + 1); };
    node.append(prev, label, next);
  }

  function fmtValidity(minutes) {
    // One decimal at most and correct plurals: "3 hrs", "1.5 hrs", "8 months" — never 3.3333333333333335 hrs.
    var m = Math.round(Number(minutes) || 0);
    if (m < 60) return m + ' min';
    /* Whole units plus the remainder in the next smaller unit ("3 hr 20 min", "1 day 12 hr") — never raw minutes or 3.3333 hrs. */
    var units = [[43200, 'month'], [1440, 'day'], [60, 'hr'], [1, 'min']];
    for (var i = 0; i < units.length; i++) {
      if (m >= units[i][0]) {
        var n = Math.floor(m / units[i][0]), rest = m - n * units[i][0];
        return n + ' ' + units[i][1] + (n === 1 ? '' : 's') + (rest && i + 1 < units.length ? ' ' + fmtValidity(rest) : '');
      }
    }
    return m + ' min';
  }
  function fmtMoney(minor, currency) { return (currency || 'KES') + ' ' + (Number(minor || 0) / 100).toLocaleString('en-KE', { maximumFractionDigits: 2 }); }
  /* The redesigned checkout button is labelled "Connect now" in the markup; the script must keep that label instead of
     rewriting it (the old "Pay … and connect" / "Pay now" wording overwrote it on every order-summary and customer refresh). */
  function ctaLabel() { return shopData && shopData.sandbox ? 'Simulate payment (sandbox)' : 'Connect now'; }

  /* ---------- Shop: packages as selectable cards + select ---------- */
  var PKG_ICONS = ['⚡', '📶', '🚀', '🌟', '🔥', '💡', '🎯', '🌐'];

  /* Payment-method logo: each method the reseller switched on is shown as its own logo tile next to its name. The
     marks are drawn here as text and inline SVG — no image downloads, the portal must work inside a walled garden. */
  var METHOD_BRANDS = [['mpesa', 'mpesa'], ['airtel', 'airtel'], ['t-kash', 'tkash'], ['tkash', 'tkash'], ['telkom', 'tkash'], ['equitel', 'equity'], ['equity', 'equity'], ['jenga', 'equity'],
    ['paystack', 'paystack'], ['paypal', 'paypal'], ['snapcash', 'snapcash'], ['visa', 'card'], ['mastercard', 'card'], ['card', 'card'], ['paybill', 'paybill'], ['till', 'paybill'],
    ['pesalink', 'bank'], ['bank', 'bank'], ['cheque', 'bank'], ['manual', 'bank'], ['kopokopo', 'kopokopo'], ['flutterwave', 'flutterwave'], ['intasend', 'intasend'], ['payhero', 'payhero'],
    ['dpo', 'dpo'], ['pesapal', 'pesapal'], ['tingg', 'tingg'], ['iotec', 'iotec'], ['ussd', 'ussd'], ['qr', 'qr'], ['cash', 'cash'], ['agent', 'cash']];
  var METHOD_MARKS = {
    mpesa: '<b>M</b><em>P</em><b>ESA</b>',
    airtel: '<svg viewBox="0 0 20 20"><path d="M10.6 2.4c4.3 0 7.4 3 7.4 7 0 4.7-4.2 8.2-9.1 8.2-1 0-2-.2-2.9-.5 3.3-.6 5.6-3.2 5.6-6.5 0-3-2-5.2-5-5.2-1 0-2 .3-2.8.8C4.9 3.8 7.6 2.4 10.6 2.4z" fill="currentColor"/></svg><b>airtel</b><span>Money</span>',
    tkash: '<b>T-</b><span>Kash</span>',
    equity: '<svg viewBox="0 0 28 12"><path d="M1 11 14 2l13 9h-5.6L14 6.3 6.6 11z" fill="#c8102e"/></svg><b>EQUITY</b>',
    paystack: '<b>paystack</b>', paypal: '<b>PayPal</b>', snapcash: '<b>SNAP</b><span>CashPay</span>', card: '<b>CARD</b>', paybill: '<b>PAYBILL</b>', bank: '<b>BANK</b>',
    kopokopo: '<b>KOPO</b><span>KOPO</span>', flutterwave: '<b>flutter</b><span>wave</span>', intasend: '<b>inta</b><span>send</span>', payhero: '<b>PayHero</b>', dpo: '<b>DPO</b>',
    pesapal: '<b>PesaPal</b>', tingg: '<b>TINGG</b>', iotec: '<b>iotec</b>', ussd: '<b>USSD</b>', qr: '<b>QR</b>', cash: '<b>CASH</b>'
  };
  function methodBrand(x) {
    var k = (String(x.code || '') + ' ' + String(x.name || '')).toLowerCase();
    for (var i = 0; i < METHOD_BRANDS.length; i++) { if (k.indexOf(METHOD_BRANDS[i][0]) >= 0) { return METHOD_BRANDS[i][1]; } }
    return '';
  }
  function methodLogo(x) {
    var brand = methodBrand(x);
    var mark = brand ? METHOD_MARKS[brand] : '<b>' + esc(String(x.name || x.code || 'PAY').replace(/[^A-Za-z0-9]/g, '').slice(0, 6).toUpperCase() || 'PAY') + '</b>';
    return '<i class="hs-mlogo' + (brand ? ' hs-mlogo-' + brand : ' hs-mlogo-other') + '" aria-hidden="true">' + mark + '</i>';
  }
  function renderPackages(packages) {
    var select = $('packages'); if (!select) return;
    // Round 4: the <select> stays in the form (hidden) as the submitted package_id and for the compare/unit-price helpers,
    // but customers choose by tapping a bundle card — nothing is pre-selected.
    var previous = select.value;
    select.innerHTML = '<option value="" disabled' + (packages.some(function (x) { return String(x.id) === previous; }) ? '' : ' selected') + '>Choose a bundle below</option>' + packages.map(function (x) { return '<option value="' + x.id + '">' + esc(x.name) + ' · ' + fmtMoney(x.price_minor, x.currency) + ' · ' + x.speed_mbps + ' Mbps · ' + fmtValidity(x.validity_minutes) + '</option>'; }).join('');
    if (packages.some(function (x) { return String(x.id) === previous; })) { select.value = previous; }
    var list = $('packageList'); if (!list) return;
    // Category filter (master feature set): chips above the list when packages carry categories; "All" shows everything.
    var cats = []; packages.forEach(function (x) { if (x.category && cats.indexOf(x.category) < 0) { cats.push(x.category); } });
    var chips = $('packageFilters'); if (!chips && cats.length > 1) { chips = document.createElement('div'); chips.id = 'packageFilters'; chips.className = 'hs-filters'; chips.setAttribute('role', 'tablist'); list.parentNode.insertBefore(chips, list); }
    if (chips) {
      if (!cats.length) { chips.remove(); } else {
        var active = sessionStorage.getItem('hs_category') || '';
        chips.innerHTML = [''].concat(cats).map(function (c) { return '<button type="button" role="tab" data-category="' + esc(c) + '" aria-selected="' + (active === c) + '">' + (c ? esc(c) : 'All') + '</button>'; }).join('');
        chips.querySelectorAll('[data-category]').forEach(function (b) { b.onclick = function () { sessionStorage.setItem('hs_category', b.dataset.category); renderPackages(packages); }; });
        packages = packages.filter(function (x) { return !active || x.category === active; });
        if (!packages.length) { packages = shopData ? shopData.packages : []; }
      }
    }
    if (document.body.classList.contains('tpl-store')) { renderStorePackages(packages, select, list); } else {
    list.innerHTML = packages.map(function (x, i) {
      return '<button type="button" class="hs-package" data-package="' + x.id + '" aria-pressed="' + (select.value === String(x.id)) + '"><span class="hs-pkg-icon" aria-hidden="true">' + PKG_ICONS[i % PKG_ICONS.length] + '</span><span class="hs-pkg-main"><b>' + esc(x.name) + '</b><small class="hs-facts">' + x.speed_mbps + ' Mbps · ' + fmtValidity(x.validity_minutes) + ' · ' + (x.data_cap_mb ? x.data_cap_mb + ' MB' : 'Unlimited') + '</small></span><span class="hs-price">' + fmtMoney(x.price_minor, x.currency) + '<small>per bundle</small></span></button>';
    }).join('');
    }
    var table = document.querySelector('#packageTable tbody');
    if (table) {
      table.innerHTML = packages.map(function (x) {
        return '<tr data-package="' + x.id + '" aria-pressed="' + (select.value === String(x.id)) + '"><td><b>' + esc(x.name) + '</b></td><td>' + x.speed_mbps + ' Mbps</td><td>' + fmtValidity(x.validity_minutes) + (x.data_cap_mb ? ' · ' + x.data_cap_mb + ' MB' : '') + '</td><td class="hs-price">' + fmtMoney(x.price_minor, x.currency) + '</td></tr>';
      }).join('');
      table.onclick = function (e) { var row = e.target.closest('[data-package]'); if (!row) return; select.value = row.dataset.package; table.querySelectorAll('[data-package]').forEach(function (r) { r.setAttribute('aria-pressed', r === row ? 'true' : 'false'); }); couponQuote = null; filterMethods(); updateOrderSummary(); };
    }
    list.onclick = function (e) {
      var card = e.target.closest('[data-package]'); if (!card) return;
      var already = card.getAttribute('aria-pressed') === 'true';
      select.value = card.dataset.package;
      list.querySelectorAll('[data-package]').forEach(function (c) { c.setAttribute('aria-pressed', c === card ? 'true' : 'false'); });
      // A tapped bundle re-filters the payment methods and refreshes the order summary exactly like the old drop-down did.
      couponQuote = null; filterMethods(); updateOrderSummary();
      if (already) { var shop = $('shop'); if (shop && shop.scrollIntoView) { shop.scrollIntoView({ behavior: 'smooth', block: 'start' }); } }
      var form = $('checkoutForm'); if (form && card.dataset.submit === '1') form.requestSubmit();
    };
  }

  /* Store layout (13.05): price-first cards, category tabs, badge + promo note, network tag. */
  function renderStorePackages(packages, select, list) {
    var portal = window.__NETBILL_PORTAL__ || {};
    var tag = String(portal.business_name || '').toUpperCase().slice(0, 24);
    var cats = [];
    packages.forEach(function (x) { var c = (x.category || '').trim(); if (c && cats.indexOf(c) < 0) { cats.push(c); } });
    var tabs = $('storeTabs');
    if (tabs) {
      tabs.hidden = cats.length < 2;
      tabs.innerHTML = [''].concat(cats).map(function (c, i) { return '<button type="button" role="tab" class="hs-store-tab' + (i === 0 ? ' active' : '') + '" aria-selected="' + (i === 0) + '" data-cat="' + esc(c) + '">' + (c ? esc(c) : 'All bundles') + '</button>'; }).join('');
      tabs.onclick = function (e) { var b = e.target.closest('[data-cat]'); if (!b) { return; } tabs.querySelectorAll('[data-cat]').forEach(function (t) { var on = t === b; t.classList.toggle('active', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); }); var cat = b.dataset.cat; list.querySelectorAll('[data-package]').forEach(function (card) { card.hidden = !!cat && card.dataset.category !== cat; }); var safeCat = String(cat).replace(/(["\\])/g, '\\$1'); if (cat && !list.querySelector('[data-package][data-category="' + safeCat + '"][aria-pressed="true"]')) { var firstCard = list.querySelector('[data-package][data-category="' + safeCat + '"]'); if (firstCard) { select.value = firstCard.dataset.package; list.querySelectorAll('[data-package]').forEach(function (c) { c.setAttribute('aria-pressed', c === firstCard ? 'true' : 'false'); }); couponQuote = null; filterMethods(); updateOrderSummary(); } } };
    }
    list.className = 'hs-packages hs-store-grid';
    list.innerHTML = packages.map(function (x, i) {
      var cat = (x.category || '').trim();
      var desc = x.speed_mbps + ' Mbps · ' + fmtValidity(x.validity_minutes) + (x.data_cap_mb ? ' · ' + x.data_cap_mb + ' MB' : ' · Unlimited');
      return '<button type="button" class="hs-package hs-store-card' + (x.badge ? ' has-badge' : '') + '" data-package="' + x.id + '" data-category="' + esc(cat) + '" aria-pressed="' + (select.value === String(x.id)) + '"' + '>' +
        (x.badge ? '<span class="hs-store-badge">' + esc(x.badge) + '</span>' : '') +
        '<span class="hs-pkg-icon" aria-hidden="true">' + PKG_ICONS[i % PKG_ICONS.length] + '</span>' +
        '<span class="hs-pkg-main"><b class="hs-store-name">' + esc(x.name) + '</b><small class="hs-store-desc hs-facts">' + esc(desc) + '</small>' + (x.promo_note ? '<small class="hs-store-note">🎁 ' + esc(x.promo_note) + '</small>' : '') + '</span>' +
        '<span class="hs-price">' + fmtMoney(x.price_minor, x.currency) + '<small>per bundle</small></span>' +
        (tag ? '<span class="hs-store-tag">' + esc(tag) + '</span>' : '') + '</button>';
    }).join('');
  }

  async function loadShop() {
    try {
      var j = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/packages');
      shopData = j;
      var name = $('shopName'); if (name) name.textContent = (j.reseller || '') + ' · choose a package and pay securely.';
      renderPackages(j.packages || []);
      renderManualPayment(j.manual_payment);
      filterMethods();
      var supported = j.payment_methods || [];
      if (!supported.length && name) name.textContent += ' Online checkout is not available; use a voucher or contact the reseller.';
      var cw = $('couponWrap'); if (cw) cw.hidden = !j.coupons_enabled;
      if (j.sandbox && name) name.textContent += ' Sandbox mode: payments are simulated and no money moves.';
      updateOrderSummary(); loadTopup();
    } catch (e) { var name = $('shopName'); if (name) name.textContent = 'Unable to load this network’s packages.'; }
  }

  /* ---------- Router auto-login (MikroTik hotspot, HTTP-PAP) ----------
     Once a session is active, POST /api/portal/router-login returns the hotspot username/password derived for
     it and the router login URL (query ?login= from the router's login page wins over the API value); the hidden
     form below then performs the real hotspot login as a top-level POST so the router binds this device. */
  var autoLoginToken = null, routerRefusedLogin = false;
  function queryParam(name) { try { return new URLSearchParams(location.search).get(name) || ''; } catch (e) { return ''; } }
  function routerLoginUrl(fromApi) {
    var candidate = queryParam('login') || sessionStorage.getItem('router_login_url') || fromApi || '';
    return /^https?:\/\//i.test(candidate) ? candidate : '';
  }
  function ensureConnectButton() {
    var active = $('active'); if (!active || $('connectRouter')) return;
    var reference = document.querySelector('#active button, #checkoutForm button, #redeemForm button');
    var info = $('sessionInfo');
    var btn = document.createElement('button'); btn.type = 'button'; btn.id = 'connectRouter'; btn.className = reference ? reference.className : '';
    btn.textContent = 'Connect this device to the Wi-Fi'; btn.onclick = function () { connectRouter(true); };
    if (info && info.parentNode) info.parentNode.insertBefore(btn, info.nextSibling); else active.appendChild(btn);
  }
  async function connectRouter(manual) {
    var t = sessionStorage.getItem(tokenKey); if (!t) return;
    // Automatic only when the router itself redirected here (its login URL is known); otherwise a wrong network would get a dead navigation.
    if (!manual && (autoLoginToken === t || routerRefusedLogin || !routerLoginUrl(''))) return;
    autoLoginToken = t;
    if (manual) setMsg('Contacting the router…', true);
    try {
      var r = await fetch('/isp/api/portal/router-login', { method: 'POST', headers: { 'Authorization': 'Bearer ' + t, 'Accept': 'application/json' } });
      var j = await r.json().catch(function () { return {}; });
      if (!r.ok) { if (manual) setMsg(j.message || 'Automatic login is unavailable on this network.'); return; }
      var login = routerLoginUrl(j.login_url);
      if (!login) { if (manual) setMsg('Internet access is active. Open any website to continue.', true); return; }
      sessionStorage.setItem('router_login_url', login);
      var form = document.createElement('form'); form.method = 'post'; form.action = login; form.hidden = true;
      [['username', j.username], ['password', j.password]].forEach(function (pair) { var input = document.createElement('input'); input.type = 'hidden'; input.name = pair[0]; input.value = pair[1]; form.appendChild(input); });
      var dst = queryParam('dst'); if (/^https?:\/\//i.test(dst)) { var d = document.createElement('input'); d.type = 'hidden'; d.name = 'dst'; d.value = dst; form.appendChild(d); }
      document.body.appendChild(form); form.submit();
    } catch (x) { if (manual) setMsg(x.message); }
  }

  /* ---------- Active session ---------- */
  async function refreshActive() {
    var t = sessionStorage.getItem(tokenKey); if (!t) return;
    try {
      var o = await call('/isp/api/portal/session');
      show('shop', false); show('redeem', false); show('active', true);
      $('sessionStatus').textContent = o.session.status === 'active' ? 'Internet access is active' : (o.session.status === 'pending' ? 'Awaiting payment confirmation from the provider' : 'Payment/session ' + o.session.status);
      $('sessionInfo').textContent = (o.client.name || o.client.phone) + ' · expires ' + (o.session.paid_until || '—') + ' · ' + Math.round((Number(o.session.bytes_in) + Number(o.session.bytes_out)) / 1048576) + ' MB used';
      ensureConnectButton(); if (o.session.status === 'active') connectRouter(false);
      if (['expired', 'ended', 'revoked', 'suspended'].indexOf(o.session.status) >= 0) { show('active', false); show('redeem', false); show('shop', true); setMsg('Your package has ended. Choose a package to get back online.', true); }
      var pf = $('profileForm'); if (pf) { pf.elements.namedItem('name').value = o.client.name || ''; pf.elements.namedItem('email').value = o.client.email || ''; }
      var receiptParams = new URLSearchParams(Array.from(new FormData($('receiptFilter')).entries()).filter(function (p) { return p[1]; }));
      receiptParams.set('page', receiptPage);
      var r = await call('/isp/api/portal/receipts?' + receiptParams);
      receiptRecords = r.data;
      $('receipts').innerHTML = r.data.map(function (x, i) { return '<div class="hs-receipt"><span>' + esc(x.reference) + ' · ' + esc(x.currency) + ' ' + (Number(x.amount_minor) / 100).toFixed(2) + ' · ' + esc(x.created_at) + '</span><button type="button" data-print-receipt="' + i + '">Print / save PDF</button></div>'; }).join('') || 'No receipts yet.';
      drawPager('receiptPager', r, function (p) { receiptPage = p; show(); });
      await loadTickets();
      if (sessionStorage.getItem('hs_autologin') === 'on') connectRouter(false);
      await loadLiveSession();
    } catch (e) { setMsg(e.message); }
  }

  async function loadTickets() {
    try {
      var params = new URLSearchParams(Array.from(new FormData($('ticketFilter')).entries()).filter(function (p) { return p[1]; }));
      params.set('page', ticketPage);
      var j = await call('/isp/api/portal/tickets?' + params);
      $('tickets').innerHTML = j.data.map(function (x) { return '<div class="hs-receipt" style="flex-direction:column;align-items:flex-start;gap:4px"><b>' + esc(x.reference) + ' · ' + esc(x.subject) + ' · ' + esc(x.status) + '</b><span>' + esc(x.response || 'Waiting for a reply.') + '</span><small>' + esc(x.responded_at || x.created_at || '') + '</small></div>'; }).join('') || '<p class="hs-note">No support tickets yet.</p>';
      drawPager('ticketPager', j, function (p) { ticketPage = p; loadTickets(); });
    } catch (e) { $('tickets').textContent = e.message; }
  }

  /* ---------- Checkout ---------- */
  var shopData = null, couponQuote = null, stkTimer = null, pollTimer = null;
  function attribution() {
    var ref = queryParam('ref') || sessionStorage.getItem('hs_ref') || '';
    if (queryParam('ref')) sessionStorage.setItem('hs_ref', queryParam('ref'));
    return Object.assign({ ref: ref || null, ab_visitor: sessionStorage.getItem('hs_ab_visitor') || null, device: (navigator.userAgent || '').slice(0, 120), language: document.documentElement.lang || 'en' }, deviceIdentity());
  }
  /* Device identity (round 4): the router's own MAC from the login link plus a random id kept in this browser — used
     only to make free trials single-use per device and to bind sessions; never shown, never sold. */
  function deviceId() {
    try { var id = localStorage.getItem('netbill_device_id'); if (id && /^[A-Za-z0-9._:-]{8,80}$/.test(id)) { return id; } id = 'dev-' + (crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12)); localStorage.setItem('netbill_device_id', id); return id; } catch (e) { return ''; }
  }
  function deviceIdentity() {
    var mac = ''; try { mac = sessionStorage.getItem('router_client_mac') || ''; } catch (e) { mac = ''; }
    return { mac_address: /^[0-9a-f:]{17}$/i.test(mac) ? mac : '', device_id: deviceId() };
  }
  function currentPackage() {
    var sel = $('packages'); if (!sel || !shopData) return null;
    return (shopData.packages || []).filter(function (x) { return String(x.id) === sel.value; })[0] || null;
  }
  function updateOrderSummary() {
    var box = $('orderSummary'); if (!box) return;
    var pkg = currentPackage(); if (!pkg) { box.hidden = true; return; }
    var list = Number(pkg.price_minor || 0), discount = couponQuote && couponQuote.valid ? Number(couponQuote.discount_minor || 0) : 0, tax = couponQuote && couponQuote.valid ? Number(couponQuote.tax_minor || 0) : 0;
    var total = couponQuote && couponQuote.valid ? Number(couponQuote.total_minor || 0) : list;
    box.hidden = false;
    box.innerHTML = '<div>Package: <b>' + esc(pkg.name) + '</b> · ' + esc(String(pkg.speed_mbps)) + ' Mbps' + (pkg.speed_up_mbps ? '↓ / ' + esc(String(pkg.speed_up_mbps)) + '↑ Mbps' : '') + ' · ' + esc(fmtValidity(pkg.validity_minutes)) + (pkg.data_cap_mb ? ' · ' + esc(String(pkg.data_cap_mb)) + ' MB' : '') + (pkg.device_limit && Number(pkg.device_limit) > 1 ? ' · ' + esc(String(pkg.device_limit)) + ' devices' : '') + '</div>'
      + (discount ? '<div>Coupon <b>' + esc(couponQuote.coupon || $('couponCode').value) + '</b>: −' + esc(fmtMoney(discount, pkg.currency)) + '</div>' : '')
      + (tax ? '<div>Tax: ' + esc(fmtMoney(tax, pkg.currency)) + '</div>' : '')
      + '<div class="total"><span>Total to pay</span><span>' + esc(fmtMoney(total, pkg.currency)) + '</span></div>';
    var btn = $('payButton'); if (btn) btn.textContent = ctaLabel();
  }
  /* Round 4: payment methods are a row of logo + name tiles (a radio group), never a drop-down; every method the
     reseller enabled for this bundle is listed and is selected by tapping it. The first one is selected only when
     nothing was chosen yet. Tapping never rebuilds the row (that used to throw away the tile mid-click); it only
     marks the chosen tile and refreshes the fee note and the mobile-money rail. */
  var methodShown = '';
  function currentMethod() { var box = $('methods'); if (!box) { return ''; } var r = box.querySelector('input[name="method"]:checked'); return r ? r.value : ''; }
  /* Mobile-money rails a method can collect on; every other method is M-Pesa only and shows no rail choice. */
  var METHOD_RAILS = { snapcashpay: ['mpesa', 'airtel'], paystack: ['mpesa', 'airtel'] };
  var RAIL_NAMES = { mpesa: 'M-Pesa', airtel: 'Airtel Money', telkom: 'Telkom Money' };
  function renderRails(code, wrapId, inputId) {
    var wrap = $(wrapId || 'channelWrap'); if (!wrap) return;
    var set = wrap.querySelector('.hs-rail-set'), input = $(inputId || 'channelInput');
    // The API reports which networks this reseller's SnapCashPay checkout can collect on; never offer the others.
    var known = code === 'snapcashpay' && shopData && shopData.channels ? shopData.channels : null;
    var offered = (METHOD_RAILS[code] || []).filter(function (r) { return !known || known[r] === true; });
    if (!offered.length) { wrap.hidden = true; if (input) { input.value = 'mpesa'; } return; }
    if (input && offered.indexOf(input.value) < 0) { input.value = offered[0]; }
    var current = input ? input.value : offered[0];
    if (set) {
      var key = code + ':' + offered.join(',');
      if (set.dataset.rails !== key) {
        set.dataset.rails = key;
        set.innerHTML = offered.map(function (r) { return '<button type="button" class="hs-rail" role="radio" aria-checked="false" data-rail="' + r + '">' + RAIL_NAMES[r] + '</button>'; }).join('');
      }
      set.querySelectorAll('[data-rail]').forEach(function (b) { var on = b.dataset.rail === current; b.classList.toggle('on', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); });
    }
    wrap.hidden = false;
  }
  function syncMethodState() {
    var methods = $('methods'); if (!methods) return;
    var code = currentMethod();
    methods.querySelectorAll('.hs-method').forEach(function (chip) { var input = chip.querySelector('input[name="method"]'); chip.classList.toggle('on', !!input && input.checked); });
    var m = ((shopData && shopData.payment_methods) || []).filter(function (x) { return x.code === code; })[0];
    var customerPays = !!m && (m.fee_routing === 'client_pays' || m.fee_routing === 'customer');
    var note = $('methodNote'); if (note) { note.hidden = !customerPays; if (customerPays) { note.textContent = 'Transaction fees for this method are added to your total.'; } }
    renderRails(code);
    methodShown = code;
  }
  /* A real change of method starts a fresh purchase: new Idempotency-Key, no stale countdown. */
  function chooseMethod(code) {
    if (!code) return;
    if (code !== methodShown) { sessionStorage.removeItem('purchase_idem'); stopStk(); setMsg(''); }
    syncMethodState();
  }
  /* One method tile: logo over name, the radio is the submitted value. Shared by the buy form and the top-up form. */
  function methodTile(x, on) {
    return '<label class="hs-method' + (on ? ' on' : '') + '" data-code="' + esc(String(x.code || '').toLowerCase()) + '"><input type="radio" name="method" value="' + esc(x.code) + '"' + (on ? ' checked' : '') + '>' + methodLogo(x) + '<span class="hs-method-name">' + esc(x.name) + '</span></label>';
  }
  function markMethodTiles(box) {
    box.querySelectorAll('.hs-method').forEach(function (chip) { var input = chip.querySelector('input[name="method"]'); chip.classList.toggle('on', !!input && input.checked); });
  }
  /* A tap on a method tile selects it. The click is handled here as well as by the radio's own change event, so the
     choice sticks even in a captive-portal browser that mishandles a label's forwarded click. Tapping never rebuilds
     the row (that used to throw away the tile mid-click); it only marks the chosen tile. */
  function bindMethodTiles(box, onChoose) {
    if (!box || box.getAttribute('data-bound') === '1') { return; }
    box.setAttribute('data-bound', '1');
    box.addEventListener('click', function (e) {
      var chip = e.target && e.target.closest ? e.target.closest('.hs-method') : null; if (!chip || !box.contains(chip)) { return; }
      var input = chip.querySelector('input[name="method"]'); if (!input) { return; }
      if (!input.checked) { input.checked = true; }
      markMethodTiles(box); if (onChoose) { onChoose(input.value); }
    });
    // Keyboard (arrow keys) and assistive technology change the radio directly.
    box.addEventListener('change', function (e) { if (!e.target || e.target.name !== 'method') { return; } markMethodTiles(box); if (onChoose) { onChoose(e.target.value); } });
  }
  function filterMethods() {
    var methods = $('methods'); if (!methods || !shopData) return;
    var pkg = currentPackage(); var allowed = pkg && pkg.payment_methods && pkg.payment_methods.length ? pkg.payment_methods : null;
    var all = shopData.payment_methods || [];
    var chosen = currentMethod(), options = all.filter(function (x) { return !allowed || allowed.indexOf(x.code) >= 0; });
    if (chosen && !options.some(function (x) { return x.code === chosen; })) { chosen = ''; }
    methods.setAttribute('role', 'radiogroup'); methods.setAttribute('aria-label', 'Payment method');
    methods.className = (methods.className.replace(/\bhs-methods\b/g, '').trim() + ' hs-methods').trim();
    methods.innerHTML = options.length ? options.map(function (x, i) { return methodTile(x, chosen ? x.code === chosen : i === 0); }).join('')
      : '<p class="hs-note">No online payment method is available for this bundle — use a voucher or contact the provider.</p>';
    syncMethodState();
  }
  async function applyCoupon() {
    var input = $('couponCode'), pkg = currentPackage(); if (!input || !pkg) return;
    if (!input.value.trim()) { couponQuote = null; updateOrderSummary(); return; }
    try {
      couponQuote = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/coupon', { method: 'POST', body: JSON.stringify({ code: input.value.trim(), package_id: Number(pkg.id) }) });
      setMsg(couponQuote.valid ? 'Coupon applied: you pay ' + fmtMoney(couponQuote.total_minor, pkg.currency) + '.' : 'This coupon is not valid for the selected package.', couponQuote.valid);
    } catch (x) { couponQuote = null; setMsg(x.message); }
    updateOrderSummary();
  }
  function startStkCountdown(j) {
    var box = $('stkStatus'), text = $('stkText'); if (!box || !text) return;
    var seconds = Math.max(30, Number(j.expires_in) || 60); box.hidden = false;   // the provider's own window (Paystack: 180 s)
    text.textContent = 'Check your phone for the payment prompt' + (j.reference ? ' (reference ' + j.reference + ')' : '') + '. It expires in ' + seconds + ' s.';
    clearInterval(stkTimer);
    stkTimer = setInterval(function () { seconds -= 1; if (seconds <= 0) { clearInterval(stkTimer); text.textContent = 'The prompt expired. Press Resend the prompt to receive a new one, or choose another payment method.'; return; } text.textContent = 'Check your phone for the payment prompt' + (j.reference ? ' (reference ' + j.reference + ')' : '') + '. It expires in ' + seconds + ' s.'; }, 1000);
  }
  function stopStk() { clearInterval(stkTimer); clearInterval(pollTimer); var box = $('stkStatus'); if (box) box.hidden = true; }
  function bindCheckout() {
    var form = $('checkoutForm'); if (!form) return;
    var sel = $('packages'); if (sel) { sel.onchange = function () { couponQuote = null; filterMethods(); updateOrderSummary(); }; }
    bindMethodTiles($('methods'), chooseMethod);
    var rails = $('channelWrap');
    if (rails) rails.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('[data-rail]') : null; if (!b) { return; }
      var input = $('channelInput'); if (input) { input.value = b.dataset.rail; }
      sessionStorage.removeItem('purchase_idem'); stopStk(); setMsg(''); renderRails(currentMethod());
    });
    var apply = $('couponApply'); if (apply) apply.onclick = applyCoupon;
    var coupon = $('couponCode'); if (coupon) coupon.onblur = applyCoupon;
    var resend = $('stkResend'); if (resend) resend.onclick = function () { sessionStorage.removeItem('purchase_idem'); stopStk(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); };
    var cancel = $('stkCancel'); if (cancel) cancel.onclick = stopStk;
    var savedCoupon = sessionStorage.getItem('hs_coupon'); if (savedCoupon && coupon) { coupon.value = savedCoupon; }
    /* ---------- Returning / new customer: a known number skips sign-up; a new customer verifies once, then pays ---------- */
    var customer = { phone: '', returning: false, otpRequired: false, verified: false, token: '' }, pendingPurchase = null, lookupSeq = 0;
    function normalisePhone(v) { var p = String(v || '').replace(/\D+/g, ''); if (p.charAt(0) === '0') p = '254' + p.slice(1); return /^254\d{9}$/.test(p) ? p : ''; }
    function applyCustomerMode() {
      var sign = $('signupFields'), intro = $('signupIntro'), back = $('returningNote'), name = $('name'), agree = $('termsAgree'), btn = $('payButton');
      if (sign) sign.hidden = customer.returning; if (intro) intro.hidden = customer.returning; if (back) back.hidden = !customer.returning;
      if (name) name.required = !customer.returning && customer.otpRequired;
      if (agree) agree.required = !customer.returning;
      if (btn) btn.textContent = ctaLabel();
    }
    async function lookupCustomer(phone) {
      var seq = ++lookupSeq;
      try {
        var j = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/customer/lookup', { method: 'POST', body: JSON.stringify({ phone: phone }) });
        if (seq !== lookupSeq) return;
        customer.returning = !!j.returning; customer.otpRequired = !!j.otp_required; applyCustomerMode();
      } catch (x) { /* lookup is advisory: the server enforces the gate at checkout */ }
    }
    function otpMsg(t, ok) { var el = $('otpText'); if (el) { el.textContent = t || ''; el.classList.toggle('ok', !!ok); } }
    function showOtp(j) {
      var wrap = $('otpWrap'); if (!wrap) return;
      wrap.hidden = false; otpMsg((j && j.message) || ('We sent a 6-digit code to ' + customer.phone + '.'));
      var code = $('otpCode'); if (code) { code.value = ''; code.focus(); }
      wrap.scrollIntoView ? wrap.scrollIntoView({ block: 'nearest' }) : null;
    }
    async function sendOtp() {
      otpMsg('Sending the code…');
      try { var j = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/customer/otp', { method: 'POST', body: JSON.stringify({ phone: customer.phone }) }); showOtp(j); }
      catch (x) { otpMsg(x.message || 'We could not send the code. Try again in a minute.'); }
    }
    async function verifyOtp() {
      var code = ($('otpCode').value || '').trim(); if (!/^\d{6}$/.test(code)) { otpMsg('Enter the 6-digit code from the SMS.'); return; }
      otpMsg('Checking…');
      try {
        var j = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/customer/verify', { method: 'POST', body: JSON.stringify({ phone: customer.phone, code: code }) });
        customer.verified = true; customer.token = j.token || ''; $('otpWrap').hidden = true; setMsg('Number verified. Continuing to payment…', true);
        var d = pendingPurchase; pendingPurchase = null; if (d) { d.signup_token = customer.token; await checkoutWith(d); }
      } catch (x) { otpMsg(x.message || 'That code did not work.'); }
    }
    var otpVerify = $('otpVerify'); if (otpVerify) otpVerify.onclick = verifyOtp;
    var otpCode = $('otpCode'); if (otpCode) otpCode.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); verifyOtp(); } });
    var otpResend = $('otpResend'); if (otpResend) otpResend.onclick = sendOtp;
    var otpCancel = $('otpCancel'); if (otpCancel) otpCancel.onclick = function () { $('otpWrap').hidden = true; pendingPurchase = null; customer.verified = false; customer.token = ''; customer.phone = ''; if ($('phone')) { $('phone').focus(); } };
    var phoneInput = $('phone');
    if (phoneInput) {
      try { var remembered = localStorage.getItem('hs_customer_phone'); if (remembered && !phoneInput.value) { phoneInput.value = remembered; var p0 = normalisePhone(remembered); if (p0) { customer.phone = p0; lookupCustomer(p0); } } } catch (e1) { /* storage may be blocked */ }
      phoneInput.addEventListener('blur', function () { var p = normalisePhone(phoneInput.value); if (p && p !== customer.phone) { customer.phone = p; customer.verified = false; customer.token = ''; lookupCustomer(p); } });
      phoneInput.addEventListener('input', function () { if (normalisePhone(phoneInput.value) !== customer.phone) { customer.phone = ''; customer.returning = false; customer.verified = false; customer.token = ''; applyCustomerMode(); } });
    }
    applyCustomerMode();
    async function checkoutWith(d) {
      try {
        var fingerprint = JSON.stringify(d);
        var saved = JSON.parse(sessionStorage.getItem('purchase_idem') || 'null');
        var key = saved && saved.fingerprint === fingerprint ? saved.key : (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(36).slice(2));
        sessionStorage.setItem('purchase_idem', JSON.stringify({ fingerprint: fingerprint, key: key }));
        var btn = $('payButton'); if (btn) { btn.disabled = true; }
        var j = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/checkout', { method: 'POST', headers: { 'Idempotency-Key': key }, body: JSON.stringify(d) });
        if (j.session_token) sessionStorage.setItem(tokenKey, j.session_token);
        show();
        if (j.sandbox) { stopStk(); setMsg(j.message || 'Sandbox checkout recorded.', true); refreshActive(); return; }
        if (j.status === 'active') { stopStk(); sessionStorage.removeItem('purchase_idem'); setMsg('Payment confirmed. You are online.', true); refreshActive(); return; }
        if (j.status === 'failed') { stopStk(); sessionStorage.removeItem('purchase_idem'); setMsg(j.message || 'No payment prompt was sent and nothing has been charged. Try again or choose another payment method.'); return; }
        setMsg(j.status === 'awaiting_payment' ? awaitingMessage(j) : (j.message || 'Payment requested. Approve the mobile-money prompt; access remains blocked until the verified callback.'), true);
        if (j.status !== 'awaiting_payment') startStkCountdown(j);
        clearInterval(pollTimer); var polls = 0;
        pollTimer = setInterval(async function () { try { var st = await call('/isp/api/portal/session'); if (st.session.status === 'active' || st.session.status === 'revoked') { clearInterval(pollTimer); stopStk(); sessionStorage.removeItem('purchase_idem'); refreshActive(); } else if (++polls >= 72) { clearInterval(pollTimer); } } catch (err) { clearInterval(pollTimer); } }, 5000);
      } catch (x) {
        if (x && x.data && x.data.main_login_required) { location.assign(x.data.redirect_url || '/portal/isp'); return; }
        if (x && x.data && x.data.verification_required) { customer.otpRequired = true; customer.verified = false; customer.phone = x.data.phone || normalisePhone(d.phone); applyCustomerMode(); pendingPurchase = d; showOtp(x.data); return; }
        setMsg(x.message); sessionStorage.removeItem('purchase_idem');
      }
      finally { if (btn) btn.disabled = false; }
    }
    form.onsubmit = async function (e) {
      e.preventDefault(); setMsg('');
      var agree = $('termsAgree'); if (agree && agree.required && !agree.checked) { setMsg('Please accept the terms to continue.'); agree.focus(); return; }
      try {
        var d = Object.fromEntries(new FormData(form));
        if (!d.package_id) { setMsg('Choose a package first.'); return; }
        if (d.coupon_code) { sessionStorage.setItem('hs_coupon', d.coupon_code); } else { sessionStorage.removeItem('hs_coupon'); }
        Object.assign(d, attribution());
        var opt = $('marketingOptIn'); d.marketing_opt_in = !!(opt && opt.checked);
        if (!normalisePhone(d.phone)) { setMsg('Enter your mobile number, e.g. 0712 345 678.'); if (phoneInput) { phoneInput.focus(); } return; }
        try { localStorage.setItem('hs_customer_phone', d.phone); } catch (e2) { /* storage may be blocked */ }
        if (customer.returning) { delete d.name; delete d.email; delete d.marketing_opt_in; return checkoutWith(d); }
        if (customer.otpRequired) {
          if (!customer.verified) { customer.phone = normalisePhone(d.phone); pendingPurchase = d; await sendOtp(); return; }
          d.signup_token = customer.token;
        }
        return checkoutWith(d);
      } catch (x) { setMsg(x.message); }
    };
  }

  /* ---------- Manual Paybill / Till (7.09) ---------- */
  function paybillTarget(i) { return i && i.paybill ? 'Pay Bill ' + i.paybill : (i && i.till ? 'Buy Goods / Till ' + i.till : ''); }
  function awaitingMessage(j) {
    var i = j.instructions || {};
    var target = paybillTarget(i) || 'the Paybill/Till number shown by the provider';
    return 'Send ' + (i.currency || 'KES') + ' ' + (Number(i.amount_minor || 0) / 100).toFixed(2) + ' via Lipa na M-Pesa → ' + target + ', account number ' + (i.account_number || 'your phone number') + ' (reference ' + (j.reference || '—') + '). Access starts once the provider confirms your payment.';
  }
  function renderManualPayment(manual) {
    if (!manual) return;
    var shop = $('shop'); if (!shop) return;
    var box = $('paybillInstructions');
    if (!box) { box = document.createElement('div'); box.id = 'paybillInstructions'; box.className = 'hs-receipt'; box.style.flexDirection = 'column'; box.style.alignItems = 'flex-start'; shop.appendChild(box); }
    var target = paybillTarget(manual);
    box.textContent = (target ? 'Pay manually with Lipa na M-Pesa → ' + target + ', account number your phone number, amount the package price. Choose the package here first so the provider can match your payment. ' : '') + (manual.instructions || '') + ' Access activates once the provider confirms the payment.';
  }

  /* ---------- Voucher ---------- */
  function bindVoucher() {
    var link = $('showVoucher'); if (link) link.onclick = function (e) { e.preventDefault(); show('shop', false); show('redeem', true); var tab = $('tabVoucher'); if (tab) selectTab('voucher'); };
    var back = $('showShop'); if (back) back.onclick = function (e) { e.preventDefault(); show('redeem', false); show('shop', true); var tab = $('tabBuy'); if (tab) selectTab('buy'); };
    var form = $('redeemForm'); if (!form) return;
    form.onsubmit = async function (e) {
      e.preventDefault(); setMsg('');
      try {
        var j = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/redeem-voucher', { method: 'POST', body: JSON.stringify(Object.assign(Object.fromEntries(new FormData(form)), deviceIdentity())) });
        sessionStorage.setItem(tokenKey, j.session_token); refreshActive();
      } catch (x) { setMsg(x.message); }
    };
  }

  function selectTab(which) {
    document.querySelectorAll('[data-hs-tab]').forEach(function (b) { var on = b.dataset.hsTab === which; b.setAttribute('aria-selected', String(on)); });
    show('shop', which === 'buy'); show('redeem', which === 'voucher');
    document.querySelectorAll('[data-hs-panel]').forEach(function (p) { p.hidden = p.dataset.hsPanel !== which; });
    if (which === 'session') loadLiveSession();
    else if (which === 'receipts') loadReceiptsPanel();
    else if (which === 'speed') loadSpeedHistory();
    else if (which === 'rewards') loadReferral();
    else if (which === 'alerts') loadNotices();
    else if (which === 'topup') loadTopup();
  }
  var TAB_LABELS = { buy: 'Buy a package', voucher: 'I have a voucher', guest: 'Guest pass', topup: 'Top-up', session: 'My session', receipts: 'Receipts', speed: 'Speed test', support: 'Support', rewards: 'Rewards', alerts: 'Notices' };
  function bindTabs() {
    // Layouts without the tabs partial (store template) still get the full tab bar above the extra panels.
    if (!document.querySelector('[data-hs-tab]') && $('hsExtras')) {
      var bar = document.createElement('div'); bar.className = 'hs-tabs'; bar.setAttribute('role', 'tablist'); bar.id = 'hsTabBar';
      bar.innerHTML = Object.keys(TAB_LABELS).map(function (k) { return '<button type="button" role="tab" data-hs-tab="' + k + '" aria-selected="' + (k === 'buy') + '">' + TAB_LABELS[k] + '</button>'; }).join('');
      $('hsExtras').insertBefore(bar, $('hsExtras').firstChild);
    }
    document.querySelectorAll('[data-hs-tab]').forEach(function (b) { b.onclick = function () { selectTab(b.dataset.hsTab); }; });
  }

  /* ---------- Receipts / tickets / profile / privacy ---------- */
  function bindAccount() {
    var ex = $('receiptExport'); if (ex) ex.onclick = async function () {
      try {
        var params = new URLSearchParams(Array.from(new FormData($('receiptFilter')).entries()).filter(function (p) { return p[1]; }));
        var r = await fetch('/isp/api/portal/receipts/export.csv?' + params, { headers: { Authorization: 'Bearer ' + sessionStorage.getItem(tokenKey) } });
        if (!r.ok) throw new Error('Receipt export failed');
        download(await r.blob(), 'netbill-receipts.csv');
      } catch (x) { setMsg(x.message); }
    };
    var ed = $('exportData'); if (ed) ed.onclick = async function (e) {
      e.preventDefault();
      try { var r = await fetch('/isp/api/portal/data-export', { headers: { Authorization: 'Bearer ' + sessionStorage.getItem(tokenKey), Accept: 'application/json' } }); if (!r.ok) throw new Error('Unable to export your data'); download(await r.blob(), 'netbill-personal-data.json'); setMsg('Your data export has been downloaded.', true); }
      catch (x) { setMsg(x.message); }
    };
    var er = $('eraseData'); if (er) er.onclick = async function (e) {
      e.preventDefault();
      if (!confirm('Permanently erase your personal identifiers? Financial transaction history may be retained where legally required.')) return;
      var confirmText = prompt('Type DELETE to confirm this irreversible action:'); if (confirmText !== 'DELETE') return;
      try { await call('/isp/api/portal/account', { method: 'DELETE', body: JSON.stringify({ confirm: confirmText }) }); sessionStorage.removeItem(tokenKey); show('active', false); show('shop', true); setMsg('Your personal data has been erased.', true); }
      catch (x) { setMsg(x.message); }
    };
    var tf = $('ticketForm'); if (tf) tf.onsubmit = async function (e) {
      e.preventDefault();
      try { var j = await call('/isp/api/portal/tickets', { method: 'POST', body: JSON.stringify(Object.fromEntries(new FormData(tf))) }); setMsg('Ticket ' + j.reference + ' has been created.', true); tf.reset(); await loadTickets(); }
      catch (x) { setMsg(x.message); }
    };
    var pf = $('profileForm'); if (pf) pf.onsubmit = async function (e) {
      e.preventDefault();
      try { var data = Object.fromEntries(new FormData(pf)); await call('/isp/api/portal/profile', { method: 'PATCH', body: JSON.stringify(Object.assign({}, data, { email: data.email || null })) }); setMsg('Contact details updated.', true); show(); }
      catch (x) { setMsg(x.message); }
    };
    var rec = $('receipts'); if (rec) rec.onclick = function (e) {
      var button = e.target.closest('[data-print-receipt]'); if (!button) return;
      var item = receiptRecords[Number(button.dataset.printReceipt)]; if (!item) return;
      var w = window.open('', '_blank'); if (!w) { setMsg('Allow pop-ups to print this receipt.'); return; }
      var brand = window.__NETBILL_PORTAL__ || {};
      var html = '<!doctype html><html><head><meta charset="utf-8"><meta name="referrer" content="no-referrer"><title>Receipt ' + esc(item.reference) + '</title><style>body{font:16px Arial,sans-serif;color:#13223d;padding:40px;max-width:700px;margin:auto}.brand{font-weight:bold;color:' + esc(brand.primary || '#0754e8') + ';font-size:24px}.box{border:1px solid #ccd6e8;border-radius:12px;padding:24px;margin-top:28px}h1{font-size:22px}small{color:#52627b}@media print{button{display:none}body{padding:0}}</style></head><body><div class="brand">' + esc(brand.business_name || 'RemitOva') + '</div><div class="box"><h1>Payment receipt</h1><p><b>Reference:</b> ' + esc(item.reference) + '</p><p><b>Provider:</b> ' + esc(item.provider) + '</p><p><b>Amount:</b> ' + esc(item.currency) + ' ' + (Number(item.amount_minor) / 100).toFixed(2) + '</p><p><b>Status:</b> ' + esc(item.status) + '</p><p><b>Date:</b> ' + esc(item.created_at) + '</p><small>Keep this receipt for your records.</small></div><button id=printReceipt>Print or save as PDF</button></body></html>';
      w.document.open(); w.document.write(html); w.document.close();
      w.document.getElementById('printReceipt').addEventListener('click', function () { w.print(); });
    };
    var rf = $('receiptFilter'); if (rf) rf.onsubmit = function (e) { e.preventDefault(); receiptPage = 1; refreshActive(); };
    var tkf = $('ticketFilter'); if (tkf) tkf.onsubmit = function (e) { e.preventDefault(); ticketPage = 1; loadTickets(); };
  }

  function download(blob, name) { var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000); }

  /* ---------- Master feature set: portal info (device/language/announcements/maintenance), live session, top-up, receipts PDF,
       speed test, support, referrals, notices, guest pass, cookie consent, dark mode, PWA, A/B attribution ---------- */
  var portalInfo = null;
  function banner(html, cls) { var host = document.querySelector('.hs-wrap'); if (!host) return; var old = $('hsBanner'); if (old) old.remove(); var el = document.createElement('div'); el.id = 'hsBanner'; el.className = 'hs-banner ' + (cls || ''); el.innerHTML = html; host.insertBefore(el, host.firstChild); }
  async function loadInfo() {
    if (!slug) return;
    try {
      portalInfo = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/info');
      document.documentElement.lang = portalInfo.language || document.documentElement.lang;
      var feats = (portalInfo.features || {});
      document.querySelectorAll('[data-hs-feature]').forEach(function (el) { var k = el.dataset.hsFeature; if (feats.hasOwnProperty(k) && !feats[k]) el.hidden = true; });
      var items = [];
      (portalInfo.announcements || []).slice(0, 3).forEach(function (a) { items.push('<b>' + esc(a.title) + '</b>' + esc(a.body || '')); });
      if (portalInfo.maintenance) { items.push('<b>Scheduled maintenance</b>' + esc(portalInfo.maintenance.title || '') + (portalInfo.maintenance.starts_at ? ' · from ' + esc(String(portalInfo.maintenance.starts_at)) : '')); }
      if (items.length) banner(items.join('<br>'), 'info');
      var sc = $('supportContacts'); if (sc) { var sp = portalInfo.support || {}; sc.innerHTML = (sp.whatsapp ? '<div><a class="hs-btn hs-btn-ghost" href="https://wa.me/' + encodeURIComponent(String(sp.whatsapp).replace(/[^0-9]/g, '')) + '?text=' + encodeURIComponent('Hello, I need help with the Wi-Fi at ' + (window.__NETBILL_PORTAL__ ? window.__NETBILL_PORTAL__.business_name : '')) + '" target="_blank" rel="noopener">WhatsApp us</a></div>' : '') + (sp.phone ? '<div><a class="hs-btn hs-btn-ghost" href="tel:' + esc(sp.phone) + '">Call ' + esc(sp.phone) + '</a></div>' : '') + (sp.email ? '<div><a class="hs-btn hs-btn-ghost" href="mailto:' + esc(sp.email) + '">E-mail us</a></div>' : ''); if (!sc.children.length) sc.innerHTML = '<p class="hs-note">Contact details are not published for this network yet.</p>'; }
      var lang = $('langSelect'); if (lang) { lang.value = (portalInfo.language || 'en').slice(0, 2); lang.onchange = function () { localStorage.setItem('hs_lang', lang.value); document.documentElement.lang = lang.value; try { call('/isp/api/portal/' + encodeURIComponent(slug) + '/track', { method: 'POST', body: JSON.stringify({ path: 'language:' + lang.value, session_id: visitorId() }) }); } catch (e) {} location.reload(); }; }
      if (feats.tracking !== false) { try { await call('/isp/api/portal/' + encodeURIComponent(slug) + '/track', { method: 'POST', body: JSON.stringify({ path: location.pathname + (location.search ? '?ref' : ''), variant: sessionStorage.getItem('hs_ab_variant') || null, session_id: visitorId() }) }); } catch (e) {} }
      if (feats.coupons !== undefined) { try { var ab = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/ab?subject=checkout&visitor=' + encodeURIComponent(visitorId())); if (ab && ab.variant) { sessionStorage.setItem('hs_ab_visitor', visitorId()); sessionStorage.setItem('hs_ab_variant', ab.variant); } } catch (e) {} }
      var cc = $('hsCookieConsent'); if (cc && !localStorage.getItem('hs_consent')) cc.hidden = false;
    } catch (e) { /* info is optional */ }
  }
  function visitorId() { var v = localStorage.getItem('hs_visitor'); if (!v) { v = (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(36).slice(2)); localStorage.setItem('hs_visitor', v); } return v; }
  function fmtBytes(mb) { return mb >= 1024 ? (mb / 1024).toFixed(2) + ' GB' : mb.toFixed(1) + ' MB'; }
  async function loadLiveSession() {
    var host = $('sessionLive'); if (!host) return;
    var t = sessionStorage.getItem(tokenKey);
    if (!t) { host.innerHTML = '<p class="hs-note">No active session on this device. Buy a package or redeem a voucher first.</p>'; var a = $('sessionActions'); if (a) a.hidden = true; return; }
    try {
      var j = await call('/isp/api/portal/live'), s = j.session, pkg = j.package || {};
      var left = s.status === 'active' ? Math.max(0, Math.round(Number(s.seconds_left || 0) / 60)) : 0;
      var used = Number(j.used_mb || 0), cap = Number(j.data_cap_mb || 0);
      host.innerHTML = '<div class="hs-session-grid"><div><small>Status</small><b>' + esc(s.status) + '</b></div><div><small>Time left</small><b>' + (s.status === 'active' ? fmtValidity(left) : '—') + '</b></div><div><small>Package</small><b>' + esc(pkg.name || '—') + (pkg.speed_mbps ? ' · ' + esc(String(pkg.speed_mbps)) + ' Mbps' : '') + '</b></div><div><small>Data used</small><b>' + esc(fmtBytes(used)) + (cap ? ' of ' + esc(fmtBytes(cap)) : '') + '</b>' + (cap ? '<div class="hs-meter"><i style="width:' + Math.min(100, Math.round(100 * used / cap)) + '%"></i></div>' : '') + '</div><div><small>Device (MAC)</small><b>' + esc(s.mac_address || '—') + '</b></div><div><small>IP address</small><b>' + esc(s.ip_address || '—') + '</b></div><div><small>Renews / ends</small><b>' + esc(s.paid_until || '—') + '</b></div><div><small>Account credit</small><b>' + esc(fmtMoney(j.credit_minor, pkg.currency)) + '</b></div></div>' + (pkg.reference ? '<p class="hs-note">Last payment ' + esc(pkg.reference) + ' · ' + esc(fmtMoney(pkg.amount_minor, pkg.currency)) + ' · ' + esc(String(pkg.paid_at || '')) + '</p>' : '');
      var a = $('sessionActions'); if (a) a.hidden = s.status !== 'active';
      var tg = $('autoLoginToggle'); if (tg) { tg.textContent = 'Auto-login: ' + (sessionStorage.getItem('hs_autologin') === 'on' ? 'on' : 'off'); }
    } catch (e) { host.innerHTML = '<p class="hs-note">' + esc(e.message) + '</p>'; }
  }
  function topupMethod() { var box = $('topupMethods'); if (!box) { return ''; } var r = box.querySelector('input[name="method"]:checked'); return r ? r.value : ''; }
  /* The top-up form picks its method the same way as the buy form — a row of logo + name tiles, never a drop-down. */
  function renderTopupMethods() {
    var box = $('topupMethods'); if (!box || !shopData) return;
    var all = shopData.payment_methods || [];
    box.innerHTML = all.length ? all.map(function (x, i) { return methodTile(x, i === 0); }).join('')
      : '<p class="hs-note">No online payment method is available — use a voucher or contact the provider.</p>';
    renderRails(all.length ? all[0].code : '', 'topupRails', 'topupChannel');
  }
  async function loadTopup() {
    var sel = $('topupPackage'); if (!sel) return;
    try {
      if (!shopData) { shopData = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/packages'); }
      sel.innerHTML = (shopData.packages || []).map(function (x) { return '<option value="' + x.id + '">' + esc(x.name) + ' · ' + fmtMoney(x.price_minor, x.currency) + ' · ' + fmtValidity(x.validity_minutes) + '</option>'; }).join('');
      renderTopupMethods();
      var wrap = $('topupResult'); if (sessionStorage.getItem('hs_last_topup')) { wrap.hidden = false; wrap.textContent = sessionStorage.getItem('hs_last_topup'); }
    } catch (e) { var n = sel.parentNode && sel.parentNode.querySelector('.hs-note'); if (n) n.textContent = e.message; }
  }
  function bindTopup() {
    var form = $('topupForm'); if (!form) return;
    bindMethodTiles($('topupMethods'), function (code) { renderRails(code, 'topupRails', 'topupChannel'); });
    var rails = $('topupRails');
    if (rails) rails.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('[data-rail]') : null; if (!b) { return; }
      var input = $('topupChannel'); if (input) { input.value = b.dataset.rail; }
      renderRails(topupMethod(), 'topupRails', 'topupChannel');
    });
    form.onsubmit = async function (e) {
      e.preventDefault(); var out = $('topupResult'); out.hidden = false; out.textContent = 'Starting the payment…';
      try {
        var d = Object.fromEntries(new FormData(form));
        var j = await call('/isp/api/portal/topup', { method: 'POST', body: JSON.stringify(d) });
        if (j.session_token) sessionStorage.setItem(tokenKey, j.session_token);
        out.textContent = j.status === 'active' ? 'Top-up confirmed. Your session now runs until ' + (j.paid_until || '—') + '.' : (j.status === 'awaiting_payment' ? 'Send the payment as instructed: ' + (j.instructions && j.instructions.instructions ? j.instructions.instructions : 'check your phone for the prompt.') : 'Payment started (' + (j.reference || '') + '). Confirm the prompt on your phone; your package extends once the payment is confirmed.');
        sessionStorage.setItem('hs_last_topup', out.textContent); refreshActive();
      } catch (x) { out.textContent = x.message; }
    };
  }
  function bindGuestPass() {
    var form = $('guestForm'); if (!form) return;
    form.onsubmit = async function (e) {
      e.preventDefault(); setMsg('');
      try { var j = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/guest-pass/redeem', { method: 'POST', body: JSON.stringify(Object.fromEntries(new FormData(form))) }); sessionStorage.setItem(tokenKey, j.session_token); setMsg('Guest pass accepted. You are online until ' + (j.paid_until || '—') + '.', true); refreshActive(); }
      catch (x) { setMsg(x.message); }
    };
  }
  async function loadReceiptsPanel() {
    var host = $('receiptList'); if (!host) return;
    var t = sessionStorage.getItem(tokenKey); if (!t) { host.innerHTML = '<p class="hs-note">Buy a package first; receipts appear here.</p>'; return; }
    try {
      var r = await call('/isp/api/portal/receipts?per_page=20'); var rows = r.data || [];
      host.innerHTML = rows.length ? rows.map(function (x) { return '<div class="hs-receipt-row"><span><b>' + esc(x.reference) + '</b><br><small>' + esc(fmtMoney(x.amount_minor, x.currency)) + ' · ' + esc(String(x.created_at)) + ' · ' + esc(String(x.status || '')) + '</small></span><button type="button" class="hs-btn hs-btn-ghost" data-receipt-pdf="' + esc(x.reference) + '">PDF receipt</button></div>'; }).join('') : '<p class="hs-note">No payments yet.</p>';
      host.querySelectorAll('[data-receipt-pdf]').forEach(function (b) { b.onclick = async function () { try { var res = await fetch('/isp/api/portal/receipts/' + encodeURIComponent(b.dataset.receiptPdf) + '.pdf', { headers: { 'Authorization': 'Bearer ' + sessionStorage.getItem(tokenKey) } }); if (!res.ok) throw new Error('Receipt unavailable'); download(await res.blob(), 'receipt-' + b.dataset.receiptPdf + '.pdf'); } catch (x) { setMsg(x.message); } }; });
    } catch (e) { host.innerHTML = '<p class="hs-note">' + esc(e.message) + '</p>'; }
  }
  async function loadSpeedHistory() {
    var host = $('speedHistory'); if (!host || !slug) return;
    try { var j = await call('/isp/api/portal/' + encodeURIComponent(slug) + '/speed-tests'); host.innerHTML = (j.rows || []).length ? '<table class="hs-speed-table"><thead><tr><th>Down</th><th>Up</th><th>Latency</th><th>Device</th><th>When</th></tr></thead><tbody>' + j.rows.map(function (r) { return '<tr><td>' + esc(String(Math.round(Number(r.download_kbps || 0) / 1000))) + ' Mbps</td><td>' + esc(String(Math.round(Number(r.upload_kbps || 0) / 1000))) + ' Mbps</td><td>' + esc(String(r.latency_ms || '—')) + ' ms</td><td>' + esc(r.device || '—') + '</td><td>' + esc(String(r.created_at)) + '</td></tr>'; }).join('') + '</tbody></table><p class="hs-note">Site average: ' + esc(String(Math.round(Number((j.average || {}).download_kbps || 0) / 1000))) + ' Mbps down · ' + esc(String(Math.round(Number((j.average || {}).upload_kbps || 0) / 1000))) + ' Mbps up</p>' : '<p class="hs-note">No tests recorded yet.</p>'; } catch (e) { host.innerHTML = '<p class="hs-note">' + esc(e.message) + '</p>'; }
  }
  function bindSpeedTest() {
    var btn = $('speedStart'); if (!btn) return;
    btn.onclick = async function () {
      var out = $('speedResult'); out.hidden = false; btn.disabled = true;
      try {
        out.innerHTML = '<div><small>Latency</small><b>…</b></div><div><small>Download</small><b>…</b></div><div><small>Upload</small><b>…</b></div>';
        var pings = []; for (var i = 0; i < 4; i++) { var t0 = performance.now(); await fetch('/isp/assets/logo.svg?nocache=' + Date.now(), { cache: 'no-store' }); pings.push(performance.now() - t0); }
        var latency = Math.round(pings.reduce(function (a, b) { return a + b; }, 0) / pings.length), jitter = Math.round(Math.max.apply(null, pings) - Math.min.apply(null, pings));
        var t1 = performance.now(); var res = await fetch('/isp/assets/portal/hotspot-templates.js?nocache=' + Date.now(), { cache: 'no-store' }); var blob = await res.blob(); var dlMs = performance.now() - t1;
        var bytes = blob.size * 8; var downKbps = dlMs > 0 ? Math.round(bytes / dlMs) : 0; // bits / ms = kbps
        var payload = new Blob([new Uint8Array(200000)]); var t2 = performance.now(); await fetch('/isp/api/portal/' + encodeURIComponent(slug) + '/speed-probe', { method: 'POST', headers: { 'Content-Type': 'application/octet-stream' }, body: payload }); var ulMs = performance.now() - t2;
        var upKbps = ulMs > 0 ? Math.round((200000 * 8) / ulMs) : 0;
        var device = (navigator.userAgent || '').indexOf('Mobi') >= 0 ? 'mobile' : 'desktop';
        await call('/isp/api/portal/' + encodeURIComponent(slug) + '/speed-test', { method: 'POST', body: JSON.stringify({ download_kbps: downKbps, upload_kbps: upKbps, latency_ms: latency, jitter_ms: jitter, device: device, session_token: sessionStorage.getItem(tokenKey) }) });
        out.innerHTML = '<div><small>Latency</small><b>' + latency + ' ms</b><small>jitter ' + jitter + ' ms</small></div><div><small>Download</small><b>' + (downKbps / 1000).toFixed(1) + ' Mbps</b><small>' + downKbps + ' kbps</small></div><div><small>Upload</small><b>' + (upKbps / 1000).toFixed(1) + ' Mbps</b><small>' + upKbps + ' kbps</small></div>';
        loadSpeedHistory();
      } catch (x) { out.innerHTML = '<p class="hs-note">' + esc(x.message) + '</p>'; }
      btn.disabled = false;
    };
  }
  async function loadReferral() {
    var host = $('referralBox'); if (!host) return;
    var t = sessionStorage.getItem(tokenKey); if (!t) return;
    try { var j = await call('/isp/api/portal/referral'); var link = location.origin + j.link; host.innerHTML = '<div class="hs-referral"><span>Your code</span><code>' + esc(j.code) + '</code></div><p class="hs-note">Share this link: <a href="' + esc(link) + '" rel="noopener">' + esc(link) + '</a></p><div class="hs-row"><div><button type="button" id="refCopy" class="hs-btn hs-btn-ghost">Copy link</button></div><div><button type="button" id="refShare" class="hs-btn hs-btn-ghost">Share</button></div></div><p class="hs-note">Credit on this number: <b>' + esc(fmtMoney(j.credit_minor)) + '</b> · friends who joined: <b>' + esc(String(j.referrals || 0)) + '</b></p>'; var c = $('refCopy'); if (c) c.onclick = function () { navigator.clipboard && navigator.clipboard.writeText(link); c.textContent = 'Copied'; }; var sh = $('refShare'); if (sh) sh.onclick = function () { if (navigator.share) navigator.share({ title: 'Join me on this Wi-Fi', url: link }); else location.href = 'https://wa.me/?text=' + encodeURIComponent('Use my code ' + j.code + ' when you buy Wi-Fi here: ' + link); }; }
    catch (e) { host.innerHTML = '<p class="hs-note">' + esc(e.message) + '</p>'; }
  }
  async function loadNotices() {
    var host = $('noticeList'); if (!host) return;
    try { var j = await call('/isp/api/portal/notifications'); var rows = j.rows || [], ann = j.announcements || []; var html = ''; if (ann.length) { html += ann.map(function (a) { return '<div class="hs-notice"><b>' + esc(a.title) + '</b>' + esc(a.body || '') + '</div>'; }).join(''); } html += rows.length ? rows.map(function (n) { return '<div class="hs-notice' + (n.read_at ? '' : ' unread') + '"><b>' + esc(n.title) + '</b>' + esc(n.body || '') + (n.link ? ' <a href="' + esc(n.link) + '">Open</a>' : '') + '<small>' + esc(String(n.created_at)) + '</small></div>'; }).join('') : '<p class="hs-note">No personal notices yet.</p>'; host.innerHTML = html; var ra = $('noticeReadAll'); if (ra) ra.onclick = async function () { try { for (var r of rows.filter(function (n) { return !n.read_at; })) { await call('/isp/api/portal/notifications/' + r.id + '/read', { method: 'POST', body: '{}' }); } loadNotices(); } catch (e) { setMsg(e.message); } }; }
    catch (e) { host.innerHTML = '<p class="hs-note">' + esc(e.message) + '</p>'; }
  }
  function bindConsent() {
    var cc = $('hsCookieConsent'); if (!cc) return;
    function save(cats) { localStorage.setItem('hs_consent', JSON.stringify(cats)); cc.hidden = true; try { call('/isp/api/cookie-consent', { method: 'POST', body: JSON.stringify({ session_id: visitorId(), categories: cats }) }); } catch (e) {} }
    var a = $('consentAll'); if (a) a.onclick = function () { save(['essential', 'analytics']); };
    var e = $('consentEssential'); if (e) e.onclick = function () { save(['essential']); };
  }
  function bindTheme() {
    var b = $('themeToggle'); if (!b) return;
    if (portalInfo && portalInfo.dark_mode === false) { b.hidden = true; return; }
    b.onclick = function () { var on = document.documentElement.getAttribute('data-theme') === 'dark'; if (on) { document.documentElement.removeAttribute('data-theme'); localStorage.setItem('hs_theme', 'light'); } else { document.documentElement.setAttribute('data-theme', 'dark'); localStorage.setItem('hs_theme', 'dark'); } };
  }
  function bindSessionActions() {
    var al = $('autoLoginBtn'); if (al) al.onclick = function () { connectRouter(true); };
    var tg = $('autoLoginToggle'); if (tg) tg.onclick = function () { var on = sessionStorage.getItem('hs_autologin') === 'on'; sessionStorage.setItem('hs_autologin', on ? 'off' : 'on'); tg.textContent = 'Auto-login: ' + (on ? 'off' : 'on'); };
    var opt = $('marketingOptIn'); if (opt) { opt.onchange = function () { if (!sessionStorage.getItem(tokenKey)) return; try { call('/isp/api/portal/marketing', { method: 'PATCH', body: JSON.stringify({ marketing_opt_in: opt.checked }) }); } catch (e) {} }; }
  }
  function registerServiceWorker() {
    if (!('serviceWorker' in navigator) || location.protocol !== 'https:' || (window.__NETBILL_PORTAL__ && window.__NETBILL_PORTAL__.preview)) return;
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/isp/hotspot-sw.js', { scope: '/isp/connect/', updateViaCache: 'none' }).then(function (reg) {
        // The browser re-checks the worker script on its own at most once a day; ask on every visit so a release
        // (and the cache clean-up that comes with it) reaches the phone now instead of tomorrow.
        if (reg && reg.update) { reg.update().catch(function () {}); }
      }).catch(function () {});
    });
  }
  function bindExtras() { bindGuestPass(); bindTopup(); bindSpeedTest(); bindConsent(); bindSessionActions(); registerServiceWorker(); }

  document.addEventListener('DOMContentLoaded', function () {
    bindCheckout(); bindVoucher(); bindTabs(); bindAccount(); bindExtras();
    loadInfo().then(function () { bindTheme(); });
    var routerLogin = queryParam('login'); if (/^https?:\/\//i.test(routerLogin)) sessionStorage.setItem('router_login_url', routerLogin);
    // The router's own logout / post-login pages send the device back here: same package page, clear message.
    var mac = queryParam('mac'); if (/^[0-9a-f:]{17}$/i.test(mac)) sessionStorage.setItem('router_client_mac', mac);
    if (queryParam('ended')) setMsg('Your package has ended. Choose a package to get back online.', true);
    else if (queryParam('connected')) setMsg('You are connected to the Wi-Fi. Your package is shown below.', true);
    if (!sessionStorage.getItem(tokenKey) && (queryParam('ended') || queryParam('connected') || queryParam('login'))) { show('shop', true); show('redeem', false); show('active', false); }
    var routerError = queryParam('error'); if (routerError) { routerRefusedLogin = true; setMsg('The router refused the Wi-Fi login: ' + routerError + ' Use Connect this device to retry, or contact the provider.'); }
    if (window.__NETBILL_PORTAL__ && window.__NETBILL_PORTAL__.preview) { renderPackages(window.__NETBILL_PORTAL__.samplePackages || []); return; }
    refreshActive(); loadShop();
  });
})();
