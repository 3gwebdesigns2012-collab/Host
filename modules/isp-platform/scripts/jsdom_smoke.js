/* jsdom smoke test for console loaders, payment history, hotspot sections, auth/OTP/password reset, and shared UI assets.
   Run: npm install --no-save jsdom@24 && node scripts/jsdom_smoke.js   (exit code 1 on any failed check; no PHP or browser required). */
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');
const REPO = path.resolve(__dirname, '..');   // repository root (the script lives in scripts/)
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
let failures = 0;
function check(cond, label) { if (!cond) { failures++; console.log('FAIL ' + label); } else { console.log('ok   ' + label); } }

function stubFetch(routes, log) {
  return async (url, opts) => {
    opts = opts || {};
    log.push({ url: String(url), method: opts.method || 'GET', body: opts.body ? JSON.parse(opts.body) : null, headers: opts.headers || {} });
    const key = Object.keys(routes).find((k) => String(url).indexOf(k) === 0 || String(url) === k);
    if (!key) { return { ok: false, status: 404, headers: { get: () => 'application/json' }, json: async () => ({ message: 'not found ' + url }) }; }
    const r = routes[key];
    if (typeof r === 'function') { return r(url, opts); }
    return { ok: true, status: 200, headers: { get: () => 'application/json' }, json: async () => r };
  };
}

async function consoleExt() {
  console.log('--- console-ext.js (admin section ai-copy)');
  const html = `<!doctype html><html><head></head><body data-console-section="ai-copy">
  <section class="panel" data-panel-section="ai-copy">
    <div class="ext-insight" data-ext-insight="ai_copy_usage" data-feature="AK.08"></div>
    <div class="ext-widget" data-ext-widget="ai_copy" data-feature="AK.08" data-title="Write copy" data-endpoint="/api/admin/ext/ai/copy" data-method="POST" data-fields="kind:select:Kind:sms=SMS|email=E-mail;brief:textarea:What it should say;tone:text:Tone" data-hint="Always answers." data-confirm=""></div>
    <div class="ext-action" data-ext-action="ai_feedback" data-title="Rate a suggestion" data-endpoint="/api/admin/ext/ai/feedback" data-method="POST" data-fields="feature:text:Feature;suggestion_key:text:Suggestion;verdict:select:Verdict:useful=Useful|not_useful=Not useful;comment:text:Comment" data-hint="" data-confirm=""></div>
    <div data-crud="copy-drafts" data-title="Drafts"></div>
  </section></body></html>`;
  const dom = new JSDOM(html, { url: 'https://netbill.test/admin', runScripts: 'outside-only', pretendToBeVisual: true });
  const w = dom.window; const log = [];
  w.sessionStorage.setItem('netbill_admin_token', 'tok');
  const mounted = [];
  w.CRUD = { mountAll: (root) => { mounted.push(root); } };
  w.fetch = stubFetch({
    '/api/admin/insights/ai_copy_usage': { key: 'ai_copy_usage', status: 'ok', summary: 'SMS is your busiest channel.', tiles: [{ label: 'Drafts', value: 12 }], notes: ['Nothing blocking.'], suggestions: [{ key: 's1', title: 'Try a shorter SMS', text: 'Shorter texts convert better.', blocking: false, confidence: 0.7, action: { url: '/admin#ai-copy', label: 'Open' } }], tables: [{ title: 'Recent', columns: ['kind', 'status'], rows: [{ kind: 'sms', status: 'draft' }] }] },
    '/api/admin/ext/ai/copy': { id: 5, draft: 'Karibu! Buy 2 hours for KES 50.', alternatives: ['Karibu, 2 hours at 50 bob.'], explain: 'Written from your brief.', message: 'Saved as a draft.' },
    '/api/admin/ext/ai/feedback': { recorded: true, id: 1, message: 'Thanks.' },
  }, log);
  w.eval(fs.readFileSync(path.join(REPO, 'public_html/assets/console-ext.js'), 'utf8'));
  check(typeof w.loadExtSection === 'function' && typeof w.EXT === 'object', 'exposes window.EXT and window.loadExtSection');
  w.loadExtSection('ai-copy');
  await sleep(20);
  const ins = w.document.querySelector('[data-ext-insight]');
  check(ins.textContent.includes('SMS is your busiest channel.'), 'insight summary rendered');
  check(ins.querySelectorAll('.ext-sugg').length === 1 && ins.querySelector('.ext-sugg').className.indexOf('blocking') < 0, 'suggestion rendered and not blocking');
  check(ins.querySelectorAll('[data-fb]').length === 2, 'admin sees the useful/not-useful buttons');
  const widget = w.document.querySelector('.ext-widget');
  check(widget.querySelector('form.ext-form') !== null, 'widget form mounted');
  check(widget.querySelector('select[name=kind]') !== null && widget.querySelector('textarea[name=brief]') !== null, 'select + textarea fields parsed from the field string');
  check(mounted.length === 1, 'data-crud hosts mounted through CRUD.mountAll');
  // submit the copy widget
  widget.querySelector('[name=brief]').value = 'Tell clients about the night bundle';
  widget.querySelector('form').dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
  await sleep(20);
  const post = log.find((l) => l.url === '/api/admin/ext/ai/copy');
  check(post && post.method === 'POST' && post.body.brief.indexOf('night bundle') >= 0 && post.body.kind === 'sms', 'widget POSTs the form as JSON with the first select option');
  check(post.headers.Authorization === 'Bearer tok', 'bearer token from sessionStorage is sent');
  check(widget.querySelector('.ext-result').textContent.includes('Karibu! Buy 2 hours'), 'draft + alternatives rendered in the result box');
  // feedback action
  w.document.querySelector('[data-fb=not_useful]').click();
  await sleep(20);
  const fb = log.find((l) => l.url.indexOf('/ai/feedback') >= 0);
  check(fb && fb.body.verdict === 'not_useful' && fb.body.suggestion_key === 's1' && fb.body.feature === 'ai_copy_usage', 'suggestion feedback posts feature + key + verdict');
  // download link uses an authenticated blob
  w.document.querySelector('.ext-action form').dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
  await sleep(20);
  check(log.some((l) => l.url === '/api/admin/ext/ai/feedback' && l.body.verdict === 'useful'), 'action form posts its fields');
  // portal split: a reseller-only action on the same page must not be mounted by the admin loader (generator guarantees; loader tolerates)
  check(w.document.querySelectorAll('.ext-form').length === 2, 'one form per widget/action');
}

async function consoleExtReseller() {
  console.log('--- console-ext.js (reseller section report-centre, thin insight + download action)');
  const html = `<!doctype html><html><head></head><body data-console-section="report-centre"><section class="panel" data-panel-section="report-centre">
    <div class="ext-insight" data-ext-insight="report_runs" data-feature="AP.229"></div>
    <div class="ext-action" data-ext-action="report_run" data-title="Run a saved report" data-endpoint="/api/reseller/ext/reports/run" data-method="POST" data-fields="report_id:text:Report id;format:select:Format:csv=CSV|pdf=PDF" data-hint="x" data-confirm="Run it?"></div>
  </section></body></html>`;
  const dom = new JSDOM(html, { url: 'https://netbill.test/reseller/report-centre', runScripts: 'outside-only', pretendToBeVisual: true });
  const w = dom.window; const log = [];
  w.sessionStorage.setItem('netbill_token', 'rtok');
  w.fetch = stubFetch({
    '/api/reseller/insights/report_runs': { key: 'report_runs', status: 'thin', summary: 'Not enough runs yet.', tiles: [], notes: [], suggestions: [], tables: [] },
    '/api/reseller/ext/reports/run': { report: { columns: ['day', 'minor'], rows: [{ day: '2026-12-01', minor: 1200 }] }, message: 'Done.' },
  }, log);
  w.confirm = () => true;
  w.eval(fs.readFileSync(path.join(REPO, 'public_html/assets/console-ext.js'), 'utf8'));
  w.EXT.loadSection('report-centre');
  await sleep(20);
  const ins = w.document.querySelector('[data-ext-insight]');
  check(ins.className.indexOf('thin') >= 0 && ins.querySelectorAll('[data-fb]').length === 0, 'thin insight styled; no feedback buttons for resellers');
  check(ins.textContent.includes('Not enough data yet'), 'thin note shown');
  const form = w.document.querySelector('.ext-action form');
  form.querySelector('[name=report_id]').value = '7';
  form.dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
  await sleep(20);
  const post = log.find((l) => l.url === '/api/reseller/ext/reports/run');
  check(post && post.body.report_id === '7' && post.body.format === 'csv' && post.headers.Authorization === 'Bearer rtok', 'reseller action posts with the reseller token');
  check(w.document.querySelector('.ext-result table') !== null && w.document.querySelector('.ext-result').textContent.includes('2026-12-01'), 'report table rendered');
}

