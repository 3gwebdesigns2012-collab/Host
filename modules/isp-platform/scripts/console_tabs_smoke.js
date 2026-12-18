/* Console tab smoke test: opens every page of the reseller console and every section of the platform console in jsdom
   against a running local server with seeded data, lets the real loaders run, and fails when a tab is still showing
   "Loading…", when one of its API calls answered with an error, or when a script threw.
   Run (CI does this after PHPUnit):
     php artisan db:seed --class=ConsoleSmokeSeeder --force           (CI database only; prints the tokens)
     (cd public && php -S 127.0.0.1:8090 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) &
     node scripts/console_tabs_smoke.js http://127.0.0.1:8090
   Tokens are read from storage/app/console-smoke.json (written by the seeder). Exit code 1 on any failed tab. */
const fs = require('fs');
const path = require('path');
const { JSDOM, VirtualConsole } = require('jsdom');

const BASE = (process.argv[2] || 'http://127.0.0.1:8090').replace(/\/$/, '');
const REPO = path.resolve(__dirname, '..');
const tokens = JSON.parse(fs.readFileSync(path.join(REPO, 'storage/app/console-smoke.json'), 'utf8'));
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
// A stylesheet or font from another site that the runner cannot reach is not a defect of the page; one of ours that fails to load still is.
const NOISE = [/Not implemented: navigation/, /Could not parse CSS stylesheet/, /Not implemented: HTMLCanvasElement/, /Not implemented: window\.scroll/, /Not implemented: requestAnimationFrame was not scheduled/,
  /Could not load link: "https?:\/\/(?!127\.0\.0\.1|localhost)/];
const isNoise = (m) => NOISE.some((re) => re.test(m));

let failures = 0;
const results = [];

// Pages keep jsdom's own FormData (the browser-accurate one: it accepts a <form>, undici's rejects it).
// Node's fetch cannot send a jsdom FormData that carries a File (the request never completes), so a
// multipart body is rebuilt field by field, reading file values through the page's FileReader.
async function toFetchBody(window, body) {
  if (!body || typeof body !== 'object' || typeof body.entries !== 'function' || body instanceof FormData) { return body; }
  const out = new FormData();
  for (const [k, v] of body.entries()) {
    if (typeof v === 'string') { out.append(k, v); continue; }
    const bytes = await new Promise((resolve, reject) => { const fr = new window.FileReader(); fr.onload = () => resolve(fr.result); fr.onerror = () => reject(fr.error || new Error('could not read ' + k)); fr.readAsArrayBuffer(v); });
    out.append(k, new File([bytes], v.name || 'blob', { type: v.type || '' }));
  }
  return out;
}

function installPolyfills(window, pending, httpLog) {
  // fetch: every request goes to the real local server; slow or failing answers are recorded per tab.
  window.fetch = async (input, init = {}) => {
    const raw = typeof input === 'string' ? input : (input && input.url) || String(input);
    const url = new URL(raw, window.location.href);
    if (/\/hotspot\/preview\/|\/connect\//.test(url.pathname)) { return { ok: false, status: 404, headers: { get: () => 'application/json' }, json: async () => ({}), text: async () => '' }; }
    pending.n++;
    try {
      const headers = {};
      new Headers(init.headers || {}).forEach((v, k) => { headers[k] = v; });
      const r = await fetch(url, { method: init.method || 'GET', headers, body: await toFetchBody(window, init.body), redirect: 'manual' });
      if (r.status >= 400) { const peek = r.clone(); httpLog.push({ method: init.method || 'GET', path: url.pathname + url.search, status: r.status, body: (await peek.text().catch(() => '')).slice(0, 160) }); }
      return r;
    } finally { pending.n--; }
  };
  // FormData is deliberately not replaced here: jsdom's version takes form elements the way a browser does.
  window.Headers = Headers; window.Request = Request; window.Response = Response; window.AbortController = AbortController; window.URLSearchParams = URLSearchParams; window.Blob = Blob; window.File = File;
  const noop = () => {};
  window.scrollTo = noop; window.HTMLElement.prototype.scrollIntoView = noop; window.HTMLElement.prototype.scrollIntoViewIfNeeded = noop;
  window.matchMedia = window.matchMedia || ((q) => ({ matches: false, media: q, onchange: null, addListener: noop, removeListener: noop, addEventListener: noop, removeEventListener: noop, dispatchEvent: () => false }));
  class IO { constructor(cb) { this.cb = cb; } observe() {} unobserve() {} disconnect() {} takeRecords() { return []; } }
  window.IntersectionObserver = window.IntersectionObserver || IO; window.ResizeObserver = window.ResizeObserver || class { observe() {} unobserve() {} disconnect() {} };
  window.requestIdleCallback = window.requestIdleCallback || ((cb) => setTimeout(() => cb({ didTimeout: false, timeRemaining: () => 50 }), 1)); window.cancelIdleCallback = window.cancelIdleCallback || clearTimeout;
  if (!window.crypto || !window.crypto.randomUUID) { try { Object.defineProperty(window.crypto, 'randomUUID', { value: () => 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => { const r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16); }), configurable: true }); } catch (e) { /* read-only crypto object: nothing to do */ } }
  // canvas: jsdom has no 2D context; chart code must not crash the loaders under test.
  const ctx2d = (canvas) => new Proxy({}, {
    get(t, k) { if (k === 'canvas') { return canvas; } if (k === 'measureText') { return () => ({ width: 0, actualBoundingBoxAscent: 0, actualBoundingBoxDescent: 0 }); } if (k === 'getImageData') { return () => ({ width: 0, height: 0, data: new Uint8ClampedArray(4) }); } if (k === 'getLineDash') { return () => []; } if (k === 'createLinearGradient' || k === 'createRadialGradient' || k === 'createPattern') { return () => ({ addColorStop: noop }); } if (typeof k === 'string' && /^[a-z]/.test(k) && !(k in t)) { return noop; } return t[k]; },
    set(t, k, v) { t[k] = v; return true; },
  });
  window.HTMLCanvasElement.prototype.getContext = function () { return ctx2d(this); };
  window.HTMLCanvasElement.prototype.toDataURL = () => 'data:,';
  if (!window.HTMLDialogElement) { window.HTMLDialogElement = class {}; }
  const dp = window.HTMLDialogElement.prototype;
  if (!dp.showModal) { dp.showModal = function () { this.setAttribute('open', ''); }; dp.show = function () { this.setAttribute('open', ''); }; dp.close = function () { this.removeAttribute('open'); }; }
  if (!window.document.fonts) { Object.defineProperty(window.document, 'fonts', { value: { ready: Promise.resolve(), load: () => Promise.resolve([]) } }); }
  window.alert = (m) => { errors.push('alert(): ' + String(m).slice(0, 160)); };
  window.confirm = () => true;
  window.open = () => null;
}

