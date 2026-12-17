/* RemitOva console — generic record pages (master feature set).
   One component backs every simple list/create/edit/delete/toggle/export page in the admin and reseller consoles;
   the page only declares <div data-crud="resource" data-title="…"> and the field schema comes from the API. */
(function () {
  'use strict';
  var ADMIN_KEY = 'netbill_admin_token', RESELLER_KEY = 'netbill_token';
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function fmt(v, type) {
    if (v === null || v === undefined || v === '') return '—';
    if (type === 'boolean') return v ? '<span class="chip ok">yes</span>' : '<span class="chip off">no</span>';
    if (type === 'lines' || type === 'pairs') { var list = Array.isArray(v) ? v : String(v).split('\n'); return list.length ? esc(list.join(', ')) : '—'; }
    return esc(typeof v === 'object' ? JSON.stringify(v) : v);
  }
  function isAdmin(base) { return base.indexOf('/admin') >= 0 || location.pathname.indexOf('/isp/admin') === 0 || location.pathname.indexOf('/admin') === 0; }
  // Callers pass paths relative to the console's API root ("/routers", "/records/sites"); absolute URLs and
  // paths that already start at an API root are used as they are.
  function resolve(base, u) {
    u = String(u == null ? '' : u);
    if (/^(?:[a-z][a-z0-9+.-]*:)?\/\//i.test(u) || u.indexOf('/isp/api/') === 0 || u.indexOf(base) === 0) { return u; }
    if (u.indexOf('/api/') === 0) { return '/isp' + u; }
    return base.replace(/\/+$/, '') + (u.charAt(0) === '/' ? u : '/' + u);
  }
  // A request that never answers is the usual reason a page "stays on Loading…": every call is given a deadline and
  // every failure becomes a readable message the page can show with a Retry button.
  function describe(status, body, url) {
    var server = body && body.message ? String(body.message) : '';
    if (status === 401) return 'Your session has ended. Sign in again to continue.';
    if (status === 403) return server || 'You are not allowed to see this page.';
    if (status === 404) return server || 'This page is not available on this server (' + url + ' answered 404).';
    if (status === 419) return 'The page expired. Reload it and try again.';
    if (status === 429) return 'Too many requests in a short time. Wait a few seconds and press Retry.';
    if (status >= 500) return server || 'The server could not load this page (error ' + status + '). Press Retry; if it keeps failing, check the activity log.';
    return server || ('Request failed (' + status + ').');
  }
  function api(base) {
    if (base.indexOf('/api/') === 0) { base = '/isp' + base; }
    var token = sessionStorage.getItem(isAdmin(base) ? ADMIN_KEY : RESELLER_KEY);
    return async function (u, o) {
      o = o || {};
      var url = resolve(base, u), timeoutMs = Number(o.timeoutMs) || 25000, ctl = typeof AbortController === 'function' ? new AbortController() : null;
      var timer = ctl ? setTimeout(function () { ctl.abort(); }, timeoutMs) : null;
      var r, j;
      try {
        var multipart = typeof FormData !== 'undefined' && o.body instanceof FormData;
        var headers = Object.assign({ 'Authorization': 'Bearer ' + (token || ''), 'Accept': 'application/json', 'Content-Type': 'application/json' }, o.headers || {});
        var requestOptions = Object.assign({}, o); delete requestOptions.timeoutMs;
        if (multipart) delete headers['Content-Type'];
        r = await fetch(url, Object.assign(requestOptions, { signal: ctl ? ctl.signal : undefined, headers: headers }));
        j = await r.json().catch(function () { return {}; });
      } catch (err) {
        var timedOut = err && err.name === 'AbortError';
        var e = new Error(timedOut ? 'The server did not answer within ' + Math.round(timeoutMs / 1000) + ' seconds. Press Retry.' : 'Could not reach the server. Check your connection and press Retry.');
        e.status = 0; e.url = url; e.network = true;
        throw e;
      } finally { if (timer) clearTimeout(timer); }
      if (r.status === 401) {
        if (isAdmin(base)) { sessionStorage.removeItem(ADMIN_KEY); location.replace('/isp/admin/login'); }
        else { location.replace('/isp/login'); }
      }
      if (r.status === 403 && j && j.two_factor_required && isAdmin(base)) { sessionStorage.setItem('netbill_admin_enrol_token', token); location.replace('/isp/admin/mfa'); }
      if (!r.ok) { var fail = new Error(describe(r.status, j, url)); fail.status = r.status; fail.url = url; throw fail; }
      return j;
    };
  }
  function fieldInput(name, f, value) {
    var id = 'f_' + name, v = value == null ? '' : value;
    if (f.type === 'boolean') return '<label class="field"><input type="checkbox" id="' + id + '" ' + (v ? 'checked' : '') + '> ' + esc(f.label) + (f.hint ? '<small class="small">' + esc(f.hint) + '</small>' : '') + '</label>';
    if (f.type === 'select') return '<label class="field">' + esc(f.label) + (f.required ? ' *' : '') + '<select id="' + id + '">' + Object.keys(f.options || {}).map(function (k) { return '<option value="' + esc(k) + '"' + (String(v) === String(k) ? ' selected' : '') + '>' + esc(f.options[k]) + '</option>'; }).join('') + '</select>' + (f.hint ? '<small class="small">' + esc(f.hint) + '</small>' : '') + '</label>';
    if (f.type === 'image') {
      var managedImage = !v || /^\/(?:storage\/content-media\/|og\/cms\/)/.test(String(v));
      var hiddenImage = managedImage ? v : '';
      var note = !managedImage ? '<small class="small">This legacy image URL cannot be kept as a URL. Upload a replacement or choose generated artwork.</small>' : '';
      return '<div class="field"><label for="' + id + '_upload">' + esc(f.label) + '</label><input type="hidden" id="' + id + '" value="' + esc(hiddenImage) + '"><div data-image-preview="' + esc(name) + '" style="margin:.4rem 0">' + (v ? '<img src="' + esc(v) + '" alt="Current image preview" loading="lazy" style="display:block;max-width:100%;max-height:150px;border-radius:8px">' : '<span class="small">Generated RemitOva artwork will be used when blank.</span>') + '</div><input id="' + id + '_upload" type="file" data-image-upload="' + esc(name) + '" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"><button type="button" data-image-clear="' + esc(name) + '" class="ghost">Use generated artwork</button>' + note + (f.hint ? '<small class="small">' + esc(f.hint) + '</small>' : '') + '</div>';
    }
    if (f.type === 'textarea' || f.type === 'lines') return '<label class="field">' + esc(f.label) + (f.required ? ' *' : '') + '<textarea id="' + id + '" rows="' + (f.type === 'lines' ? 5 : 4) + '"' + (f.max ? ' maxlength="' + Number(f.max) + '"' : '') + (f.type === 'lines' ? ' data-rich="off"' : (f.rich ? ' data-rich="on"' : '')) + '>' + esc(v) + '</textarea>' + (f.hint ? '<small class="small">' + esc(f.hint) + '</small>' : '') + '</label>';
    if (f.type === 'ref') return '<label class="field">' + esc(f.label) + '<select id="' + id + '" data-ref="' + esc(f.ref) + '"><option value="">—</option></select>' + (f.hint ? '<small class="small">' + esc(f.hint) + '</small>' : '') + '</label>';
    var type = f.type === 'number' ? 'number' : f.type === 'decimal' ? 'number' : f.type === 'datetime' ? 'datetime-local' : f.type === 'url' ? 'url' : 'text';
    var attrs = f.type === 'number' || f.type === 'decimal' ? ' step="any"' : '';
    return '<label class="field">' + esc(f.label) + (f.required ? ' *' : '') + '<input id="' + id + '" type="' + type + '" value="' + esc(v) + '" maxlength="' + (f.max || 500) + '"' + attrs + '>' + (f.hint ? '<small class="small">' + esc(f.hint) + '</small>' : '') + '</label>';
  }
  function readForm(fields) {
    var out = {};
    Object.keys(fields).forEach(function (name) {
      var f = fields[name], el = document.getElementById('f_' + name);
      if (!el) return;
      if (f.type === 'boolean') out[name] = el.checked;
      else if (f.type === 'number' || f.type === 'decimal') out[name] = el.value === '' ? null : Number(el.value);
      else if (f.type === 'datetime') out[name] = el.value === '' ? null : el.value.replace('T', ' ');
      else out[name] = el.value;
    });
    return out;
  }
  function mount(host) {
    if (host.dataset.mounted) return; host.dataset.mounted = '1';
    var base = host.dataset.base || (location.pathname.indexOf('/isp/admin') === 0 || location.pathname.indexOf('/admin') === 0 ? '/isp/api/admin' : '/isp/api/reseller');
    var resource = host.dataset.crud, title = host.dataset.title || resource, call = api(base);
    var search = '', bin = false, softDelete = false, reasonRequired = false, currentPage = 1;
    var cms = resource === 'site-pages', cmsKind = 'all', cmsStatus = 'all', cmsCategory = '', pagination = null;
    var generateControl = cms && isAdmin(base) ? ' <button type="button" data-role="generate">Generate &amp; publish 2,000 blog posts</button>' : '';
    var publishAllControl = cms && isAdmin(base) ? ' <button type="button" data-role="publish-all">Publish all generated drafts</button>' : '';
    host.innerHTML = '<div class="form-row"><label class="field">Search<input data-role="q" placeholder="Search ' + esc(title.toLowerCase()) + '"></label><div><button type="button" data-role="new">New ' + esc(title.toLowerCase()) + '</button>' + generateControl + publishAllControl + ' <button type="button" data-role="export">Export CSV</button> <button type="button" data-role="reload">Refresh</button> <button type="button" data-role="bulk" class="danger" style="display:none">Delete selected</button></div><label class="field" data-role="binWrap" style="display:none"><input type="checkbox" data-role="bin"> Show deleted</label></div><div data-role="msg" class="msg" aria-live="polite"></div><div data-role="table" style="overflow-x:auto">Loading…</div><dialog data-role="dlg"><form method="dialog" class="form-row" style="min-width:min(92vw,640px)"><h2 data-role="dlgTitle" style="grid-column:1/-1"></h2><div data-role="dlgFields" class="form-row" style="grid-column:1/-1"></div><div style="grid-column:1/-1"><button type="button" data-role="save">Save</button> <button type="button" data-role="cancel">Cancel</button></div></form></dialog>';
    var q = (function (s) { return host.querySelector('[data-role="' + s + '"]'); });
    if (cms) {
      host.insertAdjacentHTML('afterbegin', '<div class="form-row" data-role="cms-filters"><label class="field">Content type<select data-role="cms-kind"><option value="all">Pages and posts</option><option value="page">Pages only</option><option value="blog">Blog posts only</option></select></label><label class="field">Publication<select data-role="cms-status"><option value="all">All</option><option value="published">Published</option><option value="draft">Drafts / unpublished</option></select></label><label class="field">Category<input data-role="cms-category" maxlength="80" placeholder="e.g. Routers"></label></div>');
      q('table').insertAdjacentHTML('afterend', '<nav data-role="pager" aria-label="Content pages" class="form-row" style="align-items:center"></nav>');
    }
    var fields = {}, columns = {}, readOnly = false, toggleField = null, editing = null, lookups = {};
    function msg(t, ok) { var m = q('msg'); m.textContent = t || ''; m.style.color = ok ? '#1d7a43' : '#a12d3d'; }
    function listUrl() {
      var p = new URLSearchParams(); if (search) p.set('q', search); if (bin) p.set('deleted', '1');
      if (cms) { p.set('page', String(currentPage)); p.set('per_page', '50'); p.set('kind', cmsKind); p.set('status', cmsStatus); if (cmsCategory) p.set('category', cmsCategory); }
      var qs = p.toString(); return '/records/' + resource + (qs ? '?' + qs : '');
    }
    function syncBulk() { var b = q('bulk'); if (!b) return; var n = host.querySelectorAll('[data-sel]:checked').length; b.style.display = n ? '' : 'none'; b.textContent = 'Delete selected (' + n + ')'; }
    function renderPager() {
      if (!cms || !q('pager')) return;
      if (!pagination) { q('pager').innerHTML = ''; return; }
      var page = Number(pagination.current_page || currentPage), hasMore = !!pagination.has_more;
      q('pager').innerHTML = '<button type="button" data-page="' + Math.max(1, page - 1) + '"' + (page <= 1 ? ' disabled' : '') + '>Previous</button><span class="small">Page ' + page + (hasMore ? ' · more results' : ' · end of list') + '</span><button type="button" data-page="' + (page + 1) + '"' + (!hasMore ? ' disabled' : '') + '>Next</button>';
    }
    // Deleting asks for a typed reason where the catalogue demands one (governance lists); soft-deleted rows go to the bin.
    function askDelete(ids) {
      var label = ids.length > 1 ? ids.length + ' ' + title.toLowerCase() + 's' : 'this ' + title.toLowerCase(), reason = '';
      if (reasonRequired) {
        reason = prompt('Reason for deleting ' + label + '? It is stored with your name, time and IP in the audit log.'); if (reason === null || reason === undefined) return; reason = reason.trim();
        if (!reason) { msg('Type a reason before deleting.'); return; }
      } else if (!confirm('Delete ' + label + '?' + (softDelete ? ' It moves to the deleted list and can be restored.' : ' This cannot be undone.'))) return;
      return (async function () { try { for (var i = 0; i < ids.length; i++) await call('/records/' + resource + '/' + ids[i], { method: 'DELETE', body: JSON.stringify({ reason: reason }) }); msg('Deleted ' + ids.length + '.', true); } catch (err) { msg(err.message); } await load(); })();
    }
    var loading = false, queued = false;
    function failure(e) {
      // Never leave the page on "Loading…": say what went wrong and offer Retry (and sign-in when the session ended).
      var box = q('table');
      box.removeAttribute('aria-busy');
      box.innerHTML = '<div class="crud-error" role="alert"><p><b>This list could not be loaded.</b> ' + esc(e && e.message ? e.message : 'Unknown error') + '</p>'
        + '<p><button type="button" data-role="retry">Retry</button>'
        + (e && e.status === 401 ? ' <a href="' + (isAdmin(base) ? '/isp/admin/login' : '/isp/login') + '">Sign in</a>' : '') + '</p></div>';
      msg(e && e.message ? e.message : 'Could not load.', false);
      if (window.console && console.warn) { console.warn('[console] ' + resource + ' failed to load', e && e.status, e && e.url); }
    }
    async function load() {
      if (loading) { queued = true; return; } loading = true;
      q('table').setAttribute('aria-busy', 'true');
      if (!q('table').querySelector('table')) { q('table').innerHTML = '<p class="small">Loading ' + esc(title.toLowerCase()) + '…</p>'; }
      try {
        var j = await call(listUrl());
        if (cms && currentPage > 1 && !(j.rows || []).length) { currentPage--; queued = true; return; }
        fields = j.fields || {}; columns = j.columns || {}; readOnly = !!j.read_only; toggleField = j.toggle; lookups = j.lookups || {}; pagination = j.pagination || null;
        softDelete = !!j.soft_delete && !readOnly; reasonRequired = !!j.reason_required; if (!softDelete) bin = false;
        q('new').disabled = readOnly; q('new').style.display = readOnly ? 'none' : '';
        q('binWrap').style.display = softDelete ? '' : 'none'; q('bin').checked = bin;
        var selectable = !readOnly && !bin;
        var keys = Object.keys(columns);
        var head = '<tr>' + (selectable ? '<th><input type="checkbox" data-role="selall" aria-label="Select all rows"></th>' : '') + keys.map(function (k) { return '<th>' + esc(columns[k]) + '</th>'; }).join('') + '<th></th></tr>';
        var body = (j.rows || []).map(function (r) {
          var tds = keys.map(function (k) { var f = fields[k] || {}; var v = r[k]; if (f.type === 'select') v = r[k + '__label'] ?? v; if (f.type === 'ref' && lookups[f.ref]) { var hit = lookups[f.ref].find(function (x) { return String(x.id) === String(v); }); v = hit ? hit.name : (v || '—'); } return '<td>' + fmt(v, f.type) + '</td>'; }).join('');
          var actions = '';
          if (bin) actions = '<button type="button" data-act="restore" data-id="' + r.id + '">Restore</button>';
          else {
            if (toggleField) actions += '<button type="button" data-act="toggle" data-id="' + r.id + '">' + (cms && toggleField === 'published' ? (r[toggleField] ? 'Unpublish' : 'Publish') : (r[toggleField] ? 'Switch off' : 'Switch on')) + '</button> ';
            if (!readOnly) actions += '<button type="button" data-act="edit" data-id="' + r.id + '">Edit</button> <button type="button" class="danger" data-act="delete" data-id="' + r.id + '">Delete</button>';
          }
          return '<tr>' + (selectable ? '<td><input type="checkbox" data-sel="' + r.id + '" aria-label="Select row"></td>' : '') + tds + '<td style="white-space:nowrap">' + actions + '</td></tr>';
        }).join('');
        q('table').innerHTML = body ? '<table><thead>' + head + '</thead><tbody>' + body + '</tbody></table>' : '<p>No ' + esc(title.toLowerCase()) + (bin ? ' in the deleted list.' : ' yet. ' + (readOnly ? '' : 'Use “New” to add the first one.')) + '</p>';
        syncBulk(); renderPager();
        q('table').removeAttribute('aria-busy');
        msg('', true);
      } catch (e) { failure(e); } finally { loading = false; if (queued) { queued = false; setTimeout(load, 0); } }
    }
    function openForm(row) {
      editing = row || null; q('dlgTitle').textContent = (row ? 'Edit ' : 'New ') + title.toLowerCase();
      q('dlgFields').innerHTML = Object.keys(fields).map(function (name) { return fieldInput(name, fields[name], row ? row[name] : (fields[name].default ?? '')); }).join('') || '<p>This list is read-only.</p>';
      Object.keys(fields).forEach(function (name) { var f = fields[name]; if (f.type === 'ref') { var sel = document.getElementById('f_' + name); (lookups[f.ref] || []).forEach(function (o) { var op = document.createElement('option'); op.value = o.id; op.textContent = o.name; if (row && String(row[name]) === String(o.id)) op.selected = true; sel.appendChild(op); }); } });
      q('dlg').showModal();
    }
    function showImage(name, url) {
      var preview = host.querySelector('[data-image-preview="' + name + '"]');
      if (!preview) return;
      if (preview.dataset.objectUrl) { URL.revokeObjectURL(preview.dataset.objectUrl); delete preview.dataset.objectUrl; }
      if (!url) { preview.innerHTML = '<span class="small">Generated RemitOva artwork will be used when blank.</span>'; return; }
      preview.innerHTML = '<img src="' + esc(url) + '" alt="Image preview" loading="lazy" style="display:block;max-width:100%;max-height:150px;border-radius:8px">';
    }
    async function save() {
      var values = readForm(fields), url = '/records/' + resource + (editing ? '/' + editing.id : ''), uploaded = [];
      var obsoleteMedia = editing ? Object.keys(fields).filter(function (name) { return fields[name].type === 'image' && /^\/storage\/content-media\//.test(String(editing[name] || '')) && String(values[name] || '') !== String(editing[name] || ''); }).map(function (name) { return editing[name]; }) : [];
      try {
        for (var name of Object.keys(fields)) {
          if (fields[name].type !== 'image') continue;
          var picker = document.getElementById('f_' + name + '_upload'), file = picker && picker.files && picker.files[0];
          if (!file) continue;
          var form = new FormData(); form.append('image', file);
          var media = await call('/records/site-pages/images', { method: 'POST', body: form });
          values[name] = media.url; uploaded.push({ name: name, url: media.url });
          var hidden = document.getElementById('f_' + name); if (hidden) hidden.value = media.url;
          picker.value = ''; showImage(name, media.url);
        }
        await call(url, { method: editing ? 'PUT' : 'POST', body: JSON.stringify(values) });
        for (var stale of obsoleteMedia) { try { await call('/records/site-pages/images', { method: 'DELETE', body: JSON.stringify({ url: stale }) }); } catch (_) {} }
        if (!editing) currentPage = 1;
        q('dlg').close(); msg((editing ? 'Updated ' : 'Created ') + title.toLowerCase() + '.', true); await load();
      } catch (e) {
        for (var i = 0; i < uploaded.length; i++) {
          try { await call('/records/site-pages/images', { method: 'DELETE', body: JSON.stringify({ url: uploaded[i].url }) }); } catch (_) {}
          var old = editing ? (editing[uploaded[i].name] || '') : '', input = document.getElementById('f_' + uploaded[i].name);
          if (input) input.value = old; showImage(uploaded[i].name, old);
        }
        msg(e.message);
      }
    }
    host.addEventListener('click', async function (e) {
      var b = e.target.closest('button'); if (!b) return;
      var act = b.dataset.act, id = b.dataset.id;
      if (b.dataset.imageClear) { var imageName = b.dataset.imageClear, hiddenImage = document.getElementById('f_' + imageName), picker = document.getElementById('f_' + imageName + '_upload'); if (hiddenImage) hiddenImage.value = ''; if (picker) picker.value = ''; showImage(imageName, ''); msg('Generated RemitOva artwork will be used for this image.', true); }
      else if (b.dataset.page) { currentPage = Math.max(1, Number(b.dataset.page) || 1); load(); }
      else if (b === q('new')) openForm(null);
      else if (b === q('generate')) {
        b.disabled = true; msg('Generating 2,000 posts, preparing branded topic artwork, and checking for near-duplicates…', true);
        try {
          var generated = await call('/records/site-pages/generate', { method: 'POST', body: '{}', timeoutMs: 180000 });
          cmsKind = 'blog'; cmsStatus = 'published'; currentPage = 1;
          q('cms-kind').value = cmsKind; q('cms-status').value = cmsStatus;
          await load();
          var result = generated.result || {};
          msg(Number(result.created || 0).toLocaleString() + ' blog posts generated and published; ' + Number(result.duplicates_skipped || 0).toLocaleString() + ' near-duplicates skipped. Each post has topic-specific RemitOva-branded Open Graph artwork.', true);
        } catch (err) { msg(err.message); }
        finally { b.disabled = false; }
      }
      else if (b === q('publish-all')) {
        if (!confirm('Publish up to 10,100 currently unpublished generated blog posts now? This makes the posts public immediately. Ordinary CMS drafts are not included; if more generated posts remain, run this action again.')) return;
        b.disabled = true; msg('Publishing generated blog posts…', true);
        try {
          var published = await call('/records/site-pages/publish-all', { method: 'POST', body: '{}', timeoutMs: 180000 });
          cmsKind = 'blog'; cmsStatus = 'published'; currentPage = 1;
          q('cms-kind').value = cmsKind; q('cms-status').value = cmsStatus;
          await load();
          msg(published.message || 'Generated blog posts published.', true);
        } catch (err) { msg(err.message); }
        finally { b.disabled = false; }
      }
      else if (b === q('reload') || b.dataset.role === 'retry') load();
      else if (b === q('export')) { var t = sessionStorage.getItem(isAdmin(base) ? ADMIN_KEY : RESELLER_KEY); var r; try { r = await fetch(base + '/records/' + resource + '/export.csv', { headers: { 'Authorization': 'Bearer ' + t } }); } catch (err) { msg('Export failed: ' + err.message); return; } if (!r.ok) { msg('Export failed (' + r.status + ').'); return; } var blob = await r.blob(); var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = resource + '.csv'; a.click(); }
      else if (b === q('save')) save();
      else if (b === q('cancel')) q('dlg').close();
      else if (act === 'edit') { try { var j = await call('/records/' + resource + '/' + id); openForm(j.row || null); } catch (err) { msg(err.message); } }
      else if (act === 'toggle') { try { await call('/records/' + resource + '/' + id + '/toggle', { method: 'PATCH', body: '{}' }); await load(); } catch (err) { msg(err.message); } }
      else if (act === 'delete') { askDelete([id]); }
      else if (act === 'restore') { try { await call('/records/' + resource + '/' + id + '/restore', { method: 'PATCH', body: '{}' }); msg('Restored.', true); await load(); } catch (err) { msg(err.message); } }
      else if (b === q('bulk')) { var ids = Array.from(host.querySelectorAll('[data-sel]:checked')).map(function (c) { return c.dataset.sel; }); if (!ids.length) { msg('Select at least one row.'); return; } askDelete(ids); }
    });
    host.addEventListener('change', function (e) {
      var t = e.target; if (!t) return;
      if ('imageUpload' in t.dataset) {
        var file = t.files && t.files[0], name = t.dataset.imageUpload, preview = host.querySelector('[data-image-preview="' + name + '"]');
        if (file && file.size > 5 * 1024 * 1024) { t.value = ''; msg('Choose an image smaller than 5 MB.'); return; }
        if (file && preview) { if (preview.dataset.objectUrl) URL.revokeObjectURL(preview.dataset.objectUrl); var objectUrl = URL.createObjectURL(file), img = document.createElement('img'); preview.dataset.objectUrl = objectUrl; img.src = objectUrl; img.alt = 'Selected image preview'; img.style.cssText = 'display:block;max-width:100%;max-height:150px;border-radius:8px'; preview.replaceChildren(img); }
      } else if (t.dataset.role === 'bin') { bin = t.checked; currentPage = 1; load(); }
      else if (t.dataset.role === 'cms-kind') { cmsKind = t.value; currentPage = 1; load(); }
      else if (t.dataset.role === 'cms-status') { cmsStatus = t.value; currentPage = 1; load(); }
      else if (t.dataset.role === 'selall') { host.querySelectorAll('[data-sel]').forEach(function (c) { c.checked = t.checked; }); syncBulk(); }
      else if (t.dataset.sel) syncBulk();
    });
    var qt, ct; host.querySelector('[data-role="q"]').addEventListener('input', function (e) { clearTimeout(qt); var v = e.target.value; qt = setTimeout(function () { search = v; currentPage = 1; load(); }, 300); });
    if (cms) host.querySelector('[data-role="cms-category"]').addEventListener('input', function (e) { clearTimeout(ct); var v = e.target.value; ct = setTimeout(function () { cmsCategory = v.trim(); currentPage = 1; load(); }, 300); });
    load();
  }
  function mountAll(root) {
    (root || document).querySelectorAll('[data-crud]').forEach(mount);
  }
  /** Build a simple table from rows/columns for custom endpoints. */
  function table(rows, columns) {
    if (!rows || !rows.length) return '<p>Nothing to show yet.</p>';
    return '<div style="overflow-x:auto"><table><thead><tr>' + columns.map(function (c) { return '<th>' + esc(c[1]) + '</th>'; }).join('') + '</tr></thead><tbody>' + rows.map(function (r) { return '<tr>' + columns.map(function (c) { var v = typeof c[0] === 'function' ? c[0](r) : r[c[0]]; return '<td>' + (v && v.__html ? v.__html : fmt(v, typeof v)) + '</td>'; }).join('') + '</tr>'; }).join('') + '</tbody></table></div>';
  }
  function setMsg(host, text, ok) { var m = host.querySelector('[data-role="msg"]'); if (!m) { m = document.createElement('div'); m.className = 'msg'; host.prepend(m); } m.textContent = text || ''; m.style.color = ok ? '#1d7a43' : '#a12d3d'; }
  function guard(host, fn) { return async function () { try { await fn(); } catch (e) { setMsg(host, e.message); } }; }
  // Safety net for every other loader on the console: a placeholder that still says "Loading…" after 15 visible
  // seconds is replaced by an explanation and a Retry button, so no page can stay stuck on "Loading…".
  function watchLoading() {
    var seen = new WeakMap(), LIMIT = 15000;
    function visible(el) { return !!(el.getClientRects && el.getClientRects().length); }
    function sweep() {
      var now = Date.now();
      Array.prototype.forEach.call(document.querySelectorAll('div,p,span,td,section'), function (el) {
        if (!visible(el) || el.children.length) { seen.delete(el); return; }
        if (!/^Loading(\u2026|\.\.\.)?$/i.test((el.textContent || '').trim())) { return; }
        var since = seen.get(el);
        if (!since) { seen.set(el, now); return; }
        if (now - since < LIMIT) { return; }
        el.innerHTML = '<div class="crud-error" role="alert"><p><b>This section did not finish loading.</b> Retry the page. If it still fails, sign in again or check your connection.</p>'
          + '<p><button type="button" data-watch-retry>Retry</button> <a href="' + (location.pathname.indexOf('/isp/admin') === 0 || location.pathname.indexOf('/admin') === 0 ? '/isp/admin/login' : '/isp/login') + '">Sign in again</a></p></div>';
        seen.delete(el);
      });
    }
    setInterval(sweep, 3000);
    document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-watch-retry]'); if (b) { location.reload(); } });
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', watchLoading); } else { watchLoading(); }
  // Pages mount their record hosts when a section is shown (see console-section logic); nothing loads eagerly.
  window.CRUD = { api: api, esc: esc, mount: mount, mountAll: mountAll, table: table, setMsg: setMsg, guard: guard, fieldInput: fieldInput, readForm: readForm };
})();