async function hotspotExt() {
  console.log('--- hotspot-ext.js');
  const mk = (signedIn, switchOverride) => {
    const html = `<!doctype html><html><head></head><body class="hs tpl-minimal">
    <div class="hs-tabs" role="tablist"><button type="button" data-hs-tab="buy" aria-selected="true">Buy</button><button type="button" data-hs-tab="voucher" aria-selected="false">Voucher</button></div>
    <div id="shop"><select id="packages"><option value="1">Kahawa 1 hour · KES 50.00 · 5 Mbps · 60 minutes</option><option value="2">Kifaru 1 day · KES 300.00 · 10 Mbps · 1440 minutes</option></select>
    <div id="packageList"><button type="button" class="hs-package" data-package="1"><span><b>Kahawa 1 hour</b><small>5 Mbps · 60 minutes</small></span></button><button type="button" class="hs-package" data-package="2"><span><b>Kifaru 1 day</b><small>10 Mbps · 1 day</small></span></button></div>
    <div id="orderSummary"></div></div>
    <div class="hs-wrap hs-extras" id="hsExtras"></div></body></html>`;
    const dom = new JSDOM(html, { url: 'https://netbill.test/connect/demo', runScripts: 'outside-only', pretendToBeVisual: true });
    const w = dom.window; const log = [];
    w.__NETBILL_PORTAL__ = { slug: 'demo', preview: false };
    if (signedIn) { w.sessionStorage.setItem('client_session_token', 'ctok'); }
    w.fetch = stubFetch({
      '/api/portal/demo/ext/info': { switches: Object.assign({ product_analytics_enabled: true, recommendations_enabled: true, unit_pricing_enabled: true, grace_offer_enabled: true, faq_enabled: true, loyalty_enabled: true, family_plan_enabled: true, device_management_enabled: false, scheduled_purchases_enabled: true, offers_enabled: true, session_pause_enabled: true, feedback_widget_enabled: true }, switchOverride || {}), languages: ['en'], limits: { grace_minutes_free: 10 }, splash: null, push_enabled: false, vapid_public_key: '' },
      '/api/portal/demo/ext/recommendations': { enabled: true, personalised: signedIn, items: [{ package_id: 2, reason: 'bought 9 times this month', score: 55, name: 'Kifaru 1 day', price_minor: 30000, currency: 'KES', validity_minutes: 1440 }, { package_id: 1, reason: 'available now', score: 10, name: 'Kahawa 1 hour', price_minor: 5000, currency: 'KES', validity_minutes: 60 }], best: 2, because: 'Recommended because bought 9 times this month.' },
      '/api/portal/demo/ext/faq': { enabled: true, entries: [{ question: 'How do I top up?', answer: 'Open the Top-up tab.' }] },
      '/api/portal/demo/ext/chat': { answer: 'Use the Top-up tab.', matched: true, source: 'knowledge' },
      '/api/portal/demo/ext/feedback': { recorded: true, id: 3, message: 'Thank you.' },
      '/api/portal/ext/session': { session: { id: 9, status: 'active', seconds_left: 1200, paused: false, used_mb: 120, data_cap_mb: 500, pause_remaining_minutes: 0 }, package: { name: 'Kifaru 1 day', speed_mbps: 10 }, switches: {}, pause: { enabled: true, max_pauses_per_day: 2, max_paused_hours: 4 }, grace: { enabled: true, minutes_free: 10, used: false }, alerts: [{ type: 'time', minutes_left: 20 }] },
      '/api/portal/ext/session/pause': { paused: true, remaining_minutes: 12, max_paused_hours: 4 },
      '/api/portal/ext/usage': { sessions: 4, data_mb: 812, avg_mb_per_day: 27.1, peak_hour: 21, summary: '4 sessions in 30 days.' },
      '/api/portal/ext/wallet': { balance_minor: 15000, currency: 'KES', status: 'active', credit_minor: 0, ledger: [{ amount_minor: 15000, reason: 'Referral reward', created_at: '2026-12-01 10:00:00' }] },
      '/api/portal/ext/loyalty': { enabled: true, points: 45, rules: { points_per_100: 5, minor_per_point: 100, min_redemption_points: 20 }, history: [{ points: 45, reason: 'Purchases' }] },
      '/api/portal/ext/family': { enabled: true, max_members: 5, members: [{ id: 2, member_phone: '254712345678', label: 'Mum' }] },
      '/api/portal/ext/schedules': { enabled: true, rows: [{ id: 4, start_at: '2026-12-05 08:00:00', package: 'Kahawa 1 hour', price_minor: 5000, currency: 'KES', due: false }] },
      '/api/portal/ext/offers': { enabled: true, offers: [{ id: 1, kind: 'discount', reward_type: 'percent', value: '10', expires_at: '2026-12-31' }] },
      '/api/portal/ext/devices': { enabled: false },
    }, log);
    Object.defineProperty(w.document, 'readyState', { value: 'complete' });
    w.eval(fs.readFileSync(path.join(REPO, 'public_html/assets/hotspot-ext.js'), 'utf8'));
    return { w, log };
  };
  // visitor (no session)
  let { w, log } = mk(false);
  await sleep(30);
  check(log.length === 2 && log[0].url.indexOf('/ext/info') >= 0, 'visitor: exactly two requests after load (info + recommendations)');
  const rec = w.document.getElementById('hxRec');
  check(rec && rec.querySelectorAll('[data-rec]').length === 2 && rec.textContent.indexOf('Popular on this network') >= 0, 'visitor: recommendation strip above the package list, not personalised');
  check(w.document.querySelectorAll('.hx-unit').length === 2 && w.document.querySelector('.hx-unit').textContent.indexOf('per hour') >= 0, 'visitor: unit price line under each bundle');
  check(w.document.getElementById('hxGrace') !== null && w.document.getElementById('hxGrace').textContent.indexOf('10 free minutes') >= 0, 'visitor: grace-offer note');
  rec.querySelector('[data-rec="2"]').click();
  check(w.document.getElementById('packages').value === '2', 'visitor: picking a recommendation selects the package');
  check(w.document.getElementById('tabMore') !== null, 'visitor: More tab appended to the tab bar');
  w.document.getElementById('tabMore').click();
  await sleep(20);
  const cards = w.document.getElementById('hxCards');
  check(cards.querySelectorAll('.hx-card').length === 3, 'visitor: More shows FAQ, ask, rate (no signed-in cards)');
  await sleep(10);
  check(cards.querySelector('#hxFaqList details') !== null, 'visitor: FAQ entries rendered');
  cards.querySelector('#hxChatForm [name=message]').value = 'How do I top up?';
  cards.querySelector('#hxChatForm').dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
  await sleep(20);
  check(cards.querySelector('#hxChatOut').textContent.indexOf('Use the Top-up tab.') >= 0, 'visitor: chat answer rendered');
  cards.querySelector('[data-star="4"]').click();
  cards.querySelector('#hxRateForm').dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
  await sleep(20);
  const fb = log.find((l) => l.url.indexOf('/ext/feedback') >= 0);
  check(fb && fb.body.rating === 4, 'visitor: rating posts');
  check(w.document.getElementById('hxMore').hidden === false && w.document.getElementById('shop').hidden === true, 'More tab shows its panel and hides the shop');
  const beacon = log.find((l) => l.url.indexOf('/ext/track') >= 0);
  check(beacon && beacon.method === 'POST' && beacon.body.feature === 'portal_more', 'visitor: opening More sends one anonymous usage beacon (switch on)');
  // product analytics switched off by the reseller: no beacon is sent at all
  ({ w, log } = mk(false, { product_analytics_enabled: false }));
  await sleep(30);
  w.document.getElementById('tabMore').click(); await sleep(20);
  check(! log.some((l) => l.url.indexOf('/ext/track') >= 0), 'switch product_analytics_enabled off: no usage beacon is sent');

  // signed-in customer
  ({ w, log } = mk(true));
  await sleep(30);
  check(log.find((l) => l.url.indexOf('/ext/recommendations') >= 0), 'customer: recommendations requested');
  w.document.getElementById('tabMore').click();
  await sleep(30);
  const c2 = w.document.getElementById('hxCards');
  check(c2.querySelectorAll('.hx-card').length === 10, 'customer: More shows FAQ, ask, rate, bundle, usage, rewards, wallet, family, schedule, offers');
  check(c2.querySelector('#hxBundleBody').textContent.indexOf('Kifaru 1 day') >= 0 && c2.querySelector('#hxPause') !== null, 'customer: bundle card with pause button');
  check(c2.querySelector('#hxBundleBody').textContent.indexOf('About 20 minute(s) left') >= 0, 'customer: time alert shown');
  c2.querySelector('#hxPause').click();
  await sleep(20);
  const pause = log.find((l) => l.url.indexOf('/session/pause') >= 0);
  check(pause && pause.method === 'POST' && pause.headers.Authorization === 'Bearer ctok', 'customer: pause posts with the client token');
  check(c2.querySelector('#hxBundleOut').textContent.indexOf('Paused.') >= 0, 'customer: pause result shown');
  check(c2.querySelector('#hxWalletBody').textContent.indexOf('KES 150') >= 0, 'customer: wallet balance');
  check(c2.querySelector('#hxRewardsBody #hxRedeem') !== null, 'customer: redeem button when points >= minimum');
  check(c2.querySelector('#hxFamilyBody').textContent.indexOf('254712345678') >= 0, 'customer: family members listed');
  check(c2.querySelector('#hxScheduleBody').textContent.indexOf('2026-12-05 08:00:00') >= 0, 'customer: schedules listed');
  check(c2.querySelector('#hxDevices') === null && c2.querySelector('#hxPush') === null, 'customer: switched-off device card and unconfigured push render nothing');
  // offline preview: nothing mounts
  const dom2 = new JSDOM('<!doctype html><html><body></body></html>', { url: 'https://netbill.test/connect/demo?preview=1', runScripts: 'outside-only' });
  dom2.window.__NETBILL_PORTAL__ = { slug: 'demo', preview: true }; let called = 0; dom2.window.fetch = async () => { called++; return { ok: true, status: 200, headers: { get: () => 'application/json' }, json: async () => ({}) }; };
  dom2.window.eval(fs.readFileSync(path.join(REPO, 'public_html/assets/hotspot-ext.js'), 'utf8')); await sleep(20);
  check(called === 0, 'preview mode: no requests, nothing mounted');
}

