(() => {
  'use strict';

  const TOKEN_KEY = 'netbill_admin_token';
  const token = sessionStorage.getItem(TOKEN_KEY);
  if (!token) {
    window.location.replace('/isp/admin/login');
    return;
  }

  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character]);
  const formatMoney = (minor) => `KES ${new Intl.NumberFormat('en-KE', { maximumFractionDigits: 0 }).format(Math.round(Number(minor || 0) / 100))}`;
  const formatKes = (kes) => `KES ${new Intl.NumberFormat('en-KE', { maximumFractionDigits: 0 }).format(Number(kes || 0))}`;
  const $ = (selector, root = document) => root.querySelector(selector);
  const messageBox = $('#shopAdminMessage');
  let currentProductsPage = 1;
  let currentOrdersPage = 1;
  let latestProviderStatus = [];
  let latestDeliveryLocationCatalog = [];
  let shopPriceWasManuallySet = false;
  let currentOrderForDialog = null;

  function showMessage(message, isError = false) {
    if (!messageBox) return;
    messageBox.textContent = String(message || 'Saved.');
    messageBox.classList.toggle('is-error', isError);
    messageBox.hidden = false;
    window.setTimeout(() => { if (messageBox.textContent === message) messageBox.hidden = true; }, 6500);
  }

  function deliveryCatalogValues(catalog = latestDeliveryLocationCatalog) {
    return (Array.isArray(catalog) ? catalog : []).flatMap((group) => [
      ...(Array.isArray(group.sub_counties) ? group.sub_counties : []),
      ...(Array.isArray(group.towns) ? group.towns : []),
    ]).map((area) => String(area.value || ''));
  }

  function updateDeliveryLocationCount() {
    const count = $('#shopDeliveryLocationCount');
    const catalog = $('#shopDeliveryLocationCatalog');
    if (!count || !catalog) return;
    const selected = catalog.querySelectorAll('input[name="delivery_location_choice"]:checked').length;
    count.textContent = `${selected} suggested area${selected === 1 ? '' : 's'} selected`;
  }

  function renderDeliveryLocationCatalog(catalog, selected = []) {
    const container = $('#shopDeliveryLocationCatalog');
    if (!container) return;
    latestDeliveryLocationCatalog = Array.isArray(catalog) ? catalog : [];
    const selectedValues = new Set((Array.isArray(selected) ? selected : []).map(String));
    if (!latestDeliveryLocationCatalog.length) {
      container.innerHTML = '<p>No location suggestions are available. Use the custom location field below.</p>';
      updateDeliveryLocationCount();
      return;
    }
    container.innerHTML = latestDeliveryLocationCatalog.map((group) => {
      const renderAreas = (areas, kind) => (Array.isArray(areas) ? areas : []).map((area) => {
        const value = String(area.value || '');
        const searchText = `${group.county} ${kind} ${area.label}`.toLowerCase();
        return `<label class="shop-delivery-location-option" data-delivery-location-option data-search-text="${escapeHtml(searchText)}"><input type="checkbox" name="delivery_location_choice" value="${escapeHtml(value)}" ${selectedValues.has(value) ? 'checked' : ''}><span><strong>${escapeHtml(area.label)}</strong><small>${escapeHtml(kind)}</small></span></label>`;
      }).join('');
      const subCounties = Array.isArray(group.sub_counties) ? group.sub_counties : [];
      const towns = Array.isArray(group.towns) ? group.towns : [];
      const count = subCounties.length + towns.length;
      return `<details class="shop-delivery-county" data-delivery-location-group><summary><strong>${escapeHtml(group.county)} County</strong><small>${Number(count).toLocaleString('en-KE')} options</small></summary><div class="shop-delivery-location-groups"><fieldset><legend>Sub-counties</legend>${renderAreas(subCounties, 'Sub-county')}</fieldset><fieldset><legend>Towns &amp; postal areas</legend>${renderAreas(towns, 'Town / postal area')}</fieldset></div></details>`;
    }).join('');
    container.querySelectorAll('input[name="delivery_location_choice"]').forEach((input) => input.addEventListener('change', updateDeliveryLocationCount));
    updateDeliveryLocationCount();
    applyDeliveryLocationSearch();
  }

  function applyDeliveryLocationSearch() {
    const search = $('#shopDeliveryLocationSearch');
    const container = $('#shopDeliveryLocationCatalog');
    if (!search || !container) return;
    const term = search.value.trim().toLowerCase();
    container.querySelectorAll('[data-delivery-location-group]').forEach((group) => {
      let visible = 0;
      group.querySelectorAll('[data-delivery-location-option]').forEach((option) => {
        const matches = !term || String(option.dataset.searchText || '').includes(term);
        option.hidden = !matches;
        if (matches) visible += 1;
      });
      group.hidden = Boolean(term) && visible === 0;
      if (term && visible > 0) group.open = true;
    });
  }

  $('#shopDeliveryLocationSearch')?.addEventListener('input', applyDeliveryLocationSearch);

  async function request(url, options = {}) {
    const response = await fetch(url, {
      cache: 'no-store',
      ...options,
      headers: {
        Authorization: `Bearer ${token}`,
        Accept: 'application/json',
        ...(options.body && !(options.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
        ...(options.headers || {}),
      },
    });
    const data = await response.json().catch(() => ({}));
    if (response.status === 401) {
      sessionStorage.removeItem(TOKEN_KEY);
      window.location.replace('/isp/admin/login');
      throw new Error('Your administrator session ended. Sign in again.');
    }
    if (response.status === 403 && data.two_factor_required) {
      sessionStorage.setItem('netbill_admin_enrol_token', token);
      window.location.replace('/isp/admin/mfa');
      throw new Error('Administrator two-factor verification is required.');
    }
    if (!response.ok) {
      const validation = data.errors ? Object.values(data.errors).flat().filter(Boolean).join(' ') : '';
      throw new Error(validation || data.message || `Request failed (${response.status}).`);
    }
    return data;
  }

  function setTab(tabName) {
    document.querySelectorAll('[data-shop-admin-tab]').forEach((button) => button.classList.toggle('is-active', button.dataset.shopAdminTab === tabName));
    document.querySelectorAll('[data-shop-admin-panel]').forEach((panel) => { panel.hidden = panel.dataset.shopAdminPanel !== tabName; });
    if (tabName === 'products') loadProducts();
    if (tabName === 'orders') loadOrders(1);
    if (tabName === 'settings') loadSettings();
  }

  function safeStatusClass(status) {
    if (['paid', 'delivered', 'placed', 'published', 'confirmed'].includes(String(status).toLowerCase())) return 'ok';
    if (['failed', 'cancelled', 'unverified', 'pending'].includes(String(status).toLowerCase())) return 'warn';
    return '';
  }

  async function loadSummary() {
    try {
      const summary = await request('/isp/api/admin/shop/summary');
      document.querySelectorAll('[data-stat]').forEach((node) => {
        const key = node.dataset.stat;
        node.textContent = key === 'paid_revenue_minor' ? formatMoney(summary[key]) : new Intl.NumberFormat('en-KE').format(Number(summary[key] || 0));
      });
      const detail = $('[data-stat-detail="unverified_stock_products"]');
      if (detail) detail.textContent = `${Number(summary.unverified_stock_products || 0)} product${Number(summary.unverified_stock_products || 0) === 1 ? '' : 's'} need admin confirmation`;
    } catch (error) { showMessage(error.message, true); }
  }

  async function loadProducts(page = currentProductsPage) {
    const rows = $('#shopProductRows');
    if (!rows) return;
    currentProductsPage = Math.max(1, Number(page) || 1);
    rows.innerHTML = '<tr><td colspan="6">Loading product catalogue…</td></tr>';
    const query = ($('#shopProductQuery')?.value || '').trim();
    const params = new URLSearchParams({ page: String(currentProductsPage), per_page: '50' });
    if (query) params.set('q', query);
    try {
      const result = await request(`/isp/api/admin/shop/products?${params}`);
      rows.innerHTML = result.products.length ? result.products.map((product) => {
        const stock = product.stock_verified
          ? `<span class="shop-admin-chip ok">${Number(product.stock_on_hand)} confirmed</span>`
          : `<span class="shop-admin-chip warn">${Number(product.stock_on_hand)} unverified</span><span class="cell-small">Admin confirmation required</span>`;
        const published = product.is_published && product.is_on_sale
          ? '<span class="shop-admin-chip ok">Published · on sale</span>'
          : `<span class="shop-admin-chip ${product.is_published || product.is_on_sale ? 'warn' : ''}">${product.is_published ? 'Published' : 'Draft'} · ${product.is_on_sale ? 'on sale' : 'not on sale'}</span>`;
        const reference = product.reference_price_kes === null ? 'No reference' : `${formatKes(product.reference_price_kes)} Jumia`;
        const difference = product.reference_price_kes === null ? 0 : Number(product.price_kes) - Number(product.reference_price_kes);
        const delta = product.reference_price_kes === null ? '' : ` · ${difference < 0 ? '−' : '+'} ${formatKes(Math.abs(difference))} price difference`;
        return `<tr><td><a class="product-name" href="/isp/shop/products/${encodeURIComponent(product.slug)}" target="_blank" rel="noopener">${escapeHtml(product.name)}</a><span class="cell-small">${escapeHtml(product.sku)} · ${escapeHtml(product.category)}${product.deleted_at ? ' · REMOVED' : ''}</span></td><td><strong>${formatKes(product.price_kes)}</strong><span class="cell-small">${reference}${delta}</span></td><td>${stock}</td><td>${published}<span class="cell-small">${product.images.length} image${product.images.length === 1 ? '' : 's'}</span></td><td>${product.price_source_url ? `<a href="${escapeHtml(product.price_source_url)}" target="_blank" rel="noopener">Jumia listing ↗</a>` : '<span class="shop-admin-chip warn">No source</span>'}<span class="cell-small">Checked ${escapeHtml(product.price_checked_at || 'not recorded')}</span></td><td><div class="row-actions"><button type="button" data-product-edit="${Number(product.id)}">Edit / reprice</button><button type="button" class="danger" data-product-remove="${Number(product.id)}">Remove</button></div></td></tr>`;
      }).join('') : '<tr><td colspan="6">No products found.</td></tr>';
      window.shopProductsCache = result.products;
      rows.querySelectorAll('[data-product-edit]').forEach((button) => button.addEventListener('click', () => editProduct(Number(button.dataset.productEdit))));
      rows.querySelectorAll('[data-product-remove]').forEach((button) => button.addEventListener('click', () => removeProduct(Number(button.dataset.productRemove))));
      const pagination = $('#shopProductPagination');
      if (pagination) {
        const { page: current, last_page: last, total } = result.pagination;
        pagination.innerHTML = `<button type="button" ${current <= 1 ? 'disabled' : ''} data-product-page="${current - 1}">← Previous</button><span>Page ${Number(current)} of ${Number(last)} · ${Number(total).toLocaleString('en-KE')} product${Number(total) === 1 ? '' : 's'}</span><button type="button" ${current >= last ? 'disabled' : ''} data-product-page="${current + 1}">Next →</button>`;
        pagination.querySelectorAll('[data-product-page]').forEach((button) => button.addEventListener('click', () => loadProducts(Number(button.dataset.productPage))));
      }
    } catch (error) {
      rows.innerHTML = `<tr><td colspan="6" class="shop-admin-form-error">${escapeHtml(error.message)}</td></tr>`;
      const pagination = $('#shopProductPagination');
      if (pagination) pagination.innerHTML = '';
    }
  }

  const productDialog = $('#shopProductDialog');
  const productForm = $('#shopProductForm');

  function updateManagedShopPrice() {
    if (!productForm || productForm.elements.id.value || shopPriceWasManuallySet) return;
    const reference = Number(productForm.elements.reference_price_kes.value);
    productForm.elements.price_kes.value = Number.isSafeInteger(reference) && reference > 0 ? String(reference + 1000) : '';
  }

  productForm?.elements.reference_price_kes.addEventListener('input', updateManagedShopPrice);
  productForm?.elements.price_kes.addEventListener('input', () => { shopPriceWasManuallySet = true; });

  function fillProductForm(product = null) {
    if (!productForm) return;
    productForm.reset();
    shopPriceWasManuallySet = Boolean(product);
    productForm.elements.id.value = product ? String(product.id) : '';
    productForm.elements.sku.value = product?.sku || '';
    productForm.elements.name.value = product?.name || '';
    productForm.elements.brand.value = product?.brand || '';
    productForm.elements.category.value = product?.category || '';
    productForm.elements.slug.value = product?.slug || '';
    productForm.elements.summary.value = product?.summary || '';
    productForm.elements.description.value = product?.description || '';
    productForm.elements.reference_price_kes.value = product?.reference_price_kes ?? '';
    productForm.elements.price_kes.value = product?.price_kes ?? '';
    updateManagedShopPrice();
    productForm.elements.price_source_url.value = product?.price_source_url || '';
    productForm.elements.price_checked_at.value = product?.price_checked_at ? String(product.price_checked_at).slice(0, 10) : '';
    productForm.elements.stock_on_hand.value = product?.stock_on_hand ?? 0;
    productForm.elements.images.value = Array.isArray(product?.images) ? product.images.join('\n') : '';
    productForm.elements.stock_verified.checked = Boolean(product?.stock_verified);
    productForm.elements.is_published.checked = product ? Boolean(product.is_published) : true;
    productForm.elements.is_on_sale.checked = product ? Boolean(product.is_on_sale) : true;
    $('#shopProductDialogTitle').textContent = product ? `Edit ${product.name}` : 'Add product';
    $('#shopProductError').hidden = true;
    productDialog?.showModal();
  }

  function editProduct(id) {
    const product = (window.shopProductsCache || []).find((item) => Number(item.id) === Number(id));
    if (product) fillProductForm(product);
  }

  async function removeProduct(id) {
    const product = (window.shopProductsCache || []).find((item) => Number(item.id) === Number(id));
    if (!product || !window.confirm(`Remove “${product.name}” from the public shop? Existing orders keep their saved item details.`)) return;
    try {
      await request(`/isp/api/admin/shop/products/${id}`, { method: 'DELETE' });
      showMessage(`${product.name} was removed from the public shop.`);
      await Promise.all([loadProducts(currentProductsPage), loadSummary()]);
    } catch (error) { showMessage(error.message, true); }
  }

  function productPayload() {
    const formData = new FormData(productForm);
    return {
      sku: String(formData.get('sku') || '').trim(),
      name: String(formData.get('name') || '').trim(),
      brand: String(formData.get('brand') || '').trim(),
      category: String(formData.get('category') || '').trim(),
      slug: String(formData.get('slug') || '').trim(),
      summary: String(formData.get('summary') || '').trim(),
      description: String(formData.get('description') || '').trim(),
      reference_price_kes: Number(formData.get('reference_price_kes')),
      price_kes: Number(formData.get('price_kes')),
      price_source_url: String(formData.get('price_source_url') || '').trim(),
      price_checked_at: String(formData.get('price_checked_at') || '').trim() || null,
      images: String(formData.get('images') || '').split(/\r?\n/).map((image) => image.trim()).filter(Boolean),
      stock_on_hand: Number(formData.get('stock_on_hand')),
      stock_verified: productForm.elements.stock_verified.checked,
      is_published: productForm.elements.is_published.checked,
      is_on_sale: productForm.elements.is_on_sale.checked,
    };
  }

  async function saveProduct(event) {
    event.preventDefault();
    const errorBox = $('#shopProductError');
    errorBox.hidden = true;
    if (!productForm.reportValidity()) return;
    const id = String(productForm.elements.id.value || '').trim();
    const button = $('#shopProductSave');
    button.disabled = true;
    button.textContent = 'Saving…';
    try {
      await request(id ? `/isp/api/admin/shop/products/${encodeURIComponent(id)}` : '/isp/api/admin/shop/products', {
        method: id ? 'PUT' : 'POST',
        body: JSON.stringify(productPayload()),
      });
      productDialog.close();
      showMessage(id ? 'Product details and price saved.' : 'Product added to the catalogue.');
      await Promise.all([loadProducts(id ? currentProductsPage : 1), loadSummary()]);
    } catch (error) {
      errorBox.textContent = error.message || 'Check the product details and try again.';
      errorBox.hidden = false;
    } finally {
      button.disabled = false;
      button.textContent = 'Save product';
    }
  }

  function orderStatusChip(status) {
    const value = String(status || 'unknown');
    return `<span class="shop-admin-chip ${safeStatusClass(value)}">${escapeHtml(value.replaceAll('_', ' ').toUpperCase())}</span>`;
  }

  async function loadOrders(page = 1) {
    const rows = $('#shopOrderRows');
    if (!rows) return;
    currentOrdersPage = page;
    rows.innerHTML = '<tr><td colspan="8">Searching guest orders…</td></tr>';
    const form = $('#shopOrderSearch');
    const params = new URLSearchParams({ page: String(page), per_page: '25' });
    if (form) new FormData(form).forEach((value, key) => { if (String(value).trim()) params.set(key, String(value).trim()); });
    try {
      const result = await request(`/isp/api/admin/shop/orders?${params}`);
      rows.innerHTML = result.orders.length ? result.orders.map((order) => `<tr><td><a class="order-ref" href="#" data-order-open="${Number(order.id)}">${escapeHtml(order.reference)}</a><span class="cell-small">${escapeHtml(order.delivery_region)}</span></td><td><strong>${escapeHtml(order.customer_name)}</strong><span class="cell-small">${escapeHtml(order.customer_email)}<br>${escapeHtml(order.customer_phone)}</span></td><td>${order.items.map((item) => `<span class="cell-small">${Number(item.quantity)} × ${escapeHtml(item.name)} · ${escapeHtml(item.sku)}</span>`).join('')}</td><td><strong>${formatMoney(order.total_minor)}</strong></td><td>${orderStatusChip(order.order_status)}</td><td>${orderStatusChip(order.payment_status)}<span class="cell-small">${escapeHtml(order.payment_method || '—')}</span></td><td>${escapeHtml(order.created_at || '—')}</td><td><div class="row-actions"><button type="button" data-order-open="${Number(order.id)}">Review</button></div></td></tr>`).join('') : '<tr><td colspan="8">No matching guest orders.</td></tr>';
      rows.querySelectorAll('[data-order-open]').forEach((button) => button.addEventListener('click', (event) => { event.preventDefault(); openOrder(Number(button.dataset.orderOpen)); }));
      const pagination = $('#shopOrderPagination');
      if (pagination) {
        const { page: current, last_page: last, total } = result.pagination;
        pagination.innerHTML = `<button type="button" ${current <= 1 ? 'disabled' : ''} data-order-page="${current - 1}">← Previous</button><span>Page ${Number(current)} of ${Number(last)} · ${Number(total)} order${Number(total) === 1 ? '' : 's'}</span><button type="button" ${current >= last ? 'disabled' : ''} data-order-page="${current + 1}">Next →</button>`;
        pagination.querySelectorAll('[data-order-page]').forEach((button) => button.addEventListener('click', () => loadOrders(Number(button.dataset.orderPage))));
      }
    } catch (error) { rows.innerHTML = `<tr><td colspan="8" class="shop-admin-form-error">${escapeHtml(error.message)}</td></tr>`; }
  }

  const orderDialog = $('#shopOrderDialog');
  const orderForm = $('#shopOrderForm');

  async function openOrder(id) {
    $('#shopOrderDetails').innerHTML = '<p class="shop-admin-status-note">Loading order details…</p>';
    $('#shopOrderError').hidden = true;
    orderDialog?.showModal();
    try {
      const result = await request(`/isp/api/admin/shop/orders/${id}`);
      const order = result.order;
      currentOrderForDialog = order;
      $('#shopOrderDialogTitle').textContent = `Order ${order.reference}`;
      orderForm.elements.id.value = String(order.id);
      orderForm.elements.order_status.value = order.order_status;
      orderForm.elements.payment_action.value = 'none';
      orderForm.elements.manual_payment_method.value = 'cash';
      orderForm.elements.payment_reference.value = '';
      orderForm.elements.admin_note.value = order.admin_note || '';
      const orderLink = result.links?.order_url ? `<a class="shop-order-detail-link" href="${escapeHtml(result.links.order_url)}" target="_blank" rel="noopener">Open signed guest order page ↗</a>` : '';
      const receiptLink = result.links?.receipt_url ? `<a class="shop-order-detail-link" href="${escapeHtml(result.links.receipt_url)}" target="_blank" rel="noopener">Download Official Receipt ↗</a>` : '';
      const summary = `<div class="shop-order-detail-grid"><div><strong>Customer</strong>${escapeHtml(order.customer_name)}</div><div><strong>Phone / email</strong>${escapeHtml(order.customer_phone)} · ${escapeHtml(order.customer_email)}</div><div><strong>Delivery</strong>${escapeHtml(order.delivery_region)} · ${escapeHtml(order.delivery_address)}</div><div><strong>Totals</strong>${formatMoney(order.subtotal_minor)} subtotal · ${formatMoney(order.delivery_fee_minor)} delivery · ${formatMoney(order.total_minor)} total</div><div><strong>Order / payment</strong>${escapeHtml(order.order_status)} · ${escapeHtml(order.payment_status)}</div><div><strong>Method / provider ref</strong>${escapeHtml(order.payment_method || '—')} · ${escapeHtml(order.gateway_reference || '—')}</div><div><strong>Created / paid</strong>${escapeHtml(order.created_at || '—')} / ${escapeHtml(order.paid_at || '—')}</div></div>${orderLink}${receiptLink}<div class="shop-order-detail-items">${result.items.map((item) => `<div class="shop-order-detail-item"><span>${Number(item.quantity)} × ${escapeHtml(item.product_name)} <small>${escapeHtml(item.sku)}</small></span><strong>${formatMoney(item.line_total_minor)}</strong></div>`).join('')}</div>`;
      $('#shopOrderDetails').innerHTML = summary;
    } catch (error) {
      $('#shopOrderDetails').innerHTML = `<p class="shop-admin-form-error">${escapeHtml(error.message)}</p>`;
    }
  }

  async function saveOrder(event) {
    event.preventDefault();
    const id = String(orderForm.elements.id.value || '').trim();
    if (!id) return;
    const action = orderForm.elements.payment_action.value;
    if (action === 'mark_paid' && !window.confirm('Confirm that the payment has actually been received and verified? The customer will receive an Official Receipt.')) return;
    if (orderForm.elements.order_status.value === 'cancelled' && currentOrderForDialog?.payment_status === 'paid') {
      showMessage('Paid orders cannot be cancelled here. Record any refund through the normal finance process.', true);
      return;
    }
    const errorBox = $('#shopOrderError');
    errorBox.hidden = true;
    const button = $('#shopOrderSave');
    button.disabled = true;
    button.textContent = 'Saving…';
    const payload = {
      order_status: orderForm.elements.order_status.value,
      payment_action: action,
      manual_payment_method: orderForm.elements.manual_payment_method.value,
      payment_reference: orderForm.elements.payment_reference.value.trim(),
      admin_note: orderForm.elements.admin_note.value.trim(),
    };
    try {
      const result = await request(`/isp/api/admin/shop/orders/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(payload) });
      orderDialog.close();
      showMessage(action === 'mark_paid' ? `Payment recorded for ${result.order.reference}; the customer receipt notification was queued.` : 'Order updated.');
      await Promise.all([loadOrders(currentOrdersPage), loadSummary()]);
    } catch (error) {
      errorBox.textContent = error.message;
      errorBox.hidden = false;
    } finally {
      button.disabled = false;
      button.textContent = 'Save order update';
    }
  }

  async function loadSettings() {
    const providerRows = $('#shopProviderRows');
    try {
      const result = await request('/isp/api/admin/shop/settings');
      latestProviderStatus = result.providers || [];
      const settings = result.settings || {};
      const form = $('#shopSettingsForm');
      const savedLocations = Array.isArray(settings.delivery_regions) ? settings.delivery_regions.map(String) : [];
      latestDeliveryLocationCatalog = Array.isArray(result.location_catalog) ? result.location_catalog : [];
      const suggested = new Set(deliveryCatalogValues());
      form.elements.delivery_fee_kes.value = settings.delivery_fee_minor === null ? '' : String(Math.round(Number(settings.delivery_fee_minor) / 100));
      form.elements.delivery_regions.value = savedLocations.filter((location) => !suggested.has(location)).join(String.fromCharCode(10));
      renderDeliveryLocationCatalog(latestDeliveryLocationCatalog, savedLocations);
      form.elements.cash_on_delivery_enabled.checked = Boolean(settings.cash_on_delivery_enabled);
      if (providerRows) {
        providerRows.innerHTML = latestProviderStatus.map((provider) => `<div class="shop-admin-provider-row"><label><input type="checkbox" name="enabled_online_methods" value="${escapeHtml(provider.code)}" ${provider.enabled ? 'checked' : ''}><span><strong>${escapeHtml(provider.label)}</strong><small>${provider.configured ? 'Gateway credentials are configured.' : 'Not configured — this method cannot start checkout yet.'}${provider.kind === 'redirect' ? ' Hosted secure checkout.' : ' Mobile-money prompt.'}</small></span></label><span class="shop-admin-chip ${provider.configured ? 'ok' : 'warn'}">${provider.configured ? 'Configured' : 'Not configured'}</span></div>`).join('');
        providerRows.querySelectorAll('input[name="enabled_online_methods"]').forEach((checkbox) => checkbox.addEventListener('change', () => {
          const provider = latestProviderStatus.find((item) => item.code === checkbox.value);
          if (provider && !provider.configured && checkbox.checked) {
            checkbox.checked = false;
            showMessage(`${provider.label} credentials must be configured before enabling it.`, true);
          }
        }));
      }
      const urls = $('#shopProviderUrls');
      if (urls) {
        urls.innerHTML = latestProviderStatus.filter((provider) => provider.callback_url || provider.webhook_url).map((provider) => `<div class="shop-admin-provider-url"><strong>${escapeHtml(provider.label)}</strong>${provider.callback_url ? `<br>M-Pesa callback: <code>${escapeHtml(provider.callback_url)}</code>` : ''}${provider.webhook_url ? `<br>Webhook: <code>${escapeHtml(provider.webhook_url)}</code>` : ''}${provider.code === 'paystack' ? '<br>Return URL: <code>/shop/payment/paystack/return</code>' : ''}${provider.code === 'paypal' ? '<br>Return URL: <code>/shop/payment/paypal/return</code>' : ''}</div>`).join('') || '<p>No online gateway callback URLs are available.</p>';
      }
      $('#shopSettingsStatus').textContent = settings.delivery_fee_minor !== null && (settings.delivery_regions || []).length ? 'Checkout delivery gate is configured. It still requires confirmed item stock and an enabled payment method.' : 'Checkout is currently blocked until the delivery fee and coverage are configured.';
    } catch (error) {
      if (providerRows) providerRows.innerHTML = `<p class="shop-admin-form-error">${escapeHtml(error.message)}</p>`;
      showMessage(error.message, true);
    }
  }

  async function saveSettings(event) {
    event.preventDefault();
    const form = $('#shopSettingsForm');
    const fee = String(form.elements.delivery_fee_kes.value).trim();
    const chosenSuggestions = Array.from($('#shopDeliveryLocationCatalog')?.querySelectorAll('input[name="delivery_location_choice"]:checked') || []).map((input) => input.value);
    const customLocations = String(form.elements.delivery_regions.value).split(String.fromCharCode(10)).map((region) => region.trim()).filter(Boolean);
    const regions = Array.from(new Set([...chosenSuggestions, ...customLocations]));
    const enabledOnlineMethods = Array.from(form.querySelectorAll('input[name="enabled_online_methods"]:checked')).map((input) => input.value);
    const payload = {
      delivery_fee_kes: fee === '' ? null : Number(fee),
      delivery_regions: regions,
      cash_on_delivery_enabled: form.elements.cash_on_delivery_enabled.checked,
      enabled_online_methods: enabledOnlineMethods,
    };
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    button.textContent = 'Saving…';
    $('#shopSettingsStatus').textContent = '';
    try {
      const result = await request('/isp/api/admin/shop/settings', { method: 'PUT', body: JSON.stringify(payload) });
      $('#shopSettingsStatus').textContent = result.settings.delivery_fee_minor !== null && result.settings.delivery_regions.length ? 'Saved. Delivery gate is configured; checkout remains item-stock gated.' : 'Saved. Checkout remains closed until fee and covered areas are both present.';
      showMessage('Shop delivery and payment settings saved.');
      await Promise.all([loadSettings(), loadSummary()]);
    } catch (error) {
      $('#shopSettingsStatus').textContent = error.message;
      showMessage(error.message, true);
    } finally {
      button.disabled = false;
      button.textContent = 'Save shop settings';
    }
  }

  document.querySelectorAll('[data-shop-admin-tab]').forEach((button) => button.addEventListener('click', () => setTab(button.dataset.shopAdminTab)));
  $('#shopAdminRefresh')?.addEventListener('click', () => { loadSummary(); const active = $('.shop-admin-tabs button.is-active')?.dataset.shopAdminTab || 'products'; if (active === 'products') loadProducts(); if (active === 'orders') loadOrders(currentOrdersPage); if (active === 'settings') loadSettings(); });
  $('#shopAddProduct')?.addEventListener('click', () => fillProductForm(null));
  $('#shopProductSearch')?.addEventListener('submit', (event) => { event.preventDefault(); loadProducts(1); });
  $('#shopProductSearchReset')?.addEventListener('click', () => { $('#shopProductQuery').value = ''; loadProducts(1); });
  productForm?.addEventListener('submit', saveProduct);
  $('#shopOrderSearch')?.addEventListener('submit', (event) => { event.preventDefault(); loadOrders(1); });
  orderForm?.addEventListener('submit', saveOrder);
  $('#shopSettingsForm')?.addEventListener('submit', saveSettings);
  document.querySelectorAll('[data-dialog-close]').forEach((button) => button.addEventListener('click', () => button.closest('dialog')?.close()));
  [productDialog, orderDialog].forEach((dialog) => dialog?.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); }));
  $('#shopAdminLogout')?.addEventListener('click', async () => {
    try { await request('/isp/api/logout', { method: 'POST' }); } catch (_) { /* Clear the console token even if the network is already gone. */ }
    sessionStorage.removeItem(TOKEN_KEY);
    window.location.assign('/isp/admin/login');
  });

  loadSummary();
  loadProducts();
})();