const errors = [];
let currentLabel = '';

async function openPage(urlPath, token, tokenKey, afterLoad) {
  const label = currentLabel;
  const pending = { n: 0 }; const httpLog = [];
  const res = await fetch(BASE + urlPath);
  if (res.status >= 400) { results.push({ label, status: 'FAIL', notes: 'page HTTP ' + res.status }); failures++; return null; }
  let html = await res.text();
  const inject = `<script>sessionStorage.setItem(${JSON.stringify(tokenKey)}, ${JSON.stringify(token)});sessionStorage.setItem('netbill_console_smoke','1');</script>`;
  html = html.replace(/<head([^>]*)>/i, (m) => m + inject);
  const vc = new VirtualConsole();
  vc.on('jsdomError', (e) => { const m = String((e && e.message) || e); if (!isNoise(m)) { errors.push(label + ': ' + m.slice(0, 200)); } });
  vc.on('error', (...a) => { const m = a.map((x) => (x && x.stack) || String(x)).join(' '); if (!isNoise(m)) { errors.push(label + ': console.error ' + m.slice(0, 200)); } });
  const dom = new JSDOM(html, { url: BASE + urlPath, runScripts: 'dangerously', resources: 'usable', pretendToBeVisual: true, virtualConsole: vc, beforeParse(window) { installPolyfills(window, pending, httpLog); window.addEventListener('error', (e) => { const m = String((e && e.message) || e.error || e); if (!isNoise(m)) { errors.push(label + ': ' + m.slice(0, 200)); } }); } });
  const w = dom.window;
  // settle: wait for the loaders' requests to drain (max 12s), then a short pause for rendering
  const started = Date.now(); let idleSince = 0;
  while (Date.now() - started < 12000) {
    if (pending.n === 0) { if (!idleSince) { idleSince = Date.now(); } else if (Date.now() - idleSince > 450) { break; } } else { idleSince = 0; }
    await sleep(50);
  }
  if (afterLoad) { await afterLoad(w, pending); }
  await sleep(350);
  return { w, httpLog, pending };
}