async function hotspotCore() {
  console.log('--- hotspot.js (round 4: bundle cards, method chips, store "All" tab)');
  const form = `<!doctype html><html><head></head><body class="hs tpl-minimal">
    <div id="shop"><p id="shopName" class="hs-note"></p>
      <form id="checkoutForm" novalidate>
        <div id="orderSummary" class="hs-order" hidden></div>
        <select name="package_id" id="packages" hidden aria-hidden="true" tabindex="-1"><option value="">Choose a bundle</option></select>
        <div class="hs-row hs-method-row"><div class="hs-method-cell"><span class="hs-method-label">Payment method</span><div id="methods" class="hs-methods" role="radiogroup" aria-label="Payment method"></div><small id="methodNote" class="hs-note" hidden></small></div>
        <div><label for="phone">Mobile number</label><input name="phone" id="phone" required minlength="7" maxlength="32" autocomplete="tel" inputmode="tel" placeholder="07…"></div></div>
        <div id="channelWrap" class="hs-rails" hidden><span class="hs-rails-label" id="channelLabel">Pay with</span><div class="hs-rail-set" role="radiogroup" aria-labelledby="channelLabel"></div><input type="hidden" name="channel" id="channelInput" value="mpesa"></div>
        <div id="signupFields"><div class="hs-row"><div><label for="name">Name</label><input name="name" id="name" maxlength="120" autocomplete="name"></div></div>
          <label class="hs-check" for="termsAgree"><input type="checkbox" id="termsAgree" required> I agree</label></div>
        <div id="couponWrap" hidden></div>
        <button class="hs-btn" type="submit" style="margin-top:14px" id="payButton">Pay and connect</button>
        <div id="otpWrap" class="hs-stk" hidden></div><div id="stkStatus" class="hs-stk" hidden></div>
      </form></div>
    <div id="packageFilters"></div><div id="packageList" class="hs-packages" role="group" aria-label="Available packages"></div>
    <div id="hsExtras"><section id="panelTopup" data-hs-panel="topup" hidden>
      <form id="topupForm" novalidate><select name="package_id" id="topupPackage" required></select>
        <span class="hs-rails-label" id="topupMethodLabel">Payment method</span><div id="topupMethods" class="hs-methods" role="radiogroup" aria-labelledby="topupMethodLabel"></div>
        <div id="topupRails" class="hs-rails" hidden><span class="hs-rails-label" id="topupRailLabel">Pay with</span><div class="hs-rail-set" role="radiogroup" aria-labelledby="topupRailLabel"></div><input type="hidden" name="channel" id="topupChannel" value="mpesa"></div>
        <input name="coupon_code" id="topupCoupon"><button type="submit">Pay for top-up</button></form>
      <div id="topupResult" class="hs-note" hidden></div></section></div>
    <p id="message" class="hs-msg" role="status"></p></body></html>`;
  const store = form.replace('<body class="hs tpl-minimal">', '<body class="hs tpl-store">').replace('<div id="packageFilters"></div>', '<div id="storeTabs" class="hs-store-tabs" role="tablist" hidden></div>');
  const mk = (html, body) => {
    const dom = new JSDOM(html, { url: 'https://netbill.test/connect/demo?mac=aa:bb:cc:dd:ee:ff', runScripts: 'outside-only', pretendToBeVisual: true });
    const w = dom.window; const log = [];
    w.__NETBILL_PORTAL__ = { slug: 'demo', preview: false };
    w.fetch = stubFetch({
      '/api/portal/demo/packages': { reseller: 'Eva', packages: [
        { id: 1, name: 'Kahawa 1 hour', speed_mbps: 5, price_minor: 100000, currency: 'KES', validity_minutes: 60, data_cap_mb: 2000, category: 'Hourly', badge: null, promo_note: null, is_trial: 0, payment_methods: [] },
        { id: 2, name: 'Kifaru 1 day', speed_mbps: 10, price_minor: 50000, currency: 'KES', validity_minutes: 1440, data_cap_mb: null, category: 'Daily', badge: 'Best value', promo_note: null, is_trial: 0, payment_methods: ['snapcashpay'] },
        { id: 3, name: 'Kifaru 1 week', speed_mbps: 10, price_minor: 200000, currency: 'KES', validity_minutes: 10080, data_cap_mb: null, category: 'Daily', badge: null, promo_note: null, is_trial: 0, payment_methods: [] } ],
        payment_methods: [{ code: 'snapcashpay', name: 'SnapCashPay', category: 'mobile_money', fee_routing: 'client_pays' }, { code: 'mpesa_paybill', name: 'Paybill', category: 'manual', fee_routing: 'reseller_pays' }],
        channels: { mpesa: true, airtel: true, telkom: false }, coupons_enabled: false, sandbox: false },
      '/api/portal/demo/customer/lookup': { returning: false, otp_required: false },
      '/api/portal/session': { message: 'no session' },
    }, log);
    w.eval(fs.readFileSync(path.join(REPO, 'public_html/assets/portal/hotspot.js'), 'utf8'));
    w.document.dispatchEvent(new w.Event('DOMContentLoaded', { bubbles: true }));
    return { w, log, body: body || '' };
  };
  let { w } = mk(form);
  await sleep(40);
  const d = w.document;
  const sel = d.getElementById('packages');
  check(sel && sel.hidden === true && sel.tagName === 'SELECT', 'package <select> stays in the form but is hidden');
  check(sel.value === '', 'no bundle is pre-selected: the customer picks one');
  const cards = d.querySelectorAll('#packageList .hs-package');
  check(cards.length === 3, 'every bundle is displayed as a card');
  check(d.querySelector('#packageList .hs-package[aria-pressed="true"]') === null, 'no card is highlighted before a choice');
  check(cards[1].textContent.indexOf('KES 500') === 0 || cards[1].textContent.indexOf('KES 500') > 0, 'price is shown in whole shillings (minor units converted)');
  const methods = d.getElementById('methods');
  check(methods && methods.querySelectorAll('input[type=radio][name=method]').length === 2 && methods.querySelector('select') === null, 'payment methods are a row of tappable tiles, not a drop-down');
  check(methods.querySelector('input[type=radio]:checked') && methods.querySelector('input[type=radio]:checked').value === 'snapcashpay', 'the first listed method is selected by default');
  check(methods.querySelectorAll('.hs-method .hs-mlogo').length === 2 && methods.querySelectorAll('.hs-method .hs-method-name').length === 2, 'every method shows its logo and its name');
  check(d.getElementById('channelWrap').hidden === false && d.querySelectorAll('#channelWrap [data-rail]').length === 2, 'a method that collects on two networks offers both as tap-to-select rails');
  const airtel = d.querySelector('#channelWrap [data-rail="airtel"]'); airtel.click();
  check(new w.FormData(d.getElementById('checkoutForm')).get('channel') === 'airtel' && airtel.classList.contains('on') && airtel.getAttribute('aria-checked') === 'true', 'tapping a rail selects it');
  cards[1].click();
  check(sel.value === '2' && cards[1].getAttribute('aria-pressed') === 'true' && cards[0].getAttribute('aria-pressed') === 'false', 'tapping a bundle selects it (and only it)');
  const filtered = methods.querySelectorAll('input[type=radio][name=method]');
  check(filtered.length === 1 && filtered[0].value === 'snapcashpay' && filtered[0].checked, 'only the methods enabled for that bundle stay listed, still selectable');
  cards[0].click();
  const again = methods.querySelectorAll('input[type=radio][name=method]');
  check(again.length === 2 && again[0].checked, 'switching bundles rebuilds the method row and keeps the choice');
  // Tapping the tile itself (the label, not the hidden radio) is what a customer does.
  const tile = methods.querySelectorAll('.hs-method')[1]; tile.click();
  const fd = new w.FormData(d.getElementById('checkoutForm'));
  check(fd.get('method') === 'mpesa_paybill' && tile.classList.contains('on') && methods.querySelectorAll('.hs-method.on').length === 1 && again[1].checked, 'tapping a method tile selects it — and only it');
  check(d.getElementById('channelWrap').hidden === true, 'manual methods do not show the rail picker');
  // The top-up form (More → Top-up) picks its method the same way: tiles, never a drop-down.
  d.querySelector('[data-hs-tab="topup"]').click();
  await sleep(30);
  const tm = d.getElementById('topupMethods');
  check(tm && tm.querySelector('select') === null && tm.querySelectorAll('input[type=radio][name=method]').length === 2 && tm.querySelectorAll('.hs-method .hs-mlogo').length === 2 && tm.querySelectorAll('.hs-method .hs-method-name').length === 2, 'top-up: payment methods are a row of logo + name tiles, not a drop-down');
  const tTile = tm.querySelectorAll('.hs-method')[1]; tTile.click();
  const tfd = new w.FormData(d.getElementById('topupForm'));
  check(tfd.get('method') === 'mpesa_paybill' && tTile.classList.contains('on') && tm.querySelectorAll('.hs-method.on').length === 1, 'top-up: tapping a method tile selects it — and only it');
  check(d.getElementById('topupRails').hidden === true && tfd.get('channel') === 'mpesa', 'top-up: a manual method hides the rail pills and still submits M-Pesa');
  tm.querySelectorAll('.hs-method')[0].click();
  check(d.getElementById('topupRails').hidden === false && d.querySelectorAll('#topupRails [data-rail]').length === 2, 'top-up: a method that collects on two networks offers both rails as pills');
  d.querySelector('#topupRails [data-rail="airtel"]').click();
  check(new w.FormData(d.getElementById('topupForm')).get('channel') === 'airtel', 'top-up: tapping a rail selects it');
  // store layout: an "All bundles" tab and nothing hidden until a category is chosen
  let st = mk(store);
  await sleep(40);
  const tabs = st.w.document.querySelectorAll('#storeTabs [data-cat]');
  check(tabs.length === 3 && tabs[0].textContent === 'All bundles' && tabs[0].classList.contains('active'), 'store layout: "All bundles" tab first and active');
  check(st.w.document.querySelectorAll('#packageList .hs-store-card:not([hidden])').length === 3, 'store layout: every bundle visible at once');
  tabs[1].click();
  check(st.w.document.querySelectorAll('#packageList .hs-store-card:not([hidden])').length === 1 && st.w.document.getElementById('packages').value === '1', 'store layout: a category tab narrows the grid and selects its first bundle');
}


