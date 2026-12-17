/* Section-scoped loaders for the reseller console's core lists. The view contains all panels for navigation,
   but each URL only requests the data needed by its active section. */
(function () {
  'use strict';

  const $ = (selector) => document.querySelector(selector);
  const esc = (value) => CRUD.esc(value);
  const table = (rows, columns) => CRUD.table(rows, columns);
  const api = (url, options) => window.api(url, options);
  const pageSection = () => document.body.dataset.consoleSection || 'dashboard';
  const queryFrom = (form) => new URLSearchParams(form ? [...new FormData(form).entries()].filter(([, value]) => value) : []).toString();

  function showLoadError(error) {
    const box = $('#consoleLoadError');
    if (box) {
      box.hidden = false;
      box.textContent = error && error.message ? error.message : 'This section could not be loaded. Please retry.';
    }
  }

  async function run(tasks) {
    const results = await Promise.allSettled(tasks.map((task) => Promise.resolve().then(task)));
    const errors = results.filter((result) => result.status === 'rejected').map((result) => result.reason);
    if (errors.length) throw new Error(errors.map((error) => error && error.message ? error.message : String(error)).join(' · '));
  }

  async function loadVouchers() {
    const box = $('#voucherInventory');
    if (!box) return;
    const query = queryFrom($('#voucherFilter'));
    const result = await api('/isp/api/reseller/vouchers' + (query ? '?' + query : ''));
    const rows = result.data || [];
    box.innerHTML = rows.length
      ? '<table><thead><tr><th>Suffix</th><th>Package</th><th>Status</th><th>Expiry</th><th>Redeemed</th></tr></thead><tbody>'
        + rows.map((voucher) => '<tr><td>••••' + esc(voucher.code_suffix) + '</td><td>' + esc(voucher.package) + '</td><td>' + esc(voucher.status) + '</td><td>' + esc(voucher.expires_at || '—') + '</td><td>' + esc(voucher.redeemed_at || '—') + '</td></tr>').join('')
        + '</tbody></table>'
      : '<p class="empty">No vouchers match these filters.</p>';
  }

  async function loadPackages() {
    const form = $('#packageFilter');
    const result = await api('/isp/api/reseller/packages' + (queryFrom(form) ? '?' + queryFrom(form) : ''));
    const rows = result.data || [];
    if ($('#packageCategoryPie')) ovPie('#packageCategoryPie', ovCountBy(rows, (row) => row.category || 'Uncategorised'), 'value', 'label');
    if ($('#packageDurationPie')) ovPie('#packageDurationPie', ovCountBy(rows, (row) => fmtValidity(row.validity_minutes)), 'value', 'label');

    const list = $('#packageList');
    if (list) {
      list.innerHTML = rows.length
        ? '<table><thead><tr><th>Package</th><th>Speed</th><th>Price</th><th>Validity</th><th>State</th><th>Action</th></tr></thead><tbody>'
          + rows.map((row) => '<tr><td>' + esc(row.name)
            + (row.badge ? ' <span class="chip">' + esc(row.badge) + '</span>' : '')
            + (row.category ? ' <span class="chip off">' + esc(row.category) + '</span>' : '')
            + (row.is_trial ? ' <span class="status">Trial</span>' : '')
            + (row.bonus_after_purchases ? '<br><small>Bonus ' + esc(fmtValidity(row.bonus_minutes)) + ' after ' + esc(row.bonus_after_purchases) + ' purchases</small>' : '')
            + '</td><td>' + esc(row.speed_mbps) + ' Mbps</td><td>' + esc(row.currency) + ' ' + money(row.price_minor)
            + '</td><td>' + esc(fmtValidity(row.validity_minutes)) + '</td><td>' + (row.enabled ? 'Enabled' : 'Disabled')
            + '</td><td><button type="button" data-package-edit="' + Number(row.id) + '">Edit</button> <button type="button" data-package-toggle="' + Number(row.id) + '" data-enabled="' + (row.enabled ? '0' : '1') + '">' + (row.enabled ? 'Disable' : 'Enable') + '</button></td></tr>').join('')
          + '</tbody></table>'
        : '<p class="empty">No packages match these filters.</p>';
      list.querySelectorAll('[data-package-toggle]').forEach((button) => {
        button.onclick = () => window.togglePackage(Number(button.dataset.packageToggle), button.dataset.enabled === '1');
      });
      list.querySelectorAll('[data-package-edit]').forEach((button) => {
        button.onclick = () => window.beginPackageEdit(rows.find((row) => Number(row.id) === Number(button.dataset.packageEdit)));
      });
    }

    const voucherPackage = $('#voucherPackage');
    if (voucherPackage) voucherPackage.innerHTML = rows.filter((row) => row.enabled).map((row) => '<option value="' + Number(row.id) + '">' + esc(row.name) + '</option>').join('');
    const inventoryPackage = $('#inventoryPackage');
    if (inventoryPackage) {
      const selected = inventoryPackage.value;
      inventoryPackage.innerHTML = '<option value="">Any package</option>' + rows.map((row) => '<option value="' + Number(row.id) + '">' + esc(row.name) + '</option>').join('');
      if ([...inventoryPackage.options].some((option) => option.value === selected)) inventoryPackage.value = selected;
    }
    await loadVouchers();
  }

  async function loadSalesPoints() {
    const form = $('#salesPointFilter');
    const query = queryFrom(form);
    const result = await api('/isp/api/reseller/sales-points' + (query ? '?' + query : ''));
    const rows = result.data || [];
    const list = $('#salesPointList');
    if (list) {
      list.innerHTML = rows.length
        ? '<table><thead><tr><th>Name</th><th>Slug</th><th>Address</th><th>Status</th></tr></thead><tbody>'
          + rows.map((row) => '<tr><td>' + esc(row.name) + '</td><td>' + esc(row.slug) + '</td><td>' + esc(row.address || '—') + '</td><td>' + esc(row.status) + '</td></tr>').join('')
          + '</tbody></table>'
        : '<p class="empty">No sales points.</p>';
    }
    const routerSite = $('#routerSalesPoint');
    if (routerSite) {
      const selected = routerSite.value;
      routerSite.innerHTML = '<option value="">Unassigned</option>' + rows.map((row) => '<option value="' + Number(row.id) + '">' + esc(row.name) + '</option>').join('');
      if ([...routerSite.options].some((option) => option.value === selected)) routerSite.value = selected;
    }
  }

  async function loadClients() {
    const form = $('#clientFilter');
    const query = queryFrom(form);
    const result = await api('/isp/api/reseller/clients' + (query ? '?' + query : ''));
    const rows = result.data || [];
    if ($('#clientStatusPie')) ovPie('#clientStatusPie', ovCountBy(rows, (row) => row.status), 'value', 'label');
    const list = $('#clientList');
    if (!list) return;
    list.innerHTML = rows.length
      ? '<table><thead><tr><th>Client</th><th>Phone</th><th>Static IP</th><th>Status</th><th>Referral code</th><th>Action</th></tr></thead><tbody>'
        + rows.map((row) => '<tr><td>' + esc(row.name || '—') + '</td><td>' + esc(row.phone) + '</td><td>' + esc(row.static_ip || '—') + (row.mac_address ? '<br><small>' + esc(row.mac_address) + '</small>' : '')
          + '</td><td>' + esc(row.status) + '</td><td>' + (row.referral_code ? '<code>' + esc(row.referral_code) + '</code>' : '<span class="muted">assigned on first portal visit</span>')
          + (row.referred_by ? '<br><small>referred by client #' + Number(row.referred_by) + '</small>' : '')
          + '</td><td><button type="button" data-client-toggle="' + Number(row.id) + '" data-status="' + (row.status === 'suspended' ? 'active' : 'suspended') + '">' + (row.status === 'suspended' ? 'Reactivate' : 'Suspend') + '</button></td></tr>').join('')
        + '</tbody></table>'
      : '<p class="empty">No clients yet.</p>';
    list.querySelectorAll('[data-client-toggle]').forEach((button) => {
      button.onclick = () => window.toggleClient(Number(button.dataset.clientToggle), button.dataset.status);
    });
  }

  async function loadPrivacyRequests() {
    const box = $('#privacyList');
    if (!box) return;
    const result = await api('/isp/api/reseller/privacy-requests');
    const rows = result.data || [];
    box.innerHTML = rows.length
      ? rows.map((row) => '<article style="padding:10px;border-bottom:1px solid #eee"><b>' + esc(String(row.type || '').replace('_', ' ')) + ' · ' + esc(row.status)
        + '</b><div>' + esc(row.client_name || 'Erased client') + ' · ' + esc(row.client_phone) + '</div><small>' + esc(row.completed_at || row.created_at) + '</small></article>').join('')
      : '<p class="empty">No privacy requests.</p>';
  }

  async function loadTickets() {
    const form = $('#ticketFilter');
    const query = queryFrom(form);
    const result = await api('/isp/api/reseller/tickets' + (query ? '?' + query : ''));
    const rows = result.data || [];
    const list = $('#ticketList');
    if (!list) return;
    list.innerHTML = rows.length
      ? rows.map((row) => '<article style="padding:10px;border-bottom:1px solid #eee"><b>' + esc(row.reference) + ' · ' + esc(row.status)
        + '</b><div>' + esc(row.subject) + ' · ' + esc(row.client_phone) + '</div><small>' + esc(row.message)
        + '</small><textarea id="reply-' + Number(row.id) + '" placeholder="Reply / resolution note">' + esc(row.response || '')
        + '</textarea><button type="button" data-ticket-respond="' + Number(row.id) + '">Resolve ticket</button></article>').join('')
      : '<p class="empty">No support tickets.</p>';
  }

  async function loadRouters() {
    const form = $('#routerFilter');
    const query = queryFrom(form);
    const result = await api('/isp/api/reseller/routers' + (query ? '?' + query : ''));
    const rows = result.data || [];
    const list = $('#routerList');
    if (!list) return;
    list.innerHTML = rows.length
      ? '<table><thead><tr><th>Name</th><th>Vendor</th><th>Host</th><th>Health</th><th>Captive portal</th><th>Enabled</th><th>Action</th><th>Label</th></tr></thead><tbody>'
        + rows.map((row) => {
          const portal = typeof window.portalRedirect === 'function' ? window.portalRedirect(row) : esc(row.health || '—');
          return '<tr><td>' + esc(row.name) + '</td><td>' + esc(row.vendor || '—') + '</td><td>' + esc(row.host) + '</td><td>' + esc(row.health)
            + '</td><td>' + portal + '</td><td>' + (row.enabled ? 'Yes' : 'No') + '</td><td><button type="button" data-router-toggle="' + Number(row.id) + '" data-enabled="' + (row.enabled ? '0' : '1') + '">' + (row.enabled ? 'Disable' : 'Enable')
            + '</button> <button type="button" data-router-snapshots="' + Number(row.id) + '" data-name="' + esc(row.name) + '">Snapshots</button></td><td><button type="button" data-router-label="' + Number(row.id) + '" data-name="' + esc(row.name) + '">QR label</button></td></tr>';
        }).join('')
        + '</tbody></table>'
      : '<p class="empty">No routers.</p>';
    list.querySelectorAll('[data-router-toggle]').forEach((button) => {
      button.onclick = () => window.toggleRouter(Number(button.dataset.routerToggle), button.dataset.enabled === '1');
    });
    if ($('#routerHealthPie')) ovPie('#routerHealthPie', ovCountBy(rows, (row) => row.health || 'unknown'), 'value', 'label');
    list.querySelectorAll('[data-router-label]').forEach((button) => {
      button.onclick = () => window.routerLabel.open(Number(button.dataset.routerLabel), button.dataset.name);
    });
    list.querySelectorAll('[data-router-snapshots]').forEach((button) => {
      button.onclick = () => window.openRouterSnapshots(Number(button.dataset.routerSnapshots), button.dataset.name);
    });
  }

  async function loadPaymentMethods() {
    const methods = await api('/isp/api/reseller/payment-methods');
    const rows = Array.isArray(methods) ? methods : [];
    const list = $('#methodList');
    if (list) {
      list.innerHTML = rows.length
        ? rows.map((row) => '<p>◉ <b>' + esc(row.name) + '</b> <span class="status">' + (row.reseller_enabled ? 'Active' : 'Available') + '</span>'
          + (row.reseller_enabled ? ' · ' + esc(row.fee_routing) + ' · priority ' + Number(row.priority || 100) : '')
          + (row.reseller_enabled ? ' <button type="button" data-method-disable="' + esc(row.code) + '">Deactivate</button>' : '') + '</p>').join('')
        : '<p class="empty">No methods are enabled in the platform catalog.</p>';
      list.querySelectorAll('[data-method-disable]').forEach((button) => {
        button.onclick = async () => {
          if (!confirm('Deactivate this payment method for your clients?')) return;
          try {
            await api('/isp/api/reseller/payment-methods/' + encodeURIComponent(button.dataset.methodDisable), { method: 'DELETE' });
            await loadActive();
          } catch (error) { alert(error.message); }
        };
      });
    }
    const picker = $('#methodPicker');
    if (picker) picker.innerHTML = rows.map((row) => '<option value="' + esc(row.code) + '">' + esc(row.name) + (row.reseller_enabled ? ' (active)' : '') + '</option>').join('');
    methodCredentialFields = Object.fromEntries(rows.map((row) => [row.code, row.credential_fields || []]));
    methodStored = Object.fromEntries(rows.map((row) => [row.code, { set_keys: row.set_keys || [], values: { environment: row.environment || '' } }]));
    if (typeof window.renderMethodFields === 'function') window.renderMethodFields();
  }

  async function loadSmsCredentialFields() {
    const result = await api('/isp/api/reseller/credential-fields');
    smsCredentialFields = result.sms || {};
    if (typeof window.renderSmsFields === 'function') window.renderSmsFields();
  }

  async function loadSmsLogs() {
    const box = $('#smsList');
    if (!box) return;
    const form = $('#smsFilter');
    currentSmsFilters = Object.fromEntries([...new FormData(form).entries()].filter(([, value]) => value));
    const params = new URLSearchParams(currentSmsFilters);
    params.set('page', new URLSearchParams(location.search).get('sms_page') || '1');
    const result = await api('/isp/api/sms/logs?' + params.toString());
    const rows = result.data || [];
    box.innerHTML = rows.length
      ? rows.map((row) => '<article><b>' + esc(row.status) + '</b> · ' + esc(row.recipient) + '<small>' + esc(row.provider) + ' · ' + esc(row.created_at) + '</small></article>').join('')
      : '<p>No messages logged.</p>';
    const pages = $('#smsPages');
    if (!pages) return;
    const numbers = [...new Set([1, 2, 3, result.current_page, result.last_page].filter((number) => number >= 1 && number <= result.last_page))].sort((a, b) => a - b);
    pages.innerHTML = 'Page ' + Number(result.current_page) + ' of ' + Number(result.last_page) + ' · ' + Number(result.total)
      + ' messages <button type="button" id="smsPrev" ' + (result.current_page <= 1 ? 'disabled' : '') + '>Previous</button> '
      + numbers.map((number, index) => (index && number - numbers[index - 1] > 1 ? '… ' : '') + '<button type="button" class="smsPage" data-page="' + Number(number) + '" ' + (number === result.current_page ? 'disabled' : '') + '>' + Number(number) + '</button>').join(' ')
      + ' <button type="button" id="smsNext" ' + (result.current_page >= result.last_page ? 'disabled' : '') + '>Next</button>';
    const goTo = (page) => {
      const url = new URL(location.href);
      url.searchParams.set('sms_page', String(page));
      history.replaceState({}, '', url);
      loadSmsLogs().catch((error) => { box.textContent = error.message; });
    };
    pages.querySelectorAll('.smsPage').forEach((button) => { button.onclick = () => goTo(button.dataset.page); });
    const previous = $('#smsPrev'), next = $('#smsNext');
    if (previous) previous.onclick = () => goTo(Number(result.current_page) - 1);
    if (next) next.onclick = () => goTo(Number(result.current_page) + 1);
  }

  async function loadBilling() {
    await run([loadInvoiceSettings, loadBankCatalog, loadInvoiceClients, loadInvoices, loadEtimsSettings, loadPlatformSubscription]);
  }

  async function loadReports() {
    await run([loadBusinessReport, loadBreakdown, loadReconciliation]);
  }

  const sections = {
    dashboard: [loadOverview],
    customers: [loadClients, loadPrivacyRequests],
    packages: [loadPackages, loadSalesPoints],
    tickets: [loadTickets],
    routers: [loadSalesPoints, loadRouters, loadLiveSessions],
    gateways: [loadPaymentMethods, loadAggregators],
    sms: [loadSmsLogs, loadSmsCredentialFields, loadWhatsapp, loadTemplates, loadCampaigns],
    billing: [loadBilling],
    reports: [loadReports],
    team: [loadTeam],
    all: [loadLegacyAll],
  };

  async function start(section) {
    const tasks = sections[section] || [];
    try {
      const box = $('#consoleLoadError');
      if (box) { box.hidden = true; box.textContent = ''; }
      await run(tasks);
    } catch (error) {
      showLoadError(error);
    }
  }

  async function loadActive() {
    return start(pageSection());
  }

  window.CONSOLE_CORE = { start, loadActive };
})();
