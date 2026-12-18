/* RemitOva reseller dashboard — hotspot portal template picker.
   Lists the 50 captive-portal templates, previews a template live in an iframe with the
   reseller's brand, and saves branding to the selected sales point via PUT /api/reseller/sales-points/{id}/branding. */
(function () {
  'use strict';
  var token = sessionStorage.getItem('netbill_token');
  if (!token) return;
  var $ = function (id) { return document.getElementById(id); };
  var state = { templates: [], fields: {}, points: [], selectedTemplate: null, selectedPoint: null, category: 'All' };

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function headers(multipart) { var h = { 'Authorization': 'Bearer ' + token, 'Accept': 'application/json', 'X-Reseller-ID': sessionStorage.getItem('active_reseller_id') || '' }; if (!multipart) { h['Content-Type'] = 'application/json'; } return h; }
  async function api(url, opts) {
    var r = await fetch(url, Object.assign({}, opts || {}, { headers: headers() }));
    var j = await r.json().catch(function () { return {}; });
    if (!r.ok) throw new Error(j.message || 'Request failed');
    return j;
  }
  function setMsg(text, ok) { var m = $('tplMsg'); if (m) { m.textContent = text || ''; m.className = 'msg' + (ok ? ' ok' : ''); } }

  function brandFromForm() {
    var brand = { template: state.selectedTemplate || (state.templates[0] && state.templates[0].id) };
    Object.keys(state.fields).forEach(function (f) { var el = $('tpl_' + f); if (el && el.value.trim() !== '') brand[f] = el.value.trim(); });
    return brand;
  }
  function previewUrl(brand) {
    var q = new URLSearchParams();
    Object.keys(brand).forEach(function (k) { if (k !== 'template' && brand[k]) q.set(k, brand[k]); });
    return '/hotspot/preview/' + encodeURIComponent(brand.template) + '?' + q.toString();
  }
  function refreshPreview() { var f = $('tplPreview'); if (f) f.src = previewUrl(brandFromForm()); }

  /* Category chips above the gallery (General, Retail, Venues, …) — 55 designs are easier to browse in groups. */
  function renderCategories() {
    var host = $('tplCats'); if (!host) return;
    var cats = ['All'];
    state.templates.forEach(function (t) { if (cats.indexOf(t.category) < 0) { cats.push(t.category); } });
    if (host.dataset.built === cats.join(',')) { host.querySelectorAll('[data-category]').forEach(function (b) { b.setAttribute('aria-selected', b.dataset.category === (state.category || 'All') ? 'true' : 'false'); }); return; }
    host.dataset.built = cats.join(',');
    host.innerHTML = cats.map(function (c) { return '<button type="button" role="tab" data-category="' + esc(c) + '" aria-selected="' + (c === (state.category || 'All')) + '">' + esc(c) + '</button>'; }).join('');
    host.querySelectorAll('[data-category]').forEach(function (b) { b.onclick = function () { state.category = b.dataset.category; renderGrid(($('tplSearch') || {}).value || ''); }; });
  }

  function renderGrid(filter) {
    var grid = $('tplGrid'); if (!grid) return;
    renderCategories();
    var q = (filter || '').toLowerCase(), cat = state.category || 'All';
    var items = state.templates.filter(function (t) {
      if (cat !== 'All' && t.category !== cat) { return false; }
      if (!q) { return true; }
      return (t.name + ' ' + t.category + ' ' + t.description + ' ' + t.layout + ' ' + t.skin).toLowerCase().indexOf(q) >= 0;
    });
    grid.innerHTML = items.map(function (t) {
      var selected = t.id === state.selectedTemplate;
      return '<button type="button" class="tpl-card' + (selected ? ' selected' : '') + '" data-template="' + esc(t.id) + '" aria-pressed="' + selected + '" title="' + esc(t.description) + '">' +
        '<img class="tpl-shot" src="' + esc(t.image || '') + '" alt="' + esc(t.name) + ' captive portal preview" loading="lazy" width="400" height="500">' +
        '<b>' + esc(t.name) + '</b><small>' + esc(t.category) + '</small></button>';
    }).join('') || '<p class="empty">No templates match.</p>';
    grid.querySelectorAll('[data-template]').forEach(function (b) {
      b.onclick = function () {
        state.selectedTemplate = b.dataset.template;
        grid.querySelectorAll('[data-template]').forEach(function (x) { x.classList.toggle('selected', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        var tpl = state.templates.filter(function (t) { return t.id === state.selectedTemplate; })[0];
        if (tpl) { $('tpl_primary').value = tpl.primary; $('tpl_accent').value = tpl.accent; }
        refreshPreview();
      };
    });
  }

  function renderPointOptions() {
    var sel = $('tplPoint'); if (!sel) return;
    var current = sel.value;
    sel.innerHTML = '<option value="">— choose a sales point —</option>' + state.points.map(function (p) { return '<option value="' + p.id + '">' + esc(p.name) + ' (' + esc(p.slug) + ')</option>'; }).join('');
    if (current && Array.from(sel.options).some(function (o) { return o.value === current; })) sel.value = current;
  }

  function fillForm(branding) {
    Object.keys(state.fields).forEach(function (f) { var el = $('tpl_' + f); if (el) el.value = branding && branding[f] ? branding[f] : ''; });
    if (branding && branding.template && state.templates.some(function (t) { return t.id === branding.template; })) {
      state.selectedTemplate = branding.template;
    } else { state.selectedTemplate = (state.templates[0] && state.templates[0].id) || null; }
    var tpl = state.templates.filter(function (t) { return t.id === state.selectedTemplate; })[0];
    if (tpl) { if (!$('tpl_primary').value) $('tpl_primary').value = tpl.primary; if (!$('tpl_accent').value) $('tpl_accent').value = tpl.accent; }
  }

  async function loadPoints() {
    var j = await api('/isp/api/reseller/sales-points');
    state.points = j.data || [];
    renderPointOptions();
  }

  async function onPointChange() {
    var id = $('tplPoint').value; if (!id) return;
    try {
      var p = state.points.filter(function (x) { return String(x.id) === id; })[0];
      if (!p) return;
      var branding = (p.branding && typeof p.branding === 'object') ? p.branding : (p.branding ? JSON.parse(p.branding) : {});
      if (!$('tpl_business_name').value) $('tpl_business_name').value = p.name;
      fillForm(branding);
      $('tplPortalLink').href = '/isp/connect/' + p.slug; $('tplPortalLink').textContent = '/isp/connect/' + p.slug;
      renderGrid($('tplSearch').value); refreshPreview();
    } catch (e) { setMsg(e.message); }
  }

  function renderFields() {
    var host = $('tplFields'); if (!host) return;
    host.innerHTML = Object.keys(state.fields).map(function (f) {
      var m = state.fields[f];
      var type = (f === 'primary' || f === 'accent') ? 'color' : (f.indexOf('email') === 0 ? 'email' : 'text');
      return '<label>' + esc(m.label) + '<input id="tpl_' + f + '" name="' + f + '" type="' + type + '" maxlength="' + m.max + '" placeholder="' + esc(m.placeholder || '') + '"></label>';
    }).join('');
    host.querySelectorAll('input').forEach(function (el) { el.addEventListener('input', refreshPreview); el.addEventListener('change', refreshPreview); });
  }

  async function uploadLogo() {
    var id = $('tplPoint').value; if (!id) { setMsg('Choose the sales point first.'); return; }
    var input = $('tplLogoFile'); if (!input.files || !input.files[0]) { setMsg('Choose a PNG, JPEG or WebP image (max 512 KB).'); return; }
    var btn = $('tplLogoUpload'); btn.disabled = true; setMsg('Uploading logo…');
    try {
      var fd = new FormData(); fd.append('logo', input.files[0]);
      var r = await fetch('/isp/api/reseller/sales-points/' + id + '/logo', { method: 'POST', headers: headers(true), body: fd });
      var j = await r.json().catch(function () { return {}; });
      if (!r.ok) throw new Error(j.message || 'Logo upload failed');
      $('tpl_logo_url').value = j.logo_url; refreshPreview();
      setMsg('Logo uploaded and applied to this portal.', true);
    } catch (e) { setMsg(e.message); } finally { btn.disabled = false; }
  }

  async function uploadBanner() {
    var id = $('tplPoint').value; if (!id) { setMsg('Choose the sales point first.'); return; }
    var input = $('tplBannerFile'); if (!input.files || !input.files[0]) { setMsg('Choose a PNG, JPEG or WebP image (max 1.5 MB).'); return; }
    var btn = $('tplBannerUpload'); btn.disabled = true; setMsg('Uploading banner…');
    try {
      var fd = new FormData(); fd.append('banner', input.files[0]);
      var r = await fetch('/isp/api/reseller/sales-points/' + id + '/banner', { method: 'POST', headers: headers(true), body: fd });
      var j = await r.json().catch(function () { return {}; });
      if (!r.ok) throw new Error(j.message || 'Banner upload failed');
      $('tpl_banner_url').value = j.banner_url; refreshPreview();
      setMsg('Banner uploaded and applied to this portal.', true);
    } catch (e) { setMsg(e.message); } finally { btn.disabled = false; }
  }

  async function save() {
    var id = $('tplPoint').value;
    if (!id) { setMsg('Choose the sales point whose portal you are customising.'); return; }
    var btn = $('tplSave'); btn.disabled = true;
    try {
      var brand = brandFromForm();
      var j = await api('/isp/api/reseller/sales-points/' + id + '/branding', { method: 'PUT', body: JSON.stringify({ branding: brand }) });
      setMsg('Portal saved. Customers now see “' + (j.branding.business_name || 'your network') + '” at ' + j.portal_url, true);
      $('tplPortalLink').href = j.portal_url; $('tplPortalLink').textContent = j.portal_url;
    } catch (e) { setMsg(e.message); } finally { btn.disabled = false; }
  }

  document.addEventListener('DOMContentLoaded', async function () {
    if (!$('tplGrid') || document.body.dataset.consoleSection !== 'themes') return;
    if (window.resellerWorkspaceReady && await window.resellerWorkspaceReady === false) return;
    try {
      var lib = await api('/isp/api/reseller/hotspot-templates');
      state.templates = lib.templates || []; state.fields = lib.fields || {};
      renderFields(); renderGrid(''); refreshPreview();
      await loadPoints();
      if ($('tplPoint')) $('tplPoint').onchange = onPointChange;
      if ($('tplSearch')) $('tplSearch').oninput = function () { renderGrid($('tplSearch').value); };
      if ($('tplSave')) $('tplSave').onclick = save;
      if ($('tplLogoUpload')) $('tplLogoUpload').onclick = uploadLogo;
      if ($('tplBannerUpload')) $('tplBannerUpload').onclick = uploadBanner;
      if ($('tplReset')) $('tplReset').onclick = function () { fillForm({}); $('tpl_primary').value = ''; $('tpl_accent').value = ''; refreshPreview(); setMsg('Form cleared. Choose a template to apply its default colours.', true); };
    } catch (e) { setMsg(e.message); }
  });
})();