// The sign-in page: the real Blade view is resolved for one mode, its real inline script runs, and the real
// button is clicked. A password shorter than twelve characters must still reach the server, and every
// blocked or failed attempt must leave a visible sentence on the page.
function renderAuthView(mode, custom) {
  const src = fs.readFileSync(path.join(REPO, 'resources/views/auth.blade.php'), 'utf8');
  const tag = src.match(/<script nonce="[^"]*">/);
  const end = src.indexOf('</script>', tag.index);
  const script = src.slice(tag.index + tag[0].length, end).replace(/@json\(\$mode\)/g, JSON.stringify(mode));
  // The view reads its brand from CustomDomain::brandForView(); on a reseller's domain that is the reseller's name.
  const brand = { custom: !!custom, name: custom ? 'Kahawa Mtaani' : 'RemitOva', logo_url: '', primary: '#0754e8', tagline: 'Fast · Reliable · Affordable' };
  const cond = (c) => new Function('$mode', '$cdBrand', 'return (' + c + ');')(mode, brand);
  const markup = src.slice(0, tag.index) + src.slice(end);
  const parts = markup.split(/(@(?:if|elseif|else|endif)\b(?:\([^)]*\))?)/);
  const out = []; const stack = []; let emit = true;
  for (const t of parts) {
    const m = /^@(if|elseif)\((.*)\)$/.exec(t);
    if (t === '@endif') { emit = stack.pop().parent; }
    else if (t === '@else') { const f = stack[stack.length - 1]; emit = f.parent && !f.taken; f.taken = true; }
    else if (m && m[1] === 'if') { const f = { parent: emit, taken: emit && cond(m[2]) }; stack.push(f); emit = f.taken; }
    else if (m) { const f = stack[stack.length - 1]; emit = f.parent && !f.taken && cond(m[2]); f.taken = f.taken || emit; }
    else if (emit) out.push(t);
  }
  const securityQuestionsSource = fs.readFileSync(path.join(REPO, 'app/Support/SecurityQuestions.php'), 'utf8');
  const securityQuestions = [...securityQuestionsSource.matchAll(/^\s*'([a-z_]+)'\s*=>\s*'([^']*)',?\s*$/gm)];
  const html = out.join('')
    .replace(/@foreach\([^)]*SecurityQuestions::options\(\)[^)]*\)([\s\S]*?)@endforeach/g, (_, template) => securityQuestions.map((match) => template
      .replace(/\{\{\s*\$key\s*\}\}/g, match[1])
      .replace(/\{\{\s*\$question\s*\}\}/g, match[2])).join(''))
    .replace(/@php[\s\S]*?@endphp/g, '')
    .replace(/\{\{(.*?)\}\}/g, (_, e) => { try { return String(cond(e)); } catch (err) { return ''; } });
  return { html, script };
}

async function paymentHistory() {
  console.log('--- console-reseller.js (tenant payment history, filters, pagination, CSV)');
  const html = '<!doctype html><html><body data-console-section="reports"><section class="panel" data-panel-section="reports"><h2>Reports</h2>'
    + '<form id="paymentHistoryFilter"><input name="search"><input name="provider"><select name="status"><option value="">Any</option><option value="pending">Pending</option></select><input name="from"><input name="to"><button type="submit">Load</button></form>'
    + '<button type="button" id="paymentHistoryCsv">Download CSV</button><div id="paymentHistoryRows"></div></section></body></html>';
  const dom = new JSDOM(html, { url: 'https://netbill.test/reseller/reports', runScripts: 'outside-only', pretendToBeVisual: true });
  const w = dom.window, d = w.document, calls = [], downloads = [], revoked = [];
  w.sessionStorage.setItem('netbill_token', 'reseller-token');
  w.resellerWorkspaceReady = Promise.resolve(true);
  const esc = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
  const table = (rows, columns) => '<table><thead><tr>' + columns.map((column) => '<th>' + esc(column[1]) + '</th>').join('') + '</tr></thead><tbody>'
    + rows.map((row) => '<tr>' + columns.map((column) => { const value = typeof column[0] === 'function' ? column[0](row) : row[column[0]]; return '<td>' + (value && value.__html ? value.__html : esc(value)) + '</td>'; }).join('') + '</tr>').join('') + '</tbody></table>';
  w.CRUD = {
    esc, table,
    api: (base) => async (path, options) => {
      calls.push({ url: base + path, options: options || {} });
      const url = new URL(path, 'https://netbill.test'), page = Number(url.searchParams.get('page') || 1);
      return { data: [{ reference: page === 1 ? 'PAY-001' : 'PAY-002', provider: 'mpesa_stk', status: 'pending', amount_minor: 12500, currency: 'KES', phone: '+254712345678', package: 'Night bundle', created_at: '2026-12-07 10:30:00', webhook_count: 1, latest_webhook_status: 'processed', latest_webhook_at: '2026-12-07 10:31:00' }], current_page: page, last_page: 2, total: 21 };
    },
  };
  w.fetch = async (url, options) => { downloads.push({ url: String(url), options }); return { ok: true, status: 200, blob: async () => new w.Blob(['reference\\nPAY-001'], { type: 'text/csv' }) }; };
  w.URL.createObjectURL = () => 'blob:payment-history';
  w.URL.revokeObjectURL = (url) => revoked.push(url);
  w.HTMLAnchorElement.prototype.click = function () { downloads.push({ download: this.download, href: this.href, attached: this.isConnected }); };
  w.eval(fs.readFileSync(path.join(REPO, 'public/assets/console-reseller.js'), 'utf8'));
  await sleep(30);
  const initial = calls.find((call) => call.url.indexOf('/reports/payments?') >= 0);
  check(initial && new URL(initial.url, 'https://netbill.test').searchParams.get('page') === '1'
    && new URL(initial.url, 'https://netbill.test').searchParams.get('per_page') === '20',
    'the reports section requests only the first page of recent payment history');
  const box = d.getElementById('paymentHistoryRows');
  check(box.textContent.includes('PAY-001') && box.textContent.includes('processed') && box.textContent.includes('Night bundle')
    && box.querySelectorAll('table tbody tr').length === 1,
    'payment rows and the non-sensitive webhook summary are rendered');
  check(!box.querySelector('script, img') && !box.textContent.includes('raw_body') && !box.textContent.includes('credentials'),
    'callback payloads and credential fields are not displayed');

  const form = d.getElementById('paymentHistoryFilter');
  form.elements.search.value = 'REF 42'; form.elements.provider.value = 'mpesa_stk'; form.elements.status.value = 'pending';
  form.elements.from.value = '2026-12-01'; form.elements.to.value = '2026-12-07';
  form.dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
  await sleep(20);
  const filtered = calls[calls.length - 1], filterUrl = new URL(filtered.url, 'https://netbill.test');
  check(filterUrl.pathname === '/api/reseller/reports/payments' && filterUrl.searchParams.get('search') === 'REF 42'
    && filterUrl.searchParams.get('provider') === 'mpesa_stk' && filterUrl.searchParams.get('status') === 'pending'
    && filterUrl.searchParams.get('from') === '2026-12-01' && filterUrl.searchParams.get('to') === '2026-12-07'
    && filterUrl.searchParams.get('page') === '1',
    'search, provider, status and date filters are passed to the tenant-scoped API');
  d.getElementById('paymentHistoryNext').click();
  await sleep(20);
  const paged = new URL(calls[calls.length - 1].url, 'https://netbill.test');
  check(paged.searchParams.get('page') === '2' && paged.searchParams.get('provider') === 'mpesa_stk' && box.textContent.includes('PAY-002'),
    'pagination preserves active filters and displays the next page');
  d.getElementById('paymentHistoryCsv').click();
  await sleep(20);
  const csv = downloads.find((entry) => entry.url && entry.url.indexOf('/api/reseller/reports/payments.csv?') === 0);
  const csvUrl = new URL(csv.url, 'https://netbill.test');
  const anchor = downloads.find((entry) => entry.download === 'billing-payments.csv');
  check(csvUrl.searchParams.get('search') === 'REF 42' && csvUrl.searchParams.get('provider') === 'mpesa_stk'
    && csv.options.headers.Authorization === 'Bearer reseller-token' && csv.options.headers.Accept === 'text/csv',
    'CSV export uses the same filters and sends the reseller bearer token');
  check(anchor && anchor.href === 'blob:payment-history' && anchor.attached && !d.querySelector('a[download="billing-payments.csv"]'),
    'CSV is downloaded through a temporary attached link that is removed afterward');
  await sleep(1020);
  check(revoked.includes('blob:payment-history'), 'the payment-history object URL is revoked after the download starts');
  dom.window.close();
}

async function consoleCoreLoaders() {
  console.log('--- console-core.js (section-scoped billing and package loaders)');
  const html = '<!doctype html><html><body><div id="consoleLoadError" hidden></div>'
    + '<form id="packageFilter"></form><div id="packageCategoryPie"></div><div id="packageDurationPie"></div><div id="packageList"></div>'
    + '<select id="voucherPackage"></select><select id="inventoryPackage"><option value="">Any package</option></select>'
    + '<form id="voucherFilter"></form><div id="voucherInventory"></div><form id="salesPointFilter"></form><div id="salesPointList"></div>'
    + '</body></html>';
  const dom = new JSDOM(html, { url: 'https://netbill.test/reseller/packages', runScripts: 'outside-only', pretendToBeVisual: true });
  const w = dom.window, calls = [], billing = [];
  w.CRUD = { esc: (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch])), table: () => '<table></table>' };
  w.api = async (path) => {
    calls.push(path);
    if (path.indexOf('/packages') >= 0) return { data: [{ id: 7, name: 'Night bundle', category: 'Night', badge: '', is_trial: false, bonus_after_purchases: 0, speed_mbps: 10, currency: 'KES', price_minor: 12500, validity_minutes: 720, enabled: true }] };
    if (path.indexOf('/vouchers') >= 0) return { data: [] };
    if (path.indexOf('/sales-points') >= 0) return { data: [{ id: 2, name: 'Kahawa Mall', slug: 'kahawa-mall', address: '', status: 'active' }] };
    throw new Error('Unexpected API request: ' + path);
  };
  w.money = (value) => String(value / 100);
  w.fmtValidity = (value) => String(value) + ' min';
  w.ovPie = () => {};
  w.ovCountBy = () => [];
  w.togglePackage = () => {};
  w.beginPackageEdit = () => {};
  ['loadInvoiceSettings', 'loadBankCatalog', 'loadInvoiceClients', 'loadInvoices', 'loadEtimsSettings', 'loadPlatformSubscription'].forEach((name) => { w[name] = () => billing.push(name); });
  ['loadOverview', 'loadClients', 'loadPrivacyRequests', 'loadTickets', 'loadRouters', 'loadLiveSessions', 'loadPaymentMethods', 'loadAggregators', 'loadSmsLogs', 'loadSmsCredentialFields', 'loadWhatsapp', 'loadTemplates', 'loadCampaigns', 'loadBusinessReport', 'loadBreakdown', 'loadReconciliation', 'loadTeam', 'loadLegacyAll'].forEach((name) => { w[name] = () => {}; });
  w.eval(fs.readFileSync(path.join(REPO, 'public/assets/console-core.js'), 'utf8'));
  await w.CONSOLE_CORE.start('billing');
  check(billing.length === 6 && billing.includes('loadInvoices') && billing.includes('loadPlatformSubscription'),
    'billing startup calls the billing loaders without starting unrelated console sections');
  calls.length = 0;
  await w.CONSOLE_CORE.start('packages');
  check(calls.length === 3 && calls.some((path) => path.indexOf('/packages') >= 0)
    && calls.some((path) => path.indexOf('/vouchers') >= 0) && calls.some((path) => path.indexOf('/sales-points') >= 0),
    'package startup loads packages, voucher inventory and sales points only');
  check(w.document.querySelector('#packageList').textContent.includes('Night bundle')
    && w.document.querySelector('#voucherPackage option').value === '7'
    && w.document.querySelector('#salesPointList').textContent.includes('Kahawa Mall'),
    'package and related selectors render their scoped data');
  const dashboard = fs.readFileSync(path.join(REPO, 'resources/views/dashboard.blade.php'), 'utf8');
  check(/if\s*\(section\s*===\s*'packages'\)\s*startupLoaders\.push\(loadShapingProfiles\)/.test(dashboard),
    'the shaping-profile lookup is wired only to the packages section');
  dom.window.close();
}