// Text a user could actually see: skips subtrees hidden with the hidden attribute, aria-hidden or display:none.
function visibleText(el) {
  let out = '';
  const walk = (node) => {
    if (node.nodeType === 3) { out += node.nodeValue; return; }
    if (node.nodeType !== 1 || node.tagName === 'TEMPLATE' || node.tagName === 'SCRIPT' || node.tagName === 'STYLE') { return; }
    if (node.hasAttribute('hidden') || node.getAttribute('aria-hidden') === 'true' || /display:\s*none/.test(node.getAttribute('style') || '')) { return; }
    for (const child of node.childNodes) { walk(child); }
  };
  walk(el);
  return out.replace(/\s+/g, ' ').trim();
}
function visiblePanelsText(w, slug) {
  const panels = Array.from(w.document.querySelectorAll('[data-panel-section]')).filter((p) => (p.getAttribute('data-panel-section') || '').split(/\s+/).includes(slug));
  return { panels, text: panels.map((p) => visibleText(p)).join(' ') };
}

async function checkResellerTabs() {
  const home = await fetch(BASE + '/dashboard'); const html = await home.text();
  const sections = Array.from(new Set(Array.from(html.matchAll(/href="\/reseller\/([a-z0-9-]+)"/g)).map((m) => m[1])));
  const list = [['dashboard', '/dashboard']].concat(sections.map((s) => [s, '/reseller/' + s]));
  for (const [slug, urlPath] of list) {
    currentLabel = 'reseller/' + slug; const errBefore = errors.length;
    const page = await openPage(urlPath, tokens.reseller_token, 'netbill_token');
    if (!page) { continue; }
    const { panels, text } = visiblePanelsText(page.w, slug);
    const notes = []; const warns = [];
    if (!panels.length) { notes.push('no panel for this section'); }
    const loading = panels.filter((p) => /\bLoading\b|Refreshing|Loading…/.test(visibleText(p)));
    if (loading.length) { notes.push('still loading: ' + loading.slice(0, 3).map((p) => (p.id || p.className || 'panel')).join(', ')); }
    const failed = page.httpLog.filter((r) => r.status !== 401 && r.status !== 419 && r.status !== 429);
    if (page.httpLog.some((r) => r.status === 429)) { warns.push('rate-limited (429), warning only'); }
    if (failed.length) { notes.push('HTTP ' + failed.slice(0, 4).map((r) => r.status + ' ' + r.method + ' ' + r.path + (r.status >= 500 ? ' ' + r.body : '')).join(' | ')); }
    const newErrors = errors.slice(errBefore).filter((e) => e.startsWith(currentLabel + ':'));
    if (newErrors.length) { notes.push('script: ' + newErrors.slice(0, 3).join(' | ')); }
    const textLen = text.length;
    const ok = notes.length === 0 && textLen > 40;
    if (!ok) { failures++; if (textLen <= 40) { notes.push('panel text is only ' + textLen + ' chars: ' + text.slice(0, 80)); } }
    results.push({ label: currentLabel, status: ok ? 'ok' : 'FAIL', notes: notes.concat(warns).join('; ') });
    page.w.close();
  }
}

// A deep link must load its form on the very first page visit, not only after a hash change.
async function checkAdminSettingsDeepLinks() {
  for (const [slug, selector] of [
    ['mail-settings', '#mailConfig'],
    ['ai-providers', 'form[data-provider]'],
    ['assistant-settings', '#assistantConfig'],
  ]) {
    currentLabel = 'admin/deep-link-' + slug;
    const before = errors.length;
    const page = await openPage('/admin#' + slug, tokens.admin_token, 'netbill_admin_token');
    if (!page) continue;
    const notes = [];
    if (!page.w.document.querySelector(selector)) notes.push('settings form not rendered');
    const newErrors = errors.slice(before).filter(e => e.startsWith(currentLabel + ':'));
    if (newErrors.length) notes.push(newErrors.slice(0, 2).join(' | '));
    if (notes.length) failures++;
    results.push({label:currentLabel,status:notes.length?'FAIL':'ok',notes:notes.join('; ')});
    page.w.close();
  }
}

