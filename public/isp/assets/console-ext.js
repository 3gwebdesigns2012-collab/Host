/* RemitOva console — extended feature specification (sections AK-AM admin, AN-AQ reseller).
   One small script behind every generated page: it renders the live insights (suggestions, never blocking), the
   bespoke widgets (AI copy/translate/extract, macros, exports, posters, PDFs, security keys …) and the action forms,
   then mounts the plain-field record lists through the existing CRUD component. Loaded with `defer` before the
   console scripts; exposes window.EXT (reseller) and window.loadExtSection (admin). No dependencies. */
(function () {
  'use strict';
  var ADMIN_KEY = 'netbill_admin_token', RESELLER_KEY = 'netbill_token';
  var isAdmin = location.pathname.indexOf('/isp/admin') === 0 || location.pathname.indexOf('/admin') === 0;
  var BASE = isAdmin ? '/isp/api/admin' : '/isp/api/reseller';
  var cache = {};

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function token() { return sessionStorage.getItem(isAdmin ? ADMIN_KEY : RESELLER_KEY) || ''; }
  function headers(extra) { var h = { 'Authorization': 'Bearer ' + token(), 'Accept': 'application/json', 'Content-Type': 'application/json' }; return Object.assign(h, extra || {}); }
  async function api(url, opts) {
    opts = opts || {};
    // A deadline, so a request that never answers shows an error instead of leaving the page on "Loading…".
    var ctl = typeof AbortController === 'function' ? new AbortController() : null, timer = ctl ? setTimeout(function () { ctl.abort(); }, 25000) : null, r;
    try {
      r = await fetch(url, Object.assign({}, opts, { signal: ctl ? ctl.signal : undefined, headers: headers(opts.headers) }));
    } catch (err) {
      throw new Error(err && err.name === 'AbortError' ? 'The server did not answer within 25 seconds. Try again.' : 'Could not reach the server. Check your connection and try again.');
    } finally { if (timer) { clearTimeout(timer); } }
    var ct = r.headers.get('content-type') || '';
    if (ct.indexOf('json') === -1) { if (!r.ok) throw new Error('Request failed (' + r.status + ')'); return r.blob(); }
    var j = await r.json().catch(function () { return {}; });
    if (r.status === 401 && isAdmin) { sessionStorage.removeItem(ADMIN_KEY); location.replace('/isp/admin/login'); }
    if (r.status === 401 && !isAdmin) { location.replace('/isp/login'); }
    if (r.status === 429) { throw new Error('Too many requests in a short time. Wait a few seconds and try again.'); }
    if (!r.ok) throw new Error(j.message || ('Request failed (' + r.status + ')'));
    return j;
  }
  function money(v) { return (v == null || isNaN(v)) ? '—' : Number(v).toLocaleString(undefined, { maximumFractionDigits: 2 }); }
  function fmtVal(v) {
    if (v === null || v === undefined || v === '') return '—';
    if (typeof v === 'boolean') return v ? 'yes' : 'no';
    if (typeof v === 'object') return esc(JSON.stringify(v));
    if (typeof v === 'string' && /^\d{4}-\d{2}-\d{2}T/.test(v)) return esc(new Date(v).toLocaleString());
    return esc(v);
  }
  function tableHtml(columns, rows, max) {
    rows = (rows || []).slice(0, max || 50);
    if (!rows.length) return '<p class="small">No rows yet.</p>';
    var cols = columns && columns.length ? columns : Object.keys(rows[0]);
    var h = '<div class="table-wrap"><table><thead><tr>' + cols.map(function (c) { return '<th>' + esc(c) + '</th>'; }).join('') + '</tr></thead><tbody>';
    rows.forEach(function (r) { h += '<tr>' + cols.map(function (c) { var v = (r && r[c] !== undefined) ? r[c] : (Array.isArray(r) ? r[cols.indexOf(c)] : ''); return '<td data-label="' + esc(c) + '">' + fmtVal(v) + '</td>'; }).join('') + '</tr>'; });
    return h + '</tbody></table></div>';
  }

  // ------------------------------------------------------------------ styles (one place; consoles already allow inline styles)
  var css = '.ext-insight,.ext-widget,.ext-action,.ext-result{margin:14px 0 4px}.ext-insight{border:1px solid #e3e9f4;border-radius:14px;padding:14px;background:#fbfcff}.ext-insight.thin{background:#fffdf5;border-color:#f1e4c3}.ext-insight .summary{font-size:15px;line-height:1.5;margin:0 0 10px}.ext-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:8px;margin:8px 0}.ext-tile{background:#fff;border:1px solid #e3e9f4;border-radius:10px;padding:9px 10px;min-width:0}.ext-tile b{display:block;font-size:16px;overflow-wrap:anywhere}.ext-tile span{display:block;font-size:11px;color:#63728f}.ext-tile small{display:block;font-size:10px;color:#8a94a8}.ext-notes{margin:8px 0 0;padding-left:18px;font-size:13px}.ext-sugg{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start;border-left:3px solid #ffc247;background:#fff8e8;border-radius:10px;padding:10px;margin:8px 0;font-size:13px}.ext-sugg .txt{flex:1 1 220px}.ext-sugg .btns{display:flex;gap:6px}.ext-sugg button,.ext-small-btn{background:#fff;border:1px solid #cfd8ea;border-radius:8px;padding:5px 9px;font-size:12px;cursor:pointer;color:#071b57}.ext-sugg.blocking{border-left-color:#d13b3b;background:#fff1f1}.ext-insight h4,.ext-widget h4,.ext-action h4{margin:12px 0 6px;font-size:13px}.ext-form{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px;align-items:end}.ext-form label{display:flex;flex-direction:column;gap:4px;font-size:12px;color:#37455e;min-width:0}.ext-form input,.ext-form select,.ext-form textarea{width:100%;box-sizing:border-box;padding:10px;border:1px solid #dce4f1;border-radius:9px;font:inherit;background:#fff;min-width:0}.ext-form textarea{min-height:84px}.ext-form input[type=checkbox]{width:auto}.ext-form .check{flex-direction:row;align-items:center;gap:8px}.ext-form button{background:#0754e8;color:#fff;border:0;border-radius:10px;padding:11px 16px;font-weight:700;cursor:pointer;min-height:42px}.ext-form button.sec{background:#fff;color:#071b57;border:1px solid #cfd8ea}.ext-hint{font-size:12px;color:#63728f;margin:6px 0 0}.ext-result{border-radius:12px;padding:12px;background:#f3f6ff;font-size:13px;overflow-wrap:anywhere}.ext-result.err{background:#fff1f1}.ext-result .msg{font-weight:600;margin:0 0 6px}.ext-result .explain{color:#63728f;font-size:12px;margin:4px 0}.ext-result pre{white-space:pre-wrap;word-break:break-word;font-size:12px;background:#fff;border-radius:8px;padding:8px;margin:6px 0;max-height:320px;overflow:auto}.ext-result img{max-width:100%;height:auto;border-radius:10px;display:block;margin:8px 0}.ext-result a.btn,.ext-link a{display:inline-block;background:#fff;border:1px solid #cfd8ea;border-radius:8px;padding:6px 10px;color:#071b57;text-decoration:none;font-size:12px;margin:4px 6px 4px 0}.ext-kv{display:grid;grid-template-columns:minmax(120px,40%) 1fr;gap:3px 10px;margin:6px 0}.ext-kv div:nth-child(odd){color:#63728f}.ext-skel{height:14px;border-radius:7px;background:linear-gradient(90deg,#eef2fb,#f8faff,#eef2fb);margin:6px 0}.ext-drafts textarea{width:100%;box-sizing:border-box;min-height:70px;border:1px solid #dce4f1;border-radius:8px;padding:8px;font:inherit}.ext-quiet{color:#63728f;font-size:12px}';
  var st = document.createElement('style'); st.id = 'console-ext-css'; st.textContent = css; document.head.appendChild(st);

  // ------------------------------------------------------------------ insights
  function renderInsight(host, doc, portal) {
    var h = '';
    if (!doc || doc.error) { host.innerHTML = '<p class="small">This insight could not be loaded.</p>'; return; }
    host.className = 'ext-insight' + (doc.status === 'thin' ? ' thin' : '');
    h += '<p class="summary">' + esc(doc.summary || '') + '</p>';
    var tiles = doc.tiles || [];
    if (tiles.length) h += '<div class="ext-tiles">' + tiles.map(function (t) { return '<div class="ext-tile"><span>' + esc(t.label) + '</span><b>' + fmtVal(t.value) + '</b>' + (t.hint ? '<small>' + esc(t.hint) + '</small>' : '') + '</div>'; }).join('') + '</div>';
    (doc.suggestions || []).forEach(function (s) {
      var blocking = !!s.blocking;
      h += '<div class="ext-sugg' + (blocking ? ' blocking' : '') + '"><div class="txt"><b>' + esc(s.title || (blocking ? 'Needs attention' : 'Suggestion')) + '</b><br>' + esc(s.text || '') + (s.confidence != null ? ' <span class="small">(' + Math.round(s.confidence * 100) + '% confidence)</span>' : '') + '</div><div class="btns">';
      if (s.action && s.action.url) h += '<a class="ext-small-btn" href="' + esc(s.action.url) + '">' + esc(s.action.label || 'Open') + '</a>';
      if (isAdmin && s.key) h += '<button type="button" data-fb="useful" data-key="' + esc(s.key) + '" title="Useful">👍</button><button type="button" data-fb="not_useful" data-key="' + esc(s.key) + '" title="Not useful">👎</button>';
      h += '</div></div>';
    });
    (doc.tables || []).slice(0, 3).forEach(function (t) { h += '<h4>' + esc(t.title || 'Details') + '</h4>' + tableHtml(t.columns, t.rows, 25); });
    if ((doc.notes || []).length) h += '<ul class="ext-notes">' + doc.notes.map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('') + '</ul>';
    if (doc.status === 'thin') h += '<p class="ext-quiet">Not enough data yet — this fills in as your network is used.</p>';
    host.innerHTML = h;
    host.querySelectorAll('[data-fb]').forEach(function (b) { b.addEventListener('click', function () {
      b.disabled = true;
      api(BASE + '/ext/ai/feedback', { method: 'POST', body: JSON.stringify({ feature: host.dataset.extInsight, suggestion_key: b.dataset.key, verdict: b.dataset.fb, comment: '' }) }).then(function () { b.textContent = '✓'; }).catch(function () { b.disabled = false; });
    }); });
  }
  async function loadInsight(host, portal) {
    var key = host.dataset.extInsight; var url = BASE + '/insights/' + encodeURIComponent(key) + (host.dataset.params ? '?' + host.dataset.params.replace(/^&+/, '') : '');
    host.innerHTML = '<div class="ext-skel"></div><div class="ext-skel" style="width:70%"></div>';
    try { var doc = cache[url] || await api(url); cache[url] = doc; renderInsight(host, doc, portal); }
    catch (e) { host.className = 'ext-insight'; host.innerHTML = '<p class="small ext-quiet">' + esc(e.message) + '</p>'; }
  }

  // ------------------------------------------------------------------ forms for widgets and actions
  function parseFields(str) {
    return String(str || '').split(';').map(function (raw) { return raw.trim(); }).filter(Boolean).map(function (item) {
      var p = item.split(':'); var name = p[0], type = p[1] || 'text', label = p[2] || name, opts = p[3] || '';
      var options = {}; if (type === 'select') opts.split('|').forEach(function (o) { var kv = o.split('='); options[kv[0]] = kv[1] || kv[0]; });
      return { name: name, type: type, label: label, options: options };
    });
  }
  function fieldHtml(f) {
    var id = 'xf_' + f.name + '_' + Math.random().toString(36).slice(2, 7);
    if (f.type === 'textarea') return '<label>' + esc(f.label) + '<textarea name="' + esc(f.name) + '" id="' + id + '"></textarea></label>';
    if (f.type === 'select') return '<label>' + esc(f.label) + '<select name="' + esc(f.name) + '" id="' + id + '">' + Object.keys(f.options).map(function (k, i) { return '<option value="' + esc(k) + '"' + (i === 0 ? ' selected' : '') + '>' + esc(f.options[k]) + '</option>'; }).join('') + '</select></label>';
    if (f.type === 'checkbox') return '<label class="check"><input type="checkbox" name="' + esc(f.name) + '" id="' + id + '" value="1" checked> ' + esc(f.label) + '</label>';
    var t = f.type === 'number' ? 'number' : (f.type === 'date' ? 'date' : (f.type === 'datetime' ? 'datetime-local' : 'text'));
    return '<label>' + esc(f.label) + '<input type="' + t + '" name="' + esc(f.name) + '" id="' + id + '"></label>';
  }
  function readForm(form) {
    var out = {}; new FormData(form).forEach(function (v, k) { var el = form.elements[k]; if (el && el.type === 'checkbox') out[k] = el.checked; else if (el && el.type === 'number') out[k] = v === '' ? null : Number(v); else out[k] = v; });
    return out;
  }

  // WebAuthn helpers (AM.157) shared by the admin security-keys widget
  function b64uToBuf(s) { var b = atob(String(s).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(b, function (c) { return c.charCodeAt(0); }).buffer; }
  function bufToB64u(b) { return btoa(String.fromCharCode.apply(null, new Uint8Array(b))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function parsePk(o) { return { challenge: b64uToBuf(o.challenge), timeout: o.timeout || 60000, rpId: o.rp && o.rp.id, rp: o.rp, user: o.user ? { id: b64uToBuf(o.user.id), name: o.user.name, displayName: o.user.displayName } : undefined, allowCredentials: (o.allowCredentials || []).map(function (c) { return { id: b64uToBuf(c.id), type: 'public-key', transports: c.transports }; }), excludeCredentials: (o.excludeCredentials || []).map(function (c) { return { id: b64uToBuf(c.id), type: 'public-key' }; }), pubKeyCredParams: o.pubKeyCredParams || [{ type: 'public-key', alg: -7 }, { type: 'public-key', alg: -257 }], authenticatorSelection: o.authenticatorSelection || { userVerification: 'preferred' }, attestation: o.attestation || 'none' }; }
  function credToJSON(c) { var r = c.response, out = { id: c.id, rawId: bufToB64u(c.rawId), type: c.type, clientExtensionResults: c.getClientExtensionResults ? c.getClientExtensionResults() : {} }; if (r.attestationObject) { out.response = { attestationObject: bufToB64u(r.attestationObject), clientDataJSON: bufToB64u(r.clientDataJSON), transports: r.getTransports ? r.getTransports() : [] }; } else { out.response = { clientDataJSON: bufToB64u(r.clientDataJSON), authenticatorData: bufToB64u(r.authenticatorData), signature: bufToB64u(r.signature), userHandle: r.userHandle ? bufToB64u(r.userHandle) : null }; } return out; }

  function downloadWithToken(url, name) {
    return fetch(url, { headers: headers() }).then(function (r) { if (!r.ok) throw new Error('Download failed (' + r.status + ')'); return r.blob(); }).then(function (b) {
      var a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = name || url.split('/').pop(); document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1500);
    });
  }

  function renderResult(box, res, ctx) {
    box.className = 'ext-result';
    if (res instanceof Blob) { var a = document.createElement('a'); a.href = URL.createObjectURL(res); a.download = (ctx.name || 'download'); document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1500); box.innerHTML = '<p class="msg">File downloaded.</p>'; return; }
    var h = '';
    if (res.message) h += '<p class="msg">' + esc(res.message) + '</p>';
    if (res.explain) h += '<p class="explain">' + esc(res.explain) + '</p>';
    if (res.draft) { h += '<div class="ext-drafts"><label class="small">Draft (saved to the list below — edit there)</label><textarea readonly>' + esc(res.draft) + '</textarea>'; (res.alternatives || []).forEach(function (a) { if (a !== res.draft) h += '<label class="small">Alternative</label><textarea readonly>' + esc(a) + '</textarea>'; }); h += '</div>'; }
    if (res.translated) h += '<p class="explain">Translation</p><pre>' + esc(res.translated) + '</pre>';
    if (res.text && ctx.key === 'narrate') { h += '<pre>' + esc(res.text) + '</pre><button type="button" class="ext-small-btn" id="xt_speak">Read aloud</button>'; }
    if (res.svg || res.data_url) h += '<img alt="Poster preview" src="' + esc(res.data_url || ('data:image/svg+xml;base64,' + btoa(unescape(encodeURIComponent(res.svg))))) + '">';
    if (res.summary && typeof res.summary === 'string' && !res.message) h += '<p class="msg">' + esc(res.summary) + '</p>';
    if (res.kpi) h += '<div class="ext-tiles">' + Object.keys(res.kpi).map(function (k) { return '<div class="ext-tile"><span>' + esc(k) + '</span><b>' + money(res.kpi[k]) + '</b></div>'; }).join('') + '</div>';
    if (res.top_resellers) h += '<h4>Top resellers</h4>' + tableHtml(['reseller', 'payments', 'minor'], res.top_resellers.map(function (r) { return [r.reseller, r.payments, money(r.minor)]; }));
    if (res.report && res.report.columns) h += tableHtml(res.report.columns, res.report.rows);
    if (res.columns) h += tableHtml(res.columns, res.rows) + (res.truncated ? '<p class="small">Showing the first 500 rows.</p>' : '');
    if (res.fields) h += '<h4>Extracted fields</h4><pre>' + esc(JSON.stringify(res.fields, null, 2)) + '</pre>';
    if (res.entries) h += '<ul class="ext-notes">' + res.entries.map(function (e) { return '<li>' + esc(e) + '</li>'; }).join('') + '</ul>';
    if (res.errors && res.errors.length) h += '<h4>Problems</h4><pre>' + esc(res.errors.join('\n')) + '</pre>';
    if (res.results) h += tableHtml(['step', 'ok', 'detail'], res.results.map(function (r) { return [r.step, r.ok ? 'yes' : 'no', r.detail || '']; }));
    if (res.by_day) h += '<h4>By day</h4>' + tableHtml(['day', 'minor', 'payments'], res.by_day);
    var links = [];
    if (res.download_url) links.push(['Download', res.download_url, true]);
    if (res.pdf_url) links.push(['Open PDF', res.pdf_url, true]);
    if (res.poster_url) links.push(['Open poster (print view)', res.poster_url, false]);
    if (res.url) links.push(['Open link', res.url, false]);
    if (links.length) h += '<div>' + links.map(function (l, i) { return '<a class="btn" href="' + esc(l[1]) + '"' + (l[2] ? ' data-dl="' + esc(l[1]) + '"' : ' target="_blank" rel="noopener"') + '>' + esc(l[0]) + '</a>'; }).join('') + '</div>';
    if (!h) h += '<pre>' + esc(JSON.stringify(res, null, 2)) + '</pre>';
    box.innerHTML = h;
    var rest = {}; Object.keys(res).forEach(function (k) { if (['message', 'explain', 'draft', 'alternatives', 'translated', 'text', 'svg', 'data_url', 'kpi', 'top_resellers', 'report', 'columns', 'rows', 'truncated', 'fields', 'entries', 'errors', 'results', 'by_day', 'download_url', 'pdf_url', 'poster_url', 'url', 'id', 'summary'].indexOf(k) === -1) rest[k] = res[k]; });
    if (Object.keys(rest).length) box.insertAdjacentHTML('beforeend', '<details><summary class="small">Details</summary><pre>' + esc(JSON.stringify(rest, null, 2)) + '</pre></details>');
    box.querySelectorAll('[data-dl]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); a.textContent = 'Preparing…'; downloadWithToken(a.dataset.dl).then(function () { a.textContent = 'Downloaded'; }).catch(function (err) { a.textContent = err.message; }); }); });
    var sp = box.querySelector('#xt_speak'); if (sp && window.speechSynthesis) sp.addEventListener('click', function () { var u = new SpeechSynthesisUtterance(res.text); u.rate = res.rate || 1; speechSynthesis.cancel(); speechSynthesis.speak(u); });
    // preview → commit (bulk imports / CSV imports): the commit endpoint sits next to the preview one
    if (res.preview_id && ctx.commitUrl) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'ext-small-btn'; b.textContent = 'Commit ' + (res.rows_ok || 0) + ' valid row(s) now';
      b.addEventListener('click', function () { if (!confirm('Write the valid rows? This cannot be undone from here.')) return; b.disabled = true; api(ctx.commitUrl, { method: 'POST', body: JSON.stringify({ id: res.preview_id }) }).then(function (r2) { renderResult(box, r2, ctx); }).catch(function (err) { box.classList.add('err'); box.insertAdjacentHTML('beforeend', '<p class="explain">' + esc(err.message) + '</p>'); b.disabled = false; }); });
      box.appendChild(b);
    }
  }

  function renderForm(host, dataset, ctx) {
    var key = dataset.extWidget || dataset.extAction; var endpoint = dataset.endpoint, method = (dataset.method || 'POST').toUpperCase();
    var form = document.createElement('form'); form.className = 'ext-form'; form.setAttribute('data-key', key);
    var html = '<h4>' + esc(dataset.title || key) + '</h4>';
    if (key === 'webauthn_register') html += '<label>Name for this key<input name="name" maxlength="80" required></label>';
    else parseFields(dataset.fields).forEach(function (f) { html += fieldHtml(f); });
    html += '<button type="submit">' + (method === 'GET' ? 'Open' : 'Run') + '</button>';
    form.innerHTML = html;
    var hint = document.createElement('p'); hint.className = 'ext-hint'; hint.textContent = dataset.hint || '';
    var box = document.createElement('div'); box.className = 'ext-result'; box.hidden = true;
    host.appendChild(form); host.appendChild(hint); host.appendChild(box);
    form.addEventListener('submit', function (e) {
      e.preventDefault(); box.hidden = false; box.className = 'ext-result'; box.textContent = 'Working…';
      if (dataset.confirm && !confirm(dataset.confirm)) { box.textContent = 'Cancelled.'; return; }
      var body = readForm(form); var p;
      if (key === 'webauthn_register') {
        p = api(endpoint.replace(/\/register$/, '/options'), { method: 'POST', body: JSON.stringify({ name: body.name }) })
          .then(function (o) { if (!window.PublicKeyCredential) throw new Error('This browser does not support security keys. Use Chrome, Edge or Safari on a phone/computer with a fingerprint or a hardware key.'); return navigator.credentials.create({ publicKey: parsePk(o) }); })
          .then(function (c) { return api(endpoint, { method: 'POST', body: JSON.stringify({ name: body.name, credential: credToJSON(c) }) }); });
      } else if (method === 'GET') {
        if (['narrate', 'board_pack'].indexOf(key) >= 0) { p = api(endpoint); }
        else if (endpoint.indexOf('/isp/api/') === 0) { p = downloadWithToken(endpoint, endpoint.split('/').pop()).then(function () { return { message: 'File downloaded.' }; }); }
        else { location.href = endpoint; return; }
      } else {
        p = api(endpoint, { method: method, body: JSON.stringify(body) });
      }
      p.then(function (res) { renderResult(box, res, ctx); }).catch(function (err) { box.className = 'ext-result err'; box.textContent = err.message || String(err); });
    });
  }

  // ------------------------------------------------------------------ section loader (both consoles)
  function loadSection(slug) {
    var panels = document.querySelectorAll('[data-panel-section~="' + slug + '"]');
    if (!panels.length) return;
    panels.forEach(function (panel) {
      panel.querySelectorAll('[data-ext-insight]').forEach(function (h) { if (!h.dataset.loaded) { h.dataset.loaded = '1'; loadInsight(h, isAdmin ? 'admin' : 'reseller'); } });
      var ctx = { key: '', commitUrl: '' };
      panel.querySelectorAll('[data-ext-widget]').forEach(function (h) {
        if (h.dataset.mounted) return; h.dataset.mounted = '1';
        if (!h.dataset.endpoint) return;   // plain link widgets stay as they are
        ctx = { key: h.dataset.extWidget, commitUrl: h.dataset.extWidget === 'bulk_import' ? '/isp/api/admin/ext/bulk-imports/commit' : (h.dataset.extWidget === 'import_csv' ? '/isp/api/reseller/ext/import/commit' : '') };
        renderForm(h, h.dataset, ctx);
      });
      panel.querySelectorAll('.ext-action[data-ext-action]').forEach(function (h) {
        if (h.dataset.mounted) return; h.dataset.mounted = '1';
        renderForm(h, h.dataset, { key: h.dataset.extAction, commitUrl: '' });
      });
      if (window.CRUD && CRUD.mountAll) { try { CRUD.mountAll(panel); } catch (e) { /* lists mount lazily on the next visit */ } }
    });
  }
  function loadExtSection(slug) { loadSection(slug); }

  window.EXT = { loadSection: loadSection, api: api, esc: esc, tableHtml: tableHtml };
  window.loadExtSection = loadExtSection;
})();