async function hotspotTemplateSectionGate() {
  console.log('--- hotspot-templates.js (themes-page-only startup)');
  const code = fs.readFileSync(path.join(REPO, 'public/assets/portal/hotspot-templates.js'), 'utf8');
  const run = async (section) => {
    const dom = new JSDOM('<!doctype html><html><body data-console-section="' + section + '"><div id="tplGrid"></div><div id="tplCats"></div></body></html>',
      { url: 'https://netbill.test/reseller/' + section, runScripts: 'outside-only', pretendToBeVisual: true });
    const w = dom.window, calls = [];
    w.sessionStorage.setItem('netbill_token', 'reseller-token');
    w.resellerWorkspaceReady = Promise.resolve(true);
    w.fetch = async (url, options) => {
      calls.push({ url: String(url), options });
      return { ok: true, status: 200, json: async () => url === '/api/reseller/hotspot-templates'
        ? { templates: [{ id: 'clean', name: 'Clean', category: 'General', description: 'Simple portal', layout: 'simple', skin: 'light', image: '', primary: '#102030', accent: '#405060' }], fields: {} }
        : { data: [] } };
    };
    w.eval(code);
    await sleep(30);
    const result = { calls, cards: w.document.querySelectorAll('[data-template]').length };
    dom.window.close();
    return result;
  };
  const dashboard = await run('dashboard'), themes = await run('themes');
  check(dashboard.calls.length === 0, 'the template library does not load from unrelated console sections');
  check(themes.calls.length === 2 && themes.calls.some((call) => call.url === '/api/reseller/hotspot-templates')
    && themes.calls.some((call) => call.url === '/api/reseller/sales-points') && themes.cards === 1,
    'the themes section loads its template gallery and sales points');
}

async function authPage() {
  console.log('--- auth.blade.php (sign-in button)');
  const view = renderAuthView('login');
  const nav = [];
  const vc = new (require('jsdom').VirtualConsole)();
  vc.on('jsdomError', (e) => { if (/Not implemented/.test(e.message)) nav.push(e.message); });
  const dom = new JSDOM(view.html, { url: 'https://netbill.test/login', runScripts: 'outside-only', pretendToBeVisual: true, virtualConsole: vc });
  const w = dom.window; const d = w.document; const calls = [];
  let reply = { status: 200, body: '{"token":"tok-1","redirect":"/dashboard"}' };
  let release = null;
  w.fetch = (url, opts) => {
    calls.push({ url: String(url), method: opts.method, headers: opts.headers, body: JSON.parse(opts.body) });
    const r = reply;
    const done = Promise.resolve({ ok: r.status < 400, status: r.status, text: () => Promise.resolve(r.body) });
    return release ? new Promise((res) => { release = () => res(done); }) : done;
  };
  w.eval(view.script);
  const form = d.getElementById('authForm'), pw = d.getElementById('password'), em = d.getElementById('email'), btn = d.getElementById('submitBtn'), msg = d.getElementById('message');
  check(form && form.noValidate === true && form.method.toLowerCase() === 'post', 'sign-in form: browser validation cannot swallow the click, and a scriptless submit never puts the password in the URL');
  check(pw && pw.minLength === -1 && pw.maxLength === 200 && pw.type === 'password', 'sign-in password field: no client-side length floor (the server accepts any length up to 200)');
  check(btn && btn.type === 'submit' && btn.closest('#authForm') === form, 'the button is a submit button inside the form');
  check(d.querySelector('noscript') !== null, 'a browser without JavaScript is told why signing in is disabled');

  em.value = 'eva@example.com'; pw.value = 'wifi2026';   // eight characters
  btn.click(); await sleep(20);
  check(calls.length === 1 && calls[0].url === '/api/login' && calls[0].method === 'POST' && calls[0].body.email === 'eva@example.com' && calls[0].body.password === 'wifi2026' && calls[0].headers['Content-Type'] === 'application/json',
    'an eight-character password is sent to /api/login as JSON');
  check(w.sessionStorage.getItem('netbill_token') === 'tok-1' && nav.length === 1 && btn.disabled === false && btn.textContent === 'Sign in securely',
    'a token is stored, the console is opened, and the button is usable again');

  // in flight: one request at a time
  calls.length = 0; nav.length = 0; w.sessionStorage.removeItem('netbill_token');
  release = () => {};
  btn.click(); await sleep(5);
  const busyLabel = btn.textContent; btn.click(); await sleep(5);
  check(btn.disabled === true && busyLabel === 'Signing in…' && calls.length === 1, 'while the request is in flight the button is disabled and says so (a double tap sends one request)');
  release(); await sleep(20); release = null;
  check(btn.disabled === false && btn.textContent === 'Sign in securely' && w.sessionStorage.getItem('netbill_token') === 'tok-1', 'the button comes back after a slow reply');

  // server answers with a message
  calls.length = 0; nav.length = 0; w.sessionStorage.removeItem('netbill_token');
  reply = { status: 401, body: '{"message":"Invalid email or password"}' };
  btn.click(); await sleep(20);
  check(calls.length === 1 && msg.textContent === 'Invalid email or password', 'a rejected sign-in shows the server\'s sentence');

  // server answers with something that is not JSON (an error page)
  reply = { status: 500, body: '<!doctype html><title>Server Error</title>' };
  btn.click(); await sleep(20);
  check(/500/.test(msg.textContent) && !/Unable to connect/.test(msg.textContent), 'an unreadable server answer reports the status instead of "unable to connect"');

  // a field the browser itself rejects
  calls.length = 0; em.value = ''; pw.value = 'wifi2026';
  btn.click(); await sleep(20);
  check(calls.length === 0 && msg.textContent === 'Enter your email address.', 'a missing e-mail is explained on the page and nothing is sent');
  em.value = 'not-an-email';
  btn.click(); await sleep(20);
  check(calls.length === 0 && /valid email address/.test(msg.textContent), 'a malformed e-mail is explained on the page');
  em.value = 'eva@example.com'; pw.value = '';
  btn.click(); await sleep(20);
  check(calls.length === 0 && msg.textContent === 'Enter your password.', 'a missing password is explained on the page');

  // storage blocked: the handler must still be attached and say what is wrong
  const dom2 = new JSDOM(view.html, { url: 'https://netbill.test/login', runScripts: 'outside-only', pretendToBeVisual: true, virtualConsole: vc });
  const w2 = dom2.window; const calls2 = [];
  Object.defineProperty(w2, 'sessionStorage', { configurable: true, get() { throw new Error('SecurityError'); } });
  w2.fetch = (url, opts) => { calls2.push({ url: String(url), body: JSON.parse(opts.body) }); return Promise.resolve({ ok: true, status: 200, text: () => Promise.resolve('{"token":"tok-2","redirect":"/dashboard"}') }); };
  w2.eval(view.script);
  w2.document.getElementById('email').value = 'eva@example.com'; w2.document.getElementById('password').value = 'wifi2026';
  w2.document.getElementById('submitBtn').click(); await sleep(20);
  check(calls2.length === 1 && calls2[0].url === '/api/login' && /blocking site data/.test(w2.document.getElementById('message').textContent),
    'with site storage blocked the button still signs in and explains that the session cannot be kept');

  const registrationBlockedView = renderAuthView('register');
  const regBlocked = new JSDOM(registrationBlockedView.html, { url: 'https://netbill.test/register', runScripts: 'outside-only', pretendToBeVisual: true });
  const rbw = regBlocked.window, navBlocked = [];
  Object.defineProperty(rbw, 'sessionStorage', { configurable: true, get() { throw new Error('SecurityError'); } });
  rbw.fetch = () => Promise.resolve({ ok: false, status: 503, text: () => Promise.resolve('{"user_id":42,"verification_required":true,"message":"Could not deliver."}') });
  const locationStub = { search: '', current: 'https://netbill.test/register' };
  Object.defineProperty(locationStub, 'href', { get() { return this.current; }, set(value) { this.current = value; navBlocked.push(value); } });
  rbw.eval('(function(location){' + registrationBlockedView.script + '})')(locationStub);
  rbw.document.getElementById('name').value = 'Umoja Hotspots'; rbw.document.getElementById('phone').value = '+254712345678';
  rbw.document.getElementById('email').value = 'umoja@example.test'; rbw.document.getElementById('security_question').value = 'first_school';
  rbw.document.getElementById('security_answer').value = 'Mangu Primary'; rbw.document.getElementById('password').value = 'correct-horse-battery';
  rbw.document.getElementById('password_confirmation').value = 'correct-horse-battery';
  rbw.document.getElementById('submitBtn').click(); await sleep(20);
  check(navBlocked.length === 1 && navBlocked[0] === '/verify?user_id=42',
    'if storage is blocked after registration, the verification account id is carried to the resend screen');
  regBlocked.window.close();

  // on a reseller's own domain the same view carries the reseller's name and no platform sign-up link
  const own = new JSDOM(renderAuthView('login', true).html).window.document;
  check(own.querySelector('.brand b').textContent === 'Kahawa Mtaani' && own.querySelector('.brand i') === null
    && own.querySelector('a[href="/register"]') === null && own.querySelector('.back').textContent.indexOf('Kahawa Mtaani') >= 0
    && own.title === 'Client login · Kahawa Mtaani',
    'on a reseller domain the sign-in page shows the reseller\'s name, not the platform\'s');

  // the register form keeps its own floor
  const reg = renderAuthView('register');
  const d3 = new JSDOM(reg.html).window.document;
  check(d3.getElementById('password').getAttribute('minlength') === '12' && d3.getElementById('password').minLength === 12
    && d3.getElementById('password_confirmation').getAttribute('minlength') === '12' && d3.getElementById('submitBtn').textContent === 'Create account',
    'the sign-up form still asks for a 12-character password (attribute written out, not echoed through Blade)');
  check(/minlength="12"/.test(reg.html) && !/&quot;/.test(reg.html), 'no attribute on the sign-up form is mangled by escaping');
  check(d3.getElementById('security_question')?.required === true && d3.querySelectorAll('#security_question option').length === 11
    && d3.getElementById('security_answer')?.required === true && d3.getElementById('security_answer').maxLength === 120,
    'registration offers ten recovery questions and requires a bounded private answer');

  // Verification-off registration returns a token immediately and must not send the new user to /verify.
  const regDom = new JSDOM(reg.html, { url: 'https://netbill.test/register', runScripts: 'outside-only', pretendToBeVisual: true, virtualConsole: vc });
  const rw = regDom.window, rd = rw.document, regCalls = [];
  rw.fetch = (url, opts) => { regCalls.push({ url: String(url), body: JSON.parse(opts.body) }); return Promise.resolve({ ok: true, status: 201, text: () => Promise.resolve('{"user_id":8,"verification_required":false,"token":"reg-token","redirect":"/dashboard"}') }); };
  rw.eval(reg.script);
  rd.getElementById('name').value = 'Umoja Hotspots'; rd.getElementById('phone').value = '+254712345678';
  rd.getElementById('email').value = 'umoja@example.test'; rd.getElementById('security_question').value = 'first_school';
  rd.getElementById('security_answer').value = 'Mangu Primary'; rd.getElementById('password').value = 'correct-horse-battery';
  rd.getElementById('password_confirmation').value = 'correct-horse-battery';
  rd.getElementById('submitBtn').click(); await sleep(20);
  check(regCalls.length === 1 && regCalls[0].url === '/api/register' && rw.sessionStorage.getItem('netbill_token') === 'reg-token'
    && rw.sessionStorage.getItem('otp_user_id') === null,
    'when verification is disabled, sign-up stores the returned token instead of redirecting to the verification form');

  const mfaSource = fs.readFileSync(path.join(REPO, 'resources/views/mfa.blade.php'), 'utf8');
  check(/name="code"/.test(mfaSource) && !/name="recovery_code"/.test(mfaSource) && /href="\/recover-2fa"/.test(mfaSource),
    'the two-factor challenge shows only an authenticator code; account recovery is a separate page');
}

