// ---------- Master feature set: reseller console pages (sites, domains, router tools, package tools, coupons/A-B, payment ops,
// refunds, SMS tools, portal design, portal analytics, analytics, KPIs, guest passes, referrals, RADIUS, access & security,
// notifications, account/KYC, SLA desk, alerts, report schedules, webhooks). One loader per section; the page runs only its own. ----------
(function () {
  'use strict';
  const api = CRUD.api('/isp/api/reseller');
  const esc = CRUD.esc, table = CRUD.table;
  const $ = (s) => document.querySelector(s);
  /* Amounts arrive in minor units (cents); show whole shillings with cents only when there are any. */
  const money = (m, c) => (c || 'KES') + ' ' + (Number(m || 0) / 100).toLocaleString('en-KE', { maximumFractionDigits: 2 });
  const fill = (sel, rows, label, value, first) => { const el = $(sel); if (!el) return; el.innerHTML = (first || '<option value="">—</option>') + rows.map((r) => '<option value="' + esc(typeof value === 'function' ? value(r) : r.id) + '">' + esc(typeof label === 'function' ? label(r) : (r.name || r.code || r.reference || ('#' + r.id))) + '</option>').join(''); };
  const msg = (sel, text, ok) => { const m = $(sel); if (m) { m.textContent = text || ''; m.style.color = ok ? '#087a3c' : '#a12d3d'; } };
  const paged = (j) => Array.isArray(j) ? j : (j.data || j.rows || j.methods || []);
  const tile = (label, value, sub, cls) => '<div class="health-tile ' + (cls || '') + '"><small>' + esc(label) + '</small><strong>' + esc(value) + '</strong>' + (sub ? '<span class="small">' + esc(sub) + '</span>' : '') + '</div>';
  const routers = () => api('/routers?per_page=100').then(paged);
  const sites = () => api('/sales-points?per_page=100').then(paged);
  const packages = () => api('/packages?per_page=100').then(paged);
  const clients = () => api('/clients?per_page=100').then(paged);
  const methods = () => api('/payment-methods');
  const guard = (fn) => async (...args) => { try { await fn(...args); } catch (e) { msg('#ptMsg', e.message); msg('#roOutput', e.message); msg('#poMsg', e.message); msg('#radMsg', e.message); msg('#secMsg', e.message); msg('#nfMsg', e.message); msg('#acctMsg', e.message); msg('#gpMsg', e.message); msg('#rfMsg', e.message); msg('#pdMsg', e.message); msg('#abMsg', e.message); msg('#anHost', e.message); msg('#paymentHistoryRows', e.message); msg('#domainMsg', e.message); msg('#domainHost', e.message); } };

  // ---------------------------------------------------------------- sites + domains
  // Add-on domains: the reseller's own domain serves their portal from its root. Add → TXT record → Verify →
  // CNAME to the platform → Check (DNS + HTTPS) → live. A domain can be bound to any of their active portals.
  async function loadDomains() {
    const host = $('#domainHost'); if (!host) return;
    const j = await api('/custom-domains');
    const rows = j.rows || [], options = j.portal_options || [], target = j.cname_target || location.hostname;
    const cn = $('#domainCname'); if (cn) cn.textContent = target;
    const sel = $('#domainPortal');
    if (sel) sel.innerHTML = '<option value="">First active portal</option>' + options.map((p) => '<option value="' + esc(p.id) + '">' + esc(p.name) + '</option>').join('');
    const f = $('#domainForm');
    if (f && !f.dataset.bound) {
      f.dataset.bound = '1';
      f.onsubmit = guard(async (e) => {
        e.preventDefault();
        const d = { domain: f.elements.domain.value.trim() };
        if (f.elements.sales_point_id && f.elements.sales_point_id.value) d.sales_point_id = Number(f.elements.sales_point_id.value);
        const r = await api('/custom-domains', { method: 'POST', body: JSON.stringify(d) });
        f.reset(); await loadDomains();
        msg('#domainMsg', 'Added ' + r.domain + '. Create the TXT record shown, then press Verify.', true);
      });
    }
    const domain = (r) => '<b>' + esc(r.domain) + '</b>' + (r.primary ? ' <span class="small">primary</span>' : '') + (r.live_at ? '<a class="small" href="https://' + esc(r.domain) + '/" target="_blank" rel="noopener">Open the portal</a>' : '');
    const portal = (r) => '<select data-dom="bind" data-id="' + r.id + '" aria-label="Portal served by ' + esc(r.domain) + '"><option value="">First active portal</option>' + options.map((p) => '<option value="' + p.id + '"' + (String(r.sales_point_id) === String(p.id) ? ' selected' : '') + '>' + esc(p.name) + '</option>').join('') + '</select>';
    const txt = (r) => '<code>' + esc(r.verification_token) + '</code><span class="small">TXT for ' + esc(r.domain) + ' or _remitova.' + esc(r.domain) + '</span>';
    const state = (r) => !r.verified_at ? '<b>TXT not verified</b>' : (r.ssl_status === 'issued' && r.live_at ? '<b class="ok">Live</b>' : (r.dns_status === 'ok' ? '<b>Waiting for HTTPS</b>' : '<b>DNS not pointing here</b>'));
    const actions = (r) => (r.verified_at ? '<button type="button" data-dom="check" data-id="' + r.id + '">Check</button> ' : '<button type="button" data-dom="verify" data-id="' + r.id + '">Verify</button> ') + (r.primary ? '' : '<button type="button" data-dom="primary" data-id="' + r.id + '">Make primary</button> ') + '<button type="button" class="danger" data-dom="delete" data-id="' + r.id + '">Remove</button>';
    host.innerHTML = (j.access && !j.access.allowed ? '<p class="notice">' + esc(j.access.reason) + ' <a href="/isp/reseller/billing">See the plans</a>.</p>' : '') +
      table(rows, [[domain, 'Domain'], [portal, 'Portal'], [txt, 'TXT value'], [state, 'Status'], [actions, 'Actions']]);
    host.querySelectorAll('button[data-dom]').forEach((b) => b.onclick = guard(async () => {
      const id = b.dataset.id, what = b.dataset.dom;
      if (what === 'delete' && !confirm('Remove this domain? Its portal stops answering on it at once.')) return;
      const r = what === 'delete' ? await api('/custom-domains/' + id, { method: 'DELETE' }) : await api('/custom-domains/' + id + '/' + what, { method: 'POST', body: '{}' });
      await loadDomains();
      msg('#domainMsg', what === 'delete' ? 'Domain removed.' : (r.message || 'Done.'), true);
    }));
    host.querySelectorAll('select[data-dom="bind"]').forEach((s) => s.onchange = guard(async () => {
      const r = await api('/custom-domains/' + s.dataset.id, { method: 'PUT', body: JSON.stringify({ sales_point_id: s.value ? Number(s.value) : null }) });
      await loadDomains(); msg('#domainMsg', r.message || 'Domain updated.', true);
    }));
  }

  // ---------------------------------------------------------------- router tools
  async function loadRouterOps() {
    if (!$('#roRouter')) return;
    const [rs, sp] = await Promise.all([routers(), sites()]);
    fill('#roRouter', rs, (r) => r.name + ' · ' + r.host);
    fill('#roBackup', rs, (r) => r.name + ' · ' + r.host);
    const r = rs.find((x) => String(x.id) === $('#roRouter').value);
    if (r) { $('#roType').value = r.router_type || 'mikrotik'; $('#roAccess').value = r.access_mode || 'api'; $('#roFirmware').value = r.firmware_version || ''; $('#roShaping').value = r.shaping_profile || ''; $('#roBackup').value = r.failover_router_id ? String(r.failover_router_id) : ''; }
    CRUD.mountAll($('#routeropsPanel'));
  }
  function bindRouterOps() {
    const p = $('#routeropsPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1';
    $('#roDetect').onclick = guard(async () => { const r = await api('/routers/' + $('#roRouter').value + '/detect', { method: 'POST', body: '{}' }); $('#roOutput').textContent = 'Detected: ' + JSON.stringify(r); });
    $('#roSaveType').onclick = guard(async () => { await api('/routers/' + $('#roRouter').value + '/type', { method: 'PUT', body: JSON.stringify({ router_type: $('#roType').value, access_mode: $('#roAccess').value, firmware_version: $('#roFirmware').value || null, shaping_profile: $('#roShaping').value || null, failover_router_id: $('#roBackup').value ? Number($('#roBackup').value) : null }) }); $('#roOutput').textContent = 'Router type, access mode and failover saved.'; });
    $('#roHeartbeatInstall').onclick = guard(async () => { if (!$('#roRouter').value) throw Error('Choose a router first.'); if (!confirm('Install the ' + String(window.__PLATFORM_BRAND__ || 'RemitOva') + ' heartbeat agent on this router now? The server connects to the router over its API and replaces any agent already on it.')) return; const r = await api('/routers/' + $('#roRouter').value + '/heartbeat-agent', { method: 'POST', body: '{}' }); $('#roOutput').textContent = 'Heartbeat agent installed. The router reports its health every minute.\n\n' + JSON.stringify(r.steps || r, null, 1); });
    $('#roHeartbeat').onclick = guard(async () => { if (!$('#roRouter').value) throw Error('Choose a router first.'); if (!confirm('This replaces the heartbeat token of this router. An agent that is already installed on it keeps reporting only after you import the new script.')) return; const r = await api('/routers/' + $('#roRouter').value + '/rotate-credentials', { method: 'POST', body: JSON.stringify({ rotate_heartbeat_token: true }) }); $('#roOutput').textContent = 'Shown only once: save it now.\n\n1) Save the text below as netbill-heartbeat.rsc, upload it to the router and run: /import file-name=netbill-heartbeat.rsc\n2) The import adds the script and a scheduler entry that runs it every minute.\n\n' + (r.heartbeat_import || JSON.stringify(r)); });
    $('#roSync').onclick = guard(async () => { const r = await api('/routers/' + $('#roRouter').value + '/sync-profiles', { method: 'POST', body: '{}' }); $('#roOutput').textContent = 'Profile sync: ' + JSON.stringify(r); });
    $('#roFailover').onclick = guard(async () => { if (!$('#roBackup').value) throw Error('Choose a backup router first.'); if (!confirm('Switch sessions to the backup router now?')) return; const r = await api('/routers/' + $('#roRouter').value + '/failover', { method: 'POST', body: JSON.stringify({ failover_router_id: Number($('#roBackup').value), switch_now: true }) }); $('#roOutput').textContent = 'Failover: ' + JSON.stringify(r); });
    $('#roCommandForm').onsubmit = guard(async (e) => { e.preventDefault(); const r = await api('/routers/' + $('#roRouter').value + '/remote-command', { method: 'POST', body: JSON.stringify({ command: e.target.elements.command.value }) }); $('#roOutput').textContent = typeof r.output === 'string' ? r.output : JSON.stringify(r, null, 1); });
  }

  // ---------------------------------------------------------------- package tools
  async function loadPackageTools() {
    if (!$('#ptPackage')) return;
    const ps = await packages();
    fill('#ptPackage', ps, (p) => p.name + ' (' + money(p.price_minor, p.currency) + ')');
    $('#ptPackages').innerHTML = '<table><thead><tr><th></th><th>Package</th><th>Price</th><th>Enabled</th></tr></thead><tbody>' + ps.map((p) => '<tr><td><input type="checkbox" class="pt-id" value="' + p.id + '"></td><td>' + esc(p.name) + '</td><td>' + esc(money(p.price_minor, p.currency)) + '</td><td>' + (p.enabled ? 'yes' : 'no') + '</td></tr>').join('') + '</tbody></table>';
    CRUD.mountAll($('#packagetoolsPanel'));
  }
  function bindPackageTools() {
    const p = $('#packagetoolsPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1';
    $('#ptClone').onclick = guard(async () => { const id = $('#ptPackage').value; if (!id) throw Error('Pick a package.'); const r = await api('/packages/' + id + '/clone', { method: 'POST', body: JSON.stringify({ name: $('#ptName').value || null, price_minor: $('#ptPrice').value === '' ? null : Number($('#ptPrice').value), suffix: $('#ptSuffix').value || null }) }); msg('#ptMsg', 'Cloned as “' + (r.name || ('#' + r.id)) + '”.', true); loadPackageTools(); });
    $('#ptBulk').onclick = guard(async () => { const ids = [...document.querySelectorAll('.pt-id:checked')].map((i) => Number(i.value)); if (!ids.length) throw Error('Tick at least one package.'); const body = { action: $('#ptAction').value, ids, value: $('#ptValue').value || null }; if ($('#ptAction').value === 'price_percent') body.percent = Number($('#ptValue').value); const r = await api('/packages/bulk', { method: 'POST', body: JSON.stringify(body) }); msg('#ptMsg', 'Bulk “' + body.action + '”: ' + (r.succeeded ?? r.updated ?? ids.length) + ' package(s) updated.', true); loadPackageTools(); });
  }

  // ---------------------------------------------------------------- coupons & A/B
  async function loadCoupons() {
    if (!$('#abTest')) return;
    const j = await api('/records/ab-tests');
    fill('#abTest', j.rows || [], (t) => t.name + ' (' + (t.status || 'running') + ')');
    CRUD.mountAll($('#couponsPanel'));
  }
  function bindCoupons() { const p = $('#couponsPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1'; $('#abConclude').onclick = guard(async () => { const id = $('#abTest').value; if (!id) throw Error('Pick a test.'); await api('/ab-tests/' + id + '/conclude', { method: 'POST', body: JSON.stringify({ winner_variant: $('#abWinner').value || 'A' }) }); msg('#abMsg', 'Test concluded; the winner is now live.', true); loadCoupons(); }); }

  // ---------------------------------------------------------------- payment operations
  async function loadPayOps() {
    if (!$('#poMethod')) return;
    const ms = await methods();
    const list = paged(ms);
    $('#poMethod').innerHTML = '<option value="">—</option>' + list.map((m) => '<option value="' + esc(m.code) + '">' + esc(m.name || m.code) + '</option>').join('');
    const sec = await api('/account/security');
    $('#poSandbox').checked = !!sec.security.sandbox_mode;
    const rc = await api('/reconciliation');
    $('#poRecon').innerHTML = '<div class="health-tiles">' + tile('Payments', rc.summary.total) + tile('Matched', rc.summary.matched, 'on the provider statement', 'ok') + tile('Unmatched', rc.summary.unmatched, 'check these', rc.summary.unmatched ? 'warn' : '') + tile('Collected', money(rc.summary.collected_minor)) + '</div>' + table(rc.rows.slice(0, 40), [['reference', 'Reference'], ['phone', 'Phone'], [(r) => money(r.amount_minor, r.currency), 'Amount'], ['status', 'Status'], ['statement_reference', 'Statement ref'], ['created_at', 'When']]);
    CRUD.mountAll($('#payopsPanel'));
  }
  let paymentHistoryPage = 1;
  async function loadPaymentHistory(page) {
    const box = $('#paymentHistoryRows');
    const form = $('#paymentHistoryFilter');
    if (!box || !form) return;
    if (page) paymentHistoryPage = page;
    const params = new URLSearchParams([...new FormData(form).entries()].filter(([, value]) => value));
    params.set('page', String(paymentHistoryPage));
    params.set('per_page', '20');
    box.textContent = 'Loading payment history…';
    const result = await api('/reports/payments?' + params.toString());
    const rows = result.data || [];
    const callback = (row) => {
      const count = Number(row.webhook_count || 0);
      if (!count) return '—';
      const status = row.latest_webhook_status || 'received';
      return { __html: '<span class="chip ' + (status === 'processed' ? 'ok' : 'off') + '">' + count + ' event(s) · ' + esc(status) + '</span>' + (row.latest_webhook_at ? '<br><small>' + esc(row.latest_webhook_at) + '</small>' : '') };
    };
    box.innerHTML = rows.length
      ? table(rows, [
        ['reference', 'Reference'],
        ['provider', 'Method'],
        ['status', 'Payment status'],
        [(row) => money(row.amount_minor, row.currency), 'Amount'],
        ['phone', 'Phone'],
        ['package', 'Bundle'],
        ['created_at', 'When'],
        [callback, 'Callback'],
      ]) + '<p class="small">Page ' + esc(result.current_page) + ' of ' + esc(result.last_page) + ' · ' + esc(result.total) + ' payment(s)</p>'
        + '<button type="button" id="paymentHistoryPrev" ' + (result.current_page <= 1 ? 'disabled' : '') + '>Previous</button> '
        + '<button type="button" id="paymentHistoryNext" ' + (result.current_page >= result.last_page ? 'disabled' : '') + '>Next</button>'
      : '<p class="empty">No payments match these filters.</p>';
    const prev = $('#paymentHistoryPrev'), next = $('#paymentHistoryNext');
    if (prev) prev.onclick = guard(async () => { paymentHistoryPage -= 1; await loadPaymentHistory(); });
    if (next) next.onclick = guard(async () => { paymentHistoryPage += 1; await loadPaymentHistory(); });
  }
  async function loadReports() {
    if (!$('#paymentHistoryRows')) return;
    await loadPaymentHistory(1);
  }
  function bindReports() {
    const form = $('#paymentHistoryFilter');
    if (!form || form.dataset.bound) return;
    form.dataset.bound = '1';
    form.onsubmit = guard(async (event) => { event.preventDefault(); await loadPaymentHistory(1); });
    const csv = $('#paymentHistoryCsv');
    if (csv) csv.onclick = guard(async () => {
      const params = new URLSearchParams([...new FormData(form).entries()].filter(([, value]) => value));
      const response = await fetch('/isp/api/reseller/reports/payments.csv?' + params.toString(), { headers: { Authorization: 'Bearer ' + sessionStorage.getItem('netbill_token'), Accept: 'text/csv' } });
      if (!response.ok) { const problem = await response.json().catch(() => ({})); throw Error(problem.message || 'Payment history export failed.'); }
      const blob = await response.blob(), anchor = document.createElement('a');
      anchor.href = URL.createObjectURL(blob); anchor.download = 'billing-payments.csv'; document.body.appendChild(anchor); anchor.click(); anchor.remove();
      setTimeout(() => URL.revokeObjectURL(anchor.href), 1000);
    });
  }
  function bindPayOps() {
    const p = $('#payopsPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1';
    $('#poTest').onclick = guard(async () => { const code = $('#poMethod').value; if (!code) throw Error('Pick a payment method.'); const r = await api('/payment-methods/' + encodeURIComponent(code) + '/test', { method: 'POST', body: '{}' }); msg('#poMsg', (r.ok ? '✓ ' : '✗ ') + r.message + (r.latency_ms ? ' (' + r.latency_ms + ' ms)' : ''), r.ok); });
    $('#poReconcile').onclick = guard(async () => { const r = await api('/payments/reconcile', { method: 'POST', body: '{}' }); msg('#poMsg', 'Reconciliation queued: ' + JSON.stringify(r), true); });
    $('#poRetryAll').onclick = guard(async () => { const r = await api('/payment-retries'); const pending = (r.rows || []).filter((x) => x.status === 'pending' || x.status === 'scheduled'); if (!pending.length) { msg('#poMsg', 'No pending retries.', true); return; } for (const x of pending.slice(0, 20)) { try { await api('/payments/' + x.billing_payment_id + '/retry', { method: 'POST', body: '{}' }); } catch (e) { /* keep going */ } } msg('#poMsg', 'Retried ' + Math.min(20, pending.length) + ' payment(s).', true); });
    $('#poSandbox').onchange = guard(async () => { await api('/account/security', { method: 'PUT', body: JSON.stringify({ sandbox_mode: $('#poSandbox').checked }) }); msg('#poMsg', $('#poSandbox').checked ? 'Sandbox mode ON: checkouts are simulated.' : 'Sandbox mode off.', true); });
  }

  // ---------------------------------------------------------------- portal design
  async function loadPortalDesign() {
    if (!$('#pdSite')) return;
    const [sp, tv] = await Promise.all([sites(), api('/themes/versions')]);
    fill('#pdSite', sp);
    $('#pdVersions').innerHTML = (tv.versions || []).length ? table(tv.versions, [['version', 'Version'], ['sales_point_id', 'Site #'], ['layout', 'Layout'], ['skin', 'Skin'], ['note', 'Note'], ['active', 'Active'], ['created_at', 'Saved'], [(v) => v.active ? '<span class="chip ok">live</span>' : '<button type="button" data-ver="' + v.id + '">Activate</button>', '']]) : '<p class="empty">No versions saved yet.</p>';
    $('#pdVersions').querySelectorAll('[data-ver]').forEach((b) => b.onclick = guard(async () => { if (!confirm('Activate this version? The portal changes immediately.')) return; await api('/themes/versions/' + b.dataset.ver + '/activate', { method: 'POST', body: '{}' }); msg('#pdMsg', 'Version activated.', true); loadPortalDesign(); }));
    CRUD.mountAll($('#portaldesignPanel'));
  }
  function bindPortalDesign() {
    const p = $('#portaldesignPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1';
    $('#pdPublish').onclick = guard(async () => { const sid = $('#pdSite').value; if (!sid) throw Error('Pick a site.'); const strings = {}; ($('#pdStrings').value || '').split('\n').forEach((l) => { const i = l.indexOf('='); if (i > 0) strings[l.slice(0, i).trim()] = l.slice(i + 1).trim(); }); const r = await api('/themes/versions', { method: 'POST', body: JSON.stringify({ sales_point_id: Number(sid), layout: $('#pdLayout').value || null, skin: $('#pdSkin').value || null, custom_css: $('#pdCss').value || null, strings: Object.keys(strings).length ? JSON.stringify(strings) : null, note: $('#pdNote').value || null }) }); msg('#pdMsg', 'Saved version ' + r.version + '.', true); loadPortalDesign(); });
    $('#pdQr').onclick = guard(async () => { const sid = $('#pdSite').value; const site = (await sites()).find((s) => String(s.id) === sid); const r = await api('/themes/qr?slug=' + encodeURIComponent(site ? site.slug : '')); $('#pdQrHost').innerHTML = r.image ? '<img alt="Portal QR code" src="' + r.image + '" style="width:180px;height:180px;border:1px solid #dce4f1;border-radius:12px;padding:8px;background:#fff"><p class="small">' + esc(r.url) + '</p>' : '<p class="notice">QR code unavailable: ' + esc(r.url || '') + '</p>'; });
  }

  // ---------------------------------------------------------------- portal analytics
  async function loadPortalAnalytics() {
    if (!$('#paHost')) return;
    const j = await api('/portal/analytics?days=' + $('#paDays').value);
    const bar = (rows, key) => { const max = Math.max(1, ...rows.map((r) => Number(r.views || r.count || 0))); return rows.map((r) => '<div style="display:flex;gap:8px;align-items:center;font-size:12px;margin:3px 0"><span style="min-width:120px">' + esc(r[key] || r.day || '—') + '</span><span class="mini-bar" style="width:140px"><i style="width:' + Math.round(100 * Number(r.views || r.count || 0) / max) + '%"></i></span><span>' + Number(r.views || r.count || 0) + '</span></div>').join(''); };
    $('#paHost').innerHTML = '<div class="health-tiles">' + tile('Portal views', j.total, 'last ' + j.days + ' days') + '</div><h3>By day</h3>' + bar(j.by_day || [], 'day') + '<h3>By device</h3>' + bar(j.by_device || [], 'device') + '<h3>By language</h3>' + bar(j.by_language || [], 'language') + '<h3>Top pages</h3>' + bar(j.by_path || [], 'path') + '<h3>By site</h3>' + bar(j.by_site || [], 'site') + ((j.by_variant && j.by_variant.length) ? '<h3>A/B variants</h3>' + bar(j.by_variant, 'variant') : '');
    CRUD.mountAll($('#portalanalyticsPanel'));
  }
  function bindPortalAnalytics() { const p = $('#portalanalyticsPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1'; $('#paDays').onchange = guard(loadPortalAnalytics); }

  // ---------------------------------------------------------------- analytics (live map + comparisons)
  async function loadAnalytics() {
    if (!$('#anHost')) return;
    const [map, cmp] = await Promise.all([api('/analytics/realtime'), api('/analytics/compare?' + new URLSearchParams({ metric: $('#anMetric').value, days: $('#anDays').value }))]);
    const series = (cmp.series || []).map((r) => '<div style="display:flex;gap:8px;align-items:center;font-size:12px;margin:3px 0"><span style="min-width:96px">' + esc(r.day) + '</span><span class="mini-bar" style="width:160px"><i style="width:' + Math.round(100 * Number(r.value ?? r.count ?? r.total ?? 0) / Math.max(1, ...(cmp.series || []).map((x) => Number(x.value ?? x.count ?? x.total ?? 0)))) + '%"></i></span><span>' + esc(r.value ?? r.count ?? r.total ?? 0) + '</span></div>').join('');
    $('#anHost').innerHTML = '<div class="health-tiles">' + tile('Active sessions now', map.active_sessions, map.sites ? map.sites.length + ' site(s)' : '') + tile(cmp.metric + ' · last ' + cmp.days + ' days', cmp.current) + tile('Previous period', cmp.previous) + tile('Change', cmp.change_percent === null ? '—' : cmp.change_percent + '%', null, cmp.change_percent !== null && cmp.change_percent < 0 ? 'warn' : 'ok') + '</div><h3>Live map</h3>' + table(map.sites || [], [['name', 'Site'], ['address', 'Address'], ['status', 'Status'], ['active_sessions', 'Sessions'], [(s) => (s.routers || []).map((r) => esc(r.name) + ' (' + esc(r.health) + ')').join(', ') || '—', 'Routers']]) + '<h3>' + esc(cmp.metric) + ' by day</h3>' + (series || '<p class="empty">No data.</p>');
  }
  function bindAnalytics() { const p = $('#analyticsPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1'; $('#anCompare').onclick = guard(loadAnalytics); $('#anMap').onclick = guard(loadAnalytics); $('#anMetric').onchange = guard(loadAnalytics); $('#anDays').onchange = guard(loadAnalytics); }

  // ---------------------------------------------------------------- custom KPIs
  async function loadKpis() {
    if (!$('#kpiValues')) return;
    const j = await api('/kpis');
    $('#kpiValues').innerHTML = (j.kpis || []).length ? j.kpis.map((k) => tile(k.name + (k.unit ? ' (' + k.unit + ')' : ''), k.value === null ? 'n/a' : (typeof k.value === 'number' ? k.value.toLocaleString('en-KE', { maximumFractionDigits: 2 }) : k.value), k.error || '')).join('') : '<p class="empty">No KPIs defined yet — add one below.</p>';
    $('#kpiVars').textContent = 'Available variables: ' + (j.variables || []).join(', ');
    CRUD.mountAll($('#kpisPanel'));
  }

  // ---------------------------------------------------------------- guest passes
  async function loadGuestPasses() { if (!$('#gpSite')) return; const sp = await sites(); fill('#gpSite', sp, null, null, '<option value="">Every site</option>'); CRUD.mountAll($('#guestpassesPanel')); }
  function bindGuestPasses() { const p = $('#guestpassesPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1'; $('#gpCreate').onclick = guard(async () => { const r = await api('/guest-passes', { method: 'POST', body: JSON.stringify({ sales_point_id: $('#gpSite').value ? Number($('#gpSite').value) : null, minutes: Number($('#gpMinutes').value), count: Number($('#gpCount').value), max_uses: Number($('#gpUses').value) || 1, guest_name: $('#gpName').value || null, expires_at: $('#gpExpires').value || null }) }); msg('#gpMsg', 'Created ' + r.count + ' pass(es): ' + (r.codes || []).join(', '), true); setTimeout(() => location.reload(), 900); }); }

  // ---------------------------------------------------------------- referrals
  async function loadReferrals() { if (!$('#rfClient')) return; const cs = await clients(); fill('#rfClient', cs, (c) => (c.name || c.phone) + ' · ' + c.phone, null, '<option value="">Platform-level link</option>'); CRUD.mountAll($('#referralsPanel')); }
  function bindReferrals() { const p = $('#referralsPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1'; $('#rfCreate').onclick = guard(async () => { const r = await api('/referral-links', { method: 'POST', body: JSON.stringify({ referrer_client_id: $('#rfClient').value ? Number($('#rfClient').value) : null, reward_minor: $('#rfReward').value === '' ? null : Number($('#rfReward').value), reward_minutes: $('#rfMinutes').value === '' ? null : Number($('#rfMinutes').value) }) }); msg('#rfMsg', 'Link created: ' + r.url, true); setTimeout(() => location.reload(), 900); }); }

  // ---------------------------------------------------------------- RADIUS
  async function loadRadius() {
    if (!$('#radiusHost')) return;
    const [ov, rs] = await Promise.all([api('/radius/overview'), routers()]);
    fill('#radRouter', rs, (r) => r.name + ' · ' + r.host);
    $('#radiusHost').innerHTML = '<div class="health-tiles">' + tile('Active sessions', ov.sessions.length, 'mirrored to RADIUS') + tile('radcheck', ov.counts.radcheck) + tile('radreply', ov.counts.radreply) + tile('radusergroup', ov.counts.radusergroup) + tile('MAC allow-list', ov.counts.mac_allowlist) + tile('Bridge token', ov.bridge.token_set ? 'set' : 'missing', ov.bridge.token_set ? '' : 'set ACCESS_CONTROL_TOKEN', ov.bridge.token_set ? 'ok' : 'bad') + '</div>' + table(ov.sessions, [['username', 'Username'], ['client', 'Client'], ['phone', 'Phone'], ['mac_address', 'MAC'], ['paid_until', 'Paid until'], [(x) => ((Number(x.bytes_in || 0) + Number(x.bytes_out || 0)) / 1048576).toFixed(1) + ' MB', 'Usage'], ['sql_rows', 'RADIUS rows']]);
    CRUD.mountAll($('#radiusPanel'));
  }
  function bindRadius() {
    const p = $('#radiusPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1';
    $('#radSync').onclick = guard(async () => { const r = await api('/radius/sync', { method: 'POST', body: '{}' }); msg('#radMsg', 'Sync: ' + JSON.stringify(r), true); loadRadius(); });
    $('#radCleanup').onclick = guard(async () => { if (!confirm('Remove RADIUS rows for sessions that no longer exist?')) return; const r = await api('/radius/cleanup', { method: 'POST', body: '{}' }); msg('#radMsg', 'Cleanup: ' + JSON.stringify(r), true); loadRadius(); });
    $('#radExport').onclick = () => { const t = sessionStorage.getItem('netbill_token'); fetch('/isp/api/reseller/radius/export.csv', { headers: { 'Authorization': 'Bearer ' + t, 'X-Reseller-ID': sessionStorage.getItem('active_reseller_id') || '' } }).then((r) => r.blob()).then((b) => { const a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = 'radius.csv'; a.click(); }); };
    $('#radReconcile').onclick = guard(async () => { const id = $('#radRouter').value; if (!id) throw Error('Pick a router.'); const r = await api('/routers/' + id + '/radius/reconcile', { method: 'POST', body: '{}' }); msg('#radMsg', 'Reconcile: ' + JSON.stringify(r), true); loadRadius(); });
  }

  // ---------------------------------------------------------------- access & security
  async function loadAccess() {
    if (!$('#secForm')) return;
    const [acct, sess, ev, keys] = await Promise.all([api('/account'), api('/account/sessions'), api('/account/login-events'), api('/api-keys')]);
    const s = acct.security || {};
    $('#secForm').elements.require_2fa.checked = !!s.require_2fa; $('#secForm').elements.login_alerts.checked = !!s.login_alerts; $('#secForm').elements.auto_pay_enabled.checked = !!s.auto_pay_enabled; $('#secForm').elements.sandbox_mode.checked = !!s.sandbox_mode;
    $('#secForm').elements.auto_pay_method.value = s.auto_pay_method || ''; $('#secForm').elements.sms_sender_id.value = s.sms_sender_id || ''; $('#secForm').elements.low_balance_threshold.value = s.low_balance_threshold ?? 50; $('#secForm').elements.ip_whitelist.value = s.ip_whitelist || '';
    $('#sessHost').innerHTML = table(sess.rows, [['kind', 'Console'], ['ip_address', 'IP'], ['user_agent', 'Device'], ['last_active_at', 'Last active'], [(r) => '<button type="button" class="danger" data-sess="' + r.id + '">Revoke</button>', '']]);
    $('#sessHost').querySelectorAll('[data-sess]').forEach((b) => b.onclick = guard(async () => { await api('/account/sessions/' + b.dataset.sess, { method: 'DELETE' }); loadAccess(); }));
    $('#loginHost').innerHTML = table(ev.rows.slice(0, 30), [['created_at', 'When'], ['event', 'Event'], ['ip_address', 'IP'], ['alert_sent', 'Alert']]);
    $('#apiKeyHost').innerHTML = table(keys.rows, [['name', 'Name'], ['prefix', 'Prefix'], [(r) => (r.abilities || []).join(', '), 'Abilities'], ['rate_limit', 'Rate/min'], ['last_used_at', 'Last used'], ['expires_at', 'Expires'], [(r) => r.revoked_at ? '<span class="chip off">revoked</span>' : '<button type="button" class="danger" data-key="' + r.id + '">Revoke</button>', '']]);
    $('#apiKeyHost').querySelectorAll('[data-key]').forEach((b) => b.onclick = guard(async () => { if (!confirm('Revoke this API key?')) return; await api('/api-keys/' + b.dataset.key, { method: 'DELETE' }); loadAccess(); }));
  }
  function bindAccess() {
    const p = $('#accessPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1';
    $('#secForm').onsubmit = guard(async (e) => { e.preventDefault(); const f = e.target; await api('/account/security', { method: 'PUT', body: JSON.stringify({ require_2fa: f.elements.require_2fa.checked, login_alerts: f.elements.login_alerts.checked, auto_pay_enabled: f.elements.auto_pay_enabled.checked, sandbox_mode: f.elements.sandbox_mode.checked, auto_pay_method: f.elements.auto_pay_method.value || null, sms_sender_id: f.elements.sms_sender_id.value || null, low_balance_threshold: Number(f.elements.low_balance_threshold.value || 0), ip_whitelist: f.elements.ip_whitelist.value }) }); msg('#secMsg', 'Security policy saved.', true); });
    $('#apiKeyForm').onsubmit = guard(async (e) => { e.preventDefault(); const f = e.target; const body = { name: f.elements.name.value, abilities: f.elements.abilities.value ? f.elements.abilities.value.split(',').map((x) => x.trim()).filter(Boolean) : undefined, rate_limit: f.elements.rate_limit.value ? Number(f.elements.rate_limit.value) : undefined, expires_in_days: f.elements.expires_in_days.value ? Number(f.elements.expires_in_days.value) : undefined }; const r = await api('/api-keys', { method: 'POST', body: JSON.stringify(body) }); msg('#apiKeyMsg', 'Secret (copy now, shown once): ' + r.secret, true); f.reset(); loadAccess(); });
  }

  // ---------------------------------------------------------------- notifications
  async function loadNotifications() {
    if (!$('#nfHost')) return;
    const [j, d] = await Promise.all([api('/notifications'), api('/digest')]);
    $('#nfHost').innerHTML = (j.rows || []).length ? j.rows.map((n) => '<article style="padding:10px 0;border-bottom:1px solid #edf1f7;font-size:13px"><b>' + esc(n.title) + '</b> ' + (n.read_at ? '<span class="chip off">read</span>' : '<button type="button" data-nf="' + n.id + '">Mark read</button>') + '<small class="small" style="display:block;color:#71809b">' + esc(n.level) + ' · ' + esc(n.created_at) + '</small><span>' + esc(n.body) + '</span>' + (n.link ? ' <a class="small" href="' + esc(n.link) + '">Open</a>' : '') + '</article>').join('') : '<p class="empty">No notifications.</p>';
    $('#nfHost').querySelectorAll('[data-nf]').forEach((b) => b.onclick = guard(async () => { await api('/notifications/' + b.dataset.nf + '/read', { method: 'POST', body: '{}' }); loadNotifications(); }));
    $('#digestForm').elements.frequency.value = d.digest.frequency; $('#digestForm').elements.channel.value = d.digest.channel; $('#digestForm').elements.enabled.checked = !!d.digest.enabled;
    CRUD.mountAll($('#notificationsPanel'));
  }
  function bindNotifications() { const p = $('#notificationsPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1'; $('#nfReadAll').onclick = guard(loadNotifications); $('#digestForm').onsubmit = guard(async (e) => { e.preventDefault(); const f = e.target; await api('/digest', { method: 'PUT', body: JSON.stringify({ frequency: f.elements.frequency.value, channel: f.elements.channel.value, enabled: f.elements.enabled.checked }) }); msg('#digestMsg', 'Digest saved.', true); }); }

  // ---------------------------------------------------------------- account / KYC / checklist
  async function loadAccount() {
    if (!$('#acctForm')) return;
    const [acct, onb] = await Promise.all([api('/account'), api('/onboarding')]);
    const r = acct.reseller || {}; const f = $('#acctForm').elements;
    f.name.value = r.name || ''; f.contact_person.value = r.contact_person || ''; f.id_number.value = r.id_number || ''; f.business_name.value = r.business_name || ''; f.sla_hours.value = r.sla_hours || 24; f.auto_renew_subscription.checked = !!r.auto_renew_subscription;
    $('#kycStatus').textContent = 'KYC status: ' + (r.kyc_status || 'not_submitted').replace('_', ' ') + (r.kyc_submitted_at ? ' · submitted ' + r.kyc_submitted_at : '') + (r.kyc_reviewed_at ? ' · reviewed ' + r.kyc_reviewed_at : '') + (r.kyc_note ? ' · note: ' + r.kyc_note : '');
    $('#onbHost').innerHTML = '<div class="health-tiles">' + tile('Checklist', onb.percent + '%', onb.completed + ' of ' + onb.total + ' steps') + '</div>' + table(onb.steps, [['label', 'Step'], ['completed', 'Done'], [(s) => s.completed ? '<span class="chip ok">done</span>' : '<a class="small" href="' + esc(s.link || '#') + '">Go</a>', '']]);
  }
  function bindAccount() {
    const p = $('#accountPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1';
    $('#acctForm').onsubmit = guard(async (e) => { e.preventDefault(); const f = e.target; await api('/account', { method: 'PUT', body: JSON.stringify({ name: f.elements.name.value, contact_person: f.elements.contact_person.value || null, id_number: f.elements.id_number.value || null, business_name: f.elements.business_name.value || null, sla_hours: Number(f.elements.sla_hours.value || 24), auto_renew_subscription: f.elements.auto_renew_subscription.checked }) }); msg('#acctMsg', 'Profile saved.', true); });
    $('#kycForm').onsubmit = guard(async (e) => { e.preventDefault(); const f = e.target; await api('/account/kyc', { method: 'POST', body: JSON.stringify({ contact_person: f.elements.contact_person.value, id_number: f.elements.id_number.value, business_name: f.elements.business_name.value, documents: f.elements.documents.value || null }) }); msg('#kycMsg', 'Submitted for verification.', true); loadAccount(); });
  }

  // ---------------------------------------------------------------- SLA desk
  async function loadSla() { if (!$('#slaHost')) return; const j = await api('/sla'); $('#slaHost').innerHTML = '<div class="health-tiles">' + tile('Open', j.summary.open) + tile('In progress', j.summary.in_progress) + tile('Breached', j.summary.breached ?? (j.rows || []).filter((t) => t.breached).length, null, 'warn') + tile('Average first response', j.summary.avg_first_response_minutes ?? '—', 'minutes') + '</div>' + table(j.rows, [['reference', 'Ticket'], ['subject', 'Subject'], ['client', 'Client'], ['priority', 'Priority'], ['status', 'Status'], ['sla_due_at', 'Due'], [(t) => t.breached ? '<span class="chip off">breached</span>' : (t.minutes_left === null ? '—' : t.minutes_left + ' min left'), 'SLA']]); }

  // ---------------------------------------------------------------- alerts
  async function loadAlerts() {
    if (!$('#alHost')) return;
    const j = await api('/alerts');
    $('#alHost').textContent = j.fired && j.fired.length ? j.fired.length + ' rule(s) fired on this check.' : 'No rule fired on this check.';
    const ev = await api('/email-previews');
    $('#emailPrevHost').innerHTML = table(ev.rows || [], [['recipient', 'Recipient'], ['subject', 'Subject'], ['status', 'Status'], ['created_at', 'Created'], [(r) => r.status !== 'sent' ? '<button type="button" data-send="' + r.id + '">Send</button>' : '—', '']]);
    $('#emailPrevHost').querySelectorAll('[data-send]').forEach((b) => b.onclick = guard(async () => { await api('/email-previews/' + b.dataset.send + '/send', { method: 'POST', body: '{}' }); loadAlerts(); }));
    CRUD.mountAll($('#alertsPanel'));
  }
  function bindAlerts() { const p = $('#alertsPanel'); if (!p || p.dataset.bound) return; p.dataset.bound = '1'; $('#alRun').onclick = guard(loadAlerts); $('#emailPrevForm').onsubmit = guard(async (e) => { e.preventDefault(); const f = e.target; await api('/records/email-previews', { method: 'POST', body: JSON.stringify({ recipient: f.elements.recipient.value, subject: f.elements.subject.value, body: f.elements.body.value, provider: 'log' }) }); f.reset(); msg('#alHost', 'Preview saved.', true); loadAlerts(); }); }

  // ---------------------------------------------------------------- setup assistant (built-in guide + activated AI provider)
  const SETUP_STEPS = [
    { t: 'Create the site', d: 'A site (sales point) is the place your router is. It gets its own portal address /isp/connect/<slug>, its own portal design and its own reports. Create one per location.', l: '/isp/reseller/sites', q: 'How do I create a site and what is a sales point?' },
    { t: 'Create the API user on the MikroTik router', d: 'Create a dedicated RouterOS API user with the required permissions, enable the API service, and restrict access to trusted addresses. See the router guide before exposing the API.', l: '/isp/reseller/routers', q: 'How do I create the API user on the MikroTik router?' },
    { t: 'Make the router reachable', d: 'The platform must be able to open TCP 8728 on the router: forward the port on a public IP (and allow only the platform address), use a WireGuard tunnel, or register the LAN IP when the platform is on the same network. A router behind CGNAT without a tunnel cannot be reached.', l: '/isp/reseller/routers', q: 'How do I make the router API reachable from the platform?' },
    { t: 'Set up the hotspot', d: 'Run /ip hotspot setup on the router, allow http-pap in the hotspot profile, and add the platform host to the walled garden so unpaid customers can still reach the portal and pay.', l: '/isp/reseller/routers', q: 'How do I set up the hotspot profile and walled garden?' },
    { t: 'Point the login page to your portal', d: 'Replace hotspot/login.html on the router with the redirect page from the guide so customers land on https://<your platform>/isp/connect/<site slug>.', l: '/isp/reseller/routers', q: 'How do I replace login.html so customers reach my portal?' },
    { t: 'Register the router here', d: 'Enter the router name, IP or hostname, API port (8728), vendor MikroTik, the site and the API user name and password from step 2. Then switch the router on in the list.', l: '/isp/reseller/routers', q: 'How do I register my router in the console?' },
    { t: 'Install the heartbeat agent', d: 'Router tools → choose the router → Install heartbeat agent. It reports every minute so the console shows whether the router is online.', l: '/isp/reseller/routerops', q: 'How do I install the heartbeat agent?' },
    { t: 'Create your packages', d: 'Packages → name, price, speed in Mbps, how long it lasts, optional data cap and device limit. Review the speed and validity before saving and test the resulting access.', l: '/isp/reseller/packages', q: 'How do I create packages and prices?' },
    { t: 'Connect a payment method', d: 'Payments → choose M-Pesa (Daraja), SnapCashPay, Paystack, PayPal, PayHero or another aggregator, paste its keys and save. Use Sandbox keys until the whole flow works.', l: '/isp/reseller/gateways', q: 'How do I add M-Pesa or SnapCashPay so customers can pay?' },
    { t: 'Choose the portal design', d: 'Templates → pick a layout and colours. Portal design → logo, contact details, custom text and the QR poster customers scan.', l: '/isp/reseller/themes', q: 'How do I change the look of my portal?' },
    { t: 'Test the whole flow', d: 'Join the Wi-Fi with a phone, buy the cheapest bundle, and check that the phone gets online and that /ip hotspot user print where comment~"netbill" shows the new user on the router.', l: '/isp/reseller/customers', q: 'How do I test that everything works end to end?' },
  ];
  const askButtons = (root) => { (root || document).querySelectorAll('[data-ask]').forEach((b) => { b.onclick = () => { const f = $('#assistantForm'); if (!f) return; f.hidden = false; f.elements.question.value = b.dataset.ask; if (f.requestSubmit) { f.requestSubmit(); } else { f.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true })); } }; }); };
  function renderAssistantSteps() {
    const host = $('#assistantSteps'); if (!host) return;
    host.innerHTML = SETUP_STEPS.map((s, i) => '<details class="howto"><summary>' + (i + 1) + '. ' + esc(s.t) + '</summary><p>' + esc(s.d) + '</p><p><a href="' + s.l + '">Open this page</a> · <button type="button" class="ghost" data-ask="' + esc(s.q) + '">Ask the assistant about this step</button></p></details>').join('');
    askButtons(host);
  }
  function answerHtml(j) {
    const src = j.source === 'provider' ? 'Answered with AI assistance' : (j.source === 'guide' ? 'From the built-in guide' : 'Not covered by the guide');
    return '<article class="assistant-answer"><p class="small">' + src + (j.sections && j.sections.length ? ' · matched: ' + esc(j.sections.join(', ')) : '') + '</p><pre>' + esc(j.answer) + '</pre>' + (j.explain ? '<p class="small">' + esc(j.explain) + '</p>' : '') + '</article>';
  }
  async function loadAssistant() {
    const host = $('#assistantStatus'), form = $('#assistantForm'); if (!host) return;
    renderAssistantSteps();
    const stepButtons = () => document.querySelectorAll('#assistantSteps [data-ask]');
    stepButtons().forEach((b) => { b.disabled = true; });
    if (form && !form.dataset.bound) {
      form.dataset.bound = '1';
      form.onsubmit = async (e) => {
        e.preventDefault(); const out = $('#assistantAnswer'), btn = form.querySelector('button'); btn.disabled = true;
        out.innerHTML = '<p class="small">Looking in the guide…</p>';
        try { out.innerHTML = answerHtml(await api('/assistant/ask', { method: 'POST', body: JSON.stringify({ question: form.elements.question.value }) })); }
        catch (err) { out.innerHTML = '<p class="crud-error" role="alert">' + esc(err.message) + '</p>'; }
        btn.disabled = false;
      };
    }
    try {
      const j = await api('/assistant');
      if (!j.enabled) { host.innerHTML = 'The assistant is switched off by the platform administrator. The steps below still work.'; if (form) form.hidden = true; return; }
      host.innerHTML = esc(j.greeting) + (j.ai_active ? ' <span class="chip ok">AI assistance active</span>' : ' <span class="chip off">Built-in guide only</span>');
      if (form) { form.hidden = false; form.querySelector('button[type=submit]').disabled = false; }
      stepButtons().forEach((b) => { b.disabled = false; });
      const sug = $('#assistantSuggestions');
      if (sug) { sug.innerHTML = (j.suggestions || []).map((x) => '<button type="button" class="ghost" data-ask="' + esc(x) + '">' + esc(x) + '</button>').join(''); askButtons(sug); }
    } catch (e) { host.innerHTML = '<span class="crud-error" role="alert">' + esc(e.message) + '</span>'; }
  }

  // ---------------------------------------------------------------- per-step explainers for the main pages
  const SECTION_STEPS = {
    customers: ['Open the list to see everyone who has bought from you.', 'Use the search and status filter to find a client.', 'Open a client to see sessions and payments, suspend or activate them, disconnect a live session, or set a static IP / MAC.', 'Export the list as CSV when you need it for accounting.'],
    packages: ['Decide what the customer sees: name, price, optional category tab, badge and promo line.', 'Decide what the customer gets: speed in Mbps, how long it lasts, optional data cap, speed after the cap and devices at once.', 'Decide how it is billed: time, speed, data, hybrid or per device; one-off or recurring.', 'Save. Review the speed and validity before saving and test the resulting access.'],
    routers: ['Create the API user on the router and make TCP 8728 reachable (see the guide under the form).', 'Fill the form: name, IP or hostname, port 8728, vendor MikroTik, the site, and the API user name and password.', 'Switch the router on in the list. A disabled router is never touched.', 'Install the heartbeat agent from Router tools so the console shows the router online.', 'Buy the cheapest bundle on the portal to test: a user nb-s<id> appears on the router within a second.'],
    sites: ['Add one site per location; the name is what customers see.', 'Copy the portal address /isp/connect/<slug> — the router login page redirects to it.', 'Use Portal design to give the site its own look.', 'Assign each router to a site so reports show the right location.'],
    gateways: ['Choose the provider you want to accept (M-Pesa Daraja, SnapCashPay, Paystack, PayPal, PayHero or another aggregator).', 'Paste the keys exactly as the provider dashboard shows them; they are encrypted and never shown again.', 'Register the callback / webhook URL shown in the form in the provider dashboard.', 'Save, then test with a sandbox key before switching to Live.', 'Use Payment ops to test a gateway, retry a stuck payment or reconcile a statement.'],
    themes: ['Pick the layout and the skin (colours) customers see.', 'Preview on a phone — most customers pay from a phone.', 'Save. Portal design holds versions per site, the logo, contact details and the QR poster.'],
    team: ['Invite each staff member with their own e-mail address.', 'Give the lowest role that lets them do their job: owner (everything), manager (everything except ownership), operator (clients, vouchers, sessions) or agent (sales only).', 'Review the activity log regularly.', 'Remove access when a member leaves and review active sessions.'],
    access: ['Decide whether two-factor is mandatory for every member.', 'Add approved IP addresses if the console should only open from your office networks.', 'Review live sessions and sign-in events; revoke what you do not recognise.', 'Create an API key only for a named integration and revoke it when it is no longer used.'],
    account: ['Fill the workspace profile: name, contact person and support hours.', 'Submit KYC (contact person, ID number, business name, documents) before payouts.', 'Follow the setup checklist; each item links to the page where it is done.'],
    sms: ['Store the SMS provider keys (Africa\'s Talking or Vertext) and send a test message.', 'Set the sender ID customers see.', 'Review the message log; failed sends can be retried.', 'Notifications holds the templates and the rules that send them.'],
    assistant: ['Open a step under "Setup steps" to read what to do and where.', 'Use "Ask the assistant about this step" or type your own question.', 'The answer comes from the platform guide; when AI assistance is available it uses that same guide.', 'If the guide does not cover it, the assistant says so — contact support.'],
  };
  function sectionGuide(sec) {
    const host = document.querySelector('[data-panel-section~="' + sec + '"]'); if (!host || sec === 'assistant') return;
    let box = host.querySelector(':scope > .howto');
    if (!box) { box = document.createElement('details'); box.className = 'howto'; const h2 = host.querySelector(':scope > h2'); if (h2) { h2.after(box); } else { host.prepend(box); } }
    const steps = SECTION_STEPS[sec];
    box.innerHTML = '<summary>How to use this page — step by step</summary>' + (steps ? '<ol>' + steps.map((x) => '<li>' + esc(x) + '</li>').join('') + '</ol>' : '<p>Choose what you want to change, save it, and check the result on this page. Every change is written to the activity log.</p>');
  }

  // ---------------------------------------------------------------- section → loader
  const LOADERS = { assistant: loadAssistant, /*EXT:F-BEGIN*/ 'portal-experience': () => EXT.loadSection('portal-experience'), 'portal-qr': () => EXT.loadSection('portal-qr'), 'portal-currency': () => EXT.loadSection('portal-currency'), 'ai-pricing': () => EXT.loadSection('ai-pricing'), 'ai-churn': () => EXT.loadSection('ai-churn'), 'ai-copy': () => EXT.loadSection('ai-copy'), 'ai-promos': () => EXT.loadSection('ai-promos'), 'ai-chatbot': () => EXT.loadSection('ai-chatbot'), 'ai-anomalies': () => EXT.loadSection('ai-anomalies'), 'ai-bandwidth': () => EXT.loadSection('ai-bandwidth'), 'ai-revenue': () => EXT.loadSection('ai-revenue'), 'ai-fraud': () => EXT.loadSection('ai-fraud'), 'ai-translation': () => EXT.loadSection('ai-translation'), 'ai-digest': () => EXT.loadSection('ai-digest'), 'ai-faq': () => EXT.loadSection('ai-faq'), 'ai-images': () => EXT.loadSection('ai-images'), 'ai-experiments': () => EXT.loadSection('ai-experiments'), 'ai-voice': () => EXT.loadSection('ai-voice'), 'ai-documents': () => EXT.loadSection('ai-documents'), 'nps': () => EXT.loadSection('nps'), 'csat': () => EXT.loadSection('csat'), 'lifecycle': () => EXT.loadSection('lifecycle'), 'winback': () => EXT.loadSection('winback'), 'onboarding': () => EXT.loadSection('onboarding'), 'rewards': () => EXT.loadSection('rewards'), 'feedback': () => EXT.loadSection('feedback'), 'complaints': () => EXT.loadSection('complaints'), 'vip': () => EXT.loadSection('vip'), 'family': () => EXT.loadSection('family'), 'pause-resume': () => EXT.loadSection('pause-resume'), 'wallets': () => EXT.loadSection('wallets'), 'gift-credit': () => EXT.loadSection('gift-credit'), 'loyalty': () => EXT.loadSection('loyalty'), 'push': () => EXT.loadSection('push'), 'session-alerts': () => EXT.loadSection('session-alerts'), 'usage-digest': () => EXT.loadSection('usage-digest'), 'device-cleanup': () => EXT.loadSection('device-cleanup'), 'anti-sharing': () => EXT.loadSection('anti-sharing'), 'prepaid-cards': () => EXT.loadSection('prepaid-cards'), 'affiliates': () => EXT.loadSection('affiliates'), 'community': () => EXT.loadSection('community'), 'device-whitelist': () => EXT.loadSection('device-whitelist'), 'feedback-widget': () => EXT.loadSection('feedback-widget'), 'global-search': () => EXT.loadSection('global-search'), 'bulk-ops': () => EXT.loadSection('bulk-ops'), 'scheduled-actions': () => EXT.loadSection('scheduled-actions'), 'workflows': () => EXT.loadSection('workflows'), 'alert-rules': () => EXT.loadSection('alert-rules'), 'digests': () => EXT.loadSection('digests'), 'report-centre': () => EXT.loadSection('report-centre'), 'history': () => EXT.loadSection('history'), 'mobile-actions': () => EXT.loadSection('mobile-actions'), 'shortcuts': () => EXT.loadSection('shortcuts'), 'widgets': () => EXT.loadSection('widgets'), 'staff-dashboards': () => EXT.loadSection('staff-dashboards'), 'data-import-export': () => EXT.loadSection('data-import-export'), 'templates': () => EXT.loadSection('templates'), 'notification-channels': () => EXT.loadSection('notification-channels'), 'accessibility': () => EXT.loadSection('accessibility'), 'offline': () => EXT.loadSection('offline'), 'emergency-stop': () => EXT.loadSection('emergency-stop'), 'investor-view': () => EXT.loadSection('investor-view'), 'activity-log': () => EXT.loadSection('activity-log'), 'kpi-snapshots': () => EXT.loadSection('kpi-snapshots'), 'segments': () => EXT.loadSection('segments'), 'saved-views': () => EXT.loadSection('saved-views'), 'agent-toolkit': () => EXT.loadSection('agent-toolkit'), 'sub-resellers': () => EXT.loadSection('sub-resellers'), 'franchise-kit': () => EXT.loadSection('franchise-kit'), 'multi-tenant': () => EXT.loadSection('multi-tenant'), 'consignment': () => EXT.loadSection('consignment'), 'commissions': () => EXT.loadSection('commissions'), 'investor-pack': () => EXT.loadSection('investor-pack'), 'business-plan': () => EXT.loadSection('business-plan'), 'financing': () => EXT.loadSection('financing'), 'compliance-tracker': () => EXT.loadSection('compliance-tracker'), 'tax-reports': () => EXT.loadSection('tax-reports'), 'legal-templates': () => EXT.loadSection('legal-templates'), 'marketplace': () => EXT.loadSection('marketplace'), 'suppliers': () => EXT.loadSection('suppliers'), 'group-buying': () => EXT.loadSection('group-buying'), 'expansion-playbook': () => EXT.loadSection('expansion-playbook'), 'benchmarks': () => EXT.loadSection('benchmarks'), 'peer-learning': () => EXT.loadSection('peer-learning'), 'health-score': () => EXT.loadSection('health-score'), 'certification': () => EXT.loadSection('certification'), 'academy': () => EXT.loadSection('academy'), 'goals': () => EXT.loadSection('goals'), 'growth-engine': () => EXT.loadSection('growth-engine'), 'localisation': () => EXT.loadSection('localisation'),/*EXT:F-END*/ sites: () => CRUD.mountAll(), domains: loadDomains, routerops: loadRouterOps, packagetools: loadPackageTools, coupons: loadCoupons, reports: loadReports, payops: loadPayOps, refunds: () => CRUD.mountAll(), smstools: () => CRUD.mountAll(), portaldesign: loadPortalDesign, portalanalytics: loadPortalAnalytics, analytics: loadAnalytics, kpis: loadKpis, guestpasses: loadGuestPasses, referrals: loadReferrals, radius: loadRadius, access: loadAccess, notifications: loadNotifications, account: loadAccount, sla: loadSla, alerts: loadAlerts, schedules: () => CRUD.mountAll(), webhooks: () => CRUD.mountAll() };
  const BINDERS = { domains: loadDomains, routerops: bindRouterOps, packagetools: bindPackageTools, coupons: bindCoupons, reports: bindReports, payops: bindPayOps, portaldesign: bindPortalDesign, portalanalytics: bindPortalAnalytics, analytics: bindAnalytics, guestpasses: bindGuestPasses, referrals: bindReferrals, radius: bindRadius, access: bindAccess, notifications: bindNotifications, account: bindAccount, alerts: bindAlerts };
  document.addEventListener('DOMContentLoaded', async () => {
    if (window.resellerWorkspaceReady && await window.resellerWorkspaceReady === false) return;
    const sec = document.body.dataset.consoleSection || 'dashboard';
    sectionGuide(sec);
    const l = LOADERS[sec]; if (!l) return;
    (BINDERS[sec] || (() => {}))();
    guard(l)();
  });
  window.RESELLER_OPS = { load: (s) => (LOADERS[s] || (() => {}))() };
})();