async function checkAdminTabs() {
  currentLabel = 'admin/overview';
  const page = await openPage('/admin', tokens.admin_token, 'netbill_admin_token');
  if (!page) { return; }
  const w = page.w;
  const sections = Array.from(w.document.querySelectorAll('.admin-drawer [data-section]')).map((a) => a.dataset.section);
  results.push({ label: 'admin/overview', status: 'ok', notes: sections.length + ' drawer sections found' });
  for (const sec of sections) {
    currentLabel = 'admin/' + sec; const errBefore = errors.length; const httpBefore = page.httpLog.length;
    try {
      w.location.hash = '#' + sec;
      if (typeof w.applySection === 'function') { w.applySection(); } else { w.dispatchEvent(new w.HashChangeEvent('hashchange')); }
    } catch (e) { errors.push(currentLabel + ': ' + String(e && e.message || e).slice(0, 200)); }
    const started = Date.now(); let idleSince = 0;
    while (Date.now() - started < 12000) {
      if (page.pending.n === 0) { if (!idleSince) { idleSince = Date.now(); } else if (Date.now() - idleSince > 450) { break; } } else { idleSince = 0; }
      await sleep(50);
    }
    await sleep(300);
    const { panels, text } = visiblePanelsText(w, sec);
    const notes = []; const warns = [];
    if (!panels.length) { notes.push('no panel for this section'); }
    const loading = panels.filter((p) => /\bLoading\b|Refreshing|Loading…/.test(visibleText(p)));
    if (loading.length) { notes.push('still loading: ' + loading.slice(0, 3).map((p) => (p.id || 'panel')).join(', ')); }
    const failed = page.httpLog.slice(httpBefore).filter((r) => r.status !== 401 && r.status !== 419 && r.status !== 429);
    if (page.httpLog.slice(httpBefore).some((r) => r.status === 429)) { warns.push('rate-limited (429), warning only'); }
    if (failed.length) { notes.push('HTTP ' + failed.slice(0, 4).map((r) => r.status + ' ' + r.method + ' ' + r.path + (r.status >= 500 ? ' ' + r.body : '')).join(' | ')); }
    const newErrors = errors.slice(errBefore).filter((e) => e.startsWith(currentLabel + ':'));
    if (newErrors.length) { notes.push('script: ' + newErrors.slice(0, 3).join(' | ')); }
    const ok = notes.length === 0 && text.length > 40;
    if (!ok) { failures++; if (text.length <= 40) { notes.push('panel text is only ' + text.length + ' chars'); } }
    results.push({ label: currentLabel, status: ok ? 'ok' : 'FAIL', notes: notes.concat(warns).join('; ') });
  }
  w.close();
}

process.on('unhandledRejection', (r) => { const m = String((r && r.stack) || r); if (!isNoise(m)) { errors.push(currentLabel + ': unhandled ' + m.slice(0, 200)); } });

(async () => {
  await checkResellerTabs();
  await checkAdminTabs();
  await checkAdminSettingsDeepLinks();
  const width = Math.max(...results.map((r) => r.label.length));
  for (const r of results) { console.log(r.status.padEnd(5) + r.label.padEnd(width + 2) + ' ' + r.notes); }
  const unattributed = errors.filter((e) => !results.some((r) => e.startsWith(r.label + ':')));
  if (unattributed.length) { console.log('\nunattributed script errors:'); unattributed.slice(0, 10).forEach((e) => console.log('  ' + e)); }
  console.log('\n' + results.filter((r) => r.status === 'ok').length + '/' + results.length + ' tabs ok' + (failures ? ', ' + failures + ' failed' : ''));
  process.exit(failures || unattributed.length ? 1 : 0);
})().catch((e) => { console.log('CRASH ' + (e && e.stack || e)); process.exit(2); });