// The page a social sign-in callback lands on: the view's own script runs and the single-use ticket is exchanged
// over POST. Only `location` is a stub (jsdom cannot navigate) so that the destination can be checked; the ticket
// must leave the address bar at once, a second factor must never be skipped, and a refused exchange must say why.
async function otpVerificationPage() {
  console.log('--- auth.blade.php (OTP resend and verification)');
  const render = () => renderAuthView('verify');
  const resendView = render(), resendDom = new JSDOM(resendView.html, { url: 'https://netbill.test/verify', runScripts: 'outside-only', pretendToBeVisual: true });
  const rw = resendDom.window, resendCalls = [];
  rw.sessionStorage.setItem('otp_user_id', '8');
  rw.sessionStorage.setItem('otp_notice', 'The verification code could not be delivered. Use Resend code shortly.');
  rw.fetch = async (url, options) => { resendCalls.push({ url: String(url), body: JSON.parse(options.body) }); return { ok: true, status: 202, json: async () => ({ message: 'If the account is eligible, delivery was attempted to its registered contact. Check both your phone and email; a still-valid recent code may need one minute before it can be resent.' }) }; };
  rw.eval(resendView.script);
  check(rw.document.getElementById('message').textContent === 'The verification code could not be delivered. Use Resend code shortly.'
    && rw.sessionStorage.getItem('otp_notice') === null, 'the verification page displays and consumes a delivery-status notice');
  rw.document.getElementById('resend').click();
  await sleep(20);
  check(resendCalls.length === 1 && resendCalls[0].url === '/api/otp/send' && resendCalls[0].body.user_id === '8'
    && /If the account is eligible/.test(rw.document.getElementById('message').textContent),
    'resend requests a code for the current verification flow without exposing delivery details');
  resendDom.window.close();

  const fallbackView = render(), fallbackDom = new JSDOM(fallbackView.html, { url: 'https://netbill.test/verify?user_id=19', runScripts: 'outside-only', pretendToBeVisual: true });
  const fw = fallbackDom.window, fallbackCalls = [];
  Object.defineProperty(fw, 'sessionStorage', { configurable: true, get() { throw new Error('SecurityError'); } });
  fw.fetch = async (url, options) => { fallbackCalls.push({ url: String(url), body: JSON.parse(options.body) }); return { ok: true, status: 202, json: async () => ({ message: 'Request received.' }) }; };
  fw.eval(fallbackView.script);
  fw.document.getElementById('resend').click();
  await sleep(20);
  check(fallbackCalls.length === 1 && fallbackCalls[0].url === '/api/otp/send' && fallbackCalls[0].body.user_id === '19',
    'the resend trigger uses the verification URL fallback when browser storage is blocked');
  fallbackDom.window.close();

  const verifyView = render(), quiet = new (require('jsdom').VirtualConsole)();
  quiet.on('jsdomError', () => {});
  const verifyDom = new JSDOM(verifyView.html, { url: 'https://netbill.test/verify', runScripts: 'outside-only', pretendToBeVisual: true, virtualConsole: quiet });
  const vw = verifyDom.window, verifyCalls = [];
  vw.sessionStorage.setItem('otp_user_id', '8');
  vw.fetch = async (url, options) => { verifyCalls.push({ url: String(url), body: JSON.parse(options.body) }); return { ok: true, status: 200, text: async () => '{"token":"verified-session","redirect":"/dashboard"}' }; };
  vw.eval(verifyView.script);
  vw.document.getElementById('code').value = '123456';
  vw.document.getElementById('submitBtn').click();
  await sleep(20);
  check(verifyCalls.length === 1 && verifyCalls[0].url === '/api/otp/verify' && verifyCalls[0].body.user_id === '8' && verifyCalls[0].body.code === '123456',
    'verification posts the six-digit code with the pending account id');
  check(vw.sessionStorage.getItem('netbill_token') === 'verified-session' && vw.sessionStorage.getItem('otp_user_id') === null,
    'successful verification stores a session token and clears the pending OTP account');
  verifyDom.window.close();
}

async function passwordResetPage() {
  console.log('--- password-reset.blade.php (forgot and reset requests)');
  const source = fs.readFileSync(path.join(REPO, 'resources/views/password-reset.blade.php'), 'utf8');
  const tag = source.match(/<script nonce="[^"]*">/), end = source.indexOf('</script>', tag.index);
  const scriptFor = (token) => source.slice(tag.index + tag[0].length, end).replace(/@json\(\$token\)/g, JSON.stringify(token));
  const markup = '<!doctype html><html><body><form id="resetForm"><input id="email" name="email" type="email">'
    + '<input type="hidden" id="token"><input id="password" name="password" type="password"><input id="confirmation" name="password_confirmation" type="password">'
    + '<button>Continue</button><div id="message"></div></form></body></html>';

  const forgot = new JSDOM(markup, { url: 'https://netbill.test/forgot-password', runScripts: 'outside-only', pretendToBeVisual: true });
  const fw = forgot.window, forgotCalls = [];
  fw.fetch = async (url, options) => { forgotCalls.push({ url: String(url), body: JSON.parse(options.body) }); return { ok: true, status: 202, json: async () => ({ message: 'If a verified account exists for that email, password reset instructions will be sent.' }) }; };
  fw.eval(scriptFor(''));
  fw.document.getElementById('email').value = 'user@example.test';
  fw.document.querySelector('button').click();
  await sleep(20);
  check(forgotCalls.length === 1 && forgotCalls[0].url === '/api/password/forgot'
    && JSON.stringify(forgotCalls[0].body) === JSON.stringify({ email: 'user@example.test' })
    && /If a verified account exists/.test(fw.document.getElementById('message').textContent),
    'forgot-password submits only the e-mail and displays the non-enumerating response');
  forgot.window.close();

  const reset = new JSDOM(markup, { url: 'https://netbill.test/reset-password', runScripts: 'outside-only', pretendToBeVisual: true });
  const pw = reset.window, resetCalls = [];
  pw.fetch = async (url, options) => { resetCalls.push({ url: String(url), body: JSON.parse(options.body) }); return { ok: true, status: 200, json: async () => ({ reset: true, message: 'Password updated. Sign in again with your new password.' }) }; };
  pw.eval(scriptFor('R'.repeat(64)));
  pw.document.getElementById('email').value = 'user@example.test';
  pw.document.getElementById('password').value = 'new-strong-wifi-password-2026';
  pw.document.getElementById('confirmation').value = 'new-strong-wifi-password-2026';
  pw.document.querySelector('button').click();
  await sleep(20);
  check(resetCalls.length === 1 && resetCalls[0].url === '/api/password/reset'
    && resetCalls[0].body.token === 'R'.repeat(64) && resetCalls[0].body.password_confirmation === resetCalls[0].body.password,
    'reset submits the one-time token and matching new-password fields');
  check(pw.document.getElementById('message').textContent.includes('Password updated')
    && [...pw.document.querySelectorAll('input,button')].every((field) => field.disabled),
    'a successful reset confirms the change and disables the one-time form');
  reset.window.close();
}

async function socialFinishPage() {
  console.log('--- social-finish.blade.php (single-use ticket exchange)');
  const src = fs.readFileSync(path.join(REPO, 'resources/views/social-finish.blade.php'), 'utf8');
  const tag = src.match(/<script nonce="[^"]*">/);
  const end = src.indexOf('</script>', tag.index);
  const script = src.slice(tag.index + tag[0].length, end);
  const html = src.slice(0, tag.index) + src.slice(end + '</script>'.length);
  const run = async (search, reply, blockStorage) => {
    const dom = new JSDOM(html, { url: 'https://netbill.test/auth/social/finish' + search, runScripts: 'outside-only', pretendToBeVisual: true });
    const w = dom.window; const calls = []; const nav = [];
    if (blockStorage) { Object.defineProperty(w, 'sessionStorage', { configurable: true, get() { throw new Error('SecurityError'); } }); }
    w.fetch = (url, opts) => {
      calls.push({ url: String(url), method: opts.method, headers: opts.headers, body: opts.body ? JSON.parse(opts.body) : null });
      return Promise.resolve({ ok: reply.status < 400, status: reply.status, text: () => Promise.resolve(reply.body) });
    };
    const location = { search, pathname: '/auth/social/finish', href: 'https://netbill.test/auth/social/finish' + search, replace: (u) => nav.push(u), assign: (u) => nav.push(u) };
    w.eval('(function(location){' + script + '})')(location);
    await sleep(20);
    let token = null;
    try { token = w.sessionStorage.getItem('netbill_token'); } catch (e) { /* storage is blocked in this run */ }
    return { w, calls, nav, msg: w.document.getElementById('msg').textContent, token };
  };
  const ticket = 'T'.repeat(48);

  let r = await run('?ticket=' + ticket, { status: 200, body: '{"token":"tok-social","token_type":"Bearer","redirect":"/dashboard"}' });
  check(r.calls.length === 1 && r.calls[0].url === '/api/auth/social/finish' && r.calls[0].method === 'POST' && r.calls[0].body.ticket === ticket
    && r.calls[0].headers['Content-Type'] === 'application/json' && r.calls[0].headers.Accept === 'application/json',
    'the ticket is exchanged over POST /api/auth/social/finish as JSON (the bearer token never travels in a URL)');
  check(r.w.location.search === '' && r.w.location.href.indexOf('ticket') < 0, 'the ticket is taken out of the address bar before the exchange');
  check(r.token === 'tok-social' && r.nav.length === 1 && r.nav[0] === '/dashboard' && !/could not|incomplete/.test(r.msg),
    'a session token is stored and the browser continues to the page the sign-in asked for');

  r = await run('?ticket=' + ticket, { status: 200, body: '{"token":"tok-2","token_type":"Bearer","redirect":"/reseller/billing"}' });
  check(r.nav.length === 1 && r.nav[0] === '/reseller/billing', 'the redirect the server chooses is followed');

  r = await run('?ticket=' + ticket, { status: 202, body: '{"mfa_required":true,"challenge":"chal-1"}' });
  check(r.nav.length === 1 && r.nav[0] === '/mfa' && r.w.sessionStorage.getItem('mfa_challenge') === 'chal-1' && r.token === null,
    'two-factor is never skipped: the challenge is kept and the browser goes to the two-factor page with no token');

  r = await run('?ticket=' + ticket, { status: 422, body: '{"message":"This sign-in has expired or has already been used. Please sign in again."}' });
  check(r.nav.length === 0 && r.token === null && /expired or has already been used/.test(r.msg), 'a refused ticket (used, expired, unknown) explains itself and signs nobody in');

  r = await run('?ticket=' + ticket, { status: 500, body: '<!doctype html><title>Server Error</title>' });
  check(r.nav.length === 0 && r.token === null && /500/.test(r.msg), 'an unreadable server answer reports the status instead of hanging on the page');

  r = await run('?ticket=' + ticket, { status: 403, body: '{"message":"This network is not allowed to sign in."}' });
  check(r.nav.length === 0 && r.token === null && /not allowed to sign in/.test(r.msg), 'a banned network is told why');

  r = await run('', { status: 200, body: '{"token":"tok-3"}' });
  check(r.calls.length === 0 && /incomplete/.test(r.msg) && r.token === null, 'without a ticket nothing is sent and the page says the link is incomplete');

  r = await run('?ticket=' + ticket, { status: 200, body: '{"token":"tok-4","redirect":"/dashboard"}' }, true);
  check(r.nav.length === 0 && /blocking site data/.test(r.msg), 'with site storage blocked the page explains that the session cannot be kept');
}

// The security page's connected accounts: the view's own script runs against a stubbed API. A provider is connected
// only from here, while signed in; disconnecting asks first; an administrator is told this is not for them.
async function securitySocial() {
  console.log('--- security.blade.php (connected social accounts)');
  const src = fs.readFileSync(path.join(REPO, 'resources/views/security.blade.php'), 'utf8');
  const tag = src.match(/<script nonce="[^"]*">/);
  const end = src.indexOf('</script>', tag.index);
  const script = src.slice(tag.index + tag[0].length, end);
  const html = src.slice(0, tag.index) + src.slice(end + '</script>'.length);
  const run = async (search, opts) => {
    opts = opts || {};
    const dom = new JSDOM(html, { url: 'https://netbill.test/security' + search, runScripts: 'outside-only', pretendToBeVisual: true });
    const w = dom.window; const log = [];
    w.sessionStorage.setItem(opts.admin ? 'netbill_admin_token' : 'netbill_token', 'tok');
    w.confirm = () => opts.confirm !== false;
    let listCalls = 0;
    w.fetch = stubFetch({
      '/api/account/tokens': [],
      '/api/account/social/7': { disconnected: true },
      '/api/account/social': () => {
        listCalls++;
        const body = listCalls === 1
          ? { connections: [{ id: 7, provider: 'google', label: 'Google', email: 'eva@example.com', linked_at: '2026-12-01 10:00:00' }], available: [{ key: 'facebook', label: 'Facebook' }, { key: 'apple', label: 'Apple' }] }
          : { connections: [], available: [{ key: 'facebook', label: 'Facebook' }, { key: 'apple', label: 'Apple' }] };
        return { ok: true, status: 200, headers: { get: () => 'application/json' }, json: async () => body };
      },
      '/api/auth/social/link-intent': { url: 'https://www.facebook.com/v25.0/dialog/oauth?state=abc' },
    }, log);
    const location = { search, href: 'https://netbill.test/security' + search, replace: (u) => { location.replaced = u; } };
    w.eval('(function(location){' + script + '})')(location);
    await sleep(20);
    return { w, d: w.document, log, location, get listCalls() { return listCalls; } };   // read at the time of the check
  };

  let r = await run('?social_linked=google');
  const box = r.d.querySelector('#socialConnections');
  check(/Google/.test(box.textContent) && /eva@example\.com/.test(box.textContent) && /connected 2026-12-01/.test(box.textContent),
    'the connected provider is listed with its e-mail address and the day it was connected');
  check(box.querySelectorAll('[data-social-disconnect]').length === 1 && box.querySelector('[data-social-disconnect="7"]') !== null,
    'each connection has its own disconnect button');
  check(box.querySelectorAll('[data-social-connect]').length === 2 && box.querySelector('[data-social-connect="apple"]').textContent === 'Connect Apple',
    'the providers that can still be connected are offered as buttons');
  check(r.d.querySelector('#socialMessage').textContent === 'Google is now connected to this account.',
    'coming back from a provider says which one was connected');
  const listed = r.log.find((l) => l.url === '/api/account/social');
  check(listed && listed.method === 'GET' && listed.headers.Authorization === 'Bearer tok', 'the list is read with the signed-in account\'s bearer token');

  box.querySelector('[data-social-connect="facebook"]').click(); await sleep(20);
  const intent = r.log.find((l) => l.url === '/api/auth/social/link-intent');
  check(intent && intent.method === 'POST' && intent.body.provider === 'facebook' && intent.headers.Authorization === 'Bearer tok'
    && r.location.href === 'https://www.facebook.com/v25.0/dialog/oauth?state=abc',
    'Connect asks the server for the provider URL (never a provider secret in the page) and the browser is sent there');

  box.querySelector('[data-social-disconnect="7"]').click(); await sleep(20);
  const del = r.log.find((l) => l.url === '/api/account/social/7');
  check(del && del.method === 'DELETE' && del.headers.Authorization === 'Bearer tok' && r.d.querySelector('#socialMessage').textContent === 'Provider disconnected.'
    && r.listCalls === 2 && /No provider is connected/.test(r.d.querySelector('#socialConnections').textContent),
    'Disconnect (after the confirmation) deletes that connection and the list is read again');

  r = await run('', { confirm: false });
  r.d.querySelector('[data-social-disconnect="7"]').click(); await sleep(20);
  check(!r.log.some((l) => l.method === 'DELETE') && r.d.querySelector('#socialMessage').textContent === '', 'answering "cancel" to the confirmation disconnects nothing');

  r = await run('?social_error=other_account');
  check(r.d.querySelector('#socialMessage').textContent === 'That provider account is already connected to a different account.',
    'a provider account that belongs to somebody else is explained');

  r = await run('', { admin: true });
  check(/Administrators sign in with their administrator account/.test(r.d.querySelector('#socialConnections').textContent) && !r.log.some((l) => l.url === '/api/account/social'),
    'an administrator is told social sign-in is for reseller accounts, and nothing is listed');
}

async function richText() {
  console.log('--- rich-text.js (TinyMCE 6.8.3 loader)');
  const code = fs.readFileSync(path.join(REPO, 'public_html/assets/rich-text.js'), 'utf8');
  const stub = (w) => {
    const editors = [];
    const make = (cfg) => {
      const el = cfg.target, body = w.document.createElement('div');
      const ed = {
        id: el.id, cfg, initialized: false, removed: false, notes: [], handlers: [], focused: false,
        getElement: () => el, getBody: () => body,
        on: (names, fn) => { ed.handlers.push([names.split(' '), fn]); },
        setContent: (html) => { body.innerHTML = html; },
        save: () => { el.value = body.innerHTML; },
        remove: () => { ed.removed = true; const i = editors.indexOf(ed); if (i >= 0) editors.splice(i, 1); },
        undoManager: { clear: () => {} }, selection: { select: () => {}, collapse: () => {} },
        notificationManager: { open: (n) => { ed.notes.push(n); } }, focus: () => { ed.focused = true; }, setDirty: () => {},
        fire: (name) => { ed.handlers.forEach(([names, fn]) => { if (names.indexOf(name) >= 0) fn(); }); }
      };
      return ed;
    };
    return {
      editors,
      init: (cfg) => { const ed = make(cfg); editors.push(ed); if (cfg.setup) cfg.setup(ed); ed.initialized = true; if (cfg.init_instance_callback) cfg.init_instance_callback(ed); return Promise.resolve([ed]); },
      get: (id) => (id === undefined ? editors.slice(0) : (editors.filter((e) => e.id === id)[0] || null))
    };
  };
  const html = `<!doctype html><html><head></head><body>
    <form id="f1"><textarea id="plain" name="message" maxlength="12">Karibu\nsana</textarea><textarea id="rich" data-rich="on"><p>Old</p></textarea>
      <textarea id="off" data-rich="off">{"v":1}</textarea><textarea id="ro" readonly>draft</textarea><button type="button" id="btn">Save</button></form>
    <form id="f2"><textarea id="req" required minlength="3"></textarea></form>
    <dialog id="dlg"><form id="f3"><textarea id="inDlg">x</textarea></form></dialog>
    <div id="host"></div></body></html>`;
  const dom = new JSDOM(html, { url: 'https://netbill.test/admin', runScripts: 'outside-only', pretendToBeVisual: true });
  const w = dom.window; w.tinymce = stub(w);
  w.eval(code);
  await sleep(30);
  const d = w.document, t = w.tinymce;
  check(w.NetBillRichText && w.NetBillRichText.version === '6.8.3' && /^https:\/\/cdn\.jsdelivr\.net\/npm\/tinymce@6\.8\.3$/.test(w.NetBillRichText.cdn), 'exposes window.NetBillRichText with the pinned version and jsDelivr base');
  check(t.get().length === 3 && t.get('plain') && t.get('rich') && t.get('req') && !t.get('off') && !t.get('ro') && !t.get('inDlg'),
    'editors start for plain, rich and required text areas; code / readonly boxes and closed dialogs are left alone');
  check(!d.querySelector('#req').hasAttribute('required') && !d.querySelector('#req').hasAttribute('minlength') && d.querySelector('#req').getAttribute('data-rich-required') === '1' && d.querySelector('#req').getAttribute('data-rich-minlength') === '3',
    'an editor takes over required / minlength from the hidden text area');
  check(t.get('plain').cfg.width === '100%' && t.get('plain').cfg.toolbar_mode === 'wrap', 'the editor fills its container and wraps its toolbar');
  check(t.get('plain').cfg.forced_root_block === false && t.get('plain').cfg.paste_as_text === true && t.get('rich').cfg.plugins.indexOf('lists') >= 0 && t.get('plain').cfg.skin === 'oxide',
    'plain text areas get the plain-text configuration, rich ones the full toolbar');
  const plain = d.querySelector('#plain'), plainEd = t.get('plain');
  check(plainEd.getBody().innerHTML === 'Karibu<br>sana' && plain.value === 'Karibu\nsana', 'a plain text area opens with its line breaks and keeps its plain value until it is edited');
  plainEd.getBody().innerHTML = 'Hi<br>World&nbsp;!';
  plainEd.fire('keyup');
  check(plain.value === 'Hi\nWorld !', 'typing in a plain text area writes plain text with line breaks back to the text area');
  plainEd.getBody().innerHTML = 'Hello<br>World&nbsp;!';
  plainEd.fire('keyup');
  check(plainEd.notes.length === 1 && plain.value === 'Hi\nWorld !' && plainEd.getBody().innerHTML === 'Hi<br>World !', 'text longer than maxlength is put back and reported');
  plainEd.getBody().innerHTML = 'Karibu<br>sana<br>';
  plainEd.fire('input');
  check(plain.value === 'Karibu\nsana\n', 'editing inside the limit is kept');
  const rich = d.querySelector('#rich'), richEd = t.get('rich');
  richEd.getBody().innerHTML = '<p>New <strong>text</strong></p>';
  richEd.fire('change');
  check(rich.value === '<p>New <strong>text</strong></p>', 'a rich text area receives the formatted HTML');
  plainEd.getBody().innerHTML = 'Typed';
  d.querySelector('#btn').click();
  check(plain.value === 'Typed', 'a button click flushes the editors before the click handler reads the text area');
  const f2 = d.querySelector('#f2'), reqEd = t.get('req');
  let submitted = 0; f2.addEventListener('submit', () => { submitted++; });
  f2.dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
  check(submitted === 0 && reqEd.notes.length === 1 && reqEd.focused, 'an empty required text area stops the form submit and asks for a value');
  reqEd.getBody().innerHTML = 'ab';
  reqEd.fire('keyup');
  f2.dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
  check(submitted === 0 && reqEd.notes.length === 2, 'a value shorter than minlength also stops the submit');
  reqEd.getBody().innerHTML = 'abc';
  reqEd.fire('keyup');
  f2.dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
  check(submitted === 1 && reqEd.notes.length === 2, 'a filled required text area lets the form submit');
  reqEd.getBody().innerHTML = '<p>One</p><p>Two<br>Three</p><br data-mce-bogus="1"><span data-mce-bogus="all">skip</span>';
  reqEd.fire('keyup');
  check(d.querySelector('#req').value === 'One\nTwo\nThree', 'block elements, bogus line breaks and TinyMCE bookkeeping elements are turned back into plain text');
  const dlg = d.querySelector('#dlg');
  dlg.setAttribute('open', '');
  dlg.dispatchEvent(new w.Event('toggle'));
  await sleep(20);
  check(!!t.get('inDlg'), 'a text area inside a dialog gets its editor when the dialog opens');
  d.querySelector('#host').innerHTML = '<textarea id="dyn">a</textarea>';
  await sleep(80);
  const dyn = t.get('dyn');
  check(!!dyn && dyn.cfg.target === d.querySelector('#dyn'), 'a text area added later gets an editor');
  d.querySelector('#host').innerHTML = '';
  await sleep(80);
  check(!t.get('dyn') && dyn.removed === true, 'the editor of a removed text area is destroyed');
  w.NetBillRichText.set(plain, 'From code\nline 2');
  check(plain.value === 'From code\nline 2' && plainEd.getBody().innerHTML === 'From code<br>line 2', 'set() loads a value into both the text area and its editor');
  d.querySelector('#f1').reset();
  await sleep(20);
  check(plain.value === 'Karibu\nsana' && plainEd.getBody().innerHTML === 'Karibu<br>sana' && rich.value === '<p>Old</p>' && richEd.getBody().innerHTML === '<p>Old</p>',
    'a form reset puts the original text back into the text areas and their editors');
  w.NetBillRichText.set(plain, 'From code\nline 2');
  d.documentElement.setAttribute('data-theme', 'dark');
  await sleep(30);
  check(t.get('plain') && t.get('plain') !== plainEd && t.get('plain').cfg.skin === 'oxide-dark' && t.get('plain').getBody().innerHTML === 'From code<br>line 2',
    'switching the console to the dark theme rebuilds the editors with the dark skin and keeps the text');

  // lazy mode (public forms): nothing is loaded until a visitor uses a text box
  const dom2 = new JSDOM('<!doctype html><html><head></head><body><form id="c"><label>Message<textarea name="message" required minlength="10" maxlength="4000"></textarea></label></form></body></html>',
    { url: 'https://netbill.test/contact', runScripts: 'outside-only', pretendToBeVisual: true });
  const w2 = dom2.window; w2.tinymce = stub(w2);
  Object.defineProperty(w2.document, 'currentScript', { configurable: true, get: () => ({ getAttribute: (n) => (n === 'data-rich-text' ? 'lazy' : null) }) });
  w2.eval(code);
  await sleep(30);
  check(w2.tinymce.get().length === 0, 'lazy pages start no editor');
  const ta2 = w2.document.querySelector('textarea');
  ta2.dispatchEvent(new w2.Event('pointerdown', { bubbles: true }));
  await sleep(30);
  check(w2.tinymce.get().length === 1, 'lazy pages start the editor when the text area is used');

  // the console smoke run must not touch the network
  const dom3 = new JSDOM('<!doctype html><html><head></head><body><textarea id="x">y</textarea></body></html>', { url: 'https://netbill.test/admin', runScripts: 'outside-only', pretendToBeVisual: true });
  const w3 = dom3.window; w3.tinymce = stub(w3);
  w3.sessionStorage.setItem('netbill_console_smoke', '1');
  w3.eval(code);
  await sleep(30);
  check(w3.tinymce.get().length === 0 && !w3.document.querySelector('script[src]'), 'the console smoke run neither starts editors nor loads the editor script');

  // the script tag that loads TinyMCE
  const dom4 = new JSDOM('<!doctype html><html><head></head><body><textarea id="x">y</textarea></body></html>', { url: 'https://netbill.test/admin', runScripts: 'outside-only', pretendToBeVisual: true });
  const w4 = dom4.window;
  w4.eval(code);
  await sleep(30);
  const s = w4.document.querySelector('script[src]');
  check(s && s.src === 'https://cdn.jsdelivr.net/npm/tinymce@6.8.3/tinymce.min.js' && /^sha384-/.test(s.integrity) && s.crossOrigin === 'anonymous',
    'the editor is loaded from jsDelivr with an integrity hash');
  const dom5 = new JSDOM('<!doctype html><html><head></head><body><p>no text area</p></body></html>', { url: 'https://netbill.test/', runScripts: 'outside-only', pretendToBeVisual: true });
  const w5 = dom5.window;
  w5.eval(code);
  await sleep(30);
  check(!w5.document.querySelector('script[src]'), 'a page without a text area downloads nothing');
}

(async () => {
  await consoleExt(); await consoleExtReseller(); await paymentHistory(); await consoleCoreLoaders(); await hotspotTemplateSectionGate(); await hotspotExt(); await hotspotCore(); await authPage(); await otpVerificationPage(); await passwordResetPage(); await socialFinishPage(); await securitySocial(); await richText();
  console.log(failures ? ('\n' + failures + ' failure(s)') : '\nALL OK');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.log('CRASH ' + (e && e.stack || e)); process.exit(2); });
